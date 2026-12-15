<?php

declare(strict_types=1);

namespace App\Actions\Blockers;

use App\Blockers\BlockerEngine;
use App\Enums\AuditEvent;
use App\Enums\Permission;
use App\Events\MerchantChargeDecided;
use App\Models\BillableItem;
use App\Models\MerchantChargeDecision;
use App\Models\Source;
use App\Models\User;
use App\Settings\InvoicingSettings;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * "Paying by payment link?" for one hire, by source and hire ref, so it can be answered before
 * the hire is imported. Yes adds the merchant charge line at the rate of the moment. It can be
 * changed until the draft is being built; every answer is audited (old → new, note).
 */
final readonly class RecordMerchantChargeDecision
{
    public function __construct(
        private InvoicingSettings $settings,
        private BlockerEngine $engine,
    ) {}

    /**
     * @param  string|null  $linkSentOn  Y-m-d: when the payment link was sent (only with Yes)
     *
     * @throws ValidationException
     */
    public function handle(User $actor, Source $source, string $externalRef, bool $applies, ?string $linkSentOn, ?string $note): MerchantChargeDecision
    {
        Gate::forUser($actor)->authorize(Permission::BlockersResolveMerchantCharge->value);

        $externalRef = strtoupper(trim($externalRef));
        $note = $note === null || trim($note) === '' ? null : trim($note);
        $linkSentOn = $applies && $linkSentOn !== null && trim($linkSentOn) !== '' ? trim($linkSentOn) : null;

        Validator::make(['external_ref' => $externalRef, 'link_sent_on' => $linkSentOn, 'note' => $note], [
            'external_ref' => ['required', 'string', 'max:64', 'regex:/^[\x21-\x7E]+$/'],
            'link_sent_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'external_ref.regex' => __('Enter the hire ref as the source shows it, e.g. H1723.'),
        ])->validate();

        $decision = DB::transaction(function () use ($actor, $source, $externalRef, $applies, $linkSentOn, $note): MerchantChargeDecision {
            $item = BillableItem::query()->where('source_id', $source->id)->where('external_ref', $externalRef)->lockForUpdate()->first();

            if ($item?->status->hasDraft() === true) {
                throw ValidationException::withMessages(['applies' => __('The draft is being built or exists, so the answer can\'t change.')]);
            }

            $decision = MerchantChargeDecision::query()->where('source_id', $source->id)->where('external_ref', $externalRef)->lockForUpdate()->first();
            $from = $decision === null ? null : ($decision->applies ? 'yes' : 'no');

            $decision ??= new MerchantChargeDecision(['source_id' => $source->id, 'external_ref' => $externalRef]);
            $decision->fill([
                'billable_item_id' => $item?->id,
                'applies' => $applies,
                'rate_bps' => $this->settings->merchant_charge_rate_bps,
                'payment_link_sent_at' => $linkSentOn === null ? null : CarbonImmutable::parse($linkSentOn.' 12:00'),
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'note' => $note,
            ])->save();

            Audit::record(AuditEvent::MerchantChargeDecided, $decision, [
                'hire' => $externalRef,
                'from' => $from,
                'to' => $applies ? 'yes' : 'no',
                'note' => $note,
            ], $actor);

            MerchantChargeDecided::dispatch($decision);

            return $decision;
        });

        if ($decision->billable_item_id !== null) {
            $this->engine->evaluate([$decision->billable_item_id], allowRequeue: true);
        }

        return $decision;
    }
}
