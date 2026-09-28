<?php

declare(strict_types=1);

namespace AdsCrawl\Exception;

final class ConnectionException extends AdsCrawlException
{
    public function __construct()
    {
        parent::__construct('Unable to complete the AdsCrawl request. Check your network and service availability.');
    }
}
