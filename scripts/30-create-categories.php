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
$tree = $config['categories'] ?? [];

if (empty($tree)) {
	echo "Секция categories пуста — нечего создавать.\n";
	exit(0);
}

function processCategoryTree(\MODX\Revolution\modX $modx, array $nodes, int $parentId = 0, string $path = ''): void
{
	foreach ($nodes as $node) {
		if (is_string($node)) {
			$name = $node;
			$children = [];
		} else {
			$name = $node['name'] ?? null;
			$children = $node['children'] ?? [];
		}

		if (!$name) {
			continue;
		}

		$fullPath = $path ? "$path/$name" : $name;
		$id = getOrCreateCategory($modx, $name, $parentId);
		echo "Категория: $fullPath (id=$id)\n";

		if (!empty($children)) {
			processCategoryTree($modx, $children, $id, $fullPath);
		}
	}
}

processCategoryTree($modx, $tree);

echo "Готово.\n";