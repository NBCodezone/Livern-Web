@extends('layouts.app')
@section('title', 'Doors & devices · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => 'Doors & devices', 'subtitle' => 'Current state of every sensor. This page updates live.'])
@include('households.partials.overview-styles')
<div data-live="doors">@include('households.partials.doors', ['limit' => null])</div>
@include('households.partials.auto-sync', [
    'syncUrls' => $household->namiPlace ? [route('households.nami.live', $household)] : [],
    'versions' => [$household->liveVersion()],
    'syncStale' => false,
])
@endsection
