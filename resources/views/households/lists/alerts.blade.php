@extends('layouts.app')
@section('title', 'Alerts · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => 'All alerts', 'subtitle' => $alerts->total().' alert(s), newest first.'])
<section class="card">
    @forelse($alerts as $alert)
        @include('households.partials.alert-row')
    @empty
        <div class="empty">No alerts yet.</div>
    @endforelse
    @include('households.partials.pager', ['page' => $alerts])
</section>
@endsection
