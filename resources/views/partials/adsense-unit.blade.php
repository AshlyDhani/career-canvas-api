{{--
    One AdSense unit, inside an ad position (components/ad-slot). `$reserve` is
    the min-height class that keeps the space for a responsive unit, or '' when
    a promotion is standing in and the unit takes its space only once filled.
--}}
@php
    $fixed = isset($unit['width'], $unit['height']);
@endphp
<div class="mt-3 flex w-full {{ $fixed ? 'justify-center overflow-hidden' : $reserve }}">
    <ins class="ad-unit {{ $fixed ? 'inline-block' : 'block flex-1' }}"
         @if ($fixed) style="width: {{ $unit['width'] }}px; height: {{ $unit['height'] }}px; max-width: 100%;" @endif
         data-ad-client="{{ $unit['client'] }}" data-ad-slot="{{ $unit['slot'] }}"
         @isset($unit['format']) data-ad-format="{{ $unit['format'] }}" @endisset
         @isset($unit['layout']) data-ad-layout="{{ $unit['layout'] }}" @endisset
         @isset($unit['layout_key']) data-ad-layout-key="{{ $unit['layout_key'] }}" @endisset
         @isset($unit['responsive']) data-full-width-responsive="{{ $unit['responsive'] }}" @endisset></ins>
</div>
