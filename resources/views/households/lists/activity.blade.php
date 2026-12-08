@extends('layouts.app')
@section('title', 'Activity · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => 'All activity', 'subtitle' => $events->total().' event(s), newest first.'])
<section class="card">
    @forelse($events as $event)
        @include('households.partials.event-row')
    @empty
        <div class="empty">No activity stored yet.</div>
    @endforelse
    @include('households.partials.pager', ['page' => $events])
</section>
@endsection
