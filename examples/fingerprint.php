<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use AdsCrawl\Client;

$client = new Client();
$server = getenv('ADSCRAWL_PROXY_SERVER') ?: null;
$username = getenv('ADSCRAWL_PROXY_USERNAME') ?: null;
$password = getenv('ADSCRAWL_PROXY_PASSWORD') ?: null;
if (($username === null) !== ($password === null)) {
    throw new RuntimeException('Set both proxy username and password, or neither.');
}
if ($server === null && ($username !== null || $password !== null)) {
    throw new RuntimeException('Set ADSCRAWL_PROXY_SERVER with proxy credentials.');
}

$routing = ['countryCode' => 'GLOBAL'];
if ($server !== null) {
    $proxy = ['server' => $server];
    if ($username !== null && $password !== null) {
        $proxy += ['username' => $username, 'password' => $password];
    }
    $routing = ['proxy' => $proxy];
}

$url = $argv[1] ?? 'https://www.browserscan.net/';
$output = $argv[2] ?? 'browserscan.png';
$png = $client->screenshot([
    'url' => $url,
    ...$routing,
    'viewport' => ['width' => 1440, 'height' => 900],
    'fullPage' => true,
    'waitUntil' => 'networkidle',
    'timeoutMs' => 60_000,
    'userAgentMode' => 'random',
    'userAgentOs' => 'windows',
    'fingerprint' => [
        'webRtc' => 'forward',
        'webGl' => 'random',
        'webGpu' => 'random',
        'webGlImage' => 'random',
        'canvas' => 'random',
        'audioContext' => 'random',
        'clientRects' => 'random',
        'speechVoices' => 'random',
        'fonts' => 'random',
        'hardware' => 'random',
        'doNotTrack' => 'random',
    ],
], timeoutMs: 100_000);
file_put_contents($output, $png);
echo "Saved fingerprint-check screenshot to {$output}\n";
