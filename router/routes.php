<?php
declare(strict_types=1);

/**
 * Front-controller route table for OldPipe, built on bramus/router.
 *
 * The front controller only ever sees URLs that are not real files (the shipped
 * .htaccess and docker/nginx/default.conf hand static assets straight to the
 * web server), so every entry below points at a controller that actually exists
 * in the repository.
 *
 * bramus/router walks its routes in registration order and stops at the first
 * match, therefore narrower patterns are registered before broader ones.
 *
 * The controllers predate the router and read their URL parameters from $_GET,
 * so captured segments are merged into $_GET/$_REQUEST before a controller is
 * included. The request's own query string is left untouched: PHP has already
 * populated $_GET from it.
 */

use Bramus\Router\Router;

$root = defined('OLDPIPE_ROOT') ? OLDPIPE_ROOT : dirname(__DIR__);

/**
 * Directories that must never be reachable through the router. nginx and the
 * shipped .htaccess deny them as well; this guard keeps the built-in PHP server
 * (php -S router.php) equally safe.
 */
$protected = ['includes', 'models', 'controllers', 'views', 'router', 'vendor', 'cache', 'scripts', 'node_modules'];

/** Bootstrap files that must never be served as pages. */
$reserved = ['index.php', 'router.php', 'init.php'];

/** Bare 404 for missing static assets - never the HTML 404 page. */
$assetNotFound = static function (): void {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
};

/**
 * Build a handler that includes a controller (path relative to the repository
 * root) and exposes the captured route segments under the given $_GET keys.
 *
 * @param string   $controller Controller file, relative to the repo root.
 * @param string[] $paramNames Names for the captured segments, in order.
 *
 * @return callable
 */
$page = static function (string $controller, array $paramNames) use ($root): callable {
    return static function (...$values) use ($controller, $paramNames, $root): void {
        foreach ($paramNames as $index => $name) {
            $value = $values[$index] ?? null;
            $_GET[$name] = $value;
            $_REQUEST[$name] = $value;
        }
        require $root . '/' . ltrim($controller, '/');
    };
};

/** Render the application's 404 page with a 404 status code. */
$notFound = static function () use ($root): void {
    http_response_code(404);
    require $root . '/controllers/404.php';
};

$router = new Router();
$router->setBasePath('/');
$router->set404($notFound);

// --- Authentication and account actions (exact matches, narrowest) ---------
$router->all('/ServiceLogin', $page('controllers/ServiceLogin.php', []));
$router->all('/ServiceLoginAuth', $page('controllers/ServiceLoginAuth.php', []));
$router->all('/logout', $page('controllers/logout.php', []));
$router->all('/SignUp', $page('controllers/SignUp.php', []));
// watch.php links to /signup (lowercase): keep both spellings on the real controller.
$router->all('/signup', $page('controllers/SignUp.php', []));

// --- Channels and users (/channel/{id}/... before /channel/{id}) -----------
$router->get('/channel/([^/]+)/videos', $page('controllers/channel_videos.php', ['id']));
$router->get('/channel/([^/]+)/featured', $page('controllers/channel.php', ['id']));
$router->get('/channel/([^/]+)', $page('controllers/channel.php', ['id']));
$router->get('/user/([^/]+)/videos', $page('controllers/channel_videos.php', ['id']));
$router->get('/user/([^/]+)', $page('controllers/channel.php', ['id']));
$router->get('/@([^/]+)/videos', static function (string $name) use ($page): void {
    $page('controllers/channel_videos.php', ['id'])('@' . $name);
});
$router->get('/@([^/]+)(?:/featured)?', static function (string $name) use ($page): void {
    $page('controllers/channel.php', ['id'])('@' . $name);
});

// --- Player pages ----------------------------------------------------------
$router->get('/embed/([^/]+)', $page('controllers/embed.php', ['id']));
$router->get('/shorts/([^/]+)', $page('controllers/watch.php', ['v']));

// --- Home ------------------------------------------------------------------
$router->get('/', $page('controllers/home.php', []));

// --- GData / leanback feed compatibility layer -----------------------------
// /feeds/api/<path> -> controllers/leanback_api.php (reads $_GET['__gdata']).
$router->get('/feeds/api/(.*)', $page('controllers/leanback_api.php', ['__gdata']));

// --- Public alias for the model layer: /api/<model> -> models/<model>[.php] --
$router->all('/api/(.+)', static function (string $model) use ($root, $notFound): void {
    $base = realpath($root . '/models') . DIRECTORY_SEPARATOR;
    foreach ([$base . $model, $base . $model . '.php'] as $candidate) {
        $file = realpath($candidate);

        if ($file !== false && str_starts_with($file, $base) && str_ends_with($file, '.php')) {
            require $file;
            return;
        }
    }
$notFound();
});

// --- Historic URLs and real handlers (broadest pattern, registered last) ----
$router->all('/(.*)', static function (string $path) use ($root, $protected, $reserved, $assetNotFound, $notFound): void {
    $segments = explode('/', trim($path, '/'));
    if ($segments !== [] && in_array(strtolower($segments[0]), $protected, true)) {
        $assetNotFound();
        return;
    }

    $candidates = [];
    if (!str_contains(basename($path), '.')) {
        // Extension-less page URLs: /watch, /results, /videos, /playlist, /account,
        // and legacy sub-directories such as /t/about_youtube.
        $candidates[] = 'controllers/' . $path . '.php';
        $candidates[] = $path . '.php';
    } elseif (preg_match('#^(.+)\.php$#i', $path, $m) === 1) {
        // Legacy *.php entry points that now live in controllers/ (e.g. /oops.php).
        $candidates[] = 'controllers/' . $m[1] . '.php';
        $candidates[] = $m[1] . '.php';
    }

    foreach ($candidates as $candidate) {
        if (in_array(strtolower(basename($candidate)), $reserved, true)) {
            continue;
        }
        if (is_file($root . '/' . $candidate)) {
            require $root . '/' . $candidate;
            return;
        }
    }

    // An asset-looking request (has an extension) resolved to nothing: answer with
    // a bare 404 so missing static files never receive the HTML 404 page.
    if (str_contains(basename($path), '.')) {
        $assetNotFound();
        return;
    }

    $notFound();
});

return $router;
