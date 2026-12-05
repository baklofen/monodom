<?php
/**
 * Перенастройка импортированного сайта MODX 2.x/3.x под dev-окружение.
 * Вызывается из scripts/import-site.sh внутри контейнера web:
 *   php /scripts/lib/import-dev-config.php
 *
 * Берёт значения из окружения контейнера (env_file: .env):
 *   APP_DOMAIN, CADDY_HTTPS_PORT, MYSQL_DATABASE, MYSQL_USER, MYSQL_ROOT_PASSWORD
 *
 * Меняет (только для dev, не деплоится):
 *   - core/config/config.inc.php: БД, пути под /var/www/html, $http_host, $https_port;
 *   - config.core.php в корне, в папке менеджера и в connectors/;
 *   - site_url, http_host, base_url контекста web (context_setting).
 *
 * Пишет в stdout строки "KEY=VALUE" (без секретов) для import-site.sh.
 * Совместим с PHP 7.2+ (может работать в образе со старым PHP_VERSION).
 */

$root = '/var/www/html';
$out = [];

function fail($msg)
{
	fwrite(STDERR, "ОШИБКА: $msg\n");
	exit(1);
}

function env($key, $default = null)
{
	$v = getenv($key);
	if ($v === false || $v === '') {
		if ($default === null) {
			fail("переменная $key не задана в .env");
		}
		return $default;
	}
	return $v;
}

/** Значение строкового присваивания $name = '...'; из PHP-кода (без выполнения). */
function readVar($code, $name)
{
	if (preg_match('/\$' . preg_quote($name, '/') . '\s*=\s*([\'"])(.*?)\1\s*;/s', $code, $m)) {
		return stripcslashes($m[2]);
	}
	return null;
}

/** Заменить все строковые присваивания $name = '...'; на новое значение. */
function writeVar(&$code, $name, $value, &$changed)
{
	$re = '/(\$' . preg_quote($name, '/') . '\s*=\s*)([\'"])(.*?)\2(\s*;)/s';
	if (!preg_match($re, $code)) {
		return false;
	}
	$quoted = "'" . addcslashes($value, "'\\") . "'";
	$code = preg_replace_callback($re, function ($m) use ($quoted) {
		return $m[1] . $quoted . $m[4];
	}, $code);
	$changed[] = '$' . $name;
	return true;
}

/** Путь относительно старого корня сайта; null — если вне корня. */
function relPath($path, $base)
{
	$path = rtrim($path, '/') . '/';
	$base = rtrim($base, '/') . '/';
	if (strpos($path, $base) === 0) {
		return substr($path, strlen($base));
	}
	return null;
}

$configFile = "$root/core/config/config.inc.php";
if (!is_file($configFile)) {
	fail("не найден $configFile — в архиве нет core/ или он вынесен и не найден");
}
$code = file_get_contents($configFile);

// --- 1. Старые значения ---
$oldBase = readVar($code, 'modx_base_path');
$prefix = readVar($code, 'table_prefix');
$oldCharset = readVar($code, 'database_connection_charset');
if ($oldBase === null || $prefix === null) {
	fail('в config.inc.php не найдены $modx_base_path или $table_prefix — формат не распознан');
}

$domain = env('APP_DOMAIN');
$httpsPort = env('CADDY_HTTPS_PORT', '443');
$httpHost = $domain . ($httpsPort !== '443' ? ':' . $httpsPort : '');
$siteUrl = 'https://' . $httpHost . '/';
$dbName = env('MYSQL_DATABASE', 'modx');
$dbUser = env('MYSQL_USER', 'root');
$dbPass = env('MYSQL_ROOT_PASSWORD');

$changed = [];

// --- 2. БД ---
writeVar($code, 'database_server', 'db', $changed);
writeVar($code, 'database_user', $dbUser, $changed);
writeVar($code, 'database_password', $dbPass, $changed);
writeVar($code, 'dbase', $dbName, $changed);
$dsn = readVar($code, 'database_dsn');
if ($dsn !== null) {
	$dsn = preg_replace('/host=[^;]*/', 'host=db', $dsn);
	$dsn = preg_replace('/dbname=[^;]*/', 'dbname=' . $dbName, $dsn);
	writeVar($code, 'database_dsn', $dsn, $changed);
}

// --- 3. Пути и URL ---
// Пути внутри старого корня переносим относительно /var/www/html.
// core, вынесенный за корень, import-site.sh кладёт в site/core.
$pathVars = [
	'modx_core_path' => 'core/',
	'modx_processors_path' => 'core/model/modx/processors/', // MODX 2
	'modx_connectors_path' => 'connectors/',
	'modx_manager_path' => 'manager/',
	'modx_base_path' => '',
	'modx_assets_path' => 'assets/',
];
$folders = [];
foreach ($pathVars as $var => $fallback) {
	$old = readVar($code, $var);
	if ($old === null) {
		continue;
	}
	$rel = relPath($old, $oldBase);
	if ($var === 'modx_core_path' || $var === 'modx_processors_path') {
		$oldCore = readVar($code, 'modx_core_path');
		$relCore = $oldCore !== null ? relPath($old, $oldCore) : null;
		$rel = $var === 'modx_core_path' ? 'core/' : ($relCore !== null ? 'core/' . $relCore : $fallback);
	}
	if ($rel === null) {
		$rel = $fallback;
	}
	writeVar($code, $var, rtrim("$root/$rel", '/') . '/', $changed);
	$folders[$var] = rtrim($rel, '/');
}

$urlVars = [
	'modx_base_url' => '',
	'modx_connectors_url' => isset($folders['modx_connectors_path']) ? $folders['modx_connectors_path'] : 'connectors',
	'modx_manager_url' => isset($folders['modx_manager_path']) ? $folders['modx_manager_path'] : 'manager',
	'modx_assets_url' => isset($folders['modx_assets_path']) ? $folders['modx_assets_path'] : 'assets',
];
foreach ($urlVars as $var => $rel) {
	if (readVar($code, $var) !== null) {
		writeVar($code, $var, $rel === '' ? '/' : '/' . $rel . '/', $changed);
	}
}

writeVar($code, 'http_host', $httpHost, $changed);
if (preg_match('/\$https_port\s*=\s*[\'"]?\d+[\'"]?\s*;/', $code)) {
	$code = preg_replace('/(\$https_port\s*=\s*)[\'"]?\d+[\'"]?(\s*;)/', '${1}' . "'" . $httpsPort . "'" . '${2}', $code);
	$changed[] = '$https_port';
}

if (file_put_contents($configFile, $code) === false) {
	fail("не удалось записать $configFile");
}
$out['CONFIG_CHANGED'] = implode(',', array_unique($changed));

// --- 4. config.core.php ---
$coreFiles = ['config.core.php'];
foreach (['modx_manager_path', 'modx_connectors_path'] as $var) {
	if (!empty($folders[$var])) {
		$coreFiles[] = $folders[$var] . '/config.core.php';
	}
}
$doneCore = [];
foreach ($coreFiles as $rel) {
	$file = "$root/$rel";
	if (!is_file($file)) {
		fwrite(STDERR, "Предупреждение: нет $rel\n");
		continue;
	}
	$c = file_get_contents($file);
	$c2 = preg_replace(
		"/(define\s*\(\s*['\"]MODX_CORE_PATH['\"]\s*,\s*)[^)]*\)/",
		"\${1}'$root/core/')",
		$c,
		-1,
		$n
	);
	if ($n === 0) {
		fwrite(STDERR, "Предупреждение: в $rel не найден define('MODX_CORE_PATH', ...)\n");
		continue;
	}
	file_put_contents($file, $c2);
	$doneCore[] = $rel;
}
$out['CORE_FILES'] = implode(',', $doneCore);
$out['MANAGER_FOLDER'] = isset($folders['modx_manager_path']) ? $folders['modx_manager_path'] : 'manager';
$out['CONNECTORS_FOLDER'] = isset($folders['modx_connectors_path']) ? $folders['modx_connectors_path'] : 'connectors';

// --- 5. Настройки контекстов (SQL в базу dev) ---
$charset = $oldCharset ?: 'utf8mb4';
try {
	$pdo = new PDO("mysql:host=db;dbname=$dbName;charset=$charset", $dbUser, $dbPass, [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
	]);
} catch (PDOException $e) {
	fail('нет подключения к базе dev: ' . $e->getMessage());
}
$table = $prefix . 'context_setting';
$want = ['site_url' => $siteUrl, 'http_host' => $httpHost, 'base_url' => '/'];
$ctxChanged = [];
$upd = $pdo->prepare("UPDATE `$table` SET `value` = ? WHERE `context_key` = 'web' AND `key` = ?");
foreach ($want as $key => $value) {
	$upd->execute([$value, $key]);
	if ($upd->rowCount() > 0) {
		$ctxChanged[] = "web:$key";
	}
}
$out['CTX_CHANGED'] = implode(',', $ctxChanged);

// Другие контексты с доменами (мультидоменность) — не трогаем, только сообщаем.
$st = $pdo->query("SELECT `context_key`, `key` FROM `$table` WHERE `context_key` NOT IN ('web','mgr') AND `key` IN ('site_url','http_host','base_url') ORDER BY `context_key`");
$other = [];
foreach ($st as $row) {
	$other[] = $row['context_key'] . ':' . $row['key'];
}
$out['CTX_OTHER'] = implode(',', $other);

// --- 6. Версии ---
$modxVersion = '';
$vf = "$root/core/docs/version.inc.php";
if (is_file($vf)) {
	$v = file_get_contents($vf);
	$parts = [];
	foreach (['version', 'major_version', 'minor_version', 'patch_level'] as $k) {
		$parts[$k] = preg_match("/\['$k'\]\s*=\s*'?([^';]*)'?\s*;/", $v, $m) ? $m[1] : '';
	}
	$modxVersion = trim("{$parts['version']}.{$parts['major_version']}.{$parts['minor_version']}-{$parts['patch_level']}", '.-');
}
$out['MODX_VERSION'] = $modxVersion;

// Минимальная версия PHP: composer platform_check (MODX 3) или composer.json
$phpMin = '';
$pc = "$root/core/vendor/composer/platform_check.php";
if (is_file($pc) && preg_match('/PHP_VERSION_ID\s*>=\s*(\d+)/', file_get_contents($pc), $m)) {
	$id = (int)$m[1];
	$phpMin = intdiv($id, 10000) . '.' . intdiv($id % 10000, 100);
} elseif (is_file("$root/composer.json")) {
	$cj = json_decode(file_get_contents("$root/composer.json"), true);
	if (!empty($cj['require']['php'])) {
		$phpMin = $cj['require']['php'];
	}
}
$out['PHP_MIN'] = $phpMin;
$out['TABLE_PREFIX'] = $prefix;
$out['DB_CHARSET'] = $charset;

foreach ($out as $k => $v) {
	echo "$k=$v\n";
}
