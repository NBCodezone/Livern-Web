@extends('layouts.app')

@section('title', 'Family activity dashboard')

@section('content')
<section class="hero">
    <div class="eyebrow">Calm, connected care</div>
    <h1>A clearer picture of home.</h1>
    <p>LIVERN brings household activity, device status and family access together in one private dashboard.</p>
    <div class="hero-actions">
        <a class="button" href="{{ route('register') }}">Create a household</a>
        <a class="button secondary" href="{{ route('login') }}">Sign in</a>
    </div>
</section>
<section class="grid grid-3" style="margin-top:20px">
    <article class="card"><div class="eyebrow">Private by design</div><h2 style="margin-top:8px">Household-level access</h2><p class="muted">Invite family members and choose administrator or viewer access. Each household is kept separate.</p></article>
    <article class="card"><div class="eyebrow">One view</div><h2 style="margin-top:8px">Activity and devices</h2><p class="muted">See motion history, device health and agreed alerts in a clear, browser-based dashboard.</p></article>
    <article class="card"><div class="eyebrow">Human support</div><h2 style="margin-top:8px">Not emergency response</h2><p class="muted">LIVERN is designed for family monitoring, not as a certified emergency response service.</p></article>
</section>
@endsection
