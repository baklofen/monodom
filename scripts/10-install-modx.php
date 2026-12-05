<?php

require '/root/.composer/vendor/autoload.php';
require __DIR__ . '/lib/config.php';

$configPath = $argv[1] ?? '/project.yaml';
if (!file_exists($configPath)) {
	fwrite(STDERR, "Конфиг не найден: $configPath\n");
	exit(1);
}

$config = loadProjectConfig($configPath);

$sitePath = '/var/www/html';
$managerFolder = $config['paths']['manager_folder'] ?? 'manager';
$connectorsFolder = $config['paths']['connectors_folder'] ?? 'connectors';

// Идемпотентность: если MODX уже стоит — выходим
if (file_exists("$sitePath/core/config/config.inc.php")) {
	echo "MODX уже установлен, пропускаю.\n";
	exit(0);
}

// 1. Ждём доступность MySQL
$dsn = "mysql:host={$config['db']['host']};charset=utf8mb4";
$ready = false;
for ($i = 0; $i < 15; $i++) {
	try {
		new PDO($dsn, $config['db']['user'], $config['db']['password']);
		$ready = true;
		break;
	} catch (PDOException $e) {
		echo "Жду MySQL... ($i)\n";
		sleep(2);
	}
}
if (!$ready) {
	fwrite(STDERR, "MySQL недоступен, прерываю установку\n");
	exit(1);
}

// 2. composer create-project — всегда последняя стабильная 3.x.
// composer ставит только в пустую папку, а в site/ из git уже лежат core/elements и assets/templates
// проекта. Поэтому MODX ставится во временную папку и переносится в site/ без перезаписи файлов проекта.
$version = $config['modx']['version'] ?? '^3';
$siteFiles = array_diff(scandir($sitePath) ?: [], ['.', '..']);
$target = $siteFiles ? sys_get_temp_dir() . '/modx-install-' . getmypid() : $sitePath;
passthru('composer create-project ' . escapeshellarg("modx/revolution:$version") . ' ' . escapeshellarg($target) . ' --no-interaction', $code);
if ($code !== 0) {
	fwrite(STDERR, "Ошибка composer create-project\n");
	exit($code);
}
if ($target !== $sitePath) {
	$kept = [];
	$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
	foreach ($it as $item) {
		$dest = $sitePath . substr($item->getPathname(), strlen($target));
		if ($item->isDir()) {
			if (!is_dir($dest) && !mkdir($dest, 0775, true)) {
				fwrite(STDERR, "Не удалось создать $dest\n");
				exit(1);
			}
		} elseif (file_exists($dest)) {
			$kept[] = substr($dest, strlen($sitePath) + 1);
		} elseif (!copy($item->getPathname(), $dest)) {
			fwrite(STDERR, "Не удалось скопировать $dest\n");
			exit(1);
		} else {
			chmod($dest, $item->getPerms() & 0777);
		}
	}
	passthru('rm -rf ' . escapeshellarg($target));
	echo "MODX перенесён в $sitePath; файлы проекта из git сохранены (" . count($siteFiles) . " верхнего уровня).\n";
	if ($kept) {
		echo "Не перезаписаны (уже были в site/): " . implode(', ', array_slice($kept, 0, 10)) . (count($kept) > 10 ? ' …' : '') . "\n";
	}
}

// 3. Advanced-режим: переносим manager под кастомный адрес ДО запуска установщика
if ($managerFolder !== 'manager') {
	rename("$sitePath/manager", "$sitePath/$managerFolder");
}

// 4. Генерация setup-config.xml из YAML
$xml = new SimpleXMLElement('<modx/>');
$xml->addChild('language', $config['site']['language'] ?? 'en');
$xml->addChild('cmsadmin', $config['admin']['username'] ?? 'admin');
$xml->addChild('cmspassword', htmlspecialchars($config['admin']['password']));
$xml->addChild('cmsadminemail', $config['admin']['email']);

$xml->addChild('database_type', 'mysql');
$xml->addChild('database_server', $config['db']['host']);
$xml->addChild('database', $config['db']['name']);
$xml->addChild('database_user', $config['db']['user']);
$xml->addChild('database_password', $config['db']['password']);
$xml->addChild('database_connection_charset', $config['db']['charset'] ?? 'utf8mb4');
$xml->addChild('database_charset', $config['db']['charset'] ?? 'utf8mb4');
$xml->addChild('database_collation', $config['db']['collation'] ?? 'utf8mb4_general_ci');
$xml->addChild('table_prefix', $config['db']['table_prefix'] ?? 'modx_');

$xml->addChild('https_port', '443');
$xml->addChild('http_host', $config['site']['http_host']);

$xml->addChild('cache_path', "$sitePath/core/cache/");
$xml->addChild('core_path', "$sitePath/core/");
$xml->addChild('context_mgr_path', "$sitePath/$managerFolder/");
$xml->addChild('context_mgr_url', "/$managerFolder/");
$xml->addChild('context_connectors_path', "$sitePath/$connectorsFolder/");
$xml->addChild('context_connectors_url', "/$connectorsFolder/");
$xml->addChild('context_web_path', "$sitePath/");
$xml->addChild('context_web_url', '/');

$xml->addChild('remove_setup_directory', '0');

$xmlPath = '/tmp/setup-config.xml';
$xml->asXML($xmlPath);

// 5. CLI-установка
chdir($sitePath);
passthru("php setup/index.php --config=$xmlPath", $code);
if ($code !== 0) {
	fwrite(STDERR, "Ошибка установки MODX\n");
	exit($code);
}

// 6. Права: www-data в образе имеет UID/GID хоста (см. APP_UID/APP_GID
// в infra/Dockerfile), поэтому весь сайт становится доступен разработчику.
passthru("chown -R www-data:www-data $sitePath");

// 7. Удаляем setup/ и _build/ — не нужны в рантайме и небезопасны на диске
$keepSetup = $config['modx']['keep_setup_dir'] ?? false;
if (!$keepSetup && is_dir("$sitePath/setup")) {
	passthru("rm -rf $sitePath/setup");
	echo "Папка setup/ удалена.\n";
}
if (is_dir("$sitePath/_build")) {
	passthru("rm -rf $sitePath/_build");
	echo "Папка _build/ удалена.\n";
}

// .gitignore из репозитория разработки MODX (create-project кладёт его в корень
// сайта): там игнорируется /assets/, из-за чего site/assets/templates/ не попадал
// бы в git проекта. Правила для site/ задаёт корневой .gitignore проекта.
if (is_file("$sitePath/.gitignore")) {
	unlink("$sitePath/.gitignore");
	echo "Файл .gitignore дистрибутива удалён (правила — в .gitignore проекта).\n";
}

echo "Готово. Админка: http://{$config['site']['http_host']}/$managerFolder/\n";