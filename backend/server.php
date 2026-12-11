<?php

// Router for `php artisan serve` (picked up automatically). The stock one hands a bare /admin to PHP's
// built-in server because public/admin/ (dashboard assets) is a real folder, which 404s the dashboard home.
// Production does the same job with a RewriteRule in public/.htaccess.
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');

if ($uri !== '/' && is_file(__DIR__.'/public'.$uri)) {
    return false;
}

require_once __DIR__.'/public/index.php';
