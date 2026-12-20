<?php

declare(strict_types=1);

namespace OpenInventory;

use DateTimeZone;
use OpenInventory\Http\HttpException;
use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Mail\Mailer;
use OpenInventory\Repository\UserRepository;
use OpenInventory\Support\Logger;
use RuntimeException;
use Throwable;

final class App
{
    public const VERSION = '1.0.0';

    /** Colour schemes: follow the device setting, always light, always dark. */
    public const THEMES = ['system', 'light', 'dark'];

    public const THEME_COOKIE = 'oi_theme';

    private const STORAGE_DIRECTORIES = ['database', 'sessions', 'uploads', 'logs'];

    private static ?self $instance = null;

    public Request $request;
    public Database $db;
    public Settings $settings;
    public I18n $i18n;
    public Session $session;
    public Auth $auth;
    public View $view;
    public string $basePath = '';

    private ?DateTimeZone $timezone = null;

    private bool $hasUsers = false;

    private function __construct(public readonly Config $config)
    {
    }

    public static function create(?Config $config = null): self
    {
        self::$instance = new self($config ?? Config::load());

        return self::$instance;
    }

    public static function get(): self
    {
        if (self::$instance === null) {
            throw new RuntimeException('The application has not been created.');
        }

        return self::$instance;
    }

    public function run(): void
    {
        $this->configureRuntime();
        try {
            $this->request = Request::fromGlobals((array) $this->config->get('app.trusted_proxies', []));
            $this->basePath = $this->detectBasePath();
            $this->request->applyBasePath($this->basePath);
            $response = $this->handle();
        } catch (Throwable $e) {
            $response = $this->handleException($e);
        }
        $this->applyDefaultHeaders($response);
        $response->send(($this->request->method ?? 'GET') !== 'HEAD');
    }

    /**
     * Initialises database, settings and translations without HTTP handling.
     * Used by the command line tool.
     */
    public function bootServices(): void
    {
        $this->ensureStorage();
        Logger::init($this->config->storagePath('logs'));
        $this->db = Database::connect($this->config->section('database'));
        (new Migrator($this->db, OI_ROOT . '/migrations'))->migrateIfNeeded();
        $this->settings = new Settings($this->db);
        $default = $this->config->string('app.language', 'en');
        $this->i18n = new I18n(OI_ROOT . '/lang', $this->settings->get(Settings::LANGUAGE, $default));
        $this->session = new Session();
    }

    private function configureRuntime(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', $this->config->bool('app.debug') ? '1' : '0');
        ini_set('zend.exception_ignore_args', '1');
        ini_set('default_charset', 'UTF-8');
        date_default_timezone_set('UTC');
        mb_internal_encoding('UTF-8');
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }
    }

    private function handle(): Response
    {
        $this->bootServices();

        $users = new UserRepository($this->db);
        $this->hasUsers = $users->exists();
        if (!$this->hasUsers && $this->request->query('lang') !== '') {
            $this->i18n = new I18n(OI_ROOT . '/lang', $this->request->query('lang'));
        } elseif (!$this->hasUsers && !$this->settings->has(Settings::LANGUAGE)) {
            $this->i18n = new I18n(OI_ROOT . '/lang', I18n::negotiate($this->request->header('Accept-Language'), $this->config->string('app.language', 'en')));
        }

        $this->view = new View(OI_ROOT . '/views');
        $idle = $this->config->int('security.session_idle_timeout', 7200);
        $this->session->start(
            $this->config->storagePath('sessions'),
            $this->request->isSecure(),
            $this->basePath === '' ? '/' : $this->basePath . '/',
            $idle
        );
        $this->auth = new Auth($users, $this->session, $idle);
        $this->auth->loadUser();
        if ($this->auth->sessionExpired()) {
            $this->session->flash('info', $this->i18n->t('auth.session_expired'));
        }

        $match = Routes::router()->match($this->request->method, $this->request->path);
        if ($match['status'] !== 200 || !isset($match['route'], $match['params'])) {
            throw new HttpException($match['status']);
        }
        $route = $match['route'];
        $options = $route['options'];

        if (!$this->hasUsers && !$options['setup'] && !$options['always']) {
            return Response::redirect($this->url('/setup'));
        }
        if ($this->hasUsers && $options['setup']) {
            return Response::redirect($this->url('/'));
        }
        if ($options['guest'] && $this->auth->check()) {
            return Response::redirect($this->url('/'));
        }
        if ($options['auth'] && !$this->auth->check()) {
            if ($this->request->method === 'GET' && $this->request->path !== '/') {
                $this->session->set('intended', $this->request->path);
            }

            return Response::redirect($this->url('/login'));
        }
        if ($options['auth'] && $this->auth->mustChangePassword() && !$options['password_change']) {
            return Response::redirect($this->url('/password/change'));
        }
        if ($this->request->isPost()) {
            if ($this->request->post === [] && (int) ($this->request->server['CONTENT_LENGTH'] ?? 0) > 0) {
                throw new HttpException(413);
            }
            if (!$this->session->isValidCsrfToken($this->request->post['_token'] ?? null)) {
                throw new HttpException(419);
            }
        }
        if ($options['permissions'] !== [] && !$this->auth->canAny(...$options['permissions'])) {
            throw new HttpException(403);
        }

        $controller = new $route['controller']($this);
        $response = $controller->{$route['action']}($this->request, $match['params']);
        if (!$response instanceof Response) {
            throw new RuntimeException('Controller did not return a response.');
        }

        return $response;
    }

    private function handleException(Throwable $e): Response
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        if ($e instanceof ConfigurationException && $e->detail !== '') {
            Logger::error($e->getMessage() . ' ' . $e->detail);
        } elseif ($status >= 500) {
            Logger::exception($e);
        }
        $debug = $this->config->bool('app.debug');

        try {
            if (isset($this->view, $this->i18n, $this->auth)) {
                $html = $this->view->render('errors/error', [
                    'status' => $status,
                    'message' => $e instanceof HttpException ? $e->getMessage() : '',
                    'debug' => $debug && !$e instanceof HttpException ? (string) $e : '',
                ], $this->auth->check() ? 'layouts/app' : 'layouts/guest');

                return Response::html($html, $status);
            }
        } catch (Throwable $inner) {
            Logger::exception($inner);
        }

        $title = $status === 404 ? 'Not found' : ($status === 403 ? 'Forbidden' : 'Error');
        $detail = $debug ? '<pre>' . htmlspecialchars((string) $e, ENT_QUOTES, 'UTF-8') . '</pre>' : '';
        if ($e instanceof ConfigurationException) {
            $detail = '<p>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>' . $detail;
        }

        return Response::html(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . $title . '</title></head>'
            . '<body><h1>' . $status . ' ' . $title . '</h1>' . $detail . '</body></html>',
            $status
        );
    }

    private function applyDefaultHeaders(Response $response): void
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
                . "font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'",
        ];
        if (isset($this->request) && $this->request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        if (!$response->hasHeader('Cache-Control')) {
            $headers['Cache-Control'] = 'no-store, private';
        }
        foreach ($headers as $name => $value) {
            if (!$response->hasHeader($name)) {
                $response->withHeader($name, $value);
            }
        }
    }

    private function ensureStorage(): void
    {
        $base = $this->config->storagePath();
        foreach (self::STORAGE_DIRECTORIES as $dir) {
            $path = $base . '/' . $dir;
            if (!is_dir($path) && !@mkdir($path, 0770, true) && !is_dir($path)) {
                throw new ConfigurationException('The storage directory is missing and could not be created. Please check the permissions of "storage".');
            }
            if (!is_writable($path)) {
                throw new ConfigurationException('The storage directory is not writable by the web server. Please check the permissions of "storage".');
            }
        }
    }

    private function detectBasePath(): string
    {
        $configured = trim($this->config->string('app.base_path'));
        if ($configured !== '') {
            return rtrim('/' . trim($configured, '/'), '/');
        }
        $script = str_replace('\\', '/', (string) ($this->request->server['SCRIPT_NAME'] ?? ''));
        $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
        if ($dir === '.' || $script === '') {
            $dir = '';
        }
        $path = $this->request->uriPath;
        if ($dir !== '' && !str_starts_with($path . '/', $dir . '/') && str_ends_with($dir, '/public')) {
            // Document root points to the project root and requests are rewritten into "public".
            $dir = substr($dir, 0, -strlen('/public'));
        }

        return $dir;
    }

    /** @param array<string,string|int> $query */
    public function url(string $path = '/', array $query = []): string
    {
        $path = '/' . ltrim($path, '/');
        $prefix = $this->basePath . ($this->config->bool('app.url_rewrite', true) ? '' : '/index.php');
        $url = $prefix . ($path === '/' && $prefix !== '' ? '/' : $path);
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        return $url;
    }

    public function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $file = OI_ROOT . '/public/' . $path;
        $version = is_file($file) ? substr(md5((string) filemtime($file) . self::VERSION), 0, 8) : self::VERSION;

        return $this->basePath . '/' . $path . '?v=' . $version;
    }

    /** Absolute URL for links in e-mails. Never derived from the Host header of a request. */
    public function absoluteUrl(string $path): string
    {
        $base = rtrim($this->config->string('app.url'), '/');
        if ($base === '') {
            $base = rtrim($this->settings->get(Settings::APP_URL), '/');
        }
        $path = '/' . ltrim($path, '/');
        if (!$this->config->bool('app.url_rewrite', true)) {
            $path = '/index.php' . $path;
        }

        return $base . $path;
    }

    public function hasAbsoluteUrl(): bool
    {
        return $this->config->string('app.url') !== '' || $this->settings->has(Settings::APP_URL);
    }

    public function mailer(): Mailer
    {
        $host = (string) parse_url($this->absoluteUrl('/'), PHP_URL_HOST);

        return new Mailer($this->config->section('mail'), $this->config->storagePath('logs'), $host);
    }

    /** Text shown as product name: the company name if configured. */
    public function brandName(): string
    {
        $company = $this->settings->companyName();

        return $company !== '' ? $company : 'Open Inventory';
    }

    public function timezone(): DateTimeZone
    {
        if ($this->timezone === null) {
            try {
                $this->timezone = new DateTimeZone($this->config->string('app.timezone', 'UTC'));
            } catch (Throwable) {
                $this->timezone = new DateTimeZone('UTC');
            }
        }

        return $this->timezone;
    }

    public function hasUsers(): bool
    {
        return $this->hasUsers;
    }

    /**
     * Colour scheme for the current page: the preference of the signed-in
     * user, otherwise the one remembered on this device.
     */
    public function theme(): string
    {
        $candidates = [];
        if (isset($this->auth) && $this->auth->check()) {
            $candidates[] = (string) ($this->auth->user()['theme'] ?? '');
        }
        if (isset($this->request)) {
            $candidates[] = $this->request->cookie(self::THEME_COOKIE);
        }
        foreach ($candidates as $theme) {
            if (in_array($theme, self::THEMES, true)) {
                return $theme;
            }
        }

        return 'system';
    }

    /** Remembers the colour scheme on this device, e.g. for the login page. */
    public function rememberTheme(string $theme): void
    {
        if (!in_array($theme, self::THEMES, true) || headers_sent() || PHP_SAPI === 'cli') {
            return;
        }
        setcookie(self::THEME_COOKIE, $theme, [
            'expires' => time() + 365 * 86400,
            'path' => $this->basePath === '' ? '/' : $this->basePath . '/',
            'domain' => '',
            'secure' => isset($this->request) && $this->request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
