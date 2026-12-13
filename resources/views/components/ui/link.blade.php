{{--
    Text link. Use it for every link in page content (tables, sheets, banners), so app pages
    open with wire:navigate without anyone adding the attribute by hand.
    Props:
      href      required
      navigate  bool|null: open the link with wire:navigate; null (default) = only for app pages (NavigateLink)
    Slots:
      default  link text
--}}
@props(['href', 'navigate' => null])

<a href="{{ $href }}" @if (app(\App\Support\Navigation\NavigateLink::class)->shouldNavigate($href, $navigate)) wire:navigate @endif {{ $attributes }}>{{ $slot }}</a>
