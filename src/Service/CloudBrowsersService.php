<?php

declare(strict_types=1);

namespace AdsCrawl\Service;

use AdsCrawl\Client;

final class CloudBrowsersService
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @param array{page?: int, pageSize?: int} $options
     * @return array<string, mixed>
     */
    public function list(array $options = [], ?int $timeoutMs = null): array
    {
        $query = [];
        if (isset($options['page'])) {
            $query['page'] = $options['page'];
        }
        if (isset($options['pageSize'])) {
            $query['pageSize'] = $options['pageSize'];
        }
        $path = '/cloud-browsers' . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));

        return $this->client->requestJson(
            'GET',
            $path,
            null,
            $timeoutMs,
            true,
            static function (array $value): bool {
                if (!Client::isOk($value) || !Client::hasList($value, 'data') || !Client::hasObject($value, 'pagination')) {
                    return false;
                }
                foreach (['limit', 'runningLimit', 'runningCount'] as $key) {
                    if (!isset($value[$key]) || !is_int($value[$key])) {
                        return false;
                    }
                }
                foreach ($value['data'] as $browser) {
                    if (!is_array($browser) || !Client::hasString($browser, 'id')
                        || !Client::hasRuntime($browser) || !Client::hasObject($browser, 'browserSettings')) {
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
    public function create(array $options = [], ?int $timeoutMs = null): array
    {
        if (is_array($options['browserSettings'] ?? null)) {
            Client::validateRouting($options['browserSettings']);
        }

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers',
            $options,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value) && Client::hasString($value, 'id'),
        );
    }

    /** @return array<string, mixed> */
    public function get(string $browserId, ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($browserId);

        return $this->client->requestJson(
            'GET',
            '/cloud-browsers/' . $id,
            null,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::hasString($value, 'id')
                && Client::hasRuntime($value) && Client::hasObject($value, 'browserSettings'),
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function start(string $browserId, array $options, ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($browserId);
        if (!is_array($options['proxy'] ?? null)) {
            throw new \InvalidArgumentException('Cloud browser starts require an explicit top-level proxy.');
        }

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers/' . $id . '/start',
            $options,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value) && Client::hasRuntime($value),
        );
    }

    /** @return array<string, mixed> */
    public function stop(string $browserId, ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($browserId);

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers/' . $id . '/stop',
            null,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value) && Client::hasRuntime($value),
        );
    }

    /**
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function launch(array $options, ?int $timeoutMs = null): array
    {
        if (!is_array($options['proxy'] ?? null)) {
            throw new \InvalidArgumentException('Cloud browser launches require an explicit top-level proxy.');
        }
        $deadline = $timeoutMs ?? $this->client->launchTimeoutMs();

        return $this->client->requestJson(
            'POST',
            '/cloud-browsers/launch',
            $options,
            $deadline,
            true,
            static fn (array $value): bool => Client::isOk($value)
                && Client::hasString($value, 'id')
                && ($value['source'] ?? null) === 'launch'
                && ($value['deleteOnStop'] ?? null) === false
                && Client::hasRuntime($value),
        );
    }
}
