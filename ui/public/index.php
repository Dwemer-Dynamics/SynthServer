<?php

/**
 * Runs the Slim/Twig dashboard under the application's /ui path, next to the legacy ui/*.php pages.
 *
 * .htaccess (and router.php, which reads it) sends only extension-less paths such as /ui/about-style and the
 * /ui/assets/ files here. The bare /ui/ and every .php URL stay on the legacy pages, so no existing URL changes.
 * Pages are ported one at a time (docs/CHEVO-PARITY.md). Navigation is ui/nav.php; every page renders inside
 * layouts/shell.twig (through layouts/page.twig), the same shell the legacy pages draw with ui/tmpl/nav_bridge.php.
 */
declare(strict_types=1);

ini_set('display_errors', '0');

// The browser guard runs before anything else: Host allowlist and same-origin evidence (lib/management_request_guard.php).
require_once dirname(__DIR__, 2) . '/lib/management_request_guard.php';
require_once dirname(__DIR__, 2) . '/lib/autoload.php';

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;
use Synth\Lib\Ui\ManagementGuardMiddleware;
use Twig\TwigFunction;

if (!class_exists(AppFactory::class) || !class_exists(Twig::class)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo "The dashboard libraries are not installed. Run composer install from composer.lock.\n";
    return;
}

// The base path is whatever precedes /ui in the request, so the app works at the root and below an alias such as
// /Synthserver. It is taken from the raw path, as Slim matches routes against it.
$synthUiRequestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/ui'), PHP_URL_PATH);
$synthUiRequestPath = is_string($synthUiRequestPath) ? $synthUiRequestPath : '/ui';
$synthAppBasePath = preg_match('~^(.*?)/ui(?:/|$)~', $synthUiRequestPath, $synthUiMatch) === 1 ? $synthUiMatch[1] : '';
$synthUiBasePath = $synthAppBasePath . '/ui';

$app = AppFactory::create();
$app->setBasePath($synthUiBasePath);

// The Twig cache stays off: the WSL deploy's unanchored --exclude=cache/ would skip any cache folder.
$twig = Twig::create(dirname(__DIR__) . '/templates', ['cache' => false]);
$twigEnvironment = $twig->getEnvironment();
$twigEnvironment->addGlobal('app_base_path', $synthAppBasePath);
$twigEnvironment->addGlobal('ui_base_path', $synthUiBasePath);
// The legacy theme (ui/css/synth-theme.css) is the one source of the --synth-* tokens; it is linked, not copied.
$twigEnvironment->addGlobal('synth_theme_href', $synthAppBasePath . '/ui/css/synth-theme.css');
// The navigation (ui/nav.php) through the legacy shell bridge, so both shells read the same lists the same way.
require_once dirname(__DIR__) . '/tmpl/nav_bridge.php';
$twigEnvironment->addGlobal('nav', synth_nav());
$twigEnvironment->addGlobal('synth_dev_build', synth_nav_dev_build());
// The session form token shared with the legacy pages. It is created only when a template asks for it.
$twigEnvironment->addFunction(new TwigFunction('csrf_token', static fn(): string => synthManagementCsrfToken()));

// Middleware runs last added first: errors, then the guard, then routing, then Twig.
$app->add(TwigMiddleware::create($app, $twig));
$app->addRoutingMiddleware();
$app->add(new ManagementGuardMiddleware($app->getResponseFactory()));
$errorMiddleware = $app->addErrorMiddleware(false, true, true);
// An unknown path or a wrong method is the client's mistake: answer it plainly, as the root index.php does, without
// a stack trace in the server log for every probe. Every other error keeps the default handler and is logged.
$errorMiddleware->setErrorHandler(
    [HttpNotFoundException::class, HttpMethodNotAllowedException::class],
    static function (ServerRequestInterface $request, Throwable $error) use ($app): ResponseInterface {
        $notAllowed = $error instanceof HttpMethodNotAllowedException;
        $response = $app->getResponseFactory()->createResponse($notAllowed ? 405 : 404)
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store');
        if ($notAllowed) {
            $response = $response->withHeader('Allow', implode(', ', $error->getAllowedMethods()));
        }
        $response->getBody()->write($notAllowed ? "Method not allowed.\n" : "Not found.\n");

        return $response;
    },
    true
);

// Probe page: proves the Slim, Twig, guard and asset stack and shows the theme tokens the pages draw with. Read-only.
$app->get('/about-style', static function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
    $themeFile = dirname(__DIR__) . '/css/synth-theme.css';
    $theme = is_file($themeFile) ? (string) file_get_contents($themeFile) : '';
    preg_match_all('~^\s*(--synth-[a-z0-9-]+)\s*:\s*([^;]+);~m', $theme, $matches, PREG_SET_ORDER);
    $tokens = [];
    foreach ($matches as [, $name, $value]) {
        $value = trim($value);
        $swatch = null;
        if (str_ends_with($name, '-rgb')) {
            $swatch = 'rgb(var(' . $name . '))';
        } elseif (preg_match('~^(?:#|rgba?\(|hsla?\(|var\()~', $value) === 1) {
            $swatch = 'var(' . $name . ')';
        }
        $tokens[$name] ??= ['name' => $name, 'value' => $value, 'swatch' => $swatch];
    }

    return Twig::fromRequest($request)->render($response, 'about-style.twig', [
        'tokens' => array_values($tokens),
        'stack' => [
            'PHP' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'Slim' => \Slim\App::VERSION,
            'Twig' => \Twig\Environment::VERSION,
        ],
    ])->withHeader('Cache-Control', 'no-store');
});

// UI assets: a file under ui/assets whose type is listed in $assetTypes, addressed by its path there
// (/ui/assets/about-style.css). This is a security boundary. A path is served only when:
//   - every segment is letters, digits, "_", "-" and ".", and starts with neither "." nor nothing, so "..", hidden
//     files, empty segments, backslashes, drive letters, absolute paths, encoded separators and NUL never match;
//   - its extension is in $assetTypes, which also gives the Content-Type (other types and folders are 404);
//   - realpath() of the file lies inside realpath(ui/assets), so a symbolic link cannot lead outside it.
// SVG is left out on purpose: it can carry script.
$assetRoot = realpath(dirname(__DIR__) . '/assets');
$assetTypes = [
    'css' => 'text/css; charset=utf-8',
    'js' => 'application/javascript; charset=utf-8',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'webp' => 'image/webp',
    'ico' => 'image/x-icon',
    'ttf' => 'font/ttf',
    'woff2' => 'font/woff2',
];
$app->get('/assets/{path:.+}', static function (
    ServerRequestInterface $request,
    ResponseInterface $response,
    array $arguments
) use ($assetRoot, $assetTypes): ResponseInterface {
    $notFound = static function () use ($response): ResponseInterface {
        $response->getBody()->write("Not found.\n");
        return $response->withStatus(404)->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store');
    };
    $path = (string) ($arguments['path'] ?? '');
    $segments = '#^[A-Za-z0-9_-][A-Za-z0-9._-]*(?:/[A-Za-z0-9_-][A-Za-z0-9._-]*)*$#D';
    if ($assetRoot === false || preg_match($segments, $path) !== 1) {
        return $notFound();
    }
    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!isset($assetTypes[$extension])) {
        return $notFound();
    }
    $resolved = realpath($assetRoot . DIRECTORY_SEPARATOR . $path);
    if ($resolved === false || !str_starts_with($resolved, $assetRoot . DIRECTORY_SEPARATOR) || !is_file($resolved)) {
        return $notFound();
    }
    $contents = file_get_contents($resolved);
    if ($contents === false) {
        return $notFound();
    }
    $response->getBody()->write($contents);

    return $response->withHeader('Content-Type', $assetTypes[$extension])
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('Cache-Control', 'no-cache');
});

$app->run();
