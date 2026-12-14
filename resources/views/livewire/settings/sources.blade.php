@php($source = $this->selected)
<div class="flex max-w-3xl flex-col gap-5">
    @if (! $source)
        <x-ui.card :padded="false">
            <x-ui.empty-state icon="arrow-down-tray" :title="__('No import sources')">{{ __('Sources are added with the database seeder; CDS is the first.') }}</x-ui.empty-state>
        </x-ui.card>
    @else
    @if ($this->sources->count() > 1)
        <x-ui.field :label="__('Source')" for="source-key" class="max-w-xs">
            <x-ui.select id="source-key" wire:model.live="sourceKey" :options="$this->sources->pluck('name', 'key')->all()" />
        </x-ui.field>
    @endif

    <x-ui.card>
        <form wire:submit="save" class="flex flex-col gap-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <x-ui.section-heading>{{ $source->name }}</x-ui.section-heading>
                    <x-ui.status-pill :status="$source->is_active ? 'done' : 'neutral'">{{ $source->is_active ? __('Active') : __('Inactive') }}</x-ui.status-pill>
                </div>
                <p class="text-sm text-text-muted">
                    {{ __('Last import') }}:
                    <x-ui.datetime :value="$source->last_import_at" />
                </p>
            </div>

            @if ($source->cut_over_date === null)
                <x-ui.alert variant="warning">{{ __('Set a cut-over date before the first import. Hires before it are never imported.') }}</x-ui.alert>
            @endif

            <x-ui.toggle wire:model="isActive" :label="__('Import from this source')" :description="__('When off, the scheduled task is refused until the source is switched on again.')" />

            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.field :label="__('Cut-over date')" for="cut-over-date" name="cut_over_date" :hint="__('Hires with a service date before this are never imported.')" required>
                    <x-ui.date-input id="cut-over-date" wire:model="cutOverDate" :invalid="$errors->has('cut_over_date')" required />
                </x-ui.field>
                <x-ui.field :label="__('Import window (days)')" for="import-window-days" name="import_window_days" :hint="__('How far back each run looks, 1 to 90.')" required>
                    <x-ui.input id="import-window-days" wire:model="importWindowDays" inputmode="numeric" :invalid="$errors->has('import_window_days')" required />
                </x-ui.field>
                <x-ui.field :label="__('Default currency')" for="default-currency" name="default_currency" required>
                    <x-ui.input id="default-currency" wire:model="defaultCurrency" maxlength="3" autocomplete="off" :invalid="$errors->has('default_currency')" required />
                </x-ui.field>
            </div>

            <div class="-mt-3 flex flex-wrap gap-2">
                <x-ui.button variant="ghost" size="sm" wire:click="setCutOver('this')">{{ __('1st of this month') }}</x-ui.button>
                <x-ui.button variant="ghost" size="sm" wire:click="setCutOver('next')">{{ __('1st of next month') }}</x-ui.button>
            </div>

            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-sm font-semibold text-text">{{ __('Importable statuses') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($this->knownStatuses as $index => $status)
                        <x-ui.checkbox wire:key="status-{{ $index }}" id="importable-status-{{ $index }}" name="importableStatuses[]" wire:model="importableStatuses" value="{{ $status }}" :label="$status" />
                    @endforeach
                </div>
                @error('importable_statuses')
                    <p class="text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
                @error('importable_statuses.*')
                    <p class="text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.field :label="__('Duplicate check until')" for="duplicate-check-until" name="duplicate_check_until" :hint="__('Until this date, new hires are checked against invoices made by hand.')">
                    <x-ui.date-input id="duplicate-check-until" wire:model="duplicateCheckUntil" :invalid="$errors->has('duplicate_check_until')" />
                </x-ui.field>
                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-semibold text-text">{{ __('Product strategy') }}</span>
                    <span class="flex h-control items-center text-base text-text-secondary">{{ $source->product_strategy->label() }}</span>
                </div>
            </div>

            <div><x-ui.button type="submit" target="save">{{ __('Save') }}</x-ui.button></div>
        </form>
    </x-ui.card>

    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="flex flex-col gap-1">
                <x-ui.section-heading>{{ __('MCP access') }}</x-ui.section-heading>
                <p class="text-sm text-text-muted">{{ __('The scheduled task signs in with a token. Each token can import only for this source.') }}</p>
            </div>
            <x-ui.button variant="secondary" icon="key" wire:click="openCreateToken">{{ __('Create token') }}</x-ui.button>
        </div>

        <div class="mt-4">
            <x-ui.table :columns="5" :label="__('Tokens')" min-width="min-w-160" max-height="max-h-96">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Created') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Last used') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Expires') }}</x-ui.table.th>
                    <x-ui.table.th><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>

                @foreach ($this->tokens as $token)
                    <x-ui.table.tr wire:key="token-{{ $token->id }}">
                        <x-ui.table.td header>{{ $token->name }}</x-ui.table.td>
                        <x-ui.table.td muted><x-ui.datetime :value="$token->created_at" /></x-ui.table.td>
                        <x-ui.table.td muted><x-ui.datetime :value="$token->last_used_at" /></x-ui.table.td>
                        <x-ui.table.td muted>
                            @if ($token->expires_at?->isPast())
                                <x-ui.status-pill status="danger">{{ __('Expired') }}</x-ui.status-pill>
                            @else
                                <x-ui.date :value="$token->expires_at" />
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td class="text-right">
                            <x-ui.button variant="ghost" size="sm" icon="trash" wire:click="askRevoke({{ $token->id }})">{{ __('Revoke') }}</x-ui.button>
                        </x-ui.table.td>
                    </x-ui.table.tr>
                @endforeach

                <x-slot:empty>{{ __('No tokens yet.') }}</x-slot:empty>
            </x-ui.table>
        </div>
    </x-ui.card>

    <x-ui.modal wire:model="showEarlierCutOverWarning" :title="__('Move the cut-over date earlier?')">
        <x-ui.alert variant="warning">
            {{ __('Hires between :new and :old will be imported on the next run. Some of them may already have been invoiced by hand; check them before creating drafts.', [
                'new' => $cutOverDate,
                'old' => $source->cut_over_date?->toDateString(),
            ]) }}
        </x-ui.alert>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showEarlierCutOverWarning', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="acknowledgeEarlierCutOver">{{ __('Move it earlier') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showCreateToken" :title="__('Create token')">
        <form id="create-token-form" wire:submit="createToken" class="flex flex-col gap-4">
            <x-ui.field :label="__('Name')" for="token-name" name="name" :hint="__('Where the token is used, e.g. the scheduled task.')" required>
                <x-ui.input id="token-name" wire:model="tokenName" maxlength="100" autocomplete="off" :invalid="$errors->has('name')" required />
            </x-ui.field>
            <x-ui.field :label="__('Valid for (days)')" for="token-days" name="days" required>
                <x-ui.input id="token-days" wire:model="tokenDays" inputmode="numeric" :invalid="$errors->has('days')" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showCreateToken', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="create-token-form" target="createToken" icon="key">{{ __('Create token') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showNewToken" :title="__('Your new token')">
        <div class="flex flex-col gap-4">
            <x-ui.alert variant="warning">{{ __('Copy it now: it is shown only once. Store it in the scheduled task\'s connector settings, never in a chat or a file.') }}</x-ui.alert>
            @if ($newToken !== null)
                <code id="new-ingest-token" class="block rounded-control border border-border bg-surface-muted p-3 font-mono text-sm break-all text-text">{{ $newToken }}</code>
                <div><x-ui.copy-button target="new-ingest-token" /></div>
            @endif
        </div>
        <x-slot:footer>
            <x-ui.button wire:click="closeNewToken">{{ __('Done') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal wire:model="showRevokeToken" :title="__('Revoke token?')">
        <p class="text-base text-text-secondary">{{ __('The scheduled task using it can no longer import until it gets a new token.') }}</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showRevokeToken', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button variant="danger" wire:click="revoke">{{ __('Revoke') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.password-confirmation id="sources-password-confirmation" />
    @endif
</div>
