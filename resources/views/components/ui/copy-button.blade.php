{{--
    Copies the text of another element to the clipboard and confirms with a toast.
    navigator.clipboard only exists in a secure context (https or localhost), so on plain http
    it falls back to selecting the text and document.execCommand('copy'). If that fails too,
    the text stays selected so the user can press ⌘C / Ctrl+C. Don't pass your own x-on:click.
    Props:
      target   id of the element whose text is copied, required
      variant  button variant          (default secondary)
      size     sm | md                 (default sm)
      copied   toast on success        (default "Copied")
      failed   toast on failure        (default "Couldn't copy, select the text manually")
    Slots:
      default  label                   (default "Copy")
--}}
@props([
    'target',
    'variant' => 'secondary',
    'size' => 'sm',
    'copied' => null,
    'failed' => null,
])

<span
    class="inline-flex"
    x-data="{
        copy() {
            const source = document.getElementById(@js($target));
            if (! source) return;

            {{-- execCommand needs the click's user activation, so the fallback runs synchronously, before any await. --}}
            if (! window.isSecureContext || ! navigator.clipboard) {
                this.notify(this.copySelection(source));
                return;
            }

            navigator.clipboard.writeText(source.innerText.trim())
                .then(() => this.notify(true))
                .catch(() => this.notify(this.copySelection(source)));
        },
        notify(copied) {
            this.$dispatch('toast', copied
                ? { message: @js($copied ?? __('Copied')), tone: 'done' }
                : { message: @js($failed ?? __("Couldn't copy, select the text manually")), tone: 'danger' });
        },
        copySelection(source) {
            const selection = window.getSelection();
            const range = document.createRange();
            range.selectNodeContents(source);
            selection.removeAllRanges();
            selection.addRange(range);

            let copied = false;
            try { copied = document.execCommand('copy') } catch { copied = false }
            {{-- Leave the text selected on failure so the user can copy it by hand. --}}
            if (copied) selection.removeAllRanges();

            return copied;
        },
    }"
>
    <x-ui.button
        :variant="$variant"
        :size="$size"
        icon="clipboard-document"
        {{ $attributes->merge(['x-on:click' => 'copy()']) }}
    >{{ $slot->isEmpty() ? __('Copy') : $slot }}</x-ui.button>
</span>
