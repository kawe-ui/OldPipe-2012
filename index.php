<?php
declare(strict_types=1);

if (!defined('OLDPIPE_ROOT')) {
    define('OLDPIPE_ROOT', __DIR__);
}

if (PHP_SAPI === 'cli-server') {
    if (!defined('OLDPIPE_BUILTIN_SERVER')) {
        define('OLDPIPE_BUILTIN_SERVER', true);
    }
    // The built-in server reports its -t directory as the document root; the
    // application is written against the repository root, so realign it.
    $_SERVER['DOCUMENT_ROOT'] = OLDPIPE_ROOT;

    // Local PHP installs often point session.save_path at a folder the built-in
    // server cannot write to (Windows ACLs report it as writable anyway), so use
    // the system temp directory while developing.
    ini_set('session.save_path', sys_get_temp_dir());
}

// Composer autoloader: registers the project dependencies, including the
// Bramus\Router\Router used by the route table below.
$composerAutoload = OLDPIPE_ROOT . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

spl_autoload_register(static function (string $class): void {
    static $classMap = [
        'OldPipe\\Includes\\Nameserver\\Nameserver' => '/includes/Nameserver.php',
    ];
    static $prefixes = [
        'OldPipe\\Auth\\'      => '/includes/Auth/',
        'OldPipe\\Network\\'   => '/includes/Network/',
        'OldPipe\\InnerTube\\' => '/includes/InnerTube/',
    ];

    if (isset($classMap[$class])) {
        require_once OLDPIPE_ROOT . $classMap[$class];
        return;
    }

    foreach ($prefixes as $prefix => $base) {
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            continue;
        }
        $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
        $file = OLDPIPE_ROOT . $base . $relative . '.php';
        if (is_file($file)) {
            require_once $file;
        }
        return;
    }
});

/** @var \Bramus\Router\Router $router */
$router = require OLDPIPE_ROOT . '/router/routes.php';

$router->run();
