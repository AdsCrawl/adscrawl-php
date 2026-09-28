<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$url = $argv[1] ?? 'https://www.adscrawl.net';
$output = $argv[2] ?? 'page.png';
$png = $client->screenshot([
    'url' => $url,
    'fullPage' => true,
]);
file_put_contents($output, $png);
echo "Saved screenshot to {$output}\n";
