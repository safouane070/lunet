<?php

// Only for the built-in local PHP server. Production document root is public/.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__.$path)) { return false; }
require __DIR__.'/index.php';
