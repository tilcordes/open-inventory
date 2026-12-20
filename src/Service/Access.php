<?php

declare(strict_types=1);

namespace OpenInventory\Service;

use OpenInventory\Auth;
use OpenInventory\Permissions as P;

/**
 * Central place for permission decisions that depend on the object.
 */
final class Access
{
    public function __construct(private Auth $auth)
    {
    }

    public function canView(Owner $owner): bool
    {
        if ($owner->isTemplate()) {
            return $this->auth->canAny(P::TEMPLATES, P::PRICES, P::INVENTORY_MANAGE);
        }
        if ($owner->isInProgress()) {
            return $this->auth->canAny(P::INVENTORY_VIEW, P::INVENTORY_MANAGE, P::PRICES);
        }

        return $this->auth->can(P::INVENTORY_HISTORY);
    }

    /** Lists and items (names, units, order) may be changed. */
    public function canEditStructure(Owner $owner): bool
    {
        if ($owner->isTemplate()) {
            return $this->auth->can(P::TEMPLATES);
        }

        return $owner->isInProgress() && $this->auth->can(P::INVENTORY_MANAGE);
    }

    public function canEditPrices(Owner $owner): bool
    {
        return $this->auth->can(P::PRICES) && ($owner->isTemplate() || $owner->isInProgress());
    }

    /** Counted quantities may be changed by an administrator. */
    public function canEditQuantities(Owner $owner): bool
    {
        return $owner->isInProgress() && $this->auth->can(P::INVENTORY_MANAGE);
    }

    public function canExport(Owner $owner): bool
    {
        return $this->auth->can(P::EXPORT) && $this->canView($owner);
    }

    public function canViewInventories(): bool
    {
        return $this->auth->canAny(P::INVENTORY_VIEW, P::INVENTORY_HISTORY, P::INVENTORY_MANAGE, P::PRICES);
    }
}
