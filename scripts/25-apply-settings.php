<?php

$modx = require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/config.php';

use MODX\Revolution\modNamespace;
use MODX\Revolution\modSystemSetting;

$configPath = $argv[1] ?? '/project.yaml';
if (!file_exists($configPath)) {
	fwrite(STDERR, "Конфиг не найден: $configPath\n");
	exit(1);
}

$config = loadProjectConfig($configPath);
// settings     — только СУЩЕСТВУЮЩИЕ настройки (ключ → значение).
//                Неизвестный ключ = ошибка (скорее всего опечатка).
// settings_new — создание новых настроек:
//                ключ → {value, namespace, area, xtype}.
$settings = $config['settings'] ?? [];
$settingsNew = $config['settings_new'] ?? [];

if (empty($settings) && empty($settingsNew)) {
	echo "Секции settings и settings_new пусты — нечего применять.\n";
	exit(0);
}

$normalize = static function (mixed $value): string {
	if (is_bool($value)) {
		return $value ? '1' : '0';
	}
	return (string)$value;
};

// 1. Валидация ВСЕГО до сохранения: собираем все ошибки разом.
$errors = [];

foreach ($settings as $key => $value) {
	if (is_array($value)) {
		$errors[] = "settings.$key: ожидается скалярное значение (новые настройки — в settings_new)";
		continue;
	}
	if (array_key_exists($key, $settingsNew)) {
		continue; // ключ описан в settings_new — создастся там
	}
	if (!$modx->getObject(modSystemSetting::class, ['key' => $key])) {
		$errors[] = "settings.$key: такой системной настройки нет (опечатка? новую настройку опиши в settings_new)";
	}
}

foreach ($settingsNew as $key => $def) {
	if (!is_array($def) || !array_key_exists('value', $def)) {
		$errors[] = "settings_new.$key: ожидается объект {value, namespace, area, xtype}, поле value обязательно";
		continue;
	}
	$namespace = $def['namespace'] ?? 'core';
	if (!$modx->getObject(modNamespace::class, ['name' => $namespace])) {
		$errors[] = "settings_new.$key: namespace '$namespace' не найден (пакет не установлен?)";
	}
	if (array_key_exists($key, $settings) && !is_array($settings[$key])) {
		$errors[] = "settings_new.$key: ключ задан и в settings — оставь одно место";
	}
}

if (!empty($errors)) {
	echo "\n--- ОШИБКИ (" . count($errors) . ") — ни одна настройка НЕ изменена ---\n";
	foreach ($errors as $e) {
		echo "  - $e\n";
	}
	echo "\nПроверь ключи в project.yaml. Существующие настройки — секция settings,\n";
	echo "новые (которых ещё нет в MODX) — секция settings_new.\n";
	exit(1);
}

// 2. Применение.
$count = 0;

foreach ($settings as $key => $value) {
	$value = $normalize($value);
	$setting = $modx->getObject(modSystemSetting::class, ['key' => $key]);
	// namespace/area существующей настройки не трогаем
	$setting->set('value', $value);
	$setting->save();
	echo "Обновляю: $key = $value\n";
	$count++;
}

foreach ($settingsNew as $key => $def) {
	$value = $normalize($def['value']);
	$setting = $modx->getObject(modSystemSetting::class, ['key' => $key]);
	if ($setting) {
		// уже создана (повторный прогон) — обновляем только значение
		echo "Обновляю (settings_new, уже есть): $key = $value\n";
	} else {
		$setting = $modx->newObject(modSystemSetting::class);
		$setting->set('key', $key);
		$setting->set('namespace', $def['namespace'] ?? 'core');
		$setting->set('area', $def['area'] ?? '');
		$setting->set('xtype', $def['xtype'] ?? 'textfield');
		echo "Создаю: $key = $value (namespace " . ($def['namespace'] ?? 'core') . ")\n";
	}
	$setting->set('value', $value);
	$setting->save();
	$count++;
}

$modx->reloadConfig();
$modx->getCacheManager()->refresh(['system_settings' => []]);
echo "Применено настроек: $count\n";
