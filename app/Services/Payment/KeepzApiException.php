<?php

namespace App\Services\Payment;

/** A Keepz error response: {message, statusCode, exceptionGroup}. */
class KeepzApiException extends \RuntimeException
{
    public int $keepzCode;
    public int $httpStatus;

    public function __construct(string $message, int $keepzCode = 0, int $httpStatus = 0)
    {
        parent::__construct($message, $keepzCode);
        $this->keepzCode  = $keepzCode;
        $this->httpStatus = $httpStatus;
    }
}
