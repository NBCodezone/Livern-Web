@extends('layouts.app')
@section('title', 'Create account')
@section('content')
<section class="card narrow">
    <div class="eyebrow">Get started</div><h1 style="font-size:30px;margin-top:8px">Create your account</h1>
    <p class="muted">Your account starts a new household. You can invite family after setup.</p>
    <form method="post" action="{{ route('register') }}">@csrf
        <label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required>
        <label for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>
        <label for="household_name">Household name</label><input id="household_name" name="household_name" value="{{ old('household_name') }}" placeholder="e.g. Our family home" required>
        <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
        <label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <div class="form-actions"><button class="button" type="submit">Create account</button></div>
    </form>
    <p class="muted">Already registered? <a href="{{ route('login') }}">Sign in</a>.</p>
</section>
@endsection
