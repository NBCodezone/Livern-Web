@extends('layouts.app')
@section('title', 'Reset password')
@section('content')
<section class="card narrow">
    <div class="eyebrow">Account recovery</div><h1 style="font-size:30px;margin-top:8px">Reset your password</h1>
    <p class="muted">We will email a secure reset link if the address belongs to an account.</p>
    <form method="post" action="{{ route('password.email') }}">@csrf
        <label for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>
        <div class="form-actions"><button class="button" type="submit">Send reset link</button></div>
    </form>
</section>
@endsection
