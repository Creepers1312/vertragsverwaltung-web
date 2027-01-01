<?php

namespace App\Exceptions;

use RuntimeException;

/** Paperless-ngx antwortet nicht wie erwartet. Die Meldung ist für die Oberfläche bestimmt. */
class PaperlessFehler extends RuntimeException
{
    public function __construct(string $meldung, public readonly bool $gibtEsNicht = false)
    {
        parent::__construct($meldung);
    }
}
