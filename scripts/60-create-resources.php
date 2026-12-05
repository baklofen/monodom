<?php
$modx = require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/categories.php'; // не используется напрямую здесь, но держим для единообразия путей lib/
require __DIR__ . '/lib/config.php';

$configPath = $argv[1] ?? '/project.yaml';
if (!file_exists($configPath)) {
	fwrite(STDERR, "Конфиг не найден: $configPath\n");
	exit(1);
}

$config = loadProjectConfig($configPath);
$tree = $config['resources'] ?? [];

if (empty($tree)) {
	echo "Секция resources пуста — нечего создавать.\n";
	exit(0);
}

$errors = [];
processResourceTree($modx, $tree, 0, '', 'web', $errors);

if (!empty($errors)) {
	echo "\n--- ОШИБКИ (" . count($errors) . ") — эти ресурсы НЕ созданы/не обновлены (их дети тоже пропущены) ---\n";
	foreach ($errors as $e) {
		echo "  - $e\n";
	}
	echo "\nПроверь имена шаблонов и структуру project.yaml.\n";
	exit(1);
}

echo "Готово, ошибок нет.\n";
exit(0);

function resolveResourceClass(string $type): string
{
	return match ($type) {
		'weblink' => \MODX\Revolution\modWebLink::class,
		'symlink' => \MODX\Revolution\modSymLink::class,
		'static'  => \MODX\Revolution\modStaticResource::class,
		default   => \MODX\Revolution\modDocument::class,
	};
}

function findTemplateIdByName(\MODX\Revolution\modX $modx, string $templatename): ?int
{
	$template = $modx->getObject(\MODX\Revolution\modTemplate::class, ['templatename' => $templatename]);
	return $template ? (int) $template->get('id') : null;
}

/**
 * Рекурсивно создаёт/обновляет дерево ресурсов произвольной вложенности.
 * При ошибке на узле — сам узел и все его потомки пропускаются (копим в $errors по ссылке).
 */
function processResourceTree(\MODX\Revolution\modX $modx, array $nodes, int $parentId, string $path, string $context, array &$errors): void
{
	foreach ($nodes as $node) {
		$pagetitle = $node['pagetitle'] ?? null;
		$alias     = $node['alias'] ?? null;
		$type      = $node['type'] ?? 'document';
		$nodeContext = $node['context'] ?? $context;

		$fullPath = $path ? "$path/" . ($alias ?? '?') : ($alias ?? '?');

		if (!$pagetitle || $alias === null) {
			$errors[] = "$fullPath: нужны оба поля 'pagetitle' и 'alias'";
			continue;
		}

		$templateId = null;
		if ($type === 'document') {
			$templatename = $node['template'] ?? null;
			if (!$templatename) {
				$errors[] = "$fullPath: не указан 'template'";
				continue;
			}
			$templateId = findTemplateIdByName($modx, $templatename);
			if ($templateId === null) {
				$errors[] = "$fullPath: шаблон '$templatename' не найден (опечатка?)";
				continue;
			}
		} elseif (!empty($node['template'])) {
			// для weblink/symlink/static шаблон опционален, но если указан — проверяем так же строго
			$templateId = findTemplateIdByName($modx, $node['template']);
			if ($templateId === null) {
				$errors[] = "$fullPath: шаблон '{$node['template']}' не найден (опечатка?)";
				continue;
			}
		}

		$class = resolveResourceClass($type);

		$resource = $modx->getObject($class, [
			'context_key' => $nodeContext,
			'parent'      => $parentId,
			'alias'       => $alias,
		]);
		$isNew = false;
		if (!$resource) {
			$resource = $modx->newObject($class);
			$resource->set('context_key', $nodeContext);
			$resource->set('parent', $parentId);
			$resource->set('alias', $alias);
			$isNew = true;
		}

		$resource->set('pagetitle', $pagetitle);
		if ($templateId !== null) {
			$resource->set('template', $templateId);
		}

		// Генеричный проброс остальных полей (menutitle, content, introtext,
		// published, hidemenu, searchable, isfolder, richtext и т.д.)
		$reservedKeys = ['pagetitle', 'alias', 'type', 'template', 'context', 'children'];
		foreach ($node as $key => $value) {
			if (in_array($key, $reservedKeys, true)) {
				continue;
			}
			if (is_bool($value)) {
				$value = $value ? 1 : 0;
			}
			$resource->set($key, $value);
		}

		$resource->save();
		$resourceId = (int) $resource->get('id');

		echo ($isNew ? "Создан" : "Обновлён") . ": $fullPath (id=$resourceId, template=" . ($node['template'] ?? '—') . ")\n";

		if (!empty($node['children'])) {
			processResourceTree($modx, $node['children'], $resourceId, $fullPath, $nodeContext, $errors);
		}
	}
}