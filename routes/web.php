<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\UpdateLocaleController;
use App\Http\Middleware\RequireTwoFactor;
use App\Livewire\Dev\ComponentGallery;
use App\Livewire\Pages\Account;
use App\Livewire\Pages\Clients;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\Hires;
use App\Livewire\Pages\Imports;
use App\Livewire\Pages\Invoices;
use App\Livewire\Pages\Notifications;
use App\Livewire\Pages\PaymentLinks;
use App\Livewire\Pages\Settings;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::post('/locale', UpdateLocaleController::class)->middleware('throttle:30,1')->name('locale.update');

Route::middleware('guest')->group(function (): void {
    Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation.accept');
    Route::post('/invitation', [InvitationController::class, 'store'])->middleware('throttle:10,1')->name('invitation.store');
});

// auth.session ends other sessions after a password change. Administrators without
// two-factor are sent to Account → Two-factor (RequireTwoFactor) until they set it up.
Route::middleware(['auth', 'auth.session', RequireTwoFactor::class])->group(function (): void {
    // Open to every signed-in user (the landing page); its hire data needs items.view (Dashboard).
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');
    Route::livewire('/hires', Hires::class)->name('hires')->can(Permission::ItemsView->value);
    Route::livewire('/invoices', Invoices::class)->name('invoices')->can(Permission::InvoicesView->value);
    // A download, not a page: plain link, no wire:navigate.
    Route::get('/invoices/{invoice}/pdf', InvoicePdfController::class)->name('invoices.pdf')->can(Permission::InvoicesView->value);
    Route::livewire('/clients', Clients::class)->name('clients')->can(Permission::CustomersLink->value);
    Route::livewire('/payment-links', PaymentLinks::class)->name('payment-links')->can(Permission::BlockersResolveMerchantCharge->value);
    Route::livewire('/imports', Imports::class)->name('imports')->can(Permission::ItemsView->value);
    Route::livewire('/settings', Settings::class)->name('settings')->can('viewSettings');
    Route::livewire('/notifications', Notifications::class)->name('notifications');
});

Route::middleware(['auth', 'auth.session'])->group(function (): void {
    Route::livewire('/account', Account::class)->name('account');
});

// The component gallery exists only on developer machines.
if (app()->environment('local')) {
    Route::livewire('/_dev/components', ComponentGallery::class)->name('dev.components');
}
