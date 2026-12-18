<?php

/**
 * Responsive Controller Trait
 *
 * Provides common functionality for responsive application controllers.
 * Centralizes asset loading, topbar rendering, and response helpers.
 *
 * Copyright 2026 The Horde Project (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @author   Ralf Lang <ralf.lang@ralf-lang.de>
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */

declare(strict_types=1);

namespace Horde\Core\Controller;

use Horde\Core\Assets\CssDiscoverer;
use Horde\Core\Assets\CssDiscoveryRequest;
use Horde\Core\Assets\GraphicDiscoverer;
use Horde\Core\Assets\JsDiscoverer;
use Horde\Core\Assets\ResponsiveAssets;
use Horde\Core\Assets\ThemeResolver;
use Horde\Core\Config\RegistryState;
use Horde\Core\View\ResponsiveTemplateView;
use Horde\Core\View\ResponsiveTopbar;
use Horde_Registry;
use LogicException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;

/**
 * Responsive Controller Trait
 *
 * Provides common functionality for responsive application controllers:
 * - Topbar rendering with app lists
 * - Asset loading (CSS/JS) with proper cascade
 * - Template rendering with consistent data structure
 * - Redirect helpers
 * - Response factory access
 *
 * Controllers can provide the Horde_Registry in two ways:
 *
 * 1. Modern: pass the ServerRequestInterface to renderTemplate().
 *    The registry is resolved from the request attribute set by
 *    AppRouter middleware.  No getRegistry() override needed.
 *
 * 2. Legacy: override getRegistry() to return a constructor-injected
 *    Horde_Registry.  The $request parameter is then optional.
 *
 * Usage (modern — no Horde_Registry in constructor):
 * <code>
 * class TaskController implements RequestHandlerInterface
 * {
 *     use ResponsiveControllerTrait;
 *
 *     protected function getAppName(): string { return _("Tasks"); }
 *     protected function getTemplateBasePath(): string { return NAG_TEMPLATES . '/responsive/'; }
 *
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return $this->renderTemplate('browse.html.php', [
 *             'tasks' => $tasks,
 *         ], request: $request);
 *     }
 * }
 * </code>
 *
 * Usage (legacy — existing controllers continue to work unchanged):
 * <code>
 * class TaskController implements RequestHandlerInterface
 * {
 *     use ResponsiveControllerTrait;
 *
 *     public function __construct(private Horde_Registry $registry, ...) {}
 *     protected function getRegistry(): Horde_Registry { return $this->registry; }
 *     protected function getAppName(): string { return _("Tasks"); }
 *     protected function getTemplateBasePath(): string { return NAG_TEMPLATES . '/responsive/'; }
 *
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         return $this->renderTemplate('browse.html.php', ['tasks' => $tasks]);
 *     }
 * }
 * </code>
 *
 * @category Horde
 * @license  http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package  Core
 */
trait ResponsiveControllerTrait
{
    /**
     * Get application name for topbar display
     *
     * Must be implemented by the using controller.
     *
     * @return string Localized application name
     */
    abstract protected function getAppName(): string;

    /**
     * Get template base path for this application
     *
     * Must be implemented by the using controller.
     * Should return path with trailing slash.
     *
     * @return string Template base path (e.g., NAG_TEMPLATES . '/responsive/')
     */
    abstract protected function getTemplateBasePath(): string;

    /**
     * Get Horde registry instance
     *
     * Legacy controllers override this to return a constructor-injected
     * Horde_Registry.  Modern controllers leave the default and pass
     * $request to renderTemplate() instead.
     *
     * @return Horde_Registry Registry instance
     * @throws LogicException when not overridden and no $request available
     */
    protected function getRegistry(): Horde_Registry
    {
        throw new LogicException(
            static::class . ' must implement getRegistry() or pass $request to renderTemplate()'
        );
    }

    /**
     * Get PSR-7 URI factory instance
     *
     * Must be implemented by the using controller.
     * Controller should provide factory via constructor injection.
     *
     * @return UriFactoryInterface URI factory instance
     */
    abstract protected function getUriFactory(): UriFactoryInterface;

    /**
     * Get PSR-7 response factory instance
     *
     * Must be implemented by the using controller.
     * Controller should provide factory via constructor injection.
     *
     * @return ResponseFactoryInterface Response factory instance
     */
    abstract protected function getResponseFactory(): ResponseFactoryInterface;

    /**
     * Get PSR-7 stream factory instance
     *
     * Must be implemented by the using controller.
     * Controller should provide factory via constructor injection.
     *
     * @return StreamFactoryInterface Stream factory instance
     */
    abstract protected function getStreamFactory(): StreamFactoryInterface;

    /**
     * Resolve the Horde_Registry from a request attribute or getRegistry()
     *
     * Prefers the 'registry' attribute set by AppRouter middleware.
     * Falls back to getRegistry() for legacy controllers.
     */
    private function resolveRegistry(?ServerRequestInterface $request = null): Horde_Registry
    {
        if ($request !== null) {
            $registry = $request->getAttribute('registry');
            if ($registry instanceof Horde_Registry) {
                return $registry;
            }
        }
        return $this->getRegistry();
    }

    /**
     * Resolve GraphicDiscoverer from controller method or request attribute.
     *
     * Controllers can provide getGraphicDiscoverer() or the middleware
     * can set a 'graphicDiscoverer' request attribute.
     */
    private function resolveGraphicDiscoverer(?ServerRequestInterface $request = null): ?GraphicDiscoverer
    {
        if (method_exists($this, 'getGraphicDiscoverer')) {
            return $this->getGraphicDiscoverer();
        }
        if ($request !== null) {
            $discoverer = $request->getAttribute('graphicDiscoverer');
            if ($discoverer instanceof GraphicDiscoverer) {
                return $discoverer;
            }
        }
        return null;
    }

    /**
     * Resolve the current theme name.
     *
     * Uses ThemeResolver from controller method or request attribute,
     * falling back to 'default'.
     */
    private function resolveTheme(Horde_Registry $registry, ?ServerRequestInterface $request = null): string
    {
        $themeResolver = null;
        if (method_exists($this, 'getThemeResolver')) {
            $themeResolver = $this->getThemeResolver();
        } elseif ($request !== null) {
            $resolver = $request->getAttribute('themeResolver');
            if ($resolver instanceof ThemeResolver) {
                $themeResolver = $resolver;
            }
        }

        if ($themeResolver !== null) {
            $authUid = $registry->getAuth();
            if ($authUid) {
                return $themeResolver->resolve($authUid);
            }
        }

        return 'default';
    }

    /**
     * Render template with topbar and assets
     *
     * Automatically includes:
     * - Responsive topbar with app lists
     * - CSS cascade (horde base + app)
     * - JavaScript (topbar + app-specific)
     *
     * @param string $template Template filename (e.g., 'browse.html.php')
     * @param array $data Template variables
     * @param array $extraJsFiles Additional JS files to load (optional)
     * @param ServerRequestInterface|null $request Current request; when
     *        provided the registry is resolved from the request attribute
     *        and getRegistry() is not called.
     *
     * @return ResponseInterface HTTP response with rendered HTML
     */
    protected function renderTemplate(
        string $template,
        array $data,
        array $extraJsFiles = [],
        ?ServerRequestInterface $request = null,
    ): ResponseInterface {
        $registry = $this->resolveRegistry($request);
        $app = $request?->getAttribute('app') ?? $registry->getApp();
        $responseFactory = $this->getResponseFactory();

        $data['cssUrls'] = $this->resolveCssUrls($registry, $app);
        $data['jsUrls'] = $this->resolveJsUrls($registry, $extraJsFiles, $app);

        $graphicDiscoverer = $this->resolveGraphicDiscoverer($request);
        $theme = $this->resolveTheme($registry, $request);
        $responsiveTopbar = new ResponsiveTopbar($registry, $this->getAppName(), $graphicDiscoverer, $theme);
        $data['topbarHtml'] = $responsiveTopbar->render();

        $templatePath = $this->getTemplateBasePath() . $template;
        $view = new ResponsiveTemplateView($templatePath, $data);

        $data['escape'] = [$view, 'escape'];

        $data['url'] = function (string $path, array $params = []) use ($request) {
            return $this->buildUrl($path, $params, $request);
        };

        $view = new ResponsiveTemplateView($templatePath, $data);

        $response = $responseFactory->createResponse(200)
            ->withHeader('Content-Type', 'text/html; charset=UTF-8');
        $response->getBody()->write($view->render());

        return $response;
    }

    /** @return string[] */
    private function resolveCssUrls(Horde_Registry $registry, string $app): array
    {
        if (method_exists($this, 'getCssDiscoverer')) {
            $discoverer = $this->getCssDiscoverer();
            $request = new CssDiscoveryRequest(
                files: ['screen.css'],
                app: $app,
            );
            $urls = [];
            foreach ($discoverer->discover($request) as $entry) {
                $urls[] = $entry->uri;
            }
            return $urls;
        }

        $responsiveAssets = new ResponsiveAssets(new RegistryState($registry->applications));
        return $responsiveAssets->getCssUrls($app);
    }

    /**
     * @param string[] $extraJsFiles
     * @return string[]
     */
    private function resolveJsUrls(Horde_Registry $registry, array $extraJsFiles, string $app): array
    {
        if (method_exists($this, 'getJsDiscoverer')) {
            $discoverer = $this->getJsDiscoverer();
            $jsUrls = [];

            foreach (['responsive-topbar.js'] as $file) {
                $uri = $discoverer->resolve($file, 'horde');
                if ($uri !== null) {
                    $jsUrls[] = $uri;
                }
            }
            foreach ($extraJsFiles as $file) {
                $uri = $discoverer->resolve($file, $app !== 'horde' ? $app : 'horde');
                if ($uri !== null) {
                    $jsUrls[] = $uri;
                }
            }
            $uri = $discoverer->resolve('responsive.js', $app);
            if ($uri !== null) {
                $jsUrls[] = $uri;
            }

            return $jsUrls;
        }

        $responsiveAssets = new ResponsiveAssets(new RegistryState($registry->applications));
        $jsFiles = array_merge(['responsive-topbar.js'], $extraJsFiles);
        return array_merge(
            $responsiveAssets->getJsUrls('horde', $jsFiles),
            $responsiveAssets->getJsUrls($app, ['responsive.js'])
        );
    }

    /**
     * Build application URL using PSR-7 UriFactory
     *
     * Creates properly encoded URLs with query parameters.
     * Uses UriFactory from dependency injection.
     *
     * @param string $path Path relative to app webroot (e.g., 'responsive/task/123')
     * @param array $params Optional query parameters
     * @param ServerRequestInterface|null $request Current request (optional;
     *        used to resolve the registry from request attributes)
     *
     * @return string Full URL string
     */
    protected function buildUrl(
        string $path,
        array $params = [],
        ?ServerRequestInterface $request = null,
    ): string {
        $registry = $this->resolveRegistry($request);
        $app = $request?->getAttribute('app') ?? $registry->getApp();
        $uriFactory = $this->getUriFactory();

        $webroot = $registry->get('webroot', $app);
        $uri = $uriFactory->createUri($webroot . '/' . ltrim($path, '/'));

        if (!empty($params)) {
            $uri = $uri->withQuery(http_build_query($params));
        }

        return (string) $uri;
    }

    /**
     * Create redirect response
     *
     * Helper for creating 302 redirect responses.
     *
     * @param string $url URL to redirect to
     * @param string $message Optional notification message
     * @param string $messageType Message type ('horde.success', 'horde.error', etc.)
     *
     * @return ResponseInterface HTTP 302 redirect response
     */
    protected function redirectTo(
        string $url,
        string $message = '',
        string $messageType = 'horde.error'
    ): ResponseInterface {
        global $notification;

        $responseFactory = $this->getResponseFactory();

        if ($message) {
            $notification->push($message, $messageType);
        }

        return $responseFactory->createResponse(302)
            ->withHeader('Location', $url);
    }

    /**
     * Create file download response
     *
     * Helper for creating file download responses with proper headers.
     *
     * @param string $content File content
     * @param string $filename Download filename
     * @param string $mimeType MIME type (default: application/octet-stream)
     *
     * @return ResponseInterface HTTP response with download headers
     */
    protected function downloadFile(
        string $content,
        string $filename,
        string $mimeType = 'application/octet-stream'
    ): ResponseInterface {
        $streamFactory = $this->getStreamFactory();
        $responseFactory = $this->getResponseFactory();

        return $responseFactory->createResponse(200)
            ->withHeader('Content-Type', $mimeType . '; charset=UTF-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withBody($streamFactory->createStream($content));
    }

    /**
     * Create JSON response
     *
     * Helper for creating JSON API responses.
     *
     * @param array $data Data to encode as JSON
     * @param int $status HTTP status code (default: 200)
     *
     * @return ResponseInterface HTTP response with JSON content
     */
    protected function jsonResponse(array $data, int $status = 200): ResponseInterface
    {
        $streamFactory = $this->getStreamFactory();
        $responseFactory = $this->getResponseFactory();

        $json = json_encode($data, JSON_THROW_ON_ERROR);

        return $responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=UTF-8')
            ->withBody($streamFactory->createStream($json));
    }

    /**
     * Get query parameter with default
     *
     * Helper for safely getting query parameters.
     *
     * @param ServerRequestInterface $request Request object
     * @param string $name Parameter name
     * @param mixed $default Default value if not set
     *
     * @return mixed Parameter value or default
     */
    protected function getQueryParam($request, string $name, $default = null)
    {
        $params = $request->getQueryParams();
        return $params[$name] ?? $default;
    }

    /**
     * Get POST parameter with default
     *
     * Helper for safely getting POST parameters.
     *
     * @param ServerRequestInterface $request Request object
     * @param string $name Parameter name
     * @param mixed $default Default value if not set
     *
     * @return mixed Parameter value or default
     */
    protected function getPostParam($request, string $name, $default = null)
    {
        $body = $request->getParsedBody();
        if (is_array($body)) {
            return $body[$name] ?? $default;
        }
        return $default;
    }

    /**
     * Get route parameter from request attributes
     *
     * Helper for getting route parameters set by the router.
     *
     * @param ServerRequestInterface $request Request object
     * @param string $name Parameter name
     * @param mixed $default Default value if not set
     *
     * @return mixed Parameter value or default
     */
    protected function getRouteParam($request, string $name, $default = null)
    {
        $route = $request->getAttribute('route', []);
        return $route[$name] ?? $default;
    }

    /**
     * Check if request is POST
     *
     * @param ServerRequestInterface $request Request object
     *
     * @return bool True if POST request
     */
    protected function isPost($request): bool
    {
        return $request->getMethod() === 'POST';
    }

    /**
     * Check if request is GET
     *
     * @param ServerRequestInterface $request Request object
     *
     * @return bool True if GET request
     */
    protected function isGet($request): bool
    {
        return $request->getMethod() === 'GET';
    }
}
