@extends('layouts.app')
@section('title', 'Choose a new password')
@section('content')
<section class="card narrow">
    <div class="eyebrow">Account recovery</div><h1 style="font-size:30px;margin-top:8px">Choose a new password</h1>
    <form method="post" action="{{ route('password.update') }}">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required>
        <label for="password">New password</label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
        <label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        <div class="form-actions"><button class="button" type="submit">Update password</button></div>
    </form>
</section>
@endsection
