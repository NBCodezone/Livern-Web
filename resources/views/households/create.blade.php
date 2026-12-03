@extends('layouts.app')
@section('title', 'Add household')
@section('content')
<section class="card narrow">
    <div class="eyebrow">New private space</div><h1 style="font-size:30px;margin-top:8px">Add a household</h1>
    <form method="post" action="{{ route('households.store') }}">@csrf
        <label for="name">Household name</label><input id="name" name="name" value="{{ old('name') }}" required maxlength="120">
        <label for="time_zone">Time zone</label>
        <select id="time_zone" name="time_zone" required>
            @foreach(timezone_identifiers_list() as $timezone)
                <option value="{{ $timezone }}" @selected(old('time_zone', 'Europe/Oslo') === $timezone)>{{ $timezone }}</option>
            @endforeach
        </select>
        <div class="form-actions"><button class="button" type="submit">Create household</button></div>
    </form>
</section>
@endsection
