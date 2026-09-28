<?php

declare(strict_types=1);

namespace AdsCrawl\Exception;

final class TimeoutException extends AdsCrawlException
{
    public function __construct(public readonly int $timeoutMs)
    {
        parent::__construct(sprintf(
            'AdsCrawl request timed out after %dms. Remote work may still be running; inspect sessions before retrying.',
            $timeoutMs,
        ));
    }
}
