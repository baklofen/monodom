<?php

/**
 * Рекурсивно заменяет ${VAR} в строковых значениях на переменные окружения.
 *
 * @throws RuntimeException если переменная не задана.
 */
function expandEnvPlaceholders(mixed $value): mixed
{
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = expandEnvPlaceholders($item);
        }
        return $value;
    }

    if (!is_string($value)) {
        return $value;
    }

    // $${VAR} — экранирование: оставить ${VAR} литералом.
    $escaped = str_replace('$${', "\x00ENV_ESC\x00", $value);

    $resolved = preg_replace_callback(
        '/\$\{([A-Za-z_][A-Za-z0-9_]*)\}/',
        static function (array $matches): string {
            $name = $matches[1];
            $env = getenv($name);
            if ($env === false) {
                throw new RuntimeException("Переменная {$name} не задана в .env");
            }
            return $env;
        },
        $escaped
    );

    return str_replace("\x00ENV_ESC\x00", '${', $resolved);
}

/**
 * Загружает project.yaml, подставляет ${VAR} из .env и заполняет
 * недостающие значения из переменных окружения/дефолтов.
 */
function loadProjectConfig(string $path): array
{
    $config = \Symfony\Component\Yaml\Yaml::parseFile($path);

    try {
        $config = expandEnvPlaceholders($config);
    } catch (RuntimeException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }

    $env = static function (string $key, string $default = ''): string {
        $value = getenv($key);
        return $value !== false ? $value : $default;
    };

    $config['db'] = $config['db'] ?? [];
    $config['db']['host'] = $config['db']['host'] ?? 'db';
    $config['db']['name'] = $config['db']['name'] ?? $env('MYSQL_DATABASE', 'modx');
    $config['db']['user'] = $config['db']['user'] ?? $env('MYSQL_USER', 'root');
    $config['db']['password'] = $config['db']['password'] ?? $env('MYSQL_ROOT_PASSWORD');
    $config['db']['table_prefix'] = $config['db']['table_prefix'] ?? $env('MODX_TABLE_PREFIX', 'modx_');

    $config['admin'] = $config['admin'] ?? [];
    $config['admin']['username'] = $config['admin']['username'] ?? $env('MODX_ADMIN_USER', 'admin');
    $config['admin']['email'] = $config['admin']['email'] ?? $env('MODX_ADMIN_EMAIL');
    $config['admin']['password'] = $config['admin']['password'] ?? $env('MODX_ADMIN_PASSWORD');

    $config['paths'] = $config['paths'] ?? [];
    $config['paths']['manager_folder'] = $config['paths']['manager_folder'] ?? $env('MODX_MANAGER_FOLDER', 'manager');

    $config['site'] = $config['site'] ?? [];
    $domain = $env('APP_DOMAIN');
    $httpsPort = $env('CADDY_HTTPS_PORT', '443');
    $httpHost = $config['site']['http_host'] ?? $domain . ($httpsPort !== '443' ? ':' . $httpsPort : '');
    $config['site']['http_host'] = $httpHost;

    $config['settings'] = $config['settings'] ?? [];
    $config['settings_new'] = $config['settings_new'] ?? [];
    // site_url — настройка окружения. В чистом MODX её нет среди системных
    // настроек (берётся из config.inc.php), поэтому по умолчанию она создаётся
    // через settings_new. Явное значение в settings или settings_new важнее.
    if (!isset($config['settings']['site_url']) && !isset($config['settings_new']['site_url'])) {
        $config['settings_new']['site_url'] = [
            'value' => 'https://' . $httpHost . '/',
            'namespace' => 'core',
            'area' => 'site',
            'xtype' => 'textfield',
        ];
    }

    $missing = [];
    if ($httpHost === '') {
        $missing[] = 'APP_DOMAIN / site.http_host';
    }
    if ($config['db']['name'] === '') {
        $missing[] = 'MYSQL_DATABASE / db.name';
    }
    if ($config['db']['user'] === '') {
        $missing[] = 'MYSQL_USER / db.user';
    }
    if ($config['db']['password'] === '') {
        $missing[] = 'MYSQL_ROOT_PASSWORD / db.password';
    }
    if ($config['admin']['username'] === '') {
        $missing[] = 'MODX_ADMIN_USER / admin.username';
    }
    if ($config['admin']['email'] === '') {
        $missing[] = 'MODX_ADMIN_EMAIL / admin.email';
    }
    if ($config['admin']['password'] === '') {
        $missing[] = 'MODX_ADMIN_PASSWORD / admin.password';
    }
    if ($config['paths']['manager_folder'] === '') {
        $missing[] = 'MODX_MANAGER_FOLDER / paths.manager_folder';
    }

    if (!empty($missing)) {
        fwrite(STDERR, "Не заданы обязательные значения: " . implode(', ', $missing) . "\n");
        fwrite(STDERR, "Заполни .env или укажи значения прямо в project.yaml.\n");
        exit(1);
    }

    return $config;
}
