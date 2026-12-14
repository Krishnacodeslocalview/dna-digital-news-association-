<?php

// Entry point for hosts that serve the project root alongside the static site.
if (!is_file(__DIR__.'/laravel/vendor/autoload.php')) {
    http_response_code(503);
    header('Cache-Control: no-store');
    exit('The application is temporarily unavailable.');
}

require __DIR__.'/laravel/public/index.php';
