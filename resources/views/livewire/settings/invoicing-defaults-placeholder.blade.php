{{-- Shown while Invoicing defaults loads e-conomic's reference lists (cold cache only). Same shape as the form, so nothing jumps. --}}
<div class="flex max-w-3xl flex-col gap-5" aria-busy="true">
    <span class="sr-only" role="status">{{ __('Loading the invoicing defaults…') }}</span>
    <x-ui.card>
        <div class="flex flex-col gap-6">
            @foreach ([3, 3, 3] as $fields)
                <x-ui.skeleton width="w-32" height="h-4" />
                <div class="grid gap-4 sm:grid-cols-3">
                    @for ($i = 0; $i < $fields; $i++)
                        <div class="flex flex-col gap-1.5">
                            <x-ui.skeleton width="w-24" height="h-3.5" />
                            <x-ui.skeleton />
                        </div>
                    @endfor
                </div>
            @endforeach
            <x-ui.skeleton width="w-20" />
        </div>
    </x-ui.card>
</div>
