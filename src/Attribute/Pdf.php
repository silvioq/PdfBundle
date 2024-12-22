<?php

/**
 * License information is in LICENSE file
 */

namespace Ps\PdfBundle\Attribute;

use Attribute;

/**
 * Pdf attribute.
 *
 * @author Silvioq
 */
#[Attribute]
class Pdf
{
    /** @var ?string */
    public $stylesheet;

    /** @var ?string */
    public $documentParserType = 'xml';

    /** @var array<string,string> */
    public $headers = [];

    /** @var boolean */
    public $enableCache = false;

    /**
     * @param array<string, mixed> $values
     */
    public function __construct(array $values = [])
    {
        $currentValues = get_object_vars($this);

        foreach ($values as $key => $value) {
            if (array_key_exists($key, $currentValues)) {
                $this->$key = $value;
            } else {
                throw new \InvalidArgumentException(sprintf('Argument "%s" for #[Pdf] attribute is unsupported.', $key));
            }
        }
    }
}
