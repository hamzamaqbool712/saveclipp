<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class VideoAnalysisException extends RuntimeException
{
    public function __construct(string $message = '', ?string $codeName = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->errorCode = $codeName;
    }

    public readonly ?string $errorCode;
}
