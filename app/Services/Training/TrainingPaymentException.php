<?php

namespace App\Services\Training;

/** A refused training purchase / trial — becomes {code, message} with its HTTP status. */
class TrainingPaymentException extends \RuntimeException
{
    public string $errorCode;
    public int $httpStatus;

    public function __construct(string $errorCode, string $message, int $httpStatus = 422)
    {
        parent::__construct($message);
        $this->errorCode = $errorCode;
        $this->httpStatus = $httpStatus;
    }

    public function toResponse()
    {
        // contract style: `message` is the machine code the app switches on, `error` the human text
        return response()->json(['message' => $this->errorCode, 'code' => $this->errorCode, 'error' => $this->getMessage()], $this->httpStatus);
    }
}
