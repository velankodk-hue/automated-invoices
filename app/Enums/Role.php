<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The built-in roles. Admins can create more; those exist only in the roles table.
 */
enum Role: string
{
    case SuperAdmin = 'super-admin';
    case Billing = 'billing';
    case Viewer = 'viewer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => __('Super admin'),
            self::Billing => __('Billing'),
            self::Viewer => __('Viewer'),
        };
    }

    /**
     * What a role gets when the seeder first creates it. Super admin needs none:
     * Gate::before grants it everything.
     *
     * @return list<Permission>
     */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [],
            self::Billing => [
                Permission::ItemsView,
                Permission::ItemsEdit,
                Permission::ItemsExclude,
                Permission::BlockersResolveProduct,
                Permission::BlockersResolveMerchantCharge,
                Permission::CustomersLink,
                Permission::CustomersCreate,
                Permission::InvoicesView,
                Permission::InvoicesRetry,
            ],
            self::Viewer => [Permission::ItemsView, Permission::InvoicesView],
        };
    }

    /**
     * Label for any role name, including roles admins created.
     */
    public static function labelFor(string $name): string
    {
        return self::tryFrom($name)?->label() ?? $name;
    }
}
