<?php

declare(strict_types=1);

use Illuminate\View\ViewException;

it('renders a primary button with a loading state tied to its action', function (): void {
    $html = (string) $this->blade('<x-ui.button wire:click="save" icon="check">Save</x-ui.button>');

    expect($html)
        ->toContain('type="button"')
        ->toContain('bg-accent')
        ->toContain('wire:loading.attr="disabled"')
        ->toContain('wire:target="save"')
        ->toContain('animate-spin')
        ->toContain('Save');
});

it('renders button variants and sizes from tokens', function (string $variant, string $class): void {
    $this->blade('<x-ui.button :variant="$variant" size="sm">Go</x-ui.button>', ['variant' => $variant])
        ->assertSee($class, escape: false)
        ->assertSee('h-control-sm', escape: false);
})->with([
    'primary' => ['primary', 'bg-accent'],
    'secondary' => ['secondary', 'border-border-strong'],
    'ghost' => ['ghost', 'hover:bg-neutral-bg'],
    'danger' => ['danger', 'bg-danger'],
]);

it('ties a submit button to its form action', function (): void {
    $this->blade('<x-ui.button type="submit" target="save">Save</x-ui.button>')
        ->assertSee('type="submit"', escape: false)
        ->assertSee('wire:loading.attr="disabled"', escape: false)
        ->assertSee('wire:target="save"', escape: false);
});

it('never disables a button without a loading target', function (): void {
    $this->blade('<x-ui.button type="submit">Save</x-ui.button>')
        ->assertDontSee('wire:loading', escape: false);
});

it('renders a link when given an href', function (): void {
    $this->blade('<x-ui.button href="/hires" variant="secondary">Hires</x-ui.button>')
        ->assertSee('<a href="/hires"', escape: false)
        ->assertDontSee('<button', escape: false);
});

it('colours status pills by meaning', function (string $status, string $classes): void {
    $this->blade('<x-ui.status-pill :status="$status">Label</x-ui.status-pill>', ['status' => $status])
        ->assertSee($classes, escape: false)
        ->assertSee('Label');
})->with([
    'done' => ['done', 'bg-done-bg text-done-text'],
    'attention' => ['attention', 'bg-attention-bg text-attention-text'],
    'danger' => ['danger', 'bg-danger-bg text-danger'],
    'queued' => ['queued', 'bg-queued-bg text-queued-text'],
    'neutral' => ['neutral', 'bg-neutral-bg text-neutral-text'],
    'unknown falls back to neutral' => ['whatever', 'bg-neutral-bg text-neutral-text'],
]);

it('highlights a blocking field with its explanation', function (): void {
    $html = (string) $this->blade(<<<'BLADE'
        <x-ui.field label="e-conomic customer" for="customer" blocking>
            <x-ui.input id="customer" value="Not linked" />
            <x-slot:explanation>Link the customer to unblock this hire.</x-slot:explanation>
        </x-ui.field>
        BLADE);

    expect($html)
        ->toContain('data-blocking')
        ->toContain('text-danger font-semibold')
        ->toContain('outline-danger-border')
        ->toContain('Link the customer to unblock this hire.');
});

it('hides the explanation when the field is not blocking', function (): void {
    $this->blade(<<<'BLADE'
        <x-ui.field label="Booking" for="booking" hint="From CDS">
            <x-ui.input id="booking" />
            <x-slot:explanation>Should not show</x-slot:explanation>
        </x-ui.field>
        BLADE)
        ->assertDontSee('Should not show')
        ->assertDontSee('data-blocking', escape: false)
        ->assertSee('From CDS');
});

it('shows the validation error for the field', function (): void {
    $this->withViewErrors(['email' => 'The email field is required.'])
        ->blade('<x-ui.field label="Email" for="email"><x-ui.input id="email" /></x-ui.field>')
        ->assertSee('The email field is required.')
        ->assertSee('role="alert"', escape: false);
});

it('formats money in Danish style with tabular numbers', function (): void {
    $this->blade('<x-ui.money :minor="123456" currency="EUR" />')
        ->assertSee('1.234,56')
        ->assertSee('tabular-nums', escape: false)
        ->assertSee('text-right', escape: false);

    $this->blade('<x-ui.money :minor="-50" currency="DKK" with-currency />')
        ->assertSee('-0,50 DKK');
});

it('shows a red dash when the amount is missing', function (): void {
    $this->blade('<x-ui.money :minor="null" />')
        ->assertSee('text-danger', escape: false)
        ->assertSee('Amount missing');
});

it('refuses an icon button without an accessible label', function (): void {
    $this->blade('<x-ui.icon-button icon="x-mark" />');
})->throws(ViewException::class, 'needs a label');

it('hides a badge with no count', function (): void {
    expect(trim((string) $this->blade('<x-ui.badge :count="0" />')))->toBe('');
    $this->blade('<x-ui.badge :count="4" />')->assertSee('bg-attention-badge', escape: false);
});

it('links a control to its hint and marks it invalid when it has an error', function (): void {
    $errors = new Illuminate\Support\ViewErrorBag;
    $errors->put('default', new Illuminate\Support\MessageBag(['email' => ['Bad email.']]));
    view()->share('errors', $errors);

    $this->blade('<x-ui.field label="Email" for="email" hint="Work address"><x-ui.input id="email" name="email" /></x-ui.field>')
        ->assertSee('aria-describedby="email-hint email-error email-explanation"', escape: false)
        ->assertSee('aria-invalid="true"', escape: false)
        ->assertSee('id="email-error"', escape: false);
});

it('does not mark a valid control invalid', function (): void {
    $this->blade('<x-ui.input id="name" name="name" />')
        ->assertDontSee('aria-invalid', escape: false);
});

it('rejects money that is not integer minor units', function (): void {
    $this->blade('<x-ui.money :minor="12.5" />');
})->throws(ViewException::class, 'integer minor units');

it('renders a copy button that falls back when the clipboard API is missing', function (): void {
    $html = (string) $this->blade('<x-ui.copy-button target="codes" :failed="$failed">Copy codes</x-ui.copy-button>', [
        'failed' => "Couldn't copy, select the codes manually",
    ]);

    expect($html)
        ->toContain("getElementById('codes')")
        ->toContain('window.isSecureContext')
        ->toContain("document.execCommand('copy')")
        ->toContain('Copy codes')
        ->toContain('select the codes manually')
        ->toContain('type="button"');
});

it('passes attributes such as disabled through to the copy button', function (): void {
    $this->blade('<x-ui.copy-button target="codes" disabled />')
        ->assertSee('disabled="disabled"', escape: false)
        ->assertSee('Copy');
});

it('gives a table row a pointer only when it is clickable', function (): void {
    $this->blade('<table><tbody><x-ui.table.tr wire:click="open(1)"><td>H1</td></x-ui.table.tr></tbody></table>')
        ->assertSee('cursor-pointer', escape: false);

    $this->blade('<table><tbody><x-ui.table.tr><td>H1</td></x-ui.table.tr></tbody></table>')
        ->assertDontSee('cursor-pointer', escape: false);
});

it('keeps the copy button attribute intact when a message has quotes', function (): void {
    app()->setLocale('da');

    $html = (string) $this->blade('<x-ui.copy-button target="codes" :copied="$copied" />', [
        'copied' => 'Copied "all" </span><script>',
    ]);

    expect($html)
        ->toContain('Kunne ikke kopiere, markér teksten manuelt')
        ->toContain('Kopiér')
        ->not->toContain('<script>')
        ->not->toContain('"all"');
});

it('opens app pages from link components with wire:navigate', function (string $template): void {
    $this->blade($template, ['href' => route('hires')])
        ->assertSee('wire:navigate', escape: false);
})->with([
    'button' => ['<x-ui.button :href="$href">Hires</x-ui.button>'],
    'link' => ['<x-ui.link :href="$href">Hires</x-ui.link>'],
    'dropdown item' => ['<x-ui.dropdown.item :href="$href">Hires</x-ui.dropdown.item>'],
    'tab' => ['<x-ui.tabs.tab :href="$href">Hires</x-ui.tabs.tab>'],
    'stat tile' => ['<x-ui.stat-tile label="Hires" value="1" :href="$href" />'],
    'filter pill' => ['<x-ui.filter-pill :href="$href">Hires</x-ui.filter-pill>'],
    'blocker card' => ['<x-ui.blocker-card label="Hires" :href="$href" />'],
]);

it('loads other links normally', function (string $href): void {
    $this->blade('<x-ui.button :href="$href">Go</x-ui.button><x-ui.link :href="$href">Go</x-ui.link>', ['href' => $href])
        ->assertDontSee('wire:navigate', escape: false);
})->with([
    'external' => ['https://github.com/'],
    'login' => [fn (): string => route('login')],
    'Horizon' => ['/horizon'],
]);

it('lets a link opt out of wire:navigate', function (): void {
    $this->blade('<x-ui.button :href="$href" :navigate="false">Hires</x-ui.button>', ['href' => route('hires')])
        ->assertDontSee('wire:navigate', escape: false);
});

it('never adds wire:navigate to a button without a link', function (): void {
    $this->blade('<x-ui.button>Save</x-ui.button><x-ui.dropdown.item type="submit">Log out</x-ui.dropdown.item>')
        ->assertDontSee('wire:navigate', escape: false);
});

it('gives every form control an id and a name, and points its label at the id', function (string $template, string $id, string $name): void {
    $html = (string) $this->blade($template);

    expect($html)
        ->toContain('id="'.$id.'"')
        ->toContain('name="'.$name.'"')
        ->toContain('for="'.$id.'"');
})->with([
    'input from wire:model' => ['<x-ui.field label="Name"><x-ui.input wire:model="profile.name" /></x-ui.field>', 'profile-name', 'profile.name'],
    'input from name' => ['<x-ui.field label="Email"><x-ui.input name="email" /></x-ui.field>', 'email', 'email'],
    'explicit id and name win' => ['<x-ui.field label="Email" for="mail"><x-ui.input id="mail" name="address" /></x-ui.field>', 'mail', 'address'],
    'select' => ['<x-ui.field label="Role"><x-ui.select wire:model="role" :options="[]" /></x-ui.field>', 'role', 'role'],
    'textarea' => ['<x-ui.field label="Note"><x-ui.textarea wire:model="note" /></x-ui.field>', 'note', 'note'],
    'date input' => ['<x-ui.field label="From"><x-ui.date-input wire:model.live="from" /></x-ui.field>', 'from', 'from'],
    'toggle' => ['<x-ui.toggle wire:model="autoLink" label="Link" />', 'autolink', 'autoLink'],
    'checkbox' => ['<x-ui.checkbox name="remember" label="Remember me" />', 'remember', 'remember'],
]);

it('keeps row checkboxes bound to one property apart by value', function (): void {
    $html = (string) $this->blade('<x-ui.checkbox wire:model.live="selected" value="7" aria-label="Row 7" /><x-ui.checkbox wire:model.live="selected" value="8" aria-label="Row 8" />');

    expect($html)->toContain('id="selected-7"')->toContain('id="selected-8"')->toContain('name="selected"');
});

it('names a control that has neither a name nor a wire:model', function (): void {
    $html = (string) $this->blade('<x-ui.input aria-label="Anything" /><x-ui.search label="Search" />');

    expect(preg_match_all('/\sid="(control-\d+)"/', $html, $ids))->toBe(2)
        ->and($ids[1][0])->not->toBe($ids[1][1]);
});

it('renders a hidden username for password-only forms', function (): void {
    $this->actingAs(superAdmin(['email' => 'admin@example.com']));

    $this->blade('<x-ui.username-field />')
        ->assertSee('autocomplete="username"', escape: false)
        ->assertSee('value="admin@example.com"', escape: false)
        ->assertSee('readonly', escape: false);
});

it('prefixes derived ids with the Livewire component and points the label at them', function (): void {
    Livewire\Livewire::actingAs(superAdmin())
        ->test(App\Livewire\Settings\Security::class)
        ->assertSeeHtml('id="settings-security-requiretwofactorforadmins"')
        ->assertSeeHtml('for="settings-security-requiretwofactorforadmins"')
        ->assertSeeHtml('name="requireTwoFactorForAdmins"');
});

it('shows the error of a field that derives its label target from the control', function (): void {
    $errors = (new Illuminate\Support\ViewErrorBag)->put('default', new Illuminate\Support\MessageBag(['note' => 'Too long.']));

    $this->withViewErrors(['note' => 'Too long.'])
        ->blade('<x-ui.field label="Note"><x-ui.textarea wire:model="note" /></x-ui.field>', ['errors' => $errors])
        ->assertSee('Too long.')
        ->assertSee('aria-invalid="true"', escape: false);
});
