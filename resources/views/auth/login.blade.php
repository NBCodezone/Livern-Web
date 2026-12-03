@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<section class="card narrow">
    <div class="eyebrow">Welcome back</div><h1 style="font-size:30px;margin-top:8px">Sign in</h1>
    <form method="post" action="{{ route('login') }}">@csrf
        <label for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
        <label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required>
        <label class="check"><input type="checkbox" name="remember" value="1"> Keep me signed in</label>
        <div class="form-actions"><button class="button" type="submit">Sign in</button></div>
    </form>
    <p class="muted"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
</section>
@endsection
