<div class="contents">
    <x-ui.page-header :title="__('Payment links')" :subtitle="__('Which hires are paid by payment link and get the 4% merchant charge.')">
        <x-slot:actions>
            <x-ui.search :label="__('Search payment links')" :placeholder="__('Hire ref')" model="search" id="payment-link-search" />
            <x-ui.button icon="plus" wire:click="openForm">{{ __('Record answer') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @php($decisions = $this->decisions)
    <x-ui.table :columns="8" :rows="$decisions->total()" :label="__('Payment links')" min-width="min-w-250">
        <x-slot:head>
            <x-ui.table.th>{{ __('Hire') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Source') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Client') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Paid by link') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Link sent on') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Recorded by') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Imported') }}</x-ui.table.th>
            <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
        </x-slot:head>

        @foreach ($decisions as $decision)
            @php($hire = $decision->billableItem)
            <x-ui.table.tr wire:key="decision-{{ $decision->id }}">
                <x-ui.table.td header>
                    @if ($hire)
                        <x-ui.link :href="route('hires', ['status' => 'all', 'hire' => $hire->ulid])" class="font-mono">{{ $decision->external_ref }}</x-ui.link>
                    @else
                        <span class="font-mono">{{ $decision->external_ref }}</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $decision->source->name }}</x-ui.table.td>
                <x-ui.table.td>{{ $hire?->sourceClient->name ?? \App\Support\Format::EMPTY }}</x-ui.table.td>
                <x-ui.table.td>
                    @if ($decision->applies)
                        <x-ui.status-pill status="done">{{ __('Yes') }}</x-ui.status-pill>
                        @php($charge = \App\Livewire\Pages\PaymentLinks::charge($decision))
                        @if ($charge !== null)
                            <span class="text-xs text-text-muted">+ {{ \App\Support\Format::amount($charge, $hire->currency) }}</span>
                        @endif
                    @else
                        <x-ui.status-pill>{{ __('No') }}</x-ui.status-pill>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td muted><x-ui.date :value="$decision->payment_link_sent_at" /></x-ui.table.td>
                <x-ui.table.td muted>{{ $decision->decider->name ?? __('System') }} · <x-ui.datetime :value="$decision->decided_at" /></x-ui.table.td>
                <x-ui.table.td>{{ $hire ? __('Yes') : __('Not yet') }}</x-ui.table.td>
                <x-ui.table.td class="text-right">
                    @unless (\App\Livewire\Pages\PaymentLinks::isLocked($decision))
                        <x-ui.button variant="ghost" size="sm" wire:click="openForm({{ $decision->id }})">{{ __('Change') }}</x-ui.button>
                    @endunless
                </x-ui.table.td>
            </x-ui.table.tr>
        @endforeach

        <x-slot:empty>
            <x-ui.empty-state icon="credit-card" :title="__('No answers yet')">{{ __('Answers recorded here or on a hire appear in this list.') }}</x-ui.empty-state>
        </x-slot:empty>
    </x-ui.table>

    {{ $decisions->links() }}

    <x-ui.modal wire:model="showForm" :title="__('Paid by payment link?')">
        <form id="payment-link-form" wire:submit="save" class="flex flex-col gap-4">
            @if ($this->sources->count() > 1)
                <x-ui.field :label="__('Source')" for="payment-link-source" name="formSource" required>
                    <x-ui.select id="payment-link-source" name="formSource" wire:model="formSource" :options="$this->sources->pluck('name', 'key')->all()" :placeholder="__('Choose the source')" required />
                </x-ui.field>
            @else
                @error('formSource')<x-ui.alert variant="danger">{{ $message }}</x-ui.alert>@enderror
            @endif
            <x-ui.field :label="__('Hire ref')" for="payment-link-ref" name="external_ref" :hint="__('It can be recorded before the hire is imported.')" required>
                <x-ui.input id="payment-link-ref" name="external_ref" wire:model="formRef" :invalid="$errors->has('external_ref')" required />
            </x-ui.field>
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-1 text-sm font-semibold text-text">{{ __('Was a payment link sent for this hire?') }}</legend>
                <label class="flex items-center gap-2 text-sm"><input type="radio" id="payment-link-yes" name="formAnswer" value="yes" wire:model="formAnswer" class="text-accent" /> {{ __('Yes: add the payment link charge') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="radio" id="payment-link-no" name="formAnswer" value="no" wire:model="formAnswer" class="text-accent" /> {{ __('No') }}</label>
                @error('formAnswer')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                @error('applies')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </fieldset>
            <div x-data x-show="$wire.formAnswer === 'yes'">
                <x-ui.field :label="__('Link sent on')" for="payment-link-date" name="link_sent_on">
                    <x-ui.date-input id="payment-link-date" name="link_sent_on" wire:model="formLinkSentOn" />
                </x-ui.field>
            </div>
            <x-ui.field :label="__('Note')" for="payment-link-note" name="note">
                <x-ui.textarea id="payment-link-note" name="note" wire:model="formNote" rows="2" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showForm', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="payment-link-form" target="save">{{ __('Save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
