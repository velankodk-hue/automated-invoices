<?php

declare(strict_types=1);

use App\Http\Controllers\UpdateLocaleController;
use App\Livewire\Dev\ComponentGallery;
use App\Livewire\Pages\Account;
use App\Livewire\Pages\Clients;
use App\Livewire\Pages\Dashboard;
use App\Livewire\Pages\Hires;
use App\Livewire\Pages\Imports;
use App\Livewire\Pages\Invoices;
use App\Livewire\Pages\PaymentLinks;
use App\Livewire\Pages\Settings;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::post('/locale', UpdateLocaleController::class)->middleware('throttle:30,1')->name('locale.update');

// auth.session ends other sessions after a password change.
Route::middleware(['auth', 'auth.session'])->group(function (): void {
    Route::livewire('/dashboard', Dashboard::class)->name('dashboard');
    Route::livewire('/hires', Hires::class)->name('hires');
    Route::livewire('/invoices', Invoices::class)->name('invoices');
    Route::livewire('/clients', Clients::class)->name('clients');
    Route::livewire('/payment-links', PaymentLinks::class)->name('payment-links');
    Route::livewire('/imports', Imports::class)->name('imports');
    Route::livewire('/settings', Settings::class)->name('settings');
    Route::livewire('/account', Account::class)->name('account');
});

// The component gallery exists only on developer machines.
if (app()->environment('local')) {
    Route::livewire('/_dev/components', ComponentGallery::class)->name('dev.components');
}
