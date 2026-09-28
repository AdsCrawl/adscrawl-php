<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$url = $argv[1] ?? 'https://www.adscrawl.net';
echo $client->markdown([
    'url' => $url,
    'waitUntil' => 'domcontentloaded',
]);
