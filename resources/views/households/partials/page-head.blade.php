{{-- Header of a household sub-page: back link, title and the menu. Needs $household, $role, $title; optional $subtitle. --}}
<div class="section-head" style="margin-bottom:20px">
    <div>
        <a href="{{ route('households.show', $household) }}" style="font-size:13px;font-weight:650">← {{ $household->name }}</a>
        <h1 style="margin-top:8px">{{ $title }}</h1>
        @isset($subtitle)<p class="muted" style="margin:0">{{ $subtitle }}</p>@endisset
    </div>
    @include('households.partials.manage-menu')
</div>
