<?php

use Illuminate\Http\Request;

/**
 * Content-hashed chunks are named after their bytes, so the extension is the only type they can have.
 */
function assetType(string $path): string
{
    return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'js' => 'text/javascript; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'woff2' => 'font/woff2',
        default => 'application/octet-stream',
    };
}

// Test server only: use this run's built assets while other build jobs may
// regenerate public/build. Non-file URLs still exercise the actual kernel.
$public = realpath($_SERVER['DOCUMENT_ROOT']);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath($public.'/'.rawurldecode($path));

if ($file && str_starts_with($file, $public.'/') && is_file($file)) {
    // The built-in server answers one request at a time, so a reload that revalidates a dozen chunks
    // queues them behind the page it is reloading, and one refused import leaves the app unmounted.
    // A hashed asset cannot change, so the browser may keep it without asking the worker again.
    if (str_starts_with($path, '/build/assets/')) {
        header('Content-Type: '.assetType($path));
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($file);

        return true;
    }

    return false;
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->usePublicPath($public);
$app->handleRequest(Request::capture());
