<?php

/**
 * Находит категорию по имени+родителю, создаёт при отсутствии. Идемпотентно.
 */
function getOrCreateCategory(\MODX\Revolution\modX $modx, string $name, int $parentId = 0): int
{
	$category = $modx->getObject(\MODX\Revolution\modCategory::class, [
		'category' => $name,
		'parent' => $parentId,
	]);

	if (!$category) {
		$category = $modx->newObject(\MODX\Revolution\modCategory::class);
		$category->set('category', $name);
		$category->set('parent', $parentId);
		$category->save();
	}

	return (int)$category->get('id');
}

/**
 * Находит id категории по пути вида "Шаблоны/Главная" (без создания).
 * Пригодится на шагах с TV/шаблонами — там категория уже должна существовать.
 */
function findCategoryIdByPath(\MODX\Revolution\modX $modx, string $path): ?int
{
	$parentId = 0;
	$id = null;

	foreach (explode('/', $path) as $name) {
		$category = $modx->getObject(\MODX\Revolution\modCategory::class, [
			'category' => $name,
			'parent' => $parentId,
		]);
		if (!$category) {
			return null;
		}
		$id = (int)$category->get('id');
		$parentId = $id;
	}

	return $id;
}