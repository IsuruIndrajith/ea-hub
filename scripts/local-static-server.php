<?php

/**
 * Local-only static file server for the hub's public/ folder (see docs/LOCAL_SETUP.md).
 * Run from the hub root: php -S 127.0.0.1:8006 scripts/local-static-server.php
 *
 * Serves existing files under public/ with a Content-Type and a CORS header for HUB_ADMIN_ORIGIN
 * (default http://127.0.0.1:8000). Never executes PHP and never serves anything outside public/.
 */
const LOCAL_STATIC_TYPES = [
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp',
    'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'css' => 'text/css', 'js' => 'application/javascript',
    'json' => 'application/json', 'txt' => 'text/plain', 'pdf' => 'application/pdf', 'set' => 'text/plain',
];

/** @return array{status: int, headers: array<string, string>, file: ?string} */
function localStaticResponse(string $uri, string $method, string $publicDir, string $origin): array
{
    $cors = [
        'Access-Control-Allow-Origin' => $origin,
        'Access-Control-Allow-Methods' => 'GET, HEAD, OPTIONS',
        'Access-Control-Allow-Headers' => '*',
        'Vary' => 'Origin',
    ];
    if ($method === 'OPTIONS') {
        return ['status' => 204, 'headers' => $cors, 'file' => null];
    }
    $notFound = ['status' => 404, 'headers' => $cors, 'file' => null];

    $path = rawurldecode((string) parse_url($uri, PHP_URL_PATH));
    if ($path === '' || str_contains($path, "\0") || in_array('..', explode('/', str_replace(chr(92), '/', $path)), true)) {
        return $notFound;
    }
    $root = realpath($publicDir);
    $file = $root ? realpath($root.DIRECTORY_SEPARATOR.ltrim($path, '/')) : false;
    if (! $file || ! is_file($file) || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
        return $notFound;
    }
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $type = LOCAL_STATIC_TYPES[$ext] ?? null;
    if ($type === null) { // allow-list: php, phtml, phar, dotfiles and unknown types are never served
        return $notFound;
    }

    return ['status' => 200, 'headers' => $cors + ['Content-Type' => $type, 'Content-Length' => (string) filesize($file)], 'file' => $file];
}

if (PHP_SAPI === 'cli-server') {
    $r = localStaticResponse(
        $_SERVER['REQUEST_URI'] ?? '/',
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        dirname(__DIR__).'/public',
        getenv('HUB_ADMIN_ORIGIN') ?: 'http://127.0.0.1:8000',
    );
    http_response_code($r['status']);
    foreach ($r['headers'] as $k => $v) {
        header("$k: $v");
    }
    if ($r['file'] && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($r['file']);
    }

    return true;
}
