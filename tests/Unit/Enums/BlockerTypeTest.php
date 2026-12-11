<?php

declare(strict_types=1);

use App\Enums\BlockerGroup;
use App\Enums\BlockerKind;
use App\Enums\BlockerType;
use App\Enums\Permission;

it('has the 13 rules of the spec', function (): void {
    expect(BlockerType::cases())->toHaveCount(13);
});

it('marks only the job-raised blockers as raised', function (): void {
    $raised = array_values(array_filter(BlockerType::cases(), fn (BlockerType $type): bool => $type->kind() === BlockerKind::Raised));

    expect($raised)->toBe([
        BlockerType::CustomerInvalidInEconomic,
        BlockerType::PossibleDuplicateInvoice,
        BlockerType::EconomicRejected,
    ]);
});

it('gives each type the permission that fixes it', function (BlockerType $type, Permission $permission): void {
    expect($type->permission())->toBe($permission);
})->with([
    [BlockerType::EconomicConnectionFailed, Permission::SettingsManage],
    [BlockerType::SettingsIncomplete, Permission::SettingsManage],
    [BlockerType::BeforeCutOver, Permission::ItemsExclude],
    [BlockerType::StatusNotImportable, Permission::ItemsExclude],
    [BlockerType::AmountInvalid, Permission::ItemsExclude],
    [BlockerType::CurrencyNotEnabled, Permission::SettingsManage],
    [BlockerType::CustomerNotLinked, Permission::CustomersLink],
    [BlockerType::AdhocRecipientMissing, Permission::ItemsEdit],
    [BlockerType::TripScopeUnresolved, Permission::BlockersResolveProduct],
    [BlockerType::MerchantChargeUnanswered, Permission::BlockersResolveMerchantCharge],
    [BlockerType::CustomerInvalidInEconomic, Permission::CustomersLink],
    [BlockerType::PossibleDuplicateInvoice, Permission::ItemsExclude],
    [BlockerType::EconomicRejected, Permission::InvoicesRetry],
]);

it('sorts by severity from System to Amount', function (): void {
    $types = BlockerType::cases();
    usort($types, fn (BlockerType $a, BlockerType $b): int => $a->severity() <=> $b->severity());

    $groups = array_values(array_unique(array_map(fn (BlockerType $type): string => $type->group()->value, $types)));

    expect($groups)->toBe(array_map(fn (BlockerGroup $group): string => $group->value, BlockerGroup::cases()))
        ->and(array_unique(array_map(fn (BlockerType $type): int => $type->severity(), $types)))->toHaveCount(13);
});

it('has an English and a Danish label for every type', function (BlockerType $type): void {
    foreach (['en', 'da'] as $locale) {
        /** @var array<string, string> $lines */
        $lines = json_decode((string) file_get_contents(lang_path($locale.'.json')), true, flags: JSON_THROW_ON_ERROR);

        expect($lines)->toHaveKey($type->labelKey());
    }
})->with(BlockerType::cases());
