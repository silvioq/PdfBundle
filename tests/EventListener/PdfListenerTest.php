<?php

namespace Ps\PdfBundle\Tests\EventListener;

use PHPPdf\Cache\Cache;
use PHPPdf\Core\Facade;
use PHPPdf\Core\FacadeBuilder;
use PHPPdf\Parser\Exception\ParseException;
use PHPUnit\Framework\TestCase;
use Ps\PdfBundle\Attribute\Pdf;
use Ps\PdfBundle\EventListener\PdfListener;
use Ps\PdfBundle\Reflection\Factory;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Twig\Environment as Engine;

class PdfListenerTest extends TestCase
{
    private $pdfFacadeBuilder;
    private $pdfFacade;
    private $listener;
    private $controllerEvent;
    private $request;
    private $requestAttributes;
    private $reflactionFactory;
    private $templatingEngine;
    private $cache;

    protected function setUp(): void
    {
        $this->pdfFacadeBuilder = $this->getMockBuilder(FacadeBuilder::class)
                                       ->disableOriginalConstructor()
                                       ->setMethods(['build', 'setDocumentParserType'])
                                       ->getMock();

        $this->pdfFacade = $this->getMockBuilder(Facade::class)
                                ->disableOriginalConstructor()
                                ->setMethods(['render'])
                                ->getMock();

        $this->templatingEngine = $this->getMockBuilder(Engine::class)
                                       ->disableOriginalConstructor()
                                       ->setMethods(['render', 'supports', 'exists'])
                                       ->getMock();

        $this->reflactionFactory = $this->getMockBuilder(Factory::class)
                                        ->setMethods(['createMethod'])
                                        ->getMock();

        $this->cache = $this->getMockBuilder(Cache::class)->getMock();

        $this->listener = new PdfListener($this->pdfFacadeBuilder, $this->reflactionFactory, $this->templatingEngine, $this->cache);

        $this->request = $this->getMockBuilder(Request::class)
                              ->setMethods(['get'])
                              ->getMock();
        $this->requestAttributes = $this->getMockBuilder('stdClass')
                                        ->setMethods(['set', 'get'])
                                        ->getMock();

        $this->request->attributes = $this->requestAttributes;

        $this->controllerEvent = $this->getControllerEvent($this->request);
    }

    /**
     * @test
     * @dataProvider attributeProvider
     */
    public function setAttributeObjectToRequestIfRequestFormatIsPdfAndAttributeExists($attribute, $format, $shouldControllerBeenSet)
    {
        $objectStub = new MockController();
        $controllerStub = [$objectStub, $attribute ? 'withPdf' : 'withoutPdf'];
        $methodStub = new \ReflectionMethod($controllerStub[0], $controllerStub[1]);

        $this->request->expects($this->once())
                      ->method('get')
                      ->with('_format')
                      ->will($this->returnValue($format));

        $this->controllerEvent->setController($controllerStub);

        if ('pdf' == $format) {
            $this->reflactionFactory->expects($this->once())
                                    ->method('createMethod')
                                    ->with($controllerStub[0], $controllerStub[1])
                                    ->will($this->returnValue($methodStub));
        } else {
            $this->reflactionFactory->expects($this->never())
                                    ->method('createMethod');
        }

        if ($shouldControllerBeenSet) {
            $this->requestAttributes->expects($this->once())
                                    ->method('set')
                                    ->with('_pdf', $attribute);
        } else {
            $this->requestAttributes->expects($this->never())
                                    ->method('set');
        }

        $this->listener->onKernelController($this->controllerEvent);
    }

    public function attributeProvider()
    {
        $attribute = new Pdf([]);

        return [
            [$attribute, 'pdf', true],
            [null, 'pdf', false],
            [$attribute, 'html', false],
        ];
    }

    /**
     * @test
     */
    public function donotInvokePdfRenderingOnViewEventWhenResponseStatusIsError()
    {
        $attribute = new Pdf([]);
        $this->requestAttributes->expects($this->once())
                                ->method('get')
                                ->with('_pdf')
                                ->will($this->returnValue($attribute));

        $responseStub = new Response();
        $responseStub->setStatusCode(300);
        $event = $this->getResponseEvent($this->request, $responseStub);

        $this->pdfFacadeBuilder->expects($this->never())
                               ->method('build');

        $this->listener->onKernelResponse($event);
    }

    /**
     * @test
     * @dataProvider booleanPairProvider
     */
    public function invokePdfRenderingOnViewEvent($enableCache, $freshCache)
    {
        $attribute = new Pdf(['enableCache' => $enableCache]);
        $this->requestAttributes->expects($this->once())
                                ->method('get')
                                ->with('_pdf')
                                ->will($this->returnValue($attribute));

        $contentStub = 'stub';
        $responseContent = 'controller result stub';
        $responseStub = new Response($responseContent);

        if ($enableCache) {
            $cacheKey = md5($responseContent);
            $this->cache->expects($this->once())
                        ->method('test')
                        ->with($cacheKey)
                        ->will($this->returnValue($freshCache));

            if ($freshCache) {
                $this->cache->expects($this->once())
                            ->method('load')
                            ->with($cacheKey)
                            ->will($this->returnValue($contentStub));
            } else {
                $this->cache->expects($this->never())
                            ->method('load');

                $this->expectPdfFacadeBuilding($attribute);

                $this->pdfFacade->expects($this->once())
                                ->method('render')
                                ->with($responseContent)
                                ->will($this->returnValue($contentStub));

                $this->cache->expects($this->once())
                            ->method('save')
                            ->with($contentStub, $cacheKey);
            }
        } else {
            foreach (['test', 'load', 'save'] as $method) {
                $this->cache->expects($this->never())
                            ->method($method);
            }

            $this->expectPdfFacadeBuilding($attribute);

            $this->pdfFacade->expects($this->once())
                            ->method('render')
                            ->with($responseContent)
                            ->will($this->returnValue($contentStub));
        }

        $event = $this->getResponseEvent($this->request, $responseStub);

        $this->listener->onKernelResponse($event);

        $response = $event->getResponse();

        $this->assertEquals($contentStub, $response->getContent());
    }

    public function booleanPairProvider()
    {
        return [
            [false, false],
            [true, true],
            [true, false],
        ];
    }

    private function expectPdfFacadeBuilding(Pdf $attribute)
    {
        $this->pdfFacadeBuilder->expects($this->once())
                               ->method('setDocumentParserType')
                               ->with($attribute->documentParserType)
                               ->will($this->returnValue($this->pdfFacadeBuilder));
        $this->pdfFacadeBuilder->expects($this->once())
                               ->method('build')
                               ->will($this->returnValue($this->pdfFacade));
    }

    /**
     * @test
     */
    public function setResponseContentTypeAndRequestFormatOnException()
    {
        $attribute = new Pdf(['enableCache' => false]);
        $this->requestAttributes->expects($this->once())
                                ->method('get')
                                ->with('_pdf')
                                ->will($this->returnValue($attribute));

        $this->expectPdfFacadeBuilding($attribute);

        $exception = new ParseException();

        $this->pdfFacade->expects($this->once())
                        ->method('render')
                        ->will($this->throwException($exception));

        $responseStub = new Response();
        $event = $this->getResponseEvent($this->request, $responseStub);

        try {
            $this->listener->onKernelResponse($event);
            $this->fail('exception expected');
        } catch (ParseException $e) {
            $this->assertEquals('text/html', $responseStub->headers->get('content-type'));
            $this->assertEquals('html', $this->request->getRequestFormat('pdf'));
        }
    }

    /**
     * @test
     */
    public function useStylesheetFromAttribute()
    {
        $stylesheetPath = 'some path';

        $attribute = new Pdf(['stylesheet' => $stylesheetPath, 'enableCache' => false]);
        $this->requestAttributes->expects($this->once())
                                ->method('get')
                                ->with('_pdf')
                                ->will($this->returnValue($attribute));

        $stylesheetContent = 'stylesheet content';

        $this->templatingEngine->expects($this->once())
                               ->method('render')
                               ->with($stylesheetPath)
                               ->will($this->returnValue($stylesheetContent));

        $this->pdfFacadeBuilder->expects($this->once())
                               ->method('setDocumentParserType')
                               ->with($attribute->documentParserType)
                               ->will($this->returnValue($this->pdfFacadeBuilder));
        $this->pdfFacadeBuilder->expects($this->once())
                               ->method('build')
                               ->will($this->returnValue($this->pdfFacade));

        $this->pdfFacade->expects($this->once())
                        ->method('render')
                        ->with($this->anything(), $stylesheetContent)
                        ->will($this->returnValue(''));

        $event = $this->getResponseEvent($this->request, new Response());
        $this->listener->onKernelResponse($event);
    }

    /**
     * @test
     */
    public function breakInvocationIfControllerIsEmpty()
    {
        $this->request->expects($this->once())
                      ->method('get')
                      ->with('_format')
                      ->will($this->returnValue('pdf'));

        $this->reflactionFactory->expects($this->never())
                                ->method('createMethod');

        $this->listener->onKernelController($this->controllerEvent);
    }

    public function getResponseEvent($request, $response)
    {
        $kernel = $this->getMockBuilder(\Symfony\Component\HttpKernel\HttpKernelInterface::class)
            ->disableOriginalConstructor()
            ->getMock()
            ;
    	return new ResponseEvent($kernel, $request, \Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST, $response);
    }

    public function getControllerEvent($request)
    {
        $kernel = $this->getMockBuilder(\Symfony\Component\HttpKernel\HttpKernelInterface::class)
            ->disableOriginalConstructor()
            ->getMock()
            ;
    	return new ControllerEvent($kernel, function() {return '';}, $request, \Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST);
    }
}

class MockController
{
    #[Pdf()]
    public function withPdf()
    {
    }

    public function withoutPdf()
    {
    }
}

# vim: et ts=4 sts=4
