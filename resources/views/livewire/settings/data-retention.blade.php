<x-ui.card class="max-w-3xl">
    <form wire:submit="save" class="flex flex-col gap-6">
        <x-ui.alert variant="warning" :title="__('Defaults awaiting the accountant')">
            {{ __('These periods follow the proposal in client-questions A4. Invoices, hires, client links, payment link answers and the activity log are accounting records: they are never deleted here.') }}
        </x-ui.alert>

        @foreach ([
            ['apiLogsEnabled', 'apiLogsDays', 'api_logs_days', __('Delete API logs'), __('Days to keep API logs')],
            ['failedJobsEnabled', 'failedJobsDays', 'failed_jobs_days', __('Delete failed background jobs'), __('Days to keep failed jobs')],
            ['notificationsEnabled', 'notificationsDays', 'notifications_days', __('Delete old notifications'), __('Days to keep notifications')],
        ] as [$flag, $days, $field, $label, $daysLabel])
            <div class="flex flex-wrap items-end justify-between gap-4" wire:key="retention-{{ $field }}">
                <x-ui.toggle id="retention-{{ $flag }}" name="{{ $flag }}" wire:model="{{ $flag }}" :label="$label" />
                <x-ui.field :label="$daysLabel" for="retention-{{ $field }}" name="{{ $field }}">
                    <x-ui.input id="retention-{{ $field }}" name="{{ $field }}" type="number" wire:model="{{ $days }}" :min="$ranges[$field][0]" :max="$ranges[$field][1]" class="max-w-28 tabular-nums" required :invalid="$errors->has($field)" />
                </x-ui.field>
            </div>
        @endforeach

        <div class="flex flex-col gap-4 border-t border-border pt-5">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <x-ui.toggle
                    id="retention-redaction"
                    name="redactionEnabled"
                    wire:model="redactionEnabled"
                    :label="__('Redact personal data in imported records')"
                    :description="__('Names, phones and emails of passengers, bookers and chauffeurs become [redacted]. Amounts, refs, routes and client data stay. This cannot be undone.')"
                />
                <x-ui.field :label="__('After months')" for="retention-redaction_after_months" name="redaction_after_months">
                    <x-ui.input id="retention-redaction_after_months" name="redaction_after_months" type="number" wire:model="redactionAfterMonths" :min="$ranges['redaction_after_months'][0]" :max="$ranges['redaction_after_months'][1]" class="max-w-28 tabular-nums" required :invalid="$errors->has('redaction_after_months')" />
                </x-ui.field>
            </div>
            @php($preview = $this->redactionPreview)
            <p class="text-sm text-text-muted">
                {{ __('With the saved setting, a run now would redact :raw imported records and :items hires.', ['raw' => $preview['raw_records'], 'items' => $preview['billable_items']]) }}
            </p>
        </div>

        <div><x-ui.button type="submit" target="save">{{ __('Save') }}</x-ui.button></div>
    </form>

    <x-ui.password-confirmation id="retention-password-confirmation" />
</x-ui.card>
