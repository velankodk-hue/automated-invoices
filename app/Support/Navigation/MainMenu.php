<?php

declare(strict_types=1);

namespace App\Support\Navigation;

use App\Enums\ItemStatus;
use App\Enums\Permission;
use App\Models\BillableItem;

/**
 * The sidebar navigation. The layout only renders what this class returns, and
 * only the items the signed-in user may open.
 */
final class MainMenu
{
    /**
     * @return list<MenuItem>
     */
    public function main(): array
    {
        return $this->visible([
            new MenuItem('dashboard', 'Dashboard', 'squares-2x2'),
            new MenuItem('hires', 'Hires', 'truck', $this->hiresNeedingAttention(...), Permission::ItemsView->value),
            new MenuItem('invoices', 'Invoices', 'document-text', ability: Permission::InvoicesView->value),
            new MenuItem('clients', 'Clients', 'users', ability: Permission::CustomersLink->value),
            new MenuItem('payment-links', 'Payment links', 'credit-card', ability: Permission::BlockersResolveMerchantCharge->value),
            new MenuItem('imports', 'Imports', 'arrow-down-tray', ability: Permission::ItemsView->value),
        ]);
    }

    /**
     * @return list<MenuItem>
     */
    public function footer(): array
    {
        return $this->visible([
            new MenuItem('settings', 'Settings', 'cog-6-tooth', ability: 'viewSettings'),
        ]);
    }

    /**
     * The badge count of the visible item for this route; 0 when the user can't see it.
     */
    public function badgeCount(string $route): int
    {
        foreach ([...$this->main(), ...$this->footer()] as $item) {
            if ($item->route === $route) {
                return $item->badgeCount();
            }
        }

        return 0;
    }

    /**
     * @param  list<MenuItem>  $items
     * @return list<MenuItem>
     */
    private function visible(array $items): array
    {
        return array_values(array_filter($items, fn (MenuItem $item): bool => $item->isVisible()));
    }

    /**
     * The blocked hires: the "Needs attention" list.
     */
    private function hiresNeedingAttention(): int
    {
        return BillableItem::query()->where('status', ItemStatus::Blocked)->count();
    }
}
