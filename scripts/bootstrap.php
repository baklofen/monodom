<?php

// Инициализация MODX API для CLI-скриптов (MODX 3, PSR-4)
require '/root/.composer/vendor/autoload.php'; // symfony/yaml и прочие наши зависимости

$sitePath = '/var/www/html';

define('MODX_API_MODE', true);
require $sitePath . '/config.core.php';
require MODX_CORE_PATH . 'vendor/autoload.php'; // автозагрузка самого MODX

$modx = new \MODX\Revolution\modX();
$modx->initialize('mgr');

return $modx;