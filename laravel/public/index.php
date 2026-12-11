<?php

// The PHP development server can serve public styles and scripts directly.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

    if (is_string($path) && preg_match('~\A/[a-z0-9-]+\.(?:css|js)\z~', $path) && is_file(__DIR__.$path)) {
        return false;
    }
}

require __DIR__.'/../vendor/autoload.php';

(require __DIR__.'/../bootstrap/app.php')->handleRequest(Illuminate\Http\Request::capture());
