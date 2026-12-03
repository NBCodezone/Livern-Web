@extends('layouts.app')
@section('title', 'Household invitation')
@section('content')
<section class="card narrow">
    <div class="eyebrow">Family invitation</div><h1 style="font-size:30px;margin-top:8px">Join {{ $invitation->household->name }}</h1>
    <p class="muted">This invitation is for <strong>{{ $invitation->email }}</strong> with <strong>{{ $invitation->role }}</strong> access. It expires {{ $invitation->expires_at->diffForHumans() }}.</p>
    @guest
        <p>Sign in or create an account with the invited email address, then open this invitation link again.</p>
        <a class="button" href="{{ route('login') }}">Sign in</a>
    @else
        @if(!auth()->user()->hasVerifiedEmail())
            <a class="button" href="{{ route('verification.notice') }}">Verify your email first</a>
        @elseif(strtolower(auth()->user()->email) !== strtolower($invitation->email))
            <div class="notice warning">You are signed in as {{ auth()->user()->email }}. Sign out and use the invited email address.</div>
        @else
            <form method="post" action="{{ route('invitations.accept', $token) }}">@csrf<button class="button" type="submit">Accept invitation</button></form>
        @endif
    @endguest
</section>
@endsection
