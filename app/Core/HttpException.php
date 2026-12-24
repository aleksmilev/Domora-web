<?php
declare(strict_types=1);

namespace App\Core;

class HttpException extends \RuntimeException
{
    /**
     * @param string $errorCode API error code (e.g. not_found). Named errorCode because
     *        \Exception already defines int $code.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly ?string $field = null,
    ) {
        parent::__construct($message);
    }

    /** Alias used by callers that expect the plan name "code". */
    public function code(): string
    {
        return $this->errorCode;
    }
}
