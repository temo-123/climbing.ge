<?php

// Router of the E2E test server (php -S): does what Apache + the two .htaccess files do locally.
$public = realpath(__DIR__ . '/../../../public');
$path = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// images are linked as /public/images/… (Apache serves the repo root)
$file = realpath($public . '/' . preg_replace('#^/public/#', '/', $path));
if ($file && is_file($file) && str_starts_with($file, $public . '/') && !str_ends_with($file, '.php')) {
    $types = ['js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'json' => 'application/json', 'webp' => 'image/webp', 'woff2' => 'font/woff2'];
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($types[$ext] ?? (mime_content_type($file) ?: 'application/octet-stream')));
    header('Content-Length: ' . filesize($file));
    readfile($file);
    return true;
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public . '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
chdir($public);
require $public . '/index.php';
