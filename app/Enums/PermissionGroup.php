<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Rows of the permission matrix, in display order.
 */
enum PermissionGroup: string
{
    case Hires = 'hires';
    case Blockers = 'blockers';
    case Clients = 'clients';
    case Invoices = 'invoices';
    case Administration = 'administration';

    public function label(): string
    {
        return match ($this) {
            self::Hires => __('Hires'),
            self::Blockers => __('Blockers'),
            self::Clients => __('Clients'),
            self::Invoices => __('Invoices'),
            self::Administration => __('Administration'),
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $permission->group() === $this));
    }
}
