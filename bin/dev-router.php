<?php

// Geliştirme sunucusu yönlendiricisi: php -S 127.0.0.1:8000 -t public bin/dev-router.php
// Var olan dosyaları doğrudan sunar, gerisini (AssetMapper /assets/* dahil) Symfony'ye verir.
$file = __DIR__.'/../public'.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (is_file($file)) {
    return false;
}

$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__.'/../public/index.php';
