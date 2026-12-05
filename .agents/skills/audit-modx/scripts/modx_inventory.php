<?php
/**
 * modx_inventory.php — снимок сайта MODX 2.x / 3.x в JSON. Только чтение.
 *
 * Использование (запускать там, где есть PHP и доступ к базе сайта, обычно в контейнере):
 *   php modx_inventory.php <корень сайта> <папка снимка> [--no-code]
 *
 * Совместим с PHP 5.6+ (на старых MODX 2 бывает старый PHP).
 * Папка снимка должна быть ВНЕ корня сайта. Скрипт ничего не пишет в базу и в файлы сайта.
 * Результат:
 *   meta.json, system.json, categories.json, tvs.json, resources.json,
 *   elements.json и код элементов в elements/<тип>/<имя>.<id>.<расширение>
 */

if (PHP_SAPI !== 'cli') {
    exit("Только из командной строки\n");
}

$args = array_values(array_filter(array_slice($argv, 1), function ($a) { return strpos($a, '--') !== 0; }));
$withCode = !in_array('--no-code', $argv, true);
list($root, $out) = $args + [null, null];
if (!$root || !$out) {
    fwrite(STDERR, "Использование: php {$argv[0]} <корень сайта> <папка снимка> [--no-code]\n");
    exit(2);
}
$root = rtrim(realpath($root) ?: $root, '/');
if (!is_file($root . '/config.core.php')) {
    fwrite(STDERR, "Не найден {$root}/config.core.php\n");
    exit(1);
}
if (!is_dir($out) && !mkdir($out, 0775, true)) {
    fwrite(STDERR, "Не удалось создать {$out}\n");
    exit(1);
}
$outReal = realpath($out);
if (strpos($outReal . '/', $root . '/') === 0) {
    fwrite(STDERR, "Папка снимка внутри корня сайта — выбери другую\n");
    exit(1);
}

define('MODX_API_MODE', true);
require_once $root . '/config.core.php';

$v3 = is_file(MODX_CORE_PATH . 'src/Revolution/modX.php');
if ($v3) {
    require_once MODX_CORE_PATH . 'vendor/autoload.php';
    $modx = new \MODX\Revolution\modX();
    $ns = 'MODX\\Revolution\\';
    $C = [
        'setting' => $ns . 'modSystemSetting', 'ctxsetting' => $ns . 'modContextSetting',
        'package' => $ns . 'Transport\\modTransportPackage', 'context' => $ns . 'modContext',
        'source' => $ns . 'Sources\\modMediaSource', 'namespace' => $ns . 'modNamespace',
        'category' => $ns . 'modCategory', 'template' => $ns . 'modTemplate', 'chunk' => $ns . 'modChunk',
        'snippet' => $ns . 'modSnippet', 'plugin' => $ns . 'modPlugin', 'pluginevent' => $ns . 'modPluginEvent',
        'tv' => $ns . 'modTemplateVar', 'tvtpl' => $ns . 'modTemplateVarTemplate',
        'tvres' => $ns . 'modTemplateVarResource', 'resource' => $ns . 'modResource',
    ];
} else {
    require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
    $modx = new modX();
    $C = [
        'setting' => 'modSystemSetting', 'ctxsetting' => 'modContextSetting',
        'package' => 'transport.modTransportPackage', 'context' => 'modContext',
        'source' => 'sources.modMediaSource', 'namespace' => 'modNamespace',
        'category' => 'modCategory', 'template' => 'modTemplate', 'chunk' => 'modChunk',
        'snippet' => 'modSnippet', 'plugin' => 'modPlugin', 'pluginevent' => 'modPluginEvent',
        'tv' => 'modTemplateVar', 'tvtpl' => 'modTemplateVarTemplate',
        'tvres' => 'modTemplateVarResource', 'resource' => 'modResource',
    ];
    $modx->loadClass('transport.modTransportPackage');
    $modx->loadClass('sources.modMediaSource');
}
$modx->initialize('mgr');
$modx->setLogLevel(1);

function g($arr, $key, $default = null)
{
    return isset($arr[$key]) ? $arr[$key] : $default;
}

function save($dir, $name, $data)
{
    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    $json = json_encode($data, $flags);
    file_put_contents($dir . '/' . $name, $json . "\n");
}

function rows($modx, $class, $where = [], $sort = null)
{
    $q = $modx->newQuery($class);
    if ($where) {
        $q->where($where);
    }
    if ($sort) {
        $q->sortby($sort, 'ASC');
    }
    $res = [];
    foreach ($modx->getIterator($class, $q) as $o) {
        $res[] = $o;
    }
    return $res;
}

/** Значения секретных настроек не попадают в снимок: остаётся только хэш, чтобы видеть факт изменения. */
function mask($key, $value)
{
    if ($value !== '' && $value !== null && preg_match('~(pass|secret|token|api_?key|private|salt|license)~i', $key)) {
        return '***masked:' . substr(md5((string) $value), 0, 12);
    }
    return $value;
}

function safe_name($s)
{
    $s = preg_replace('~[^\w.\-]+~u', '_', (string) $s);
    return trim($s, '_') ?: 'noname';
}

// ---------- meta ----------
$ver = $modx->getVersionData();
save($outReal, 'meta.json', [
    'created' => date('c'),
    'site_root' => $root,
    'modx_version' => g($ver, 'full_version'),
    'modx_major' => $v3 ? 3 : 2,
    'php' => PHP_VERSION,
    'php_extensions' => get_loaded_extensions(),
    'db_type' => $modx->getOption('dbtype'),
    'table_prefix' => $modx->getOption('table_prefix'),
    'site_url' => $modx->getOption('site_url'),
    'http_host' => $modx->getOption('http_host'),
    'with_code' => $withCode,
]);

// ---------- system ----------
$settings = [];
foreach (rows($modx, $C['setting'], [], 'key') as $s) {
    $settings[] = ['key' => $s->get('key'), 'value' => mask($s->get('key'), $s->get('value')), 'xtype' => $s->get('xtype'),
        'namespace' => $s->get('namespace'), 'area' => $s->get('area'), 'editedon' => $s->get('editedon')];
}
$ctxSettings = [];
foreach (rows($modx, $C['ctxsetting'], [], 'context_key') as $s) {
    $ctxSettings[] = ['context' => $s->get('context_key'), 'key' => $s->get('key'), 'value' => mask($s->get('key'), $s->get('value')),
        'namespace' => $s->get('namespace'), 'editedon' => $s->get('editedon')];
}
$packages = [];
foreach (rows($modx, $C['package'], [], 'signature') as $p) {
    $packages[] = ['signature' => $p->get('signature'), 'package_name' => $p->get('package_name'),
        'installed' => $p->get('installed'), 'provider' => $p->get('provider'),
        'version' => trim(implode('.', [$p->get('version_major'), $p->get('version_minor'), $p->get('version_patch')]), '.')
            . ($p->get('release') ? '-' . $p->get('release') . $p->get('release_index') : '')];
}
$contexts = [];
foreach (rows($modx, $C['context'], [], 'key') as $c) {
    $contexts[] = ['key' => $c->get('key'), 'name' => $c->get('name'), 'description' => $c->get('description')];
}
$sources = [];
foreach (rows($modx, $C['source'], [], 'id') as $s) {
    $props = [];
    foreach ((array) $s->get('properties') as $k => $p) {
        $props[$k] = mask($k, is_array($p) && array_key_exists('value', $p) ? $p['value'] : $p);
    }
    $sources[] = ['id' => $s->get('id'), 'name' => $s->get('name'), 'class_key' => $s->get('class_key'), 'properties' => $props];
}
$namespaces = [];
foreach (rows($modx, $C['namespace'], [], 'name') as $n) {
    $namespaces[] = ['name' => $n->get('name'), 'path' => $n->get('path'), 'assets_path' => $n->get('assets_path')];
}
save($outReal, 'system.json', compact('settings', 'ctxSettings', 'packages', 'contexts', 'sources', 'namespaces'));

// ---------- categories ----------
$cats = [];
foreach (rows($modx, $C['category'], [], 'id') as $c) {
    $cats[$c->get('id')] = ['id' => $c->get('id'), 'name' => $c->get('category'), 'parent' => $c->get('parent')];
}
$catPath = function ($id) use (&$cats) {
    $parts = [];
    $guard = 0;
    while ($id && isset($cats[$id]) && $guard++ < 20) {
        array_unshift($parts, $cats[$id]['name']);
        $id = $cats[$id]['parent'];
    }
    return implode('/', $parts);
};
$catList = [];
foreach ($cats as $id => $c) {
    $catList[] = $c + ['path' => $catPath($id)];
}
save($outReal, 'categories.json', $catList);

// ---------- elements ----------
$types = [
    'template' => ['class' => $C['template'], 'name' => 'templatename', 'ext' => 'tpl'],
    'chunk' => ['class' => $C['chunk'], 'name' => 'name', 'ext' => 'tpl'],
    'snippet' => ['class' => $C['snippet'], 'name' => 'name', 'ext' => 'php'],
    'plugin' => ['class' => $C['plugin'], 'name' => 'name', 'ext' => 'php'],
];
$index = [];
$templateNames = [];
foreach ($types as $type => $t) {
    if ($withCode) {
        @mkdir($outReal . '/elements/' . $type, 0775, true);
    }
    foreach (rows($modx, $t['class'], [], 'id') as $e) {
        $name = $e->get($t['name']);
        if ($type === 'template') {
            $templateNames[$e->get('id')] = $name;
        }
        $code = (string) $e->getContent();
        $item = [
            'type' => $type, 'id' => $e->get('id'), 'name' => $name,
            'category' => $catPath($e->get('category')), 'description' => $e->get('description'),
            'static' => (bool) $e->get('static'), 'static_file' => $e->get('static_file'), 'source' => $e->get('source'),
            'locked' => (bool) $e->get('locked'), 'hash' => md5($code), 'length' => strlen($code),
        ];
        if ($type === 'plugin') {
            $item['disabled'] = (bool) $e->get('disabled');
            $item['events'] = [];
            foreach (rows($modx, $C['pluginevent'], ['pluginid' => $e->get('id')]) as $pe) {
                $item['events'][] = ['event' => $pe->get('event'), 'priority' => $pe->get('priority')];
            }
        }
        if ($withCode) {
            $rel = 'elements/' . $type . '/' . safe_name($name) . '.' . $e->get('id') . '.' . $t['ext'];
            file_put_contents($outReal . '/' . $rel, $code);
            $item['dump'] = $rel;
        }
        $index[] = $item;
    }
}
save($outReal, 'elements.json', $index);

// ---------- TV ----------
$tvTpl = [];
foreach (rows($modx, $C['tvtpl']) as $r) {
    $tvTpl[$r->get('tmplvarid')][] = g($templateNames, $r->get('templateid'), '#' . $r->get('templateid'));
}
$tvs = [];
$tvNames = [];
foreach (rows($modx, $C['tv'], [], 'id') as $tv) {
    $tvNames[$tv->get('id')] = $tv->get('name');
    $tvs[] = ['id' => $tv->get('id'), 'name' => $tv->get('name'), 'caption' => $tv->get('caption'),
        'description' => $tv->get('description'), 'type' => $tv->get('type'), 'elements' => $tv->get('elements'),
        'default_text' => $tv->get('default_text'), 'category' => $catPath($tv->get('category')),
        'input_properties' => $tv->get('input_properties'), 'output_properties' => $tv->get('output_properties'),
        'templates' => g($tvTpl, $tv->get('id'), [])];
}
save($outReal, 'tvs.json', $tvs);

// ---------- resources ----------
$tvValues = [];
foreach ($modx->getIterator($C['tvres']) as $v) {
    $tvValues[$v->get('contentid')][g($tvNames, $v->get('tmplvarid'), $v->get('tmplvarid'))] = $v->get('value');
}
$resources = [];
$q = $modx->newQuery($C['resource']);
$q->sortby('id', 'ASC');
foreach ($modx->getIterator($C['resource'], $q) as $r) {
    $id = $r->get('id');
    $tvsOf = g($tvValues, $id, []);
    ksort($tvsOf);
    $resources[] = [
        'id' => $id, 'parent' => $r->get('parent'), 'context_key' => $r->get('context_key'),
        'pagetitle' => $r->get('pagetitle'), 'alias' => $r->get('alias'), 'uri' => $r->get('uri'),
        'template' => g($templateNames, $r->get('template'), $r->get('template') ? '#' . $r->get('template') : null),
        'class_key' => $r->get('class_key'), 'published' => (bool) $r->get('published'), 'deleted' => (bool) $r->get('deleted'),
        'hidemenu' => (bool) $r->get('hidemenu'), 'isfolder' => (bool) $r->get('isfolder'), 'menuindex' => $r->get('menuindex'),
        'publishedon' => $r->get('publishedon'), 'editedon' => $r->get('editedon'),
        'hash' => md5(json_encode([$r->get('pagetitle'), $r->get('longtitle'), $r->get('description'), $r->get('introtext'),
            $r->get('content'), $r->get('alias'), $r->get('template'), $r->get('published'), $tvsOf], JSON_UNESCAPED_UNICODE)),
        'tvs' => array_keys($tvsOf),
    ];
}
save($outReal, 'resources.json', $resources);

echo "Снимок готов: {$outReal}\n";
echo 'MODX ' . g($ver, 'full_version', '?') . ', элементов: ' . count($index) . ', TV: ' . count($tvs)
    . ', ресурсов: ' . count($resources) . ', пакетов: ' . count($packages) . "\n";
