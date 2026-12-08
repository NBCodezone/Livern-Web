{{-- "Show more" link under a list that shows only the first rows. Needs $href, $total; optional $shown (default 5). --}}
@if($total > ($shown ?? 5))
    <div style="text-align:center;margin-top:12px">
        <a class="button secondary small" href="{{ $href }}">Show more ({{ $total }})</a>
    </div>
@endif
