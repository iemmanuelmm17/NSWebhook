<?php

declare(strict_types=1);

/**
 * Application bootstrap: autoloading, helpers, configuration, session.
 * Returns the loaded Config instance.
 */

// Idempotent: the test harness boots the bootstrap directly before
// including public/index.php, which requires it again.
if (defined('APP_ROOT')) {
    return App::$config;
}

define('APP_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    $file = APP_ROOT . '/src/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require APP_ROOT . '/src/helpers.php';

$config = Config::load(APP_ROOT . '/config/config.php');

// Local overrides (git-ignored) win over the shipped defaults.
$localConfigPath = APP_ROOT . '/config/config.local.php';
if (is_file($localConfigPath)) {
    $overrides = require $localConfigPath;
    if (is_array($overrides)) {
        $config = Config::fromArray(array_merge(
            $config->all(),
            $overrides,
        ));
    }
}

App::$config = $config;

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name($config->str('session_name', 'nswebhook_session'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

return $config;
