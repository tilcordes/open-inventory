<?php
/**
 * @var list<array<string,mixed>> $users
 * @var array<int,list<string>> $permissions
 * @var bool $canCreate
 */

use OpenInventory\Permissions as P;

$this->setTitle(t('user.title'));
$all = count(P::ALL);
?>
<div class="page-header">
    <h1><?= e(t('user.title')) ?></h1>
    <?php if ($canCreate): ?>
        <div class="actions"><a class="btn btn-primary" href="<?= e(url('/users/new')) ?>"><?= e(t('user.new')) ?></a></div>
    <?php endif; ?>
</div>

<div class="table-wrap card">
    <table class="table">
        <thead><tr>
            <th><?= e(t('user.name')) ?></th>
            <th><?= e(t('user.email')) ?></th>
            <th><?= e(t('user.rights')) ?></th>
            <th><?= e(t('user.status')) ?></th>
            <th><?= e(t('user.last_login')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($users as $user):
            $userPermissions = $permissions[(int) $user['id']] ?? [];
        ?>
            <tr>
                <td><a href="<?= e(url('/users/' . (int) $user['id'] . '/edit')) ?>"><strong><?= e((string) $user['name']) ?></strong></a></td>
                <td><?= e((string) $user['email']) ?></td>
                <td>
                    <?php if (count($userPermissions) === $all): ?>
                        <span class="badge badge-template"><?= e(t('user.role_admin')) ?></span>
                    <?php elseif ($userPermissions === []): ?>
                        <span class="muted"><?= e(t('user.role_counter')) ?></span>
                    <?php else: ?>
                        <span class="small"><?= e(implode(', ', array_map(static fn (string $p): string => t('permission.' . $p), $userPermissions))) ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ((int) $user['is_active'] !== 1): ?>
                        <span class="badge badge-warning"><?= e(t('user.inactive')) ?></span>
                    <?php elseif ((int) $user['must_change_password'] === 1): ?>
                        <span class="badge badge-info"><?= e(t('user.pending')) ?></span>
                    <?php else: ?>
                        <span class="badge badge-done"><?= e(t('user.active')) ?></span>
                    <?php endif; ?>
                </td>
                <td class="nowrap"><?= e($user['last_login_at'] !== null ? fmt_datetime($user['last_login_at']) : '–') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
