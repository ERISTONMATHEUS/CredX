<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $file = dirname(__DIR__) . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require_once $file;
    }
});
require_once dirname(__DIR__) . '/app/Helpers/functions.php';
require_once __DIR__ . '/EmlReader.php';
date_default_timezone_set('America/Sao_Paulo');
