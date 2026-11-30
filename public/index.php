<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$manifestPath = __DIR__.'/build/manifest.json';
clearstatcache(true, $manifestPath);
$releaseManifest = is_link($manifestPath) ? readlink($manifestPath) : false;
$releaseId = is_string($releaseManifest) && preg_match('/^manifest-([a-f0-9]{40}-[a-zA-Z0-9]{8})\.json$/D', $releaseManifest, $matches) === 1
    ? $matches[1]
    : null;
$applicationPath = $releaseId !== null
    ? dirname(__DIR__, 2).'/.desego-deploy/releases/'.$releaseId
    : (getenv('LARAVEL_BASE_PATH') ?: dirname(__DIR__));

if ($releaseId === null && ! is_file($applicationPath.'/bootstrap/app.php')) {
    $applicationPath = dirname(__DIR__, 2).'/repositories/desego-web';
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $applicationPath.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $applicationPath.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $applicationPath.'/bootstrap/app.php';
$app->usePublicPath(__DIR__);
if ($releaseId !== null) {
    $app->make(Vite::class)
        ->useManifestFilename($releaseManifest)
        ->useHotFile($applicationPath.'/bootstrap/cache/vite.hot');
    header('X-Desego-Release: '.$releaseId);
}

$app->handleRequest(Request::capture());
