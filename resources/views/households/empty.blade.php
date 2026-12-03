@extends('layouts.app')
@section('title', 'No household')
@section('content')
<section class="card narrow">
    <div class="eyebrow">Getting started</div><h1 style="font-size:30px;margin-top:8px">Create your household</h1>
    <p class="muted">Set up a private space for your family and connect a Nami test Place when credentials are configured.</p>
    <a class="button" href="{{ route('households.create') }}">Create household</a>
</section>
@endsection
