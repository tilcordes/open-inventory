<?php

declare(strict_types=1);

namespace OpenInventory;

/**
 * Administrative rights. Every signed-in user may count; all other features
 * require one of these permissions.
 */
final class Permissions
{
    /** Create and edit templates (top-lists and their items). */
    public const TEMPLATES = 'templates';

    /** View inventories that are in progress. */
    public const INVENTORY_VIEW = 'inventory_view';

    /** View completed inventories. */
    public const INVENTORY_HISTORY = 'inventory_history';

    /** Start, edit, complete, reopen and delete inventories. */
    public const INVENTORY_MANAGE = 'inventory_manage';

    /** Set prices in templates and inventories in progress. */
    public const PRICES = 'prices';

    /** Export inventories and templates. */
    public const EXPORT = 'export';

    /** Create, edit and remove users. */
    public const USERS = 'users';

    /** Grant and revoke rights of other users. */
    public const RIGHTS = 'rights';

    /** Branding, language and other settings. */
    public const SETTINGS = 'settings';

    public const ALL = [
        self::TEMPLATES,
        self::INVENTORY_VIEW,
        self::INVENTORY_HISTORY,
        self::INVENTORY_MANAGE,
        self::PRICES,
        self::EXPORT,
        self::USERS,
        self::RIGHTS,
        self::SETTINGS,
    ];

    /**
     * @param array<mixed> $input
     * @return list<string>
     */
    public static function sanitize(array $input): array
    {
        $valid = [];
        foreach ($input as $value) {
            if (is_string($value) && in_array($value, self::ALL, true)) {
                $valid[$value] = true;
            }
        }

        return array_values(array_filter(self::ALL, static fn (string $p): bool => isset($valid[$p])));
    }

    /**
     * True if every permission of $target is also held by $actor.
     *
     * @param list<string> $actor
     * @param list<string> $target
     */
    public static function covers(array $actor, array $target): bool
    {
        return array_diff($target, $actor) === [];
    }
}
