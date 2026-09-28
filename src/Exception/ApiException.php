<?php

declare(strict_types=1);

namespace AdsCrawl\Exception;

final class ApiException extends AdsCrawlException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly ?string $apiCode = null,
        public readonly ?string $resourceId = null,
        public readonly ?string $traceId = null,
        public readonly ?string $requestId = null,
        public readonly mixed $body = null,
    ) {
        parent::__construct($message);
    }
}
