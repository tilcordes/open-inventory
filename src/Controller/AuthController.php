<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Mail\MailException;
use OpenInventory\Repository\UserRepository;
use OpenInventory\Support\Clock;
use OpenInventory\Support\Logger;
use OpenInventory\Support\Passwords;
use OpenInventory\Support\RateLimiter;

final class AuthController extends Controller
{
    private const RESET_TOKEN_MINUTES = 60;

    public function loginForm(Request $request): Response
    {
        return $this->render('auth/login', ['email' => '', 'error' => null], 200, 'layouts/guest');
    }

    public function login(Request $request): Response
    {
        $email = UserRepository::normalizeEmail($request->input('email'));
        $password = $request->input('password');
        $limiter = new RateLimiter($this->db);
        $maxAttempts = max(1, $this->app->config->int('security.login_max_attempts', 5));
        $lockMinutes = max(1, $this->app->config->int('security.login_lockout_minutes', 15));
        $emailKey = RateLimiter::key('email|' . $email);
        $ipKey = RateLimiter::key('ip|' . $request->ip());

        if ($limiter->tooMany('login', $emailKey, $maxAttempts, $lockMinutes * 60)
            || $limiter->tooMany('login', $ipKey, $maxAttempts * 6, $lockMinutes * 60)) {
            return $this->loginError($email, $this->t('auth.too_many_attempts', ['minutes' => $lockMinutes]));
        }

        $users = new UserRepository($this->db);
        $user = $email === '' ? null : $users->findByEmail($email);
        if ($user === null) {
            Passwords::verifyDummy($password);
        }
        $valid = $user !== null && Passwords::verify($password, (string) $user['password_hash']) && (int) $user['is_active'] === 1;

        if (!$valid) {
            $limiter->hit('login', $emailKey);
            $limiter->hit('login', $ipKey);
            if ($user !== null) {
                (new \OpenInventory\Support\AuditLog($this->db))->record((int) $user['id'], (string) $user['name'], 'auth.login_failed', [], $request->ip());
            }

            return $this->loginError($email, $this->t('auth.invalid_credentials'));
        }

        $limiter->clear('login', $emailKey);
        if (Passwords::needsRehash((string) $user['password_hash'])) {
            $users->update((int) $user['id'], ['password_hash' => Passwords::hash($password)]);
        }
        $users->touchLogin((int) $user['id']);
        $this->auth->login($user);
        $this->app->rememberTheme((string) ($user['theme'] ?? 'system'));

        $intended = $this->session->pull('intended');
        if (is_string($intended) && preg_match('#^/[A-Za-z0-9/_-]*$#', $intended) === 1 && !str_starts_with($intended, '//')) {
            return $this->redirect($intended);
        }

        return $this->redirect('/');
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        return $this->redirect('/login');
    }

    public function forgotForm(Request $request): Response
    {
        return $this->render('auth/forgot', ['sent' => false, 'email' => ''], 200, 'layouts/guest');
    }

    public function forgot(Request $request): Response
    {
        $email = UserRepository::normalizeEmail($request->input('email'));
        $limiter = new RateLimiter($this->db);
        $emailKey = RateLimiter::key('reset-email|' . $email);
        $ipKey = RateLimiter::key('reset-ip|' . $request->ip());

        // The response is identical whether or not the account exists.
        if ($email !== '' && !$limiter->tooMany('reset', $emailKey, 3, 3600) && !$limiter->tooMany('reset', $ipKey, 10, 3600)) {
            $limiter->hit('reset', $emailKey);
            $limiter->hit('reset', $ipKey);
            $user = (new UserRepository($this->db))->findByEmail($email);
            if ($user !== null && (int) $user['is_active'] === 1 && $this->app->hasAbsoluteUrl()) {
                $this->sendResetLink($user);
            }
        }

        return $this->render('auth/forgot', ['sent' => true, 'email' => ''], 200, 'layouts/guest');
    }

    /** @param array<string,string> $params */
    public function resetForm(Request $request, array $params): Response
    {
        $reset = $this->findReset($params['token'] ?? '');

        return $this->render('auth/reset', [
            'valid' => $reset !== null,
            'token' => $params['token'] ?? '',
            'errors' => [],
            'minLength' => $this->minLength(),
        ], $reset === null ? 404 : 200, 'layouts/guest');
    }

    /** @param array<string,string> $params */
    public function reset(Request $request, array $params): Response
    {
        $token = $params['token'] ?? '';
        $reset = $this->findReset($token);
        if ($reset === null) {
            return $this->render('auth/reset', ['valid' => false, 'token' => '', 'errors' => [], 'minLength' => $this->minLength()], 404, 'layouts/guest');
        }
        $users = new UserRepository($this->db);
        $user = $users->find((int) $reset['user_id']);
        if ($user === null || (int) $user['is_active'] !== 1) {
            return $this->render('auth/reset', ['valid' => false, 'token' => '', 'errors' => [], 'minLength' => $this->minLength()], 404, 'layouts/guest');
        }

        $errors = $this->validateNewPassword($request, (string) $user['email']);
        if ($errors !== []) {
            return $this->render('auth/reset', ['valid' => true, 'token' => $token, 'errors' => $errors, 'minLength' => $this->minLength()], 422, 'layouts/guest');
        }

        $users->update((int) $user['id'], ['password_hash' => Passwords::hash($request->input('password')), 'must_change_password' => 0]);
        $users->bumpSessionVersion((int) $user['id']);
        $this->db->execute('DELETE FROM password_resets WHERE user_id = ?', [(int) $user['id']]);
        (new \OpenInventory\Support\AuditLog($this->db))->record((int) $user['id'], (string) $user['name'], 'auth.password_reset', [], $request->ip());
        $this->flash('success', $this->t('password.reset_done'));

        return $this->redirect('/login');
    }

    public function changeForm(Request $request): Response
    {
        return $this->render('auth/change', [
            'errors' => [],
            'forced' => $this->auth->mustChangePassword(),
            'minLength' => $this->minLength(),
        ], 200, $this->auth->mustChangePassword() ? 'layouts/guest' : 'layouts/app');
    }

    public function change(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return $this->redirect('/login');
        }
        $forced = $this->auth->mustChangePassword();
        $errors = [];
        if (!Passwords::verify($request->input('current_password'), (string) $user['password_hash'])) {
            $errors['current_password'] = $this->t('password.current_wrong');
        }
        $errors += $this->validateNewPassword($request, (string) $user['email']);
        if ($errors === [] && hash_equals($request->input('current_password'), $request->input('password'))) {
            $errors['password'] = $this->t('password.same_as_current');
        }
        if ($errors !== []) {
            return $this->render('auth/change', ['errors' => $errors, 'forced' => $forced, 'minLength' => $this->minLength()], 422, $forced ? 'layouts/guest' : 'layouts/app');
        }

        $users = new UserRepository($this->db);
        $users->update((int) $user['id'], ['password_hash' => Passwords::hash($request->input('password')), 'must_change_password' => 0]);
        $version = $users->bumpSessionVersion((int) $user['id']);
        $this->auth->refreshSessionVersion($version);
        $this->logAction('auth.password_changed');
        $this->flash('success', $this->t('password.changed'));

        return $this->redirect('/');
    }

    /** @return array<string,string> */
    private function validateNewPassword(Request $request, string $email): array
    {
        $password = $request->input('password');
        $error = Passwords::validate($password, $this->minLength(), $email);
        if ($error !== null) {
            return ['password' => $this->t($error, ['min' => $this->minLength()])];
        }
        if (!hash_equals($password, $request->input('password_confirmation'))) {
            return ['password_confirmation' => $this->t('password.mismatch')];
        }

        return [];
    }

    /** @param array<string,mixed> $user */
    private function sendResetLink(array $user): void
    {
        $token = bin2hex(random_bytes(32));
        $this->db->execute('DELETE FROM password_resets WHERE user_id = ? OR expires_at < ?', [(int) $user['id'], Clock::now()]);
        $this->db->insert('password_resets', [
            'user_id' => (int) $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => Clock::inMinutes(self::RESET_TOKEN_MINUTES),
            'created_at' => Clock::now(),
        ]);
        try {
            $this->app->mailer()->send(
                (string) $user['email'],
                (string) $user['name'],
                $this->t('mail.reset.subject', ['app' => $this->app->brandName()]),
                $this->t('mail.reset.body', [
                    'name' => (string) $user['name'],
                    'app' => $this->app->brandName(),
                    'link' => $this->app->absoluteUrl('/password/reset/' . $token),
                    'minutes' => self::RESET_TOKEN_MINUTES,
                ])
            );
        } catch (MailException $e) {
            Logger::error('Password reset e-mail could not be sent: ' . $e->getMessage());
        }
    }

    /** @return array<string,mixed>|null */
    private function findReset(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }

        return $this->db->fetch(
            'SELECT * FROM password_resets WHERE token_hash = ? AND expires_at >= ?',
            [hash('sha256', $token), Clock::now()]
        );
    }

    private function loginError(string $email, string $message): Response
    {
        return $this->render('auth/login', ['email' => $email, 'error' => $message], 422, 'layouts/guest');
    }

    private function minLength(): int
    {
        return max(8, $this->app->config->int('security.password_min_length', 10));
    }
}
