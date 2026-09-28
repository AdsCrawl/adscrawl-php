<?php

declare(strict_types=1);

namespace AdsCrawl\Service;

use AdsCrawl\Client;

final class CDPService
{
    public function __construct(private readonly Client $client)
    {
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
            '/cdp/sessions',
            $options,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isSession($value),
        );
    }

    /** @return array<string, mixed> */
    public function list(?int $timeoutMs = null): array
    {
        return $this->client->requestJson(
            'GET',
            '/cdp/sessions',
            null,
            $timeoutMs,
            true,
            static function (array $value): bool {
                if (!Client::isOk($value) || !Client::hasList($value, 'data')) {
                    return false;
                }
                foreach ($value['data'] as $session) {
                    if (!is_array($session) || !Client::isSession($session)) {
                        return false;
                    }
                }

                return true;
            },
        );
    }

    /** @return array<string, mixed> */
    public function close(string $sessionId, ?int $timeoutMs = null): array
    {
        $id = Client::encodeId($sessionId);

        return $this->client->requestJson(
            'DELETE',
            '/cdp/sessions/' . $id,
            null,
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value),
        );
    }

    /**
     * Discover the WebSocket endpoint without forwarding the API key.
     *
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    public function getVersion(array $session, ?int $timeoutMs = null): array
    {
        $sessionId = is_string($session['sessionId'] ?? null) ? $session['sessionId'] : '';
        $id = Client::encodeId($sessionId);
        $cdpBaseUrl = is_string($session['cdpBaseUrl'] ?? null) ? $session['cdpBaseUrl'] : '';
        $parts = parse_url($cdpBaseUrl);
        $base = $this->client->baseUrlParts();
        if ($parts === false) {
            throw new \InvalidArgumentException('session must contain a valid cdpBaseUrl.');
        }
        parse_str((string) ($parts['query'] ?? ''), $query);
        $token = $query['token'] ?? null;
        $expectedPath = $base['path'] . '/cdp/sessions/' . $id;
        if (($parts['scheme'] ?? null) !== $base['scheme']
            || ($parts['host'] ?? null) !== $base['host']
            || (isset($parts['port']) ? (int) $parts['port'] : null) !== $base['port']
            || rtrim((string) ($parts['path'] ?? ''), '/') !== $expectedPath
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || !is_string($token) || $token === '') {
            throw new \InvalidArgumentException('cdpBaseUrl must belong to this API origin and session and include a data token.');
        }

        return $this->client->requestJson(
            'GET',
            '/cdp/sessions/' . $id . '/json/version?token=' . rawurlencode($token),
            null,
            $timeoutMs,
            false,
            static fn (array $value): bool => Client::hasString($value, 'Browser')
                && Client::hasString($value, 'webSocketDebuggerUrl'),
            [$token],
        );
    }

    /** @return array<string, mixed> */
    public function liveToken(string $sessionId, ?int $timeoutMs = null): array
    {
        Client::encodeId($sessionId);

        return $this->client->requestJson(
            'POST',
            '/cdp/live-token',
            ['sessionId' => $sessionId],
            $timeoutMs,
            true,
            static fn (array $value): bool => Client::isOk($value)
                && Client::hasString($value, 'controlUrl')
                && isset($value['expiresAt']) && is_int($value['expiresAt']),
        );
    }
}
