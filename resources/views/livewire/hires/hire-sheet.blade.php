@php
    $item = $this->item;
    $blockers = $this->blockers;
    $blockedFields = $this->blockedFields;
    $decision = $this->decision;
    $client = $item->sourceClient;
    $tone = \App\Livewire\Pages\Hires::statusTone($item->status);
    $tabs = [
        'hire' => __('Hire'),
        'client' => __('Client'),
        'chauffeur' => __('Chauffeur & partner'),
        'pricing' => __('Pricing'),
        'preview' => __('Invoice preview'),
        'history' => __('History'),
    ];
    $tabBlockers = [
        'hire' => $blockers->filter(fn ($blocker) => str_starts_with((string) $blocker->field, 'item.') || str_starts_with((string) $blocker->field, 'locations.'))->count(),
        'client' => $blockers->filter(fn ($blocker) => str_starts_with((string) $blocker->field, 'client.') || str_starts_with((string) $blocker->field, 'invoice.'))->count(),
        'pricing' => $blockers->filter(fn ($blocker) => str_starts_with((string) $blocker->field, 'pricing.'))->count(),
    ];
@endphp

<div class="flex flex-col gap-5" data-hire="{{ $item->external_ref }}">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex flex-col gap-1">
            <div class="flex flex-wrap items-center gap-2 text-sm text-text-secondary">
                <x-ui.status-pill :status="$tone" size="md">{{ $item->status->label() }}</x-ui.status-pill>
                <span>{{ $client->name }} ({{ $client->external_code }})</span>
                <span aria-hidden="true">·</span>
                <x-ui.money :minor="$item->amount_minor" :currency="$item->currency" with-currency />
                @if ($item->changed_after_draft_at)
                    <x-ui.status-pill status="attention">{{ __('Changed after draft') }}</x-ui.status-pill>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($item->invoice?->economic_draft_number !== null)
                @can(\App\Enums\Permission::InvoicesView->value)
                    <x-ui.button variant="secondary" size="sm" icon="document-text" :href="route('invoices', ['invoice' => $item->invoice->ulid])">{{ __('Open draft') }}</x-ui.button>
                @endcan
            @endif
            @if ($this->canRetry())
                <x-ui.button size="sm" icon="arrow-path" wire:click="retry">{{ __('Retry') }}</x-ui.button>
            @endif
            @if ($this->canCreateDraftNow())
                <x-ui.button size="sm" wire:click="createDraftNow">{{ __('Create draft now') }}</x-ui.button>
            @endif
            <x-ui.button variant="secondary" size="sm" icon="arrow-path" wire:click="recheck">{{ __('Re-check') }}</x-ui.button>
            @if ($this->canUnexclude())
                <x-ui.button variant="secondary" size="sm" wire:click="unexclude">{{ __('Include again') }}</x-ui.button>
            @elseif ($item->status->canTransitionTo(\App\Enums\ItemStatus::Excluded))
                @can(\App\Enums\Permission::ItemsExclude->value)
                    <x-ui.button variant="secondary" size="sm" wire:click="openExclude">{{ __('Exclude') }}</x-ui.button>
                @endcan
            @endif
        </div>
    </div>

    {{-- Blocker panel --}}
    @if ($item->status === \App\Enums\ItemStatus::Excluded)
        <x-ui.alert variant="info" :title="__('Excluded')">
            {{ $item->exclusion_kind === \App\Enums\ExclusionKind::ClientExcluded ? __('The client is excluded, so its hires are not invoiced.') : __('Excluded by :name: :reason', ['name' => $item->excludedBy->name ?? __('System'), 'reason' => $item->excluded_reason]) }}
        </x-ui.alert>
    @elseif ($item->trip_scope_resolved_at === null)
        <x-ui.alert variant="info">{{ __('The route is being checked. Blockers appear when that is done.') }}</x-ui.alert>
    @elseif ($this->duplicateCheckPending())
        <x-ui.alert variant="info" :title="__('Duplicate check pending')">{{ __('e-conomic is searched for an invoice that already has this hire. Blockers appear when that is done.') }}</x-ui.alert>
    @elseif ($blockers->isEmpty())
        <x-ui.alert variant="success" :title="__('No blockers')">
            {{ match ($item->status) {
                \App\Enums\ItemStatus::Queued => app(\App\Settings\InvoicingSettings::class)->auto_create_drafts ? __('Queued for draft creation') : __('Queued (drafts paused): drafts are created when someone turns automatic drafts on or uses "Create draft now".'),
                \App\Enums\ItemStatus::Failed => __('Creating the draft failed. Retry once the cause is fixed.'),
                \App\Enums\ItemStatus::CreatingDraft => __('The draft is being created in e-conomic.'),
                \App\Enums\ItemStatus::DraftCreated => __('Draft :number created in e-conomic.', ['number' => $item->invoice->economic_draft_number ?? \App\Support\Format::EMPTY]),
                default => $item->status->label(),
            } }}
            @if ($item->status === \App\Enums\ItemStatus::Failed && $item->invoice?->last_error)
                <span class="mt-1 block text-text-secondary">{{ $item->invoice->errorMessage() }}</span>
            @endif
        </x-ui.alert>
    @else
        <section class="flex flex-col gap-3" aria-label="{{ __('Blockers') }}">
            @foreach ($blockers->groupBy(fn ($blocker) => $blocker->type->group()->value) as $group => $groupBlockers)
                <x-ui.section-heading as="h4" wire:key="group-{{ $group }}">{{ \App\Enums\BlockerGroup::from($group)->label() }}</x-ui.section-heading>
                @foreach ($groupBlockers as $blocker)
                    @php($fix = $this->fixFor($blocker))
                    <x-ui.blocker-banner :title="$blocker->type->label()" wire:key="blocker-{{ $blocker->id }}">
                        {{ $blocker->message() }}
                        @if ($blocker->type === \App\Enums\BlockerType::CustomerNotLinked)
                            @include('livewire.hires.partials.customer-blocker', ['blocker' => $blocker, 'client' => $client])
                        @elseif ($blocker->type === \App\Enums\BlockerType::PossibleDuplicateInvoice)
                            @include('livewire.hires.partials.duplicate-blocker', ['blocker' => $blocker])
                        @endif
                        <x-slot:actions>
                            @if ($blocker->type === \App\Enums\BlockerType::CustomerNotLinked && $this->canFix($blocker))
                                @can(\App\Enums\Permission::CustomersCreate->value)
                                    <x-ui.button size="sm" variant="secondary" wire:click="$dispatch('create-customer', { clientId: {{ $client->id }} })">{{ __('Create customer') }}</x-ui.button>
                                @endcan
                                <x-ui.button size="sm" variant="ghost" icon="arrow-path" wire:click="searchCustomersAgain">{{ __('Search again') }}</x-ui.button>
                            @endif
                            @if ($blocker->type === \App\Enums\BlockerType::PossibleDuplicateInvoice)
                                @if ($this->canCheckDuplicateAgain())
                                    <x-ui.button size="sm" variant="ghost" icon="arrow-path" wire:click="checkDuplicateAgain">{{ __('Check again') }}</x-ui.button>
                                @endif
                                @if ($item->status->canTransitionTo(\App\Enums\ItemStatus::Excluded))
                                    @can(\App\Enums\Permission::ItemsExclude->value)
                                        <x-ui.button size="sm" variant="secondary" wire:click="openExclude">{{ __('Exclude') }}</x-ui.button>
                                    @endcan
                                @endif
                            @endif
                            @if ($fix !== null)
                                @if ($this->canFix($blocker))
                                    @isset($fix['href'])
                                        <x-ui.button size="sm" variant="secondary" :href="$fix['href']">{{ $fix['label'] }}</x-ui.button>
                                    @else
                                        <x-ui.button size="sm" wire:click="{{ $fix['call'] }}">{{ $fix['label'] }}</x-ui.button>
                                    @endisset
                                @else
                                    <span class="text-sm text-text-muted">{{ __('Needs: :permission', ['permission' => $blocker->kind === \App\Enums\BlockerKind::Raised && ! in_array($blocker->type, [\App\Enums\BlockerType::CustomerInvalidInEconomic, \App\Enums\BlockerType::EconomicRejected], true) ? __('Super admin') : $blocker->type->permission()->label()]) }}</span>
                                @endif
                            @endif
                        </x-slot:actions>
                    </x-ui.blocker-banner>
                @endforeach
            @endforeach
        </section>
    @endif

    {{-- Tabs --}}
    <x-ui.tabs :label="__('Hire details')">
        @foreach ($tabs as $key => $label)
            <x-ui.tabs.tab wire:key="tab-{{ $key }}" wire:click="setTab('{{ $key }}')" :active="$tab === $key" :count="($tabBlockers[$key] ?? 0) ?: null" attention controls="hire-panel">{{ $label }}</x-ui.tabs.tab>
        @endforeach
    </x-ui.tabs>

    <div id="hire-panel" role="tabpanel" class="flex flex-col gap-4">
        @switch($tab)
            @case('client')
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['client.code'])])>{{ __('Client') }}</dt>
                    <dd>{{ $client->name }} <span class="font-mono text-xs text-text-muted">{{ $client->external_code }}</span></dd>
                    <dt class="text-text-muted">{{ __('e-conomic customer') }}</dt>
                    <dd class="flex flex-wrap items-center gap-2">
                        @if ($client->activeMapping)
                            <span><span class="font-mono tabular-nums">{{ $client->activeMapping->economic_customer_number }}</span> · {{ $client->activeMapping->economic_customer_name }}</span>
                            <span class="text-text-muted">· {{ $client->activeMapping->match_method->label() }}</span>
                        @else
                            <span>{{ __('Not linked') }}</span>
                        @endif
                        @can(\App\Enums\Permission::CustomersLink->value)
                            <x-ui.button variant="ghost" size="sm" wire:click="$dispatch('link-customer', { clientId: {{ $client->id }} })">{{ $client->activeMapping ? __('Relink') : __('Link') }}</x-ui.button>
                            <x-ui.link :href="route('clients', ['client' => $client->id])" navigate class="text-sm">{{ __('Open client') }}</x-ui.link>
                        @endcan
                    </dd>
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['invoice.recipient_name'])])>{{ __('Recipient') }}</dt>
                    <dd class="flex flex-wrap items-center gap-2">
                        <span>{{ $item->recipient_name ?? \App\Support\Format::EMPTY }}</span>
                        @foreach ($item->recipientAddress()->lines() as $addressLine)<span class="text-text-muted">· {{ $addressLine }}</span>@endforeach
                        @if ($client->is_adhoc && ! $item->status->hasDraft())
                            @can(\App\Enums\Permission::ItemsEdit->value)
                                <x-ui.button variant="ghost" size="sm" wire:click="openRecipient">{{ __('Edit') }}</x-ui.button>
                            @endcan
                        @endif
                    </dd>
                </dl>
                <div class="flex flex-col gap-3">
                    <x-ui.section-heading as="h4">{{ __('Client flags') }}</x-ui.section-heading>
                    @php($canEditClient = \Illuminate\Support\Facades\Gate::allows(\App\Enums\Permission::CustomersLink->value))
                    @foreach (['may_pay_by_link' => [__('May pay by payment link'), __('Each hire asks whether a payment link was sent (4% charge).')], 'is_adhoc' => [__('Ad hoc client'), __('Each hire needs the recipient\'s name; invoices go to the ad hoc customer.')], 'is_excluded' => [__('Excluded'), __('Its hires are never invoiced.')]] as $flag => [$flagLabel, $flagHint])
                        <label class="flex items-start gap-3 text-sm" wire:key="flag-{{ $flag }}">
                            <input
                                type="checkbox"
                                id="client-flag-{{ $flag }}"
                                name="{{ $flag }}"
                                class="mt-0.5 size-4 rounded border-border-strong text-accent"
                                @checked($client->{$flag})
                                @disabled(! $canEditClient)
                                wire:click.prevent="setClientFlag('{{ $flag }}', {{ $client->{$flag} ? 'false' : 'true' }})"
                            />
                            <span class="flex flex-col">
                                <span class="font-medium text-text">{{ $flagLabel }}</span>
                                <span class="text-text-muted">{{ $flagHint }}</span>
                            </span>
                        </label>
                    @endforeach
                    @unless ($canEditClient)
                        <p class="text-sm text-text-muted">{{ __('Needs: :permission', ['permission' => \App\Enums\Permission::CustomersLink->label()]) }}</p>
                    @endunless
                </div>
                @break

            @case('chauffeur')
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    <dt class="text-text-muted">{{ __('Chauffeur') }}</dt>
                    <dd>{{ $item->chauffeur_name ?? \App\Support\Format::EMPTY }}</dd>
                    <dt class="text-text-muted">{{ __('Partner') }}</dt>
                    <dd>{{ $item->partner_name ?? \App\Support\Format::EMPTY }}</dd>
                    <dt class="text-text-muted">{{ __('Vehicle') }}</dt>
                    <dd>{{ $item->vehicle_type ?? \App\Support\Format::EMPTY }}</dd>
                </dl>
                @break

            @case('pricing')
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    @foreach ($this->priceParts() as $partLabel => $partValue)
                        <dt class="text-text-muted" wire:key="part-{{ $loop->index }}">{{ $partLabel }}</dt>
                        <dd class="tabular-nums">{{ $partValue }}</dd>
                    @endforeach
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['pricing.full_revenue_inc_tax'])])>{{ __('Invoiced amount') }}</dt>
                    <dd><x-ui.money :minor="$item->amount_minor" :currency="$item->currency" with-currency class="text-left" /></dd>
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['pricing.currency'])])>{{ __('Currency') }}</dt>
                    <dd>{{ $item->currency }}</dd>
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['pricing.merchant_charge'])])>{{ __('Paid by payment link') }}</dt>
                    <dd class="flex flex-wrap items-center gap-2">
                        @if ($decision)
                            <span>{{ $decision->applies ? __('Yes') : __('No') }}</span>
                            <span class="text-text-muted">· {{ $decision->decider->name ?? __('System') }}, <x-ui.datetime :value="$decision->decided_at" /></span>
                        @elseif ($client->may_pay_by_link)
                            <span class="text-attention-text">{{ __('Not answered') }}</span>
                        @else
                            <span class="text-text-muted">{{ __('Not asked: the client doesn\'t pay by link') }}</span>
                        @endif
                        @if ($client->may_pay_by_link && ! $item->status->hasDraft())
                            @can(\App\Enums\Permission::BlockersResolveMerchantCharge->value)
                                <x-ui.button variant="ghost" size="sm" wire:click="openMerchant">{{ $decision ? __('Change') : __('Answer') }}</x-ui.button>
                            @endcan
                        @endif
                    </dd>
                </dl>
                @break

            @case('preview')
                @php($preview = $this->preview)
                @if ($item->invoice?->status === \App\Enums\InvoiceStatus::DraftCreated)
                    @include('livewire.invoices.partials.document', ['invoice' => $item->invoice])
                @elseif ($preview instanceof \App\Exceptions\InvoiceNotBuildable)
                    <x-ui.alert variant="warning" :title="__('Not buildable yet')">
                        {{ __('Resolve these first: :blockers.', ['blockers' => collect($preview->reasons)->map(fn ($type) => $type->label())->implode(', ')]) }}
                    </x-ui.alert>
                @else
                    <x-ui.card muted>
                        <table class="w-full text-sm">
                            <caption class="sr-only">{{ __('Invoice lines') }}</caption>
                            <thead class="text-left text-xs text-text-muted uppercase">
                                <tr><th class="py-1">{{ __('Product') }}</th><th class="py-1">{{ __('Description') }}</th><th class="py-1 text-right">{{ __('Qty') }}</th><th class="py-1 text-right">{{ __('Amount') }}</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($preview->lines as $line)
                                    <tr wire:key="line-{{ $loop->index }}" class="border-t border-border">
                                        <td class="py-2 font-mono">{{ $line->productNumber }}</td>
                                        <td class="py-2">{{ $line->description }}</td>
                                        <td class="py-2 text-right tabular-nums">{{ $line->quantity }}</td>
                                        <td class="py-2"><x-ui.money :minor="$line->totalMinor()" :currency="$preview->currency" /></td>
                                    </tr>
                                @endforeach
                                <tr class="border-t border-border-strong font-semibold">
                                    <td class="py-2" colspan="3">{{ __('Total') }}</td>
                                    <td class="py-2"><x-ui.money :minor="$preview->totalMinor()" :currency="$preview->currency" with-currency /></td>
                                </tr>
                            </tbody>
                        </table>
                    </x-ui.card>
                    <p class="text-xs text-text-muted">{{ __('The customer, layout and terms come from e-conomic when the draft is created.') }}</p>
                @endif
                @break

            @case('history')
                @php($history = $this->history)
                <x-ui.section-heading as="h4">{{ __('Activity') }}</x-ui.section-heading>
                <ul class="flex flex-col gap-2 text-sm">
                    @forelse ($history['activity'] as $entry)
                        <li wire:key="activity-{{ $entry->id }}" class="flex flex-col">
                            <span><span class="font-medium text-text">{{ \App\Support\AuditEntryPresenter::event($entry) }}</span> · {{ \App\Support\AuditEntryPresenter::causer($entry) }} · <x-ui.datetime :value="$entry->created_at" /></span>
                            <span class="text-text-secondary">{{ \App\Support\AuditEntryPresenter::summary($entry) }}</span>
                        </li>
                    @empty
                        <li class="text-text-muted">{{ __('Nothing changed by a person yet.') }}</li>
                    @endforelse
                </ul>
                <x-ui.section-heading as="h4">{{ __('Blocker history') }}</x-ui.section-heading>
                <ul class="flex flex-col gap-1 text-sm">
                    @forelse ($history['blockers'] as $entry)
                        <li wire:key="blocker-history-{{ $entry->id }}">
                            <span class="font-medium text-text">{{ $entry->type->label() }}</span>
                            · {{ __('found') }} <x-ui.datetime :value="$entry->detected_at" />
                            @if ($entry->resolved_at)
                                · {{ $entry->resolution?->label() }} <x-ui.datetime :value="$entry->resolved_at" />@if ($entry->resolver) ({{ $entry->resolver->name }})@endif
                            @else
                                · <span class="text-attention-text">{{ __('open') }}</span>
                            @endif
                        </li>
                    @empty
                        <li class="text-text-muted">{{ __('No blockers so far.') }}</li>
                    @endforelse
                </ul>
                <x-ui.section-heading as="h4">{{ __('Imports') }}</x-ui.section-heading>
                <ul class="flex flex-col gap-1 text-sm">
                    @forelse ($history['records'] as $record)
                        <li wire:key="record-{{ $record->id }}"><x-ui.datetime :value="$record->received_at" /> · {{ $record->status->label() }}@if ($record->reason_code) · {{ $record->reason_code->label() }}@endif</li>
                    @empty
                        <li class="text-text-muted">{{ \App\Support\Format::EMPTY }}</li>
                    @endforelse
                </ul>
                <x-ui.section-heading as="h4">{{ __('e-conomic calls') }}</x-ui.section-heading>
                <ul class="flex flex-col gap-1 text-sm">
                    @forelse ($history['calls'] as $call)
                        <li wire:key="call-{{ $call->id }}" class="font-mono text-xs">{{ $call->method }} {{ $call->endpoint }} · {{ $call->status_code ?? '—' }}</li>
                    @empty
                        <li class="text-text-muted">{{ __('None yet.') }}</li>
                    @endforelse
                </ul>
                @break

            @default
                @php($stopsBlocked = collect($blockedFields)->keys()->contains(fn ($field) => str_starts_with($field, 'locations.')))
                <div class="flex flex-col gap-2">
                    <x-ui.section-heading as="h4">{{ __('Route') }}</x-ui.section-heading>
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($item->locations as $location)
                            @php($locationBlocker = $blockedFields['locations.'.$location->sequence.'.address'] ?? null)
                            <li wire:key="location-{{ $location->id }}" @class(['flex flex-wrap items-center gap-2 rounded-card px-2 py-1', 'bg-danger-bg' => $locationBlocker !== null])>
                                <span class="w-16 text-xs text-text-muted">{{ $location->role->label() }}</span>
                                <span @class(['text-text', 'font-semibold text-danger' => $locationBlocker !== null])>{{ $location->address }}</span>
                                @if ($location->is_placeholder)
                                    <span class="text-xs text-text-muted">{{ __('Placeholder') }}</span>
                                @elseif ($location->country_code)
                                    <span class="rounded-chip bg-neutral-bg px-2 py-0.5 text-xs font-semibold text-neutral-text">{{ $location->country_code }}</span>
                                    <span class="text-xs text-text-muted">{{ $location->country_method?->label() }} · {{ $location->country_confidence }}%@if ($location->country_pinned) · {{ __('this hire only') }}@endif</span>
                                @else
                                    <span class="rounded-chip bg-danger-bg px-2 py-0.5 text-xs font-semibold text-danger">?</span>
                                @endif
                                @if (! $location->is_placeholder && ! $item->status->hasDraft() && $item->status !== \App\Enums\ItemStatus::Excluded)
                                    @can(\App\Enums\Permission::BlockersResolveProduct->value)
                                        <x-ui.button variant="ghost" size="sm" wire:click="openCountry({{ $location->id }})">{{ $location->country_code ? __('Change country') : __('Choose country') }}</x-ui.button>
                                    @endcan
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="text-sm">
                        {{ __('Scope') }}:
                        @if ($item->trip_scope_resolved_at === null)
                            <span class="text-text-muted">{{ __('Pending') }}</span>
                        @else
                            <x-ui.scope-chip :scope="\App\Livewire\Pages\Hires::scopeChip($item->trip_scope)" />
                        @endif
                        @if ($stopsBlocked)<span class="text-danger">· {{ __('Choose the missing countries to decide the product.') }}</span>@endif
                    </p>
                </div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-8 gap-y-2 text-sm">
                    <dt class="text-text-muted">{{ __('Source') }}</dt>
                    <dd>{{ $item->source->name }}</dd>
                    <dt class="text-text-muted">{{ __('Booking ref') }}</dt>
                    <dd class="font-mono">{{ $item->booking_ref ?? \App\Support\Format::EMPTY }}</dd>
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['item.service_started_at'])])>{{ __('Pickup') }}</dt>
                    <dd>{{ $item->service_started_at?->setTimezone($item->source_time_zone ?? \App\Support\Format::displayTimezone())->format('d-m-Y H:i') ?? \App\Support\Format::EMPTY }} <span class="text-text-muted">{{ $item->source_time_zone }}</span></dd>
                    <dt class="text-text-muted">{{ __('Drop-off') }}</dt>
                    <dd>{{ $item->service_ended_at?->setTimezone($item->source_time_zone ?? \App\Support\Format::displayTimezone())->format('d-m-Y H:i') ?? \App\Support\Format::EMPTY }}</dd>
                    <dt class="text-text-muted">{{ __('Vehicle') }}</dt>
                    <dd>{{ $item->vehicle_type ?? \App\Support\Format::EMPTY }}</dd>
                    <dt @class(['text-text-muted', 'font-semibold text-danger' => isset($blockedFields['item.status_in_source'])])>{{ __('Status in source') }}</dt>
                    <dd>{{ $item->status_in_source }}</dd>
                    <dt class="text-text-muted">{{ __('Client reference') }}</dt>
                    <dd>{{ $item->client_reference ?? \App\Support\Format::EMPTY }}</dd>
                </dl>
        @endswitch
    </div>

    {{-- Fix modals --}}
    <x-ui.modal wire:model="showCountry" :title="__('Choose the country')">
        <form id="country-form" wire:submit="saveCountry" class="flex flex-col gap-4">
            @php($countryLocation = $item->locations->firstWhere('id', $countryLocationId))
            <p class="text-sm break-words text-text-secondary">{{ $countryLocation?->address }}</p>
            <x-ui.field :label="__('Country')" for="hire-country-code" name="country_code" required>
                <x-ui.select id="hire-country-code" name="country_code" wire:model="countryCode" :options="\App\Support\CountryOptions::all()" :placeholder="__('Choose a country')" :invalid="$errors->has('country_code')" required />
            </x-ui.field>
            <x-ui.toggle id="hire-country-remember" name="rememberForAddress" wire:model="rememberForAddress" :label="__('Remember for this address')" :description="__('Every hire with this address gets the country and is checked again. Off: this hire only.')" />
            @error('address')
                <x-ui.alert variant="danger">{{ $message }}</x-ui.alert>
            @enderror
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showCountry', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="country-form" target="saveCountry">{{ __('Save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showMerchant" :title="__('Paid by payment link?')">
        <form id="merchant-form" wire:submit="saveMerchant" class="flex flex-col gap-4" x-data>
            <fieldset class="flex flex-col gap-2">
                <legend class="mb-1 text-sm font-semibold text-text">{{ __('Was a payment link sent for this hire?') }}</legend>
                <label class="flex items-center gap-2 text-sm"><input type="radio" id="merchant-yes" name="merchantAnswer" value="yes" wire:model="merchantAnswer" class="text-accent" /> {{ __('Yes: add the payment link charge') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="radio" id="merchant-no" name="merchantAnswer" value="no" wire:model="merchantAnswer" class="text-accent" /> {{ __('No') }}</label>
                @error('merchantAnswer')<p class="text-sm text-danger">{{ $message }}</p>@enderror
                @error('applies')<p class="text-sm text-danger">{{ $message }}</p>@enderror
            </fieldset>
            @php($charge = $this->merchantChargePreview())
            <div x-show="$wire.merchantAnswer === 'yes'" class="flex flex-col gap-4">
                @if ($charge !== null)
                    <x-ui.alert variant="info">
                        {{ __('Adds a line with product :product: :amount.', ['product' => app(\App\Settings\InvoicingSettings::class)->product_merchant_charge, 'amount' => \App\Support\Format::amount($charge, $item->currency)]) }}
                    </x-ui.alert>
                @endif
                <x-ui.field :label="__('Link sent on')" for="merchant-date" name="link_sent_on">
                    <x-ui.date-input id="merchant-date" name="link_sent_on" wire:model="merchantLinkSentOn" />
                </x-ui.field>
            </div>
            <x-ui.field :label="__('Note')" for="merchant-note" name="note">
                <x-ui.textarea id="merchant-note" name="note" wire:model="merchantNote" rows="2" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showMerchant', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="merchant-form" target="saveMerchant">{{ __('Save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showRecipient" :title="__('Ad hoc recipient')">
        <form id="recipient-form" wire:submit="saveRecipient" class="flex flex-col gap-4">
            <x-ui.field :label="__('Name')" for="recipient-name" name="recipient_name" required>
                <x-ui.input id="recipient-name" name="recipient_name" wire:model="recipientName" :invalid="$errors->has('recipient_name')" required />
            </x-ui.field>
            <x-ui.field :label="__('Street')" for="recipient-street" name="recipient_street" :hint="__('Needed when you give an address.')">
                <x-ui.input id="recipient-street" name="recipient_street" wire:model="recipientStreet" maxlength="250" :invalid="$errors->has('recipient_street')" />
            </x-ui.field>
            <div class="grid grid-cols-[8rem_1fr] gap-3">
                <x-ui.field :label="__('Postcode')" for="recipient-zip" name="recipient_zip">
                    <x-ui.input id="recipient-zip" name="recipient_zip" wire:model="recipientZip" maxlength="50" :invalid="$errors->has('recipient_zip')" />
                </x-ui.field>
                <x-ui.field :label="__('City')" for="recipient-city" name="recipient_city">
                    <x-ui.input id="recipient-city" name="recipient_city" wire:model="recipientCity" maxlength="250" :invalid="$errors->has('recipient_city')" />
                </x-ui.field>
            </div>
            <x-ui.field :label="__('Country')" for="recipient-country" name="recipient_country_code">
                <x-ui.select id="recipient-country" name="recipient_country_code" wire:model="recipientCountryCode" :options="\App\Support\CountryOptions::all()" :placeholder="__('No country')" :invalid="$errors->has('recipient_country_code')" />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showRecipient', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="recipient-form" target="saveRecipient">{{ __('Save') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showExclude" :title="__('Exclude :ref', ['ref' => $item->external_ref])">
        <form id="exclude-form" wire:submit="exclude" class="flex flex-col gap-4">
            <p class="text-sm text-text-secondary">{{ __('An excluded hire is never invoiced. A person can include it again.') }}</p>
            <x-ui.field :label="__('Reason')" for="exclude-reason" name="reason" required>
                <x-ui.textarea id="exclude-reason" name="reason" wire:model="excludeReason" rows="3" :invalid="$errors->has('reason')" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showExclude', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="exclude-form" target="exclude">{{ __('Exclude') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showOverride" :title="__('Override the blocker')">
        <form id="override-form" wire:submit="override" class="flex flex-col gap-4">
            <p class="text-sm text-text-secondary">{{ __('The hire goes ahead despite this blocker. Say why; it is kept in the history.') }}</p>
            <x-ui.field :label="__('Note')" for="override-note" name="note" required>
                <x-ui.textarea id="override-note" name="note" wire:model="overrideNote" rows="3" :invalid="$errors->has('note')" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showOverride', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="override-form" target="override">{{ __('Override') }}</x-ui.button>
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
