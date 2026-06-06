<?php

namespace MonCashConnect\Exception;

class MonCashException extends \RuntimeException
{
    private ?array $context;
    private ?string $errorCode;

    public function __construct(
        string $message,
        int $code = 0,
        ?array $context = null,
        ?\Throwable $previous = null,
        ?string $errorCode = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->context   = $context;
        $this->errorCode = $errorCode;
    }

    public function getContext(): ?array
    {
        return $this->context;
    }

    /**
     * Machine-readable error code from the API body (`code` field), if present.
     * Distinct from the native getCode(), which returns the HTTP status.
     */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }
}
