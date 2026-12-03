@extends('layouts.app')
@section('title', 'Verify your email')
@section('content')
<section class="card narrow">
    <div class="eyebrow">One more step</div><h1 style="font-size:30px;margin-top:8px">Verify your email</h1>
    <p class="muted">We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Verify it to open your household dashboard.</p>
    <form method="post" action="{{ route('verification.send') }}">@csrf<button class="button" type="submit">Resend verification link</button></form>
</section>
@endsection
