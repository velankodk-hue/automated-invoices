{{--
    An invoice snapshot laid out like an e-conomic invoice: customer block left, settings right,
    the lines and the totals. Used by the invoice sheet and the hire sheet's Invoice preview tab.
    Expects: $invoice (App\Models\Invoice with lines loaded).
--}}
@php
    $sourceTag = fn (?\App\Enums\ConfigSource $source) => $source === null ? null : $source->label();
    $settings = [
        [__('Invoice date'), $invoice->invoice_date->format('d.m.y'), null],
        [__('Due date'), $invoice->due_date?->format('d.m.y') ?? \App\Support\Format::EMPTY, null],
        [__('Currency'), $invoice->currency, null],
        [__('Payment terms'), (string) $invoice->payment_terms_number, $sourceTag($invoice->payment_terms_source)],
        [__('VAT zone'), (string) $invoice->vat_zone_number, $sourceTag($invoice->vat_zone_source)],
        [__('Layout'), (string) $invoice->layout_number, $sourceTag($invoice->layout_source)],
    ];
    $hasDraft = $invoice->economic_draft_number !== null;
@endphp

<div class="flex flex-col gap-4" data-invoice="{{ $invoice->ulid }}">
    @if ($invoice->total_mismatch_at)
        <x-ui.alert variant="warning" :title="__('Total mismatch')">
            {{ __('e-conomic\'s net total (:theirs) differs from ours (:ours). The draft was kept; compare it in e-conomic.', [
                'theirs' => \App\Support\Format::money($invoice->net_minor, $invoice->currency),
                'ours' => \App\Support\Format::money($invoice->expected_net_minor, $invoice->currency),
            ]) }}
        </x-ui.alert>
    @endif
    @if ($invoice->vat_unexpected_at)
        <x-ui.alert variant="warning" :title="__('Unexpected VAT')">
            {{ __('e-conomic added :vat VAT. The products should carry none; check the product and VAT setup in e-conomic.', ['vat' => \App\Support\Format::money($invoice->vat_minor, $invoice->currency)]) }}
        </x-ui.alert>
    @endif

    <x-ui.card>
        <div class="flex flex-col gap-6">
            <div class="grid gap-6 sm:grid-cols-2">
                <div class="flex flex-col gap-1 text-sm">
                    <span class="text-xs text-text-muted uppercase">{{ __('Customer') }}</span>
                    <span class="font-medium text-text">{{ $invoice->recipient_name }}</span>
                    @foreach ($invoice->recipientAddress()->lines() as $addressLine)
                        <span class="text-text-secondary">{{ $addressLine }}</span>
                    @endforeach
                    <span class="text-text-muted">{{ __('e-conomic customer') }} <span class="font-mono tabular-nums">{{ $invoice->economic_customer_number }}</span>@if ($invoice->customer_name && $invoice->customer_name !== $invoice->recipient_name) · {{ $invoice->customer_name }}@endif</span>
                </div>
                <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-sm sm:justify-self-end">
                    <dt class="text-text-muted">{{ __('Draft no.') }}</dt>
                    <dd class="font-mono tabular-nums">{{ $invoice->economic_draft_number ?? \App\Support\Format::EMPTY }}</dd>
                    @foreach ($settings as [$label, $value, $tag])
                        <dt class="text-text-muted">{{ $label }}</dt>
                        <dd><span class="tabular-nums">{{ $value }}</span>@if ($tag) <span class="text-xs text-text-muted">· {{ $tag }}</span>@endif</dd>
                    @endforeach
                </dl>
            </div>

            @if ($invoice->heading)
                <p class="font-medium text-text">{{ $invoice->heading }}</p>
            @endif

            <table class="w-full text-sm">
                <caption class="sr-only">{{ __('Invoice lines') }}</caption>
                <thead class="text-left text-xs text-text-muted uppercase">
                    <tr>
                        <th class="py-1">{{ __('Product') }}</th>
                        <th class="py-1">{{ __('Description') }}</th>
                        <th class="py-1 text-right">{{ __('Qty') }}</th>
                        <th class="py-1 text-right">{{ __('Unit price') }}</th>
                        <th class="py-1 text-right">{{ __('Amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->lines as $line)
                        <tr wire:key="invoice-line-{{ $line->id }}" class="border-t border-border">
                            <td class="py-2 font-mono">{{ $line->product_number }}</td>
                            <td class="py-2">{{ $line->description }}</td>
                            <td class="py-2 text-right tabular-nums">{{ rtrim(rtrim($line->quantity, '0'), '.') }}</td>
                            <td class="py-2"><x-ui.money :minor="$line->unit_net_price_minor" :currency="$invoice->currency" /></td>
                            <td class="py-2"><x-ui.money :minor="$line->total_net_minor" :currency="$invoice->currency" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <dl class="grid grid-cols-[1fr_auto] gap-x-8 gap-y-1 self-end text-sm">
                <dt class="text-text-muted">{{ __('Net (ours)') }}</dt>
                <dd><x-ui.money :minor="$invoice->expected_net_minor" :currency="$invoice->currency" /></dd>
                @if ($hasDraft)
                    <dt class="text-text-muted">{{ __('Net (e-conomic)') }}</dt>
                    <dd @class(['font-semibold text-danger' => $invoice->total_mismatch_at])><x-ui.money :minor="$invoice->net_minor" :currency="$invoice->currency" /></dd>
                    <dt class="text-text-muted">{{ __('VAT') }}</dt>
                    <dd @class(['font-semibold text-danger' => $invoice->vat_unexpected_at])><x-ui.money :minor="$invoice->vat_minor" :currency="$invoice->currency" /></dd>
                    <dt class="border-t border-border-strong pt-1 font-semibold">{{ __('Total') }}</dt>
                    <dd class="border-t border-border-strong pt-1 font-semibold"><x-ui.money :minor="$invoice->gross_minor" :currency="$invoice->currency" with-currency /></dd>
                @endif
            </dl>
        </div>
    </x-ui.card>

    @if ($hasDraft)
        <div class="flex flex-wrap items-center gap-2">
            @if (config('economic.web_draft_url'))
                <x-ui.button variant="secondary" size="sm" icon="arrow-top-right-on-square" :href="str_replace('{number}', (string) $invoice->economic_draft_number, (string) config('economic.web_draft_url'))" :navigate="false" new-tab>{{ __('Open in e-conomic') }}</x-ui.button>
            @endif
            @can(\App\Enums\Permission::InvoicesView->value)
                <x-ui.button variant="secondary" size="sm" icon="arrow-down-tray" :href="route('invoices.pdf', $invoice)" :navigate="false">{{ __('Download PDF') }}</x-ui.button>
            @endcan
        </div>
    @endif
</div>
