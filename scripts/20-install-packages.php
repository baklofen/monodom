<?php
require '/root/.composer/vendor/autoload.php';
require __DIR__ . '/lib/config.php';

use Symfony\Component\Yaml\Yaml;

$configPath = $argv[1] ?? '/project.yaml';
if (!file_exists($configPath)) {
	fwrite(STDERR, "Конфиг не найден: $configPath\n");
	exit(1);
}

$config = loadProjectConfig($configPath);
$sitePath = '/var/www/html';

if (!file_exists("$sitePath/core/config/config.inc.php")) {
	fwrite(STDERR, "MODX не установлен — сначала запусти 10-install-modx.php\n");
	exit(1);
}

const DEFAULT_PROVIDER = 'modx.com';

// Поставщики. modx.com есть всегда; остальные (modstore.pro и т.п.)
// описываются в packages.providers:
//   modstore.pro:
//     service_url: https://modstore.pro/extras/
//     username: ${MODSTORE_USERNAME}   # логин (email) в репозитории
//     api_key: ${MODSTORE_API_KEY}     # сам ключ — строка, из .env
// Логин и ключ скрипт записывает поставщику прямо в базу MODX (создаёт или
// обновляет его по имени). Gitify находит поставщика по имени и берёт ключ
// оттуда, поэтому в .gitify и в файлы ключ не попадает.
$providers = [
	DEFAULT_PROVIDER => ['service_url' => 'https://rest.modx.com/extras/'],
];
$errors = [];
foreach ($config['packages']['providers'] ?? [] as $pName => $pData) {
	if (!is_array($pData)) {
		$errors[] = "packages.providers.$pName: ожидается объект {service_url, username, api_key}";
		continue;
	}
	$hasUser = array_key_exists('username', $pData);
	$hasKey = array_key_exists('api_key', $pData);
	if ($hasUser || $hasKey) {
		if (trim((string)($pData['username'] ?? '')) === '') {
			$errors[] = "packages.providers.$pName.username: пусто (заполни переменную в .env)";
		}
		if (trim((string)($pData['api_key'] ?? '')) === '') {
			$errors[] = "packages.providers.$pName.api_key: пусто (заполни переменную в .env)";
		}
	}
	if (isset($pData['credential_file'])) {
		$errors[] = "packages.providers.$pName.credential_file: не поддерживается — укажи username и api_key через \${VAR} из .env";
	}
	$providers[$pName] = array_merge($providers[$pName] ?? [], $pData);
}

// Элемент списка base/project — строка ("pdoTools") или объект
// {name, version, provider}. version — хвост сигнатуры с релизом: "3.0.2-pl".
$byProvider = [];
$names = [];
foreach (['base', 'project'] as $group) {
	foreach ($config['packages'][$group] ?? [] as $i => $item) {
		if (is_string($item)) {
			$item = ['name' => $item];
		}
		if (!is_array($item) || empty($item['name'])) {
			$errors[] = "packages.$group[$i]: нужна строка или объект с полем name";
			continue;
		}
		$provider = $item['provider'] ?? DEFAULT_PROVIDER;
		if (!isset($providers[$provider]['service_url'])) {
			$errors[] = "packages.$group/{$item['name']}: поставщик '$provider' не описан в packages.providers (нужен service_url)";
			continue;
		}
		// Gitify ищет точную версию по сигнатуре name-version (pdotools-3.0.2-pl)
		$entry = isset($item['version']) && $item['version'] !== ''
			? strtolower($item['name']) . '-' . $item['version']
			: $item['name'];
		$key = strtolower($item['name']);
		if (isset($names[$key])) {
			continue; // дубль между base и project
		}
		$names[$key] = $entry . ($provider !== DEFAULT_PROVIDER ? " ($provider)" : '');
		$byProvider[$provider][] = $entry;
	}
}

if (!empty($errors)) {
	echo "\n--- ОШИБКИ (" . count($errors) . ") — пакеты НЕ ставились ---\n";
	foreach ($errors as $e) {
		echo "  - $e\n";
	}
	exit(1);
}

if (empty($byProvider)) {
	echo "Список пакетов пуст — нечего ставить.\n";
	exit(0);
}

// Поставщики с логином/ключом: создаём или обновляем в базе до запуска Gitify,
// чтобы ключ всегда совпадал с .env (Gitify сам ключ у существующего не меняет).
$withCredentials = array_filter(
	array_intersect_key($providers, $byProvider),
	static fn(array $p): bool => isset($p['api_key'])
);
if (!empty($withCredentials)) {
	$modx = require __DIR__ . '/bootstrap.php';
	foreach ($withCredentials as $pName => $pData) {
		$cls = \MODX\Revolution\Transport\modTransportProvider::class;
		$obj = $modx->getObject($cls, ['name' => $pName])
			?? $modx->getObject($cls, ['service_url' => $pData['service_url']]);
		$isNew = !$obj;
		if ($isNew) {
			$obj = $modx->newObject($cls);
		}
		$obj->fromArray([
			'name' => $pName,
			'service_url' => $pData['service_url'],
			'description' => $pData['description'] ?? ($isNew ? '' : $obj->get('description')),
			'username' => (string)$pData['username'],
			'api_key' => (string)$pData['api_key'],
		]);
		if (!$obj->save()) {
			fwrite(STDERR, "Не удалось сохранить поставщика $pName\n");
			exit(1);
		}
		echo ($isNew ? 'Создан' : 'Обновлён') . " поставщик $pName ({$pData['service_url']}), логин и ключ из конфига\n";
	}
}

// Мержим packages-секцию в .gitify, не трогая остальное содержимое файла.
// Секция packages пересобирается целиком из project.yaml. Логин и ключ в .gitify
// не пишутся: поставщик уже в базе, Gitify найдёт его по имени.
$gitifyPath = "$sitePath/.gitify";
$gitifyData = file_exists($gitifyPath) ? Yaml::parseFile($gitifyPath) : [];
$gitifyData['packages'] = [];
foreach ($byProvider as $provider => $list) {
	$entry = array_intersect_key($providers[$provider], ['service_url' => 1, 'description' => 1]);
	$gitifyData['packages'][$provider] = array_merge($entry, ['packages' => $list]);
}

file_put_contents($gitifyPath, Yaml::dump($gitifyData, 6, 2));

chdir($sitePath);
passthru('gitify package:install --all', $code);
if ($code !== 0) {
	fwrite(STDERR, "Ошибка установки пакетов (код $code)\n");
	exit($code);
}

// Gitify возвращает 0, даже если пакет не скачался (нет доступа, неверный ключ,
// нет лицензии на домен) — проверяем по базе, что каждый пакет установлен.
$modx = $modx ?? require __DIR__ . '/bootstrap.php';
$missing = [];
// По имени пакета, без версии: Gitify не понижает версию, и более новая
// установленная — это не ошибка.
foreach ($names as $key => $label) {
	$q = $modx->newQuery(\MODX\Revolution\Transport\modTransportPackage::class);
	$q->where(['package_name' => $key, 'installed:IS NOT' => null]);
	if ($modx->getCount(\MODX\Revolution\Transport\modTransportPackage::class, $q) === 0) {
		$missing[] = $label;
	}
}
if (!empty($missing)) {
	fwrite(STDERR, "Не установлены: " . implode(', ', $missing) . "\n");
	fwrite(STDERR, "Причина — в выводе Gitify выше (доступ к репозиторию, логин/ключ, лицензия на домен, имя пакета).\n");
	exit(1);
}

echo "Пакеты: " . implode(', ', $names) . "\n";
