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

// Статичные элементы: источник файлов с basePath = корень сайта (стандартный
// Filesystem, id 1), static_file = core/elements/<путь из YAML> — путь от корня
// сайта, одинаковый на dev и prod. source = 0 не годится: MODX 3 ищет
// относительный путь от текущей папки процесса, а затем в core/components/,
// поэтому из менеджера и connectors/ файл не находится.
$defaultSource = (int)($config['elements']['default_source'] ?? 1);
$sourceError = validateElementsSource($modx, $defaultSource);
if ($sourceError !== null) {
	fwrite(STDERR, "elements.default_source: $sourceError\n");
	exit(1);
}

$typeMap = [
	'chunks'    => ['class' => \MODX\Revolution\modChunk::class,    'nameField' => 'name'],
	'snippets'  => ['class' => \MODX\Revolution\modSnippet::class,  'nameField' => 'name'],
	'templates' => ['class' => \MODX\Revolution\modTemplate::class, 'nameField' => 'templatename'],
];

$errors = [];

foreach ($typeMap as $sectionKey => $meta) {
	$items = $config[$sectionKey] ?? [];
	foreach ($items as $item) {
		$error = upsertElement($modx, $meta['class'], $meta['nameField'], $item, $sectionKey, $defaultSource);
		if ($error) {
			$errors[] = $error;
		}
	}
}

if (!empty($errors)) {
	echo "\n--- ОШИБКИ (" . count($errors) . ") — ничего из этого списка НЕ сохранено ---\n";
	foreach ($errors as $e) {
		echo "  - $e\n";
	}
	echo "\nПроверь имена категорий в project.yaml (опечатка?) или сначала создай недостающие категории шагом 30-create-categories.php.\n";
	exit(1);
}

echo "Готово, ошибок нет.\n";
exit(0);

/**
 * @return string|null Текст ошибки, если элемент не удалось сохранить; null при успехе.
 */
/**
 * Источник для статичных элементов должен быть файловым и смотреть в корень сайта
 * (basePath пустой, относительный), иначе пути core/elements/... разрешатся не туда.
 */
function validateElementsSource(\MODX\Revolution\modX $modx, int $id): ?string
{
	$source = $modx->getObject(\MODX\Revolution\Sources\modMediaSource::class, $id);
	if (!$source) {
		return "источник файлов id=$id не найден";
	}
	if (!$source instanceof \MODX\Revolution\Sources\modFileMediaSource) {
		return "источник id=$id ({$source->get('name')}) не файловый: " . $source->get('class_key');
	}
	$props = $source->getProperties();
	$basePath = trim((string)($props['basePath']['value'] ?? ''), '/');
	$relative = $props['basePathRelative']['value'] ?? true;
	if ($basePath !== '' || !$relative) {
		return "у источника id=$id ({$source->get('name')}) basePath '$basePath' — нужен пустой относительный basePath (корень сайта)";
	}
	return null;
}

function upsertElement(\MODX\Revolution\modX $modx, string $class, string $nameField, array $item, string $sectionKey, int $defaultSource): ?string
{
	$name = $item['name'] ?? null;
	if (!$name) {
		return "$sectionKey: элемент без поля 'name'";
	}

	// Категорию проверяем ДО создания/изменения элемента —
	// если её нет, элемент вообще не трогаем (ни create, ни update).
	$categoryId = null;
	if (!empty($item['category'])) {
		$categoryId = findCategoryIdByPath($modx, $item['category']);
		if ($categoryId === null) {
			return "$sectionKey/$name: категория '{$item['category']}' не найдена";
		}
	}

	$element = $modx->getObject($class, [$nameField => $name]);
	$isNew = false;
	if (!$element) {
		$element = $modx->newObject($class);
		$element->set($nameField, $name);
		$isNew = true;
	}

	if ($categoryId !== null) {
		$element->set('category', $categoryId);
	}

	$isStatic = !empty($item['static']) || !empty($item['static_file']);
	if ($isStatic) {
		$element->set('static', 1);

		$staticFile = $item['static_file'] ?? '';
		$explicitSource = $item['source'] ?? null;

		if ($explicitSource !== null) {
			// источник указан явно в YAML — путь относительно его basePath, как есть (ручной override)
			$element->set('source', (int)$explicitSource);
			$element->set('static_file', $staticFile);
		} else {
			// по умолчанию — core/elements/<путь>, от корня сайта через elements.default_source
			$element->set('source', $defaultSource);
			$element->set('static_file', 'core/elements/' . ltrim($staticFile, '/'));
		}
	} else {
		$element->set('static', 0);
		if (array_key_exists('content', $item)) {
			$element->set('content', $item['content']);
		}
	}

	if (!empty($item['description'])) {
		$element->set('description', $item['description']);
	}

	$element->save();

	$mode = $isStatic ? "static → source {$element->get('source')}: {$element->get('static_file')}" : "inline";
	echo ($isNew ? "Создан" : "Обновлён") . ": $sectionKey/$name ($mode)\n";

	return null;
}