<div class="contents">
    <x-ui.page-header :title="__('Dashboard')" :subtitle="__('What needs a person today, and how the last imports went.')" />

    <div class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
        <x-ui.stat-tile :label="__('Blocked')" value="—" variant="attention" />
        <x-ui.stat-tile :label="__('Queued / processing')" value="—" variant="queued" />
        <x-ui.stat-tile :label="__('Drafts created today')" value="—" variant="done" />
        <x-ui.stat-tile :label="__('Failed')" value="—" variant="danger" />
        <x-ui.stat-tile :label="__('Changed after draft')" value="—" />
    </div>

    @include('partials.coming-soon', ['icon' => 'squares-2x2', 'phase' => 9])
</div>
