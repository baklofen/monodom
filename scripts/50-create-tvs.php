<?php

$modx = require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/categories.php';
require __DIR__ . '/lib/config.php';

$configPath = $argv[1] ?? '/project.yaml';
if (!file_exists($configPath)) {
	fwrite(STDERR, "Конфиг не найден: $configPath\n");
	exit(1);
}

$config = loadProjectConfig($configPath);
$tvs = $config['tvs'] ?? [];

if (empty($tvs)) {
	echo "Секция tvs пуста — нечего создавать.\n";
	exit(0);
}

$errors = [];

foreach ($tvs as $item) {
	$error = upsertTv($modx, $item);
	if ($error) {
		$errors[] = $error;
	}
}

if (!empty($errors)) {
	echo "\n--- ОШИБКИ (" . count($errors) . ") — эти TV НЕ созданы/не обновлены ---\n";
	foreach ($errors as $e) {
		echo "  - $e\n";
	}
	echo "\nПроверь имена категорий/шаблонов в project.yaml (опечатка?) — шаблоны и категории должны существовать до этого шага.\n";
	exit(1);
}

echo "Готово, ошибок нет.\n";
exit(0);

function findTemplateIdByName(\MODX\Revolution\modX $modx, string $templatename): ?int
{
	$template = $modx->getObject(\MODX\Revolution\modTemplate::class, ['templatename' => $templatename]);
	return $template ? (int)$template->get('id') : null;
}

/**
 * @return string|null Текст ошибки, если TV не удалось сохранить; null при успехе.
 */
function upsertTv(\MODX\Revolution\modX $modx, array $item): ?string
{
	$name = $item['name'] ?? null;
	if (!$name) {
		return "tvs: элемент без поля 'name'";
	}

	// 1. Категория — валидируем ДО сохранения
	$categoryId = null;
	if (!empty($item['category'])) {
		$categoryId = findCategoryIdByPath($modx, $item['category']);
		if ($categoryId === null) {
			return "tv/$name: категория '{$item['category']}' не найдена";
		}
	}

	// 2. Шаблоны доступа — тоже валидируем ВСЕ разом до сохранения TV.
	//    Если ключ 'templates' вообще не указан в YAML — существующие связи не трогаем.
	//    Если указан как пустой список [] — это явный сигнал "убрать доступ отовсюду".
	$templateIds = null;
	if (array_key_exists('templates', $item)) {
		$templateIds = [];
		foreach ($item['templates'] as $templatename) {
			$tplId = findTemplateIdByName($modx, $templatename);
			if ($tplId === null) {
				return "tv/$name: шаблон '$templatename' не найден (опечатка?)";
			}
			$templateIds[] = $tplId;
		}
	}

	// 3. Только теперь, когда всё провалидировано, создаём/обновляем сам TV
	$tv = $modx->getObject(\MODX\Revolution\modTemplateVar::class, ['name' => $name]);
	$isNew = false;
	if (!$tv) {
		$tv = $modx->newObject(\MODX\Revolution\modTemplateVar::class);
		$tv->set('name', $name);
		$isNew = true;
	}

	if ($categoryId !== null) {
		$tv->set('category', $categoryId);
	}

	// Генеричный проброс остальных полей TV (type, caption, description,
	// default_text, elements, rank и т.д.) — максимальная гибкость без
	// необходимости прописывать каждое поле отдельно в скрипте.
	$reservedKeys = ['name', 'category', 'templates'];
	foreach ($item as $key => $value) {
		if (!in_array($key, $reservedKeys, true)) {
			$tv->set($key, $value);
		}
	}

	if ($isNew && !isset($item['type'])) {
		$tv->set('type', 'text'); // дефолт, если тип не указан явно
	}

	$tv->save();
	$tvId = (int)$tv->get('id');

	// 4. Синхронизация доступа по шаблонам (полная замена набора связей)
	if ($templateIds !== null) {
		$existingIds = [];
		foreach ($modx->getIterator(\MODX\Revolution\modTemplateVarTemplate::class, ['tmplvarid' => $tvId]) as $rel) {
			$existingIds[] = (int)$rel->get('templateid');
		}

		foreach (array_diff($existingIds, $templateIds) as $toRemove) {
			$rel = $modx->getObject(\MODX\Revolution\modTemplateVarTemplate::class, [
				'tmplvarid' => $tvId,
				'templateid' => $toRemove,
			]);
			if ($rel) {
				$rel->remove();
			}
		}

		foreach (array_diff($templateIds, $existingIds) as $toAdd) {
			$rel = $modx->newObject(\MODX\Revolution\modTemplateVarTemplate::class);
			$rel->set('tmplvarid', $tvId);
			$rel->set('templateid', $toAdd);
			$rel->save();
		}
	}

	$accessInfo = $templateIds === null
		? 'доступ не менялся'
		: (empty($templateIds) ? 'доступ убран со всех шаблонов' : count($templateIds) . ' шаблон(ов)');

	echo ($isNew ? "Создан" : "Обновлён") . ": tv/$name ($accessInfo)\n";

	return null;
}