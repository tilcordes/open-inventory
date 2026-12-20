<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\I18n;
use OpenInventory\Mail\MailException;
use OpenInventory\Service\Logo;
use OpenInventory\Settings;
use OpenInventory\Support\AuditLog;

final class SettingsController extends Controller
{
    private const AUDIT_PAGE_SIZE = 100;

    public function show(Request $request): Response
    {
        return $this->form($this->currentValues(), []);
    }

    public function update(Request $request): Response
    {
        $errors = [];
        $language = $request->input('language');
        if (!isset(I18n::LANGUAGES[$language])) {
            $errors['language'] = $this->t('validation.invalid');
        }
        $company = self::clean($request->input('company_name'), 190);
        $symbol = self::clean($request->input('currency_symbol'), 10);
        $code = strtoupper(self::clean($request->input('currency_code'), 3));
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            $errors['currency_code'] = $this->t('validation.currency_code');
        }
        $appUrl = rtrim(trim($request->input('app_url')), '/');
        $urlEditable = $this->app->config->string('app.url') === '';
        if ($urlEditable && $appUrl !== '' && !self::isValidUrl($appUrl)) {
            $errors['app_url'] = $this->t('validation.url');
        }
        if ($errors !== []) {
            return $this->form($request->post, $errors, 422);
        }

        $settings = $this->app->settings;
        $settings->set(Settings::COMPANY_NAME, $company);
        $settings->set(Settings::LANGUAGE, $language);
        $settings->set(Settings::CURRENCY_SYMBOL, $symbol);
        $settings->set(Settings::CURRENCY_CODE, $code);
        if ($urlEditable) {
            $settings->set(Settings::APP_URL, $appUrl === '' ? null : $appUrl);
        }
        $this->logAction('settings.updated', ['company_name' => $company, 'language' => $language, 'currency' => $code]);
        $this->app->i18n = new I18n(OI_ROOT . '/lang', $language);
        $this->flash('success', $this->t('common.saved'));

        return $this->redirect('/settings');
    }

    public function uploadLogo(Request $request): Response
    {
        $file = $request->file('logo');
        if ($file === null || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $error = $file !== null && in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'logo.error_size' : 'logo.error_upload';
            $this->flash('error', $this->t($error));

            return $this->redirect('/settings');
        }
        $error = $this->logo()->store($file['tmp_name']);
        if ($error !== null) {
            $this->flash('error', $this->t($error));
        } else {
            $this->logAction('settings.logo_uploaded');
            $this->flash('success', $this->t('logo.uploaded'));
        }

        return $this->redirect('/settings');
    }

    public function deleteLogo(Request $request): Response
    {
        $this->logo()->delete();
        $this->logAction('settings.logo_deleted');
        $this->flash('success', $this->t('logo.deleted'));

        return $this->redirect('/settings');
    }

    public function logoExports(Request $request): Response
    {
        $enabled = $request->checked('logo_on_exports');
        $this->app->settings->set(Settings::LOGO_ON_EXPORTS, $enabled ? '1' : '0');
        $this->logAction('settings.logo_exports', ['logo_on_exports' => $enabled]);
        $this->flash('success', $this->t($enabled ? 'logo.exports_enabled' : 'logo.exports_disabled'));

        return $this->redirect('/settings');
    }

    public function testMail(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return $this->redirect('/login');
        }
        try {
            $this->app->mailer()->send(
                (string) $user['email'],
                (string) $user['name'],
                $this->t('mail.test.subject', ['app' => $this->app->brandName()]),
                $this->t('mail.test.body', ['name' => (string) $user['name'], 'app' => $this->app->brandName()])
            );
            $this->flash('success', $this->t('settings.mail_test_sent', ['email' => (string) $user['email']]));
        } catch (MailException $e) {
            $this->flash('error', $this->t('settings.mail_test_failed', ['error' => $e->getMessage()]));
        }

        return $this->redirect('/settings');
    }

    public function audit(Request $request): Response
    {
        $log = new AuditLog($this->db);
        $page = max(1, $request->queryInt('page') ?? 1);
        $total = $log->count();

        return $this->render('settings/audit', [
            'entries' => $log->latest(self::AUDIT_PAGE_SIZE, ($page - 1) * self::AUDIT_PAGE_SIZE),
            'page' => $page,
            'pages' => max(1, (int) ceil($total / self::AUDIT_PAGE_SIZE)),
        ]);
    }

    /** @return array<string,string> */
    private function currentValues(): array
    {
        $settings = $this->app->settings;

        return [
            'company_name' => $settings->companyName(),
            'language' => $this->app->i18n->language(),
            'currency_symbol' => $settings->currencySymbol(),
            'currency_code' => $settings->currencyCode(),
            'app_url' => $this->app->config->string('app.url') !== '' ? $this->app->config->string('app.url') : $settings->get(Settings::APP_URL),
        ];
    }

    /**
     * @param array<string,mixed> $values
     * @param array<string,string> $errors
     */
    private function form(array $values, array $errors, int $status = 200): Response
    {
        $logo = $this->logo();

        return $this->render('settings/show', [
            'values' => $values,
            'errors' => $errors,
            'hasLogo' => $logo->path() !== null,
            'logoVersion' => $logo->version(),
            'logoOnExports' => $this->app->settings->logoOnExports(),
            'gd' => function_exists('imagecreatefromstring'),
            'mail' => $this->app->mailer()->describe(),
            'mailConfigured' => $this->app->mailer()->isConfigured(),
            'urlEditable' => $this->app->config->string('app.url') === '',
            'maxUpload' => Logo::MAX_BYTES,
        ], $status);
    }

    private function logo(): Logo
    {
        return new Logo($this->app->settings, $this->app->config->storagePath('uploads'));
    }

    private static function isValidUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && parse_url($url, PHP_URL_QUERY) === null && parse_url($url, PHP_URL_FRAGMENT) === null;
    }
}
