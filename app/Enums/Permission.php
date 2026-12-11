<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Every permission in the app (docs/database-schema.md §3.1). Super admins hold
 * none of them as rows: Gate::before lets them through everything.
 */
enum Permission: string
{
    case ItemsView = 'items.view';
    case ItemsEdit = 'items.edit';
    case ItemsExclude = 'items.exclude';
    case BlockersResolveProduct = 'blockers.resolve.product';
    case BlockersResolveMerchantCharge = 'blockers.resolve.merchant_charge';
    case CustomersLink = 'customers.link';
    case CustomersCreate = 'customers.create';
    case InvoicesView = 'invoices.view';
    case InvoicesRetry = 'invoices.retry';
    case SourcesManage = 'sources.manage';
    case SettingsManage = 'settings.manage';
    case UsersManage = 'users.manage';

    public function label(): string
    {
        return match ($this) {
            self::ItemsView => __('View hires'),
            self::ItemsEdit => __('Edit hires'),
            self::ItemsExclude => __('Exclude hires'),
            self::BlockersResolveProduct => __('Resolve product blockers'),
            self::BlockersResolveMerchantCharge => __('Answer payment link questions'),
            self::CustomersLink => __('Link clients to customers'),
            self::CustomersCreate => __('Create e-conomic customers'),
            self::InvoicesView => __('View invoices'),
            self::InvoicesRetry => __('Retry failed invoices'),
            self::SourcesManage => __('Manage sources'),
            self::SettingsManage => __('Manage settings'),
            self::UsersManage => __('Manage users and roles'),
        };
    }

    public function group(): PermissionGroup
    {
        return match ($this) {
            self::ItemsView, self::ItemsEdit, self::ItemsExclude => PermissionGroup::Hires,
            self::BlockersResolveProduct, self::BlockersResolveMerchantCharge => PermissionGroup::Blockers,
            self::CustomersLink, self::CustomersCreate => PermissionGroup::Clients,
            self::InvoicesView, self::InvoicesRetry => PermissionGroup::Invoices,
            self::SourcesManage, self::SettingsManage, self::UsersManage => PermissionGroup::Administration,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }
}
