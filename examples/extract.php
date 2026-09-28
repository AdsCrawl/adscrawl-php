<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$result = $client->spa->extract([
    'url' => 'https://www.adscrawl.net',
    'fields' => [
        'title' => [
            'source' => 'dom',
            'selector' => 'h1',
            'value' => 'text',
            'required' => true,
        ],
    ],
]);
echo json_encode([
    'title' => $result['data']['title'] ?? null,
    'missingFields' => $result['missingFields'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
