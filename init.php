<?php
declare(strict_types=1);

if (defined('YT2012_INIT_LOADED')) {
    return;
}

define('YT2012_INIT_LOADED', true);

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', __DIR__);
}
if (!defined('VENDOR_PATH')) {
    define('VENDOR_PATH', ROOT_PATH . '/vendor');
}
if (!defined('INCLUDES_PATH')) {
    define('INCLUDES_PATH', ROOT_PATH . '/includes');
}

require_once INCLUDES_PATH . '/session.inc.php';
yt_session_cookie_setup();

$autoload = VENDOR_PATH . '/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException('Composer autoloader not found. Run composer install in the project directory.');
}
require_once $autoload;

$functionsFile = INCLUDES_PATH . '/functions.php';
if (is_file($functionsFile)) {
    require_once $functionsFile;
}

require_once INCLUDES_PATH . '/Nameserver.php';
