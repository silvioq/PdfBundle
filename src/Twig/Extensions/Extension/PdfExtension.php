<?php

/*
 * Copyright 2011 Piotr Śliwa <peter.pl7@gmail.com>
 *
 * License information is in LICENSE file
 */

namespace Ps\PdfBundle\Twig\Extensions\Extension;

use Ps\PdfBundle\Templating\ImageLocatorInterface;

/**
 * Twig extension.
 *
 * @author Piotr Śliwa <peter.pl7@gmail.com>
 */
class PdfExtension extends \Twig\Extension\AbstractExtension
{
    private readonly ImageLocatorInterface $imageLocator;

    public function __construct(ImageLocatorInterface $imageLocator)
    {
        $this->imageLocator = $imageLocator;
    }

    /**
     * @return \Twig\TwigFunction[]
     */
    public function getFunctions()
    {
        return [
            new \Twig\TwigFunction('pdf_image', [$this, 'getImagePath']),
        ];
    }

    public function getName() : string
    {
        return 'ps_pdf';
    }

    /**
     * @return string
     *
     * @param string $logicalImageName
     */
    public function getImagePath($logicalImageName)
    {
        return $this->imageLocator->getImagePath($logicalImageName);
    }
}
