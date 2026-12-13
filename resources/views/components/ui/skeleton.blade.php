{{--
    Grey placeholder bar shown while a part of the page loads (lazy components, wire:init).
    Hidden from screen readers; put one aria-busy region with a visually hidden label around a group.
    Props:
      width   Tailwind width class (default w-full)
      height  Tailwind height class (default h-control, the height of an input)
--}}
@props(['width' => 'w-full', 'height' => 'h-control'])

<span {{ $attributes->class(['block animate-pulse rounded-control bg-neutral-bg', $width, $height]) }} aria-hidden="true"></span>
