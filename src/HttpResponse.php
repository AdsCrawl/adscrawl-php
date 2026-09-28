<?php

declare(strict_types=1);

namespace AdsCrawl;

/** @internal Public only so a custom transport can return a response. */
final class HttpResponse
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }
}
