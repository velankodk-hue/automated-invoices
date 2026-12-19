@php
    $invoice = $this->invoice;
    $item = $invoice->billableItem;
    $changes = $this->changes;
@endphp

<div class="flex flex-col gap-5" data-invoice-sheet="{{ $invoice->reference }}">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex flex-wrap items-center gap-2 text-sm text-text-secondary">
            <x-ui.status-pill :status="\App\Livewire\Pages\Invoices::statusTone($invoice->status)" size="md">{{ $invoice->status->label() }}</x-ui.status-pill>
            <span>{{ __('Hire') }}</span>
            <x-ui.link :href="route('hires', ['status' => 'all', 'hire' => $item->ulid])" class="font-mono">{{ $item->external_ref }}</x-ui.link>
            @if ($invoice->draft_created_at)
                <span aria-hidden="true">·</span>
                <span>{{ __('Created') }} <x-ui.datetime :value="$invoice->draft_created_at" /></span>
            @endif
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($this->canRetry())
                <x-ui.button size="sm" icon="arrow-path" wire:click="retry">{{ __('Retry') }}</x-ui.button>
            @endif
        </div>
    </div>

    @if ($invoice->status === \App\Enums\InvoiceStatus::Failed && $invoice->last_error)
        <x-ui.alert variant="danger" :title="__('The draft was not created')">{{ $invoice->errorMessage() }}</x-ui.alert>
    @endif

    @if ($item->changed_after_draft_at)
        <x-ui.alert variant="warning" :title="__('Changed after draft')">
            <span class="block">{{ __('The source changed this hire after the draft was created. The draft still holds the old data.') }}</span>
            @if ($changes !== [])
                <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1">
                    @foreach ($changes as $change)
                        <dt class="font-medium" wire:key="change-{{ $change['field'] }}">{{ $change['label'] }}</dt>
                        <dd><span class="line-through">{{ $change['old'] }}</span> → <span class="font-medium">{{ $change['new'] }}</span></dd>
                    @endforeach
                </dl>
            @endif
            @if ($this->canReview() && ! $this->canUpdateDraft())
                <span class="mt-2 block">{{ __('The route, client or currency changed: change the draft in e-conomic by hand, then mark it reviewed.') }}</span>
            @endif
            @if ($this->canReview())
                <x-slot:actions>
                    @if ($this->canUpdateDraft())
                        <x-ui.button size="sm" wire:click="updateDraft" wire:confirm="{{ __('Replace the lines of draft :number in e-conomic with the changed hire?', ['number' => $invoice->economic_draft_number]) }}">{{ __('Update draft in e-conomic') }}</x-ui.button>
                    @endif
                    <x-ui.button size="sm" variant="secondary" wire:click="openReview">{{ __('Mark reviewed') }}</x-ui.button>
                </x-slot:actions>
            @endif
        </x-ui.alert>
    @elseif ($invoice->change_reviewed_at)
        <p class="text-sm text-text-muted">
            {{ __('Change reviewed by :name on :date: :note', ['name' => $invoice->changeReviewedBy->name ?? __('System'), 'date' => \App\Support\Format::datetime($invoice->change_reviewed_at), 'note' => $invoice->change_review_note]) }}
        </p>
    @endif

    @include('livewire.invoices.partials.document', ['invoice' => $invoice])

    <div class="flex flex-col gap-2">
        <x-ui.section-heading as="h4">{{ __('e-conomic calls') }}</x-ui.section-heading>
        <ul class="flex flex-col gap-1 text-sm">
            @forelse ($this->calls as $call)
                <li wire:key="call-{{ $call->id }}" class="font-mono text-xs">{{ $call->method }} {{ $call->endpoint }} · {{ $call->status_code ?? \App\Support\Format::EMPTY }}@if ($call->error) · {{ \Illuminate\Support\Str::limit($call->error, 80) }}@endif · <x-ui.datetime :value="$call->created_at" /></li>
            @empty
                <li class="text-text-muted">{{ __('None yet.') }}</li>
            @endforelse
        </ul>
    </div>

    <x-ui.modal wire:model="showReview" :title="__('Mark the change reviewed')">
        <form id="review-form" wire:submit="markReviewed" class="flex flex-col gap-4">
            <p class="text-sm text-text-secondary">{{ __('The flag goes away; the draft and the hire stay as they are. Say what you checked or changed in e-conomic.') }}</p>
            <x-ui.field :label="__('Note')" for="review-note" name="note" required>
                <x-ui.textarea id="review-note" name="note" wire:model="reviewNote" rows="3" :invalid="$errors->has('note')" required />
            </x-ui.field>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" wire:click="$set('showReview', false)">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="review-form" target="markReviewed">{{ __('Mark reviewed') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
