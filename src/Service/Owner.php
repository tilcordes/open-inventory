<?php

declare(strict_types=1);

namespace OpenInventory\Service;

/**
 * The container of lists: either a template or an inventory.
 */
final class Owner
{
    public const TEMPLATE = 'template';
    public const INVENTORY = 'inventory';

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';

    /** @param array<string,mixed> $record */
    private function __construct(public readonly string $type, public readonly array $record)
    {
    }

    /** @param array<string,mixed> $template */
    public static function template(array $template): self
    {
        return new self(self::TEMPLATE, $template);
    }

    /** @param array<string,mixed> $inventory */
    public static function inventory(array $inventory): self
    {
        return new self(self::INVENTORY, $inventory);
    }

    public function id(): int
    {
        return (int) $this->record['id'];
    }

    public function name(): string
    {
        return (string) $this->record['name'];
    }

    public function isTemplate(): bool
    {
        return $this->type === self::TEMPLATE;
    }

    public function isInventory(): bool
    {
        return $this->type === self::INVENTORY;
    }

    public function isInProgress(): bool
    {
        return $this->isInventory() && $this->record['status'] === self::STATUS_IN_PROGRESS;
    }

    public function isCompleted(): bool
    {
        return $this->isInventory() && $this->record['status'] === self::STATUS_COMPLETED;
    }

    /** Column of the "lists" table that references this owner. */
    public function column(): string
    {
        return $this->isTemplate() ? 'template_id' : 'inventory_id';
    }

    public function routeSegment(): string
    {
        return $this->isTemplate() ? 'templates' : 'inventories';
    }

    public function path(string $suffix = ''): string
    {
        return '/' . $this->routeSegment() . '/' . $this->id() . $suffix;
    }
}
