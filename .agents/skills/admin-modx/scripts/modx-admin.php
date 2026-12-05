<?php
/**
 * Запасной инструмент admin-modx: чтение состояния MODX 2.x/3.x и смена одной системной настройки.
 * Использовать, только если в проекте нет своего скрипта и нет MCP. Совместим с PHP 5.6+.
 */

$self = $argv[0];
$root = isset($argv[1]) ? $argv[1] : null;
$cmd = isset($argv[2]) ? $argv[2] : null;
$key = isset($argv[3]) ? $argv[3] : null;
$value = isset($argv[4]) ? $argv[4] : null;
if (!$root || !$cmd) {
    fwrite(STDERR, "Использование: php {$self} <корень сайта> info|packages|setting:get KEY|setting:set KEY VALUE\n");
    exit(2);
}

$configCore = rtrim($root, '/') . '/config.core.php';
if (!is_file($configCore)) {
    fwrite(STDERR, "Не найден {$configCore}: MODX не установлен или неверный корень сайта\n");
    exit(1);
}
define('MODX_API_MODE', true);
require_once $configCore;

$v3 = is_file(MODX_CORE_PATH . 'src/Revolution/modX.php');
if ($v3) {
    require_once MODX_CORE_PATH . 'vendor/autoload.php';
    $modx = new \MODX\Revolution\modX();
    $settingClass = 'MODX\\Revolution\\modSystemSetting';
    $packageClass = 'MODX\\Revolution\\Transport\\modTransportPackage';
} else {
    require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
    $modx = new modX();
    $settingClass = 'modSystemSetting';
    $packageClass = 'transport.modTransportPackage';
    $modx->loadClass($packageClass);
}
$modx->initialize('mgr');

switch ($cmd) {
    case 'info':
        $v = $modx->getVersionData();
        echo 'MODX: ' . (isset($v['full_version']) ? $v['full_version'] : '?') . PHP_EOL;
        echo 'PHP: ' . PHP_VERSION . PHP_EOL;
        foreach (['site_name', 'site_url', 'friendly_urls', 'use_alias_path', 'cultureKey', 'manager_language', 'site_start', 'error_page'] as $k) {
            echo $k . ' = ' . $modx->getOption($k) . PHP_EOL;
        }
        break;

    case 'packages':
        foreach ($modx->getCollection($packageClass, ['installed:!=' => null]) as $p) {
            echo $p->get('signature') . "\t" . $p->get('installed') . PHP_EOL;
        }
        break;

    case 'setting:get':
        $s = $key ? $modx->getObject($settingClass, ['key' => $key]) : null;
        if (!$s) { fwrite(STDERR, "Настройка {$key} не найдена\n"); exit(1); }
        echo $key . ' = ' . $s->get('value') . "\t(xtype: " . $s->get('xtype') . ', namespace: ' . $s->get('namespace') . ')' . PHP_EOL;
        break;

    case 'setting:set':
        if ($key === null || $value === null) { fwrite(STDERR, "Нужны key и value\n"); exit(2); }
        $s = $modx->getObject($settingClass, ['key' => $key]);
        // Новые настройки этим скриптом не создаются: опечатка в ключе не должна молча породить мусорную настройку
        if (!$s) { fwrite(STDERR, "Настройка {$key} не найдена, новые не создаю\n"); exit(1); }
        $old = $s->get('value');
        $s->set('value', $value);
        if (!$s->save()) { fwrite(STDERR, "Не удалось сохранить {$key}\n"); exit(1); }
        $modx->cacheManager->refresh(['system_settings' => []]);
        echo "{$key}: {$old} -> {$value}" . PHP_EOL;
        break;

    default:
        fwrite(STDERR, "Неизвестная команда {$cmd}\n");
        exit(2);
}
