{{--
    Toast stack. Place once in the layout. Show a toast from Livewire with
    $this->toast(__('Saved.'), Tone::Done) (trait App\Livewire\Concerns\DispatchesToasts), or from
    Alpine with $dispatch('toast', { message: '…', tone: 'done' }). Tones: done | queued | attention | danger.
    Toasts pause while hovered or focused; danger toasts are announced at once (role="alert").
--}}
<div
    x-data="{
        toasts: [],
        add(detail) {
            const data = Array.isArray(detail) ? detail[0] : detail;
            const tone = ['done', 'queued', 'attention', 'danger'].includes(data.tone) ? data.tone : 'done';
            const toast = { id: Date.now() + Math.random(), message: data.message, tone, remaining: tone === 'danger' ? 8000 : 4000, timer: null, started: 0 };
            this.toasts.push(toast);
            this.resume(toast);
        },
        pause(toast) { clearTimeout(toast.timer); toast.remaining -= Date.now() - toast.started },
        resume(toast) { toast.started = Date.now(); toast.timer = setTimeout(() => this.remove(toast.id), toast.remaining) },
        remove(id) { this.toasts = this.toasts.filter((toast) => toast.id !== id) },
    }"
    x-on:toast.window="add($event.detail)"
    class="pointer-events-none fixed right-6 bottom-6 z-[60] flex w-90 max-w-[calc(100vw-3rem)] flex-col gap-2"
    aria-live="polite"
>
    <template x-for="toast in toasts" x-bind:key="toast.id">
        <div
            x-bind:role="toast.tone === 'danger' ? 'alert' : 'status'"
            x-on:mouseenter="pause(toast)"
            x-on:mouseleave="resume(toast)"
            x-on:focusin="pause(toast)"
            x-on:focusout="resume(toast)"
            class="pointer-events-auto flex items-start gap-3 rounded-card border px-4 py-3 text-sm"
            x-bind:class="{
                'border-done-bg bg-done-bg text-done-text': toast.tone === 'done',
                'border-queued-bg bg-queued-bg text-queued-text': toast.tone === 'queued',
                'border-attention-border bg-attention-panel text-attention-text': toast.tone === 'attention',
                'border-danger-border bg-danger-bg text-danger': toast.tone === 'danger',
            }"
        >
            <p class="min-w-0 flex-1 font-medium" x-text="toast.message"></p>
            <button type="button" class="shrink-0 opacity-70 hover:opacity-100" x-on:click="remove(toast.id)" aria-label="{{ __('Dismiss') }}">
                @svg('heroicon-o-x-mark', 'size-4', ['aria-hidden' => 'true'])
            </button>
        </div>
    </template>
</div>
