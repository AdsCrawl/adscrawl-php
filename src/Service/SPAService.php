<?php

declare(strict_types=1);

namespace AdsCrawl\Service;

use AdsCrawl\Client;

final class SPAService
{
    public function __construct(private readonly Client $client)
    {
    }

    /** @return array<string, mixed> */
    public function templates(?int $timeoutMs = null): array
    {
        return $this->client->requestJson(
            'GET',
            '/spa-extract/templates',
            null,
            $timeoutMs,
            true,
            static function (array $value): bool {
                if (!Client::hasList($value, 'templates')) {
                    return false;
                }
                foreach ($value['templates'] as $template) {
                    if (!is_array($template) || !Client::hasString($template, 'id') || !Client::hasString($template, 'name')) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function extract(array $options, ?int $timeoutMs = null): array
    {
        Client::validateRouting($options);

        return $this->client->requestJson(
            'POST',
            '/spa-extract',
            [...$options, 'mode' => 'extract'],
            $timeoutMs,
            true,
            static function (array $value): bool {
                $page = $value['page'] ?? null;
                return ($value['mode'] ?? null) === 'extract'
                    && is_array($page)
                    && Client::hasString($page, 'url')
                    && Client::hasString($page, 'title')
                    && Client::hasObject($value, 'data')
                    && Client::hasList($value, 'missingFields');
            },
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function inspect(array $options, ?int $timeoutMs = null): array
    {
        Client::validateRouting($options);

        return $this->client->requestJson(
            'POST',
            '/spa-extract',
            [...$options, 'mode' => 'inspect'],
            $timeoutMs,
            true,
            static function (array $value): bool {
                $page = $value['page'] ?? null;
                return ($value['mode'] ?? null) === 'inspect'
                    && is_array($page)
                    && Client::hasString($page, 'url')
                    && Client::hasString($page, 'title')
                    && Client::hasObject($value, 'candidates')
                    && Client::hasObject($value, 'suggestedPlan');
            },
        );
    }
}
