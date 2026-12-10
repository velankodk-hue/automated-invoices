{{--
    Menu that opens below its trigger. Keyboard: Enter/Space/↓ opens, ↑/↓/Home/End move, Esc closes.
    Props:
      align  start | end   (default end)
      width  Tailwind width class for the panel (default w-56)
      dark   bool, the trigger sits on the ink sidebar (panel opens upwards)
    Slots:
      trigger  a <button>; give it aria-haspopup="menu" and x-bind:aria-expanded="open"
               (attributes in the markup survive Livewire re-renders)
      default  x-ui.dropdown.item elements
--}}
@props(['align' => 'end', 'width' => 'w-56', 'dark' => false])

@php
    $placement = ($dark ? 'top' : 'bottom').'-'.($align === 'start' ? 'start' : 'end');
@endphp

<div
    x-data="{
        open: false,
        items() { return [...this.$refs.panel.querySelectorAll('[role=menuitem]:not([disabled])')] },
        show() { this.open = true; this.$nextTick(() => this.items()[0]?.focus()) },
        hide(focusTrigger = true) { this.open = false; if (focusTrigger) this.$refs.trigger.querySelector('button, a')?.focus() },
        move(step) {
            const items = this.items();
            const index = items.indexOf(document.activeElement);
            items[(index + step + items.length) % items.length]?.focus();
        },
    }"
    x-on:keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); hide() }"
    x-on:click.outside="open && hide(false)"
    {{ $attributes->class('relative inline-block') }}
>
    <div
        x-ref="trigger"
        x-on:click="open ? hide() : show()"
        x-on:keydown.down.prevent="show()"
        {{-- A real box (not display: contents), so x-anchor can measure where the panel goes. --}}
        class="flex"
    >
        {{ $trigger }}
    </div>

    <div
        x-ref="panel"
        x-cloak
        x-show="open"
        x-transition.opacity.duration.100ms
        x-anchor.{{ $placement }}.offset.6="$refs.trigger"
        role="menu"
        x-on:keydown.down.prevent="move(1)"
        x-on:keydown.up.prevent="move(-1)"
        x-on:keydown.home.prevent="items()[0]?.focus()"
        x-on:keydown.end.prevent="items().at(-1)?.focus()"
        x-on:keydown.tab="hide(false)"
        x-on:click="hide(false)"
        class="{{ $width }} z-50 rounded-control border border-border bg-surface py-1 text-text"
    >
        {{ $slot }}
    </div>
</div>
