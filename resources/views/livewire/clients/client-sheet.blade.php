@php
    $client = $this->client;
    $mapping = $this->mapping;
    $canCreate = \Illuminate\Support\Facades\Gate::allows(\App\Enums\Permission::CustomersCreate->value);
    $openCount = $this->openHiresCount();
@endphp

<div class="flex flex-col gap-5" data-client="{{ $client->external_code }}">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex flex-col gap-1 text-sm text-text-secondary">
            <span><span class="font-mono">{{ $client->external_code }}</span> · {{ $client->source->name }}</span>
            <span>{{ $client->email ?? \App\Support\Format::EMPTY }}@if ($client->phone) · {{ $client->phone }}@endif</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button size="sm" wire:click="$dispatch('link-customer', { clientId: {{ $client->id }} })">{{ $mapping ? __('Relink') : __('Link') }}</x-ui.button>
            @if ($canCreate)
                <x-ui.button size="sm" variant="secondary" wire:click="$dispatch('create-customer', { clientId: {{ $client->id }} })">{{ __('Create customer') }}</x-ui.button>
            @endif
            @if ($mapping)
                <x-ui.button size="sm" variant="secondary" wire:click="openUnlink">{{ __('Unlink') }}</x-ui.button>
            @endif
        </div>
    </div>

    {{-- The link on the current agreement --}}
    @if ($mapping)
        <x-ui.alert variant="success" :title="__('Linked to :number · :name', ['number' => $mapping->economic_customer_number, 'name' => $mapping->economic_customer_name])">
            {{ $mapping->match_method->label() }} · {{ $mapping->linker->name ?? __('System') }}, <x-ui.datetime :value="$mapping->linked_at" />
        </x-ui.alert>
    @elseif ($client->is_excluded)
        <x-ui.alert variant="info" :title="__('Excluded')">{{ __('Its hires are never invoiced, so it needs no customer.') }}</x-ui.alert>
    @else
        <x-ui.alert variant="warning" :title="__('Not linked')">
            {{ trans_choice(':count open hire waits for a customer.|:count open hires wait for a customer.', $openCount, ['count' => $openCount]) }}
        </x-ui.alert>
    @endif

    {{-- Candidates --}}
    @unless ($mapping || $client->is_excluded || $client->is_adhoc)
        <section class="flex flex-col gap-2" aria-label="{{ __('Suggested customers') }}">
            <div class="flex items-center justify-between gap-3">
                <x-ui.section-heading as="h4">{{ __('Suggested') }}</x-ui.section-heading>
                <x-ui.button size="sm" variant="ghost" icon="arrow-path" wire:click="searchAgain">{{ __('Search again') }}</x-ui.button>
            </div>
            @forelse ($client->candidates() as $candidate)
                <div class="flex flex-wrap items-center gap-2 text-sm" wire:key="candidate-{{ $candidate->number }}">
                    <span class="font-mono tabular-nums">{{ $candidate->number }}</span> · {{ $candidate->name }}
                    <span class="text-text-muted">{{ $candidate->email }}</span>
                    @if ($candidate->exact)<x-ui.status-pill status="done">{{ __('Exact match') }}</x-ui.status-pill>@endif
                    @if ($candidate->barred)<x-ui.status-pill status="danger">{{ __('Barred') }}</x-ui.status-pill>@endif
                </div>
            @empty
                <p class="text-sm text-text-muted">{{ $client->candidates_checked_at ? __('The lookup found no customer with this name or email.') : __('No lookup has run for this client yet.') }}</p>
            @endforelse
            @if ($client->candidates_checked_at)
                <p class="text-xs text-text-muted">{{ __('Looked up') }} <x-ui.datetime :value="$client->candidates_checked_at" /></p>
            @endif
        </section>
    @endunless

    {{-- Flags --}}
    <section class="flex flex-col gap-3" aria-label="{{ __('Client flags') }}">
        <x-ui.section-heading as="h4">{{ __('Client flags') }}</x-ui.section-heading>
        @foreach (['may_pay_by_link' => [__('May pay by payment link'), __('Each hire asks whether a payment link was sent (4% charge).')], 'is_adhoc' => [__('Ad hoc client'), __('Each hire needs the recipient\'s name; invoices go to the ad hoc customer.')], 'is_excluded' => [__('Excluded'), __('Its hires are never invoiced.')]] as $flag => [$flagLabel, $flagHint])
            <label class="flex items-start gap-3 text-sm" wire:key="client-flag-{{ $flag }}">
                <input
                    type="checkbox"
                    id="client-sheet-flag-{{ $flag }}"
                    name="{{ $flag }}"
                    class="mt-0.5 size-4 rounded border-border-strong text-accent"
                    @checked($client->{$flag})
                    wire:click.prevent="setFlag('{{ $flag }}', {{ $client->{$flag} ? 'false' : 'true' }})"
                />
                <span class="flex flex-col">
                    <span class="font-medium text-text">{{ $flagLabel }}</span>
                    <span class="text-text-muted">{{ $flagHint }}</span>
                </span>
            </label>
        @endforeach
    </section>

    {{-- Open hires --}}
    <section class="flex flex-col gap-2" aria-label="{{ __('Open hires') }}">
        <div class="flex items-center justify-between gap-3">
            <x-ui.section-heading as="h4">{{ __('Open hires') }} ({{ $openCount }})</x-ui.section-heading>
            @if ($openCount > 0)
                <x-ui.link :href="route('hires', ['status' => 'all', 'client' => $client->id])" navigate class="text-sm">{{ __('Show in Hires') }}</x-ui.link>
            @endif
        </div>
        @forelse ($this->openHires as $hire)
            <div class="flex flex-wrap items-center gap-3 text-sm" wire:key="client-hire-{{ $hire->id }}">
                <x-ui.link :href="route('hires', ['status' => 'all', 'client' => $client->id, 'hire' => $hire->ulid])" navigate class="font-mono">{{ $hire->external_ref }}</x-ui.link>
                <x-ui.datetime :value="$hire->service_started_at" />
                <x-ui.money :minor="$hire->amount_minor" :currency="$hire->currency" with-currency />
                <x-ui.status-pill :status="\App\Livewire\Pages\Hires::statusTone($hire->status)">{{ $hire->status->label() }}</x-ui.status-pill>
            </div>
        @empty
            <p class="text-sm text-text-muted">{{ __('No open hires.') }}</p>
        @endforelse
    </section>

    {{-- Mapping history --}}
    <section class="flex flex-col gap-2" aria-label="{{ __('Mapping history') }}">
        <x-ui.section-heading as="h4">{{ __('Mapping history') }}</x-ui.section-heading>
        @forelse ($this->mappings as $row)
            <div class="flex flex-col text-sm" wire:key="mapping-{{ $row->id }}">
                <span>
                    <span class="font-mono tabular-nums">{{ $row->economic_customer_number }}</span> · {{ $row->economic_customer_name }}
                    <span class="text-text-muted">· {{ $row->match_method->label() }} · {{ $row->economicAgreement->name }} ({{ $row->economicAgreement->agreement_number }})</span>
                </span>
                <span class="text-text-muted">
                    {{ __('Linked by :name', ['name' => $row->linker->name ?? __('System')]) }}, <x-ui.datetime :value="$row->linked_at" />
                    @if ($row->invalidated_at)
                        · {{ __('Ended') }} <x-ui.datetime :value="$row->invalidated_at" />: {{ $row->invalidated_reason }}
                    @endif
                </span>
            </div>
        @empty
            <p class="text-sm text-text-muted">{{ __('Never linked.') }}</p>
        @endforelse
    </section>

    <section class="flex flex-col gap-2" aria-label="{{ __('Activity') }}">
        <x-ui.section-heading as="h4">{{ __('Activity') }}</x-ui.section-heading>
        @forelse ($this->activity as $entry)
            <div class="text-sm" wire:key="activity-{{ $entry->id }}">
                <span class="font-medium text-text">{{ \App\Support\AuditEntryPresenter::event($entry) }}</span>
                <span class="text-text-muted">· {{ \App\Support\AuditEntryPresenter::causer($entry) }} · <x-ui.datetime :value="$entry->created_at" /></span>
                <span class="block text-text-secondary">{{ \App\Support\AuditEntryPresenter::summary($entry) }}</span>
            </div>
        @empty
            <p class="text-sm text-text-muted">{{ __('No changes yet.') }}</p>
        @endforelse
    </section>

    <x-ui.modal wire:model="showUnlink" :title="__('Unlink :client?', ['client' => $client->name])">
        <form id="unlink-form" wire:submit="unlink" class="flex flex-col gap-4">
            <p class="text-sm text-text-secondary">{{ __('Its open hires are blocked until it is linked again. The link stays in the history.') }}</p>
            <x-ui.field :label="__('Reason')" for="unlink-reason" name="reason" required>
                <x-ui.textarea id="unlink-reason" name="reason" wire:model="unlinkReason" rows="3" :invalid="$errors->has('reason')" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showUnlink', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="unlink-form" variant="danger" target="unlink">{{ __('Unlink') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showExcludeClient" :title="__('Exclude :client?', ['client' => $client->name])">
        <p class="text-sm text-text-secondary">{{ __('Its open hires are excluded now, and new hires from this client will be excluded on import. Switching it off includes them again.') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showExcludeClient', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="confirmExcludeClient">{{ __('Exclude client') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
