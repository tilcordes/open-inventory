<?php

declare(strict_types=1);

namespace OpenInventory\Controller;

use OpenInventory\Http\Request;
use OpenInventory\Http\Response;
use OpenInventory\Mail\MailException;
use OpenInventory\Permissions as P;
use OpenInventory\Repository\UserRepository;
use OpenInventory\Support\Logger;
use OpenInventory\Support\Passwords;

/**
 * User administration. Users holding only the "users" right may manage
 * accounts whose rights are a subset of their own; granting and revoking
 * rights requires the "rights" right.
 */
final class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $users = new UserRepository($this->db);

        return $this->render('users/index', [
            'users' => $users->all(),
            'permissions' => $users->permissionsByUser(),
            'canCreate' => $this->auth->can(P::USERS),
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, ['send_mail' => '1'], [], []);
    }

    public function store(Request $request): Response
    {
        $users = new UserRepository($this->db);
        [$name, $email, $errors] = $this->validateAccount($request, null);
        $permissions = $this->auth->can(P::RIGHTS) ? P::sanitize($request->inputArray('permissions')) : [];
        if ($errors !== []) {
            return $this->form(null, $request->post, $errors, $permissions, 422);
        }

        $password = Passwords::generate();
        $id = $users->create($name, $email, Passwords::hash($password), true, $permissions);
        $this->logAction('user.created', ['user' => $id, 'email' => $email, 'permissions' => $permissions]);

        $sent = $request->checked('send_mail') && $this->sendCredentials($email, $name, $password, 'mail.welcome');
        if ($sent) {
            $this->flash('success', $this->t('user.created_mail_sent', ['email' => $email]));
        } else {
            $this->session->set('one_time_password', ['user' => $id, 'password' => $password]);
            $this->flash($request->checked('send_mail') ? 'warning' : 'success', $this->t($request->checked('send_mail') ? 'user.created_mail_failed' : 'user.created', ['email' => $email]));
        }

        return $this->redirect('/users/' . $id . '/edit');
    }

    /** @param array<string,string> $params */
    public function edit(Request $request, array $params): Response
    {
        $target = $this->target($params);
        $users = new UserRepository($this->db);
        $oneTime = $this->session->pull('one_time_password');
        $password = is_array($oneTime) && ($oneTime['user'] ?? null) === (int) $target['id'] ? (string) $oneTime['password'] : null;

        return $this->form($target, $target, [], $users->permissions((int) $target['id']), 200, $password);
    }

    /** @param array<string,string> $params */
    public function update(Request $request, array $params): Response
    {
        $target = $this->target($params);
        $targetId = (int) $target['id'];
        $users = new UserRepository($this->db);
        $currentPermissions = $users->permissions($targetId);
        $isSelf = $targetId === $this->auth->id();
        $canAccount = $this->canEditAccount($currentPermissions);
        $canRights = $this->auth->can(P::RIGHTS);
        if (!$canAccount && !$canRights) {
            $this->deny();
        }

        $fields = [];
        $errors = [];
        if ($canAccount) {
            [$name, $email, $errors] = $this->validateAccount($request, $targetId);
            $fields = ['name' => $name, 'email' => $email];
            $active = $isSelf ? true : $request->checked('is_active');
            $fields['is_active'] = $active ? 1 : 0;
        }
        $permissions = $canRights ? P::sanitize($request->inputArray('permissions')) : $currentPermissions;
        if ($isSelf && in_array(P::RIGHTS, $currentPermissions, true) && !in_array(P::RIGHTS, $permissions, true)) {
            $errors['permissions'] = $this->t('user.error_own_rights');
        }
        $losesRights = in_array(P::RIGHTS, $currentPermissions, true)
            && (!in_array(P::RIGHTS, $permissions, true) || (isset($fields['is_active']) && $fields['is_active'] === 0));
        if ($losesRights && !isset($errors['permissions']) && $users->countActiveWithPermission(P::RIGHTS, $targetId) === 0) {
            $errors['permissions'] = $this->t('user.error_last_admin');
        }
        if ($errors !== []) {
            return $this->form($target, $request->post, $errors, $permissions, 422);
        }

        if ($fields !== []) {
            $users->update($targetId, $fields);
        }
        if ($canRights && $permissions !== $currentPermissions) {
            $users->setPermissions($targetId, $permissions);
        }
        if (isset($fields['is_active']) && $fields['is_active'] === 0 && (int) $target['is_active'] === 1) {
            $users->bumpSessionVersion($targetId);
            $this->db->execute('UPDATE items SET reserved_by = NULL, reserved_until = NULL WHERE reserved_by = ?', [$targetId]);
        }
        $this->logAction('user.updated', ['user' => $targetId, 'fields' => array_keys($fields), 'permissions' => $permissions]);
        $this->flash('success', $this->t('common.saved'));

        return $this->redirect('/users');
    }

    /** @param array<string,string> $params */
    public function delete(Request $request, array $params): Response
    {
        $target = $this->target($params);
        $targetId = (int) $target['id'];
        $users = new UserRepository($this->db);
        $permissions = $users->permissions($targetId);
        if (!$this->canEditAccount($permissions)) {
            $this->deny();
        }
        if ($targetId === $this->auth->id()) {
            $this->flash('error', $this->t('user.error_delete_self'));

            return $this->redirect('/users/' . $targetId . '/edit');
        }
        if (in_array(P::RIGHTS, $permissions, true) && $users->countActiveWithPermission(P::RIGHTS, $targetId) === 0) {
            $this->flash('error', $this->t('user.error_last_admin'));

            return $this->redirect('/users/' . $targetId . '/edit');
        }
        $users->delete($targetId);
        $this->logAction('user.deleted', ['user' => $targetId, 'email' => (string) $target['email']]);
        $this->flash('success', $this->t('user.deleted', ['name' => (string) $target['name']]));

        return $this->redirect('/users');
    }

    /** @param array<string,string> $params */
    public function resetPassword(Request $request, array $params): Response
    {
        $target = $this->target($params);
        $targetId = (int) $target['id'];
        $users = new UserRepository($this->db);
        if (!$this->canEditAccount($users->permissions($targetId)) || $targetId === $this->auth->id()) {
            $this->deny();
        }
        $password = Passwords::generate();
        $users->update($targetId, ['password_hash' => Passwords::hash($password), 'must_change_password' => 1]);
        $users->bumpSessionVersion($targetId);
        $this->logAction('user.password_reset', ['user' => $targetId]);

        if ($this->sendCredentials((string) $target['email'], (string) $target['name'], $password, 'mail.new_password')) {
            $this->flash('success', $this->t('user.password_sent', ['email' => (string) $target['email']]));
        } else {
            $this->session->set('one_time_password', ['user' => $targetId, 'password' => $password]);
            $this->flash('warning', $this->t('user.password_mail_failed'));
        }

        return $this->redirect('/users/' . $targetId . '/edit');
    }

    /** @param list<string> $targetPermissions */
    private function canEditAccount(array $targetPermissions): bool
    {
        return $this->auth->can(P::USERS)
            && ($this->auth->can(P::RIGHTS) || P::covers($this->auth->permissions(), $targetPermissions));
    }

    private function sendCredentials(string $email, string $name, string $password, string $template): bool
    {
        $mailer = $this->app->mailer();
        if (!$mailer->isConfigured() || !$this->app->hasAbsoluteUrl()) {
            return false;
        }
        try {
            $mailer->send($email, $name, $this->t($template . '.subject', ['app' => $this->app->brandName()]), $this->t($template . '.body', [
                'name' => $name,
                'app' => $this->app->brandName(),
                'link' => $this->app->absoluteUrl('/login'),
                'email' => $email,
                'password' => $password,
            ]));

            return true;
        } catch (MailException $e) {
            Logger::error('Credentials e-mail could not be sent: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * @param array<string,string> $params
     * @return array<string,mixed>
     */
    private function target(array $params): array
    {
        $user = (new UserRepository($this->db))->find($this->intParam($params, 'id'));

        return $user ?? $this->notFound();
    }

    /** @return array{0:string,1:string,2:array<string,string>} */
    private function validateAccount(Request $request, ?int $exceptId): array
    {
        $errors = [];
        $name = self::clean($request->input('name'), 190);
        $email = UserRepository::normalizeEmail($request->input('email'));
        if ($name === '') {
            $errors['name'] = $this->t('validation.required');
        }
        if (!UserRepository::isValidEmail($email)) {
            $errors['email'] = $this->t('validation.email');
        } elseif ((new UserRepository($this->db))->emailTaken($email, $exceptId)) {
            $errors['email'] = $this->t('user.error_email_taken');
        }

        return [$name, $email, $errors];
    }

    /**
     * @param array<string,mixed>|null $target
     * @param array<string,mixed> $old
     * @param array<string,string> $errors
     * @param list<string> $permissions
     */
    private function form(?array $target, array $old, array $errors, array $permissions, int $status = 200, ?string $oneTimePassword = null): Response
    {
        $targetPermissions = $target === null ? [] : (new UserRepository($this->db))->permissions((int) $target['id']);

        return $this->render('users/form', [
            'target' => $target,
            'old' => $old,
            'errors' => $errors,
            'permissions' => $permissions,
            'canAccount' => $target === null ? $this->auth->can(P::USERS) : $this->canEditAccount($targetPermissions),
            'canRights' => $this->auth->can(P::RIGHTS),
            'isSelf' => $target !== null && (int) $target['id'] === $this->auth->id(),
            'oneTimePassword' => $oneTimePassword,
            'mailConfigured' => $this->app->mailer()->isConfigured() && $this->app->hasAbsoluteUrl(),
        ], $status);
    }
}
