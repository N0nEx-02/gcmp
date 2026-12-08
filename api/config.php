<?php
declare(strict_types=1);

$localConfig = __DIR__ . '/config.local.php';
if (!is_file($localConfig)) {
    throw new RuntimeException(
        'Create api/config.local.php from api/config.local.example.php and enter your MySQL credentials.'
    );
}

$config = require $localConfig;
if (!is_array($config)) {
    throw new RuntimeException('The local database configuration must return an array.');
}

foreach (['host', 'database', 'username', 'password'] as $key) {
    if (!array_key_exists($key, $config) || !is_string($config[$key])) {
        throw new RuntimeException('The local database configuration is missing a valid ' . $key . ' value.');
    }
    if ($key !== 'password' && trim($config[$key]) === '') {
        throw new RuntimeException('The local database configuration value ' . $key . ' cannot be empty.');
    }
}

$config['port'] = filter_var($config['port'] ?? 3306, FILTER_VALIDATE_INT);
if ($config['port'] === false || $config['port'] < 1 || $config['port'] > 65535) {
    throw new RuntimeException('The database port must be between 1 and 65535.');
}

return $config;
