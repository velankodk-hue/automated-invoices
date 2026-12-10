<?php

declare(strict_types=1);

namespace App\Support\Navigation;

/**
 * The sidebar navigation. The layout only renders what this class returns.
 */
final class MainMenu
{
    /**
     * @return list<MenuItem>
     */
    public function main(): array
    {
        return [
            new MenuItem('dashboard', 'Dashboard', 'squares-2x2'),
            new MenuItem('hires', 'Hires', 'truck', $this->hiresNeedingAttention(...)),
            new MenuItem('invoices', 'Invoices', 'document-text'),
            new MenuItem('clients', 'Clients', 'users'),
            new MenuItem('payment-links', 'Payment links', 'credit-card'),
            new MenuItem('imports', 'Imports', 'arrow-down-tray'),
        ];
    }

    /**
     * @return list<MenuItem>
     */
    public function footer(): array
    {
        return [
            new MenuItem('settings', 'Settings', 'cog-6-tooth'),
        ];
    }

    /**
     * Hires don't exist until phase 3; the blocker engine (phase 7) supplies the real count.
     */
    private function hiresNeedingAttention(): int
    {
        return 0;
    }
}
