<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\I18n;
use OpenInventory\Permissions;
use OpenInventory\Repository\UserRepository;
use OpenInventory\Settings;
use OpenInventory\Support\Logger;
use OpenInventory\Support\Passwords;
use OpenInventory\Support\RateLimiter;

/**
 * First-run setup: creates the first administrator. Protected by a setup key
 * that is written to the storage directory, so only someone with access to
 * the server can complete the installation.
 */
final class SetupController extends Controller
{
    public function show(Request $request): Response
    {
        $this->ensureSetupKey();

        return $this->form([], [
            'language' => $this->app->i18n->language(),
            'currency_symbol' => '€',
            'currency_code' => 'EUR',
        ]);
    }

    public function store(Request $request): Response
    {
        $limiter = new RateLimiter($this->db);
        $ipKey = RateLimiter::key('setup|' . $request->ip());
        if ($limiter->tooMany('setup', $ipKey, 10, 900)) {
            return $this->form(['setup_key' => $this->t('auth.too_many_attempts', ['minutes' => 15])], $request->post);
        }

        $errors = [];
        $key = $this->ensureSetupKey();
        if (!hash_equals($key, trim($request->input('setup_key')))) {
            $limiter->hit('setup', $ipKey);
            $errors['setup_key'] = $this->t('setup.invalid_key');
        }

        $language = $request->input('language');
        if (!isset(I18n::LANGUAGES[$language])) {
            $language = 'en';
        }
        $company = self::clean($request->input('company_name'), 190);
        $name = self::clean($request->input('name'), 190);
        $email = UserRepository::normalizeEmail($request->input('email'));
        $password = $request->input('password');
        $symbol = self::clean($request->input('currency_symbol'), 10);
        $code = strtoupper(self::clean($request->input('currency_code'), 3));

        if ($name === '') {
            $errors['name'] = $this->t('validation.required');
        }
        if (!UserRepository::isValidEmail($email)) {
            $errors['email'] = $this->t('validation.email');
        }
        $passwordError = Passwords::validate($password, $this->app->config->int('security.password_min_length', 10), $email);
        if ($passwordError !== null) {
            $errors['password'] = $this->t($passwordError, ['min' => $this->app->config->int('security.password_min_length', 10)]);
        } elseif (!hash_equals($password, $request->input('password_confirmation'))) {
            $errors['password_confirmation'] = $this->t('password.mismatch');
        }
        if ($code !== '' && preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            $errors['currency_code'] = $this->t('validation.currency_code');
        }

        if ($errors !== []) {
            return $this->form($errors, $request->post);
        }

        $users = new UserRepository($this->db);
        if ($users->exists()) {
            return $this->redirect('/login');
        }
        $id = $users->create($name, $email, Passwords::hash($password), false, Permissions::ALL);

        $settings = $this->app->settings;
        $settings->set(Settings::LANGUAGE, $language);
        $settings->set(Settings::COMPANY_NAME, $company);
        $settings->set(Settings::CURRENCY_SYMBOL, $symbol !== '' ? $symbol : '€');
        $settings->set(Settings::CURRENCY_CODE, $code !== '' ? $code : 'EUR');
        if ($this->app->config->string('app.url') === '') {
            $scheme = $request->isSecure() ? 'https' : 'http';
            $settings->set(Settings::APP_URL, $scheme . '://' . $request->host() . $this->app->basePath);
        }

        @unlink($this->keyFile());

        $user = $users->find($id);
        if ($user !== null) {
            $this->auth->login($user);
            $this->logAction('setup.completed', ['user' => $email]);
        }
        $this->flash('success', $this->t('setup.done'));

        return $this->redirect('/');
    }

    /**
     * @param array<string,string> $errors
     * @param array<string,mixed> $old
     */
    private function form(array $errors, array $old): Response
    {
        return $this->render('setup/form', [
            'errors' => $errors,
            'old' => $old,
            'keyLocation' => 'storage/setup-key.txt',
            'minLength' => $this->app->config->int('security.password_min_length', 10),
        ], $errors === [] ? 200 : 422, 'layouts/guest');
    }

    private function keyFile(): string
    {
        return $this->app->config->storagePath('setup-key.txt');
    }

    private function ensureSetupKey(): string
    {
        $file = $this->keyFile();
        if (is_file($file)) {
            $key = trim((string) file_get_contents($file));
            if (preg_match('/^[a-f0-9]{32}$/', $key) === 1) {
                return $key;
            }
        }
        $key = bin2hex(random_bytes(16));
        $previous = umask(0077);
        $written = @file_put_contents($file, $key . PHP_EOL, LOCK_EX);
        umask($previous);
        if ($written === false) {
            throw new \OpenInventory\ConfigurationException('The setup key could not be written. Please check the permissions of the storage directory.');
        }
        @chmod($file, 0600);
        Logger::warning('A setup key was generated. It is stored in storage/setup-key.txt.');
        error_log('Open Inventory setup key: ' . $key);

        return $key;
    }
}
