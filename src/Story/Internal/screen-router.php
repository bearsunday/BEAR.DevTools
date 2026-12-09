<?php

/**
 * The router story-screens serves a logged page with, from a copy next to page.html and page.path
 *
 * The page is served at its own path and the files of the public directory, the server's working directory, as they are.
 * Anything else is a 404, so a missing asset does not run the application.
 */

declare(strict_types=1);

$uri = $_SERVER['REQUEST_URI'] ?? '/';
/** @psalm-suppress RedundantCondition, TypeDoesNotContainType PHPStan types $_SERVER values as mixed */
$path = is_string($uri) ? (string) parse_url($uri, PHP_URL_PATH) : '/';
if ($path === file_get_contents(__DIR__ . '/page.path')) {
    header('Content-Type: text/html; charset=UTF-8');
    readfile(__DIR__ . '/page.html');

    return true;
}

$file = (string) getcwd() . rawurldecode($path);
if (is_file($file) && strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== 'php') {
    return false;
}

http_response_code(404);

return true;
