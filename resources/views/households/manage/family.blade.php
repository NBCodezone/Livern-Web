@extends('layouts.app')
@section('title', 'Family · '.$household->name)
@section('content')
@include('households.partials.page-head', ['title' => $role === 'admin' ? 'Family & invitations' : 'Family', 'subtitle' => 'Everyone here sees this home’s activity and gets its alerts.'])

<div class="grid grid-2" style="align-items:start">
    <section class="card">
        <div class="section-head"><h2 style="margin:0">Members</h2><span class="badge">{{ $members->count() }} member(s)</span></div>
        @foreach($members as $member)
            @include('households.partials.member-row')
        @endforeach
    </section>

    @if($role === 'admin')
        <section class="card">
            <form method="post" action="{{ route('households.invite', $household) }}">@csrf
                <h2>Invite family</h2>
                <div class="form-grid">
                    <div><label for="invite_email">Email address</label><input id="invite_email" name="email" type="email" required value="{{ old('email') }}"></div>
                    <div><label for="invite_role">Access</label><select id="invite_role" name="role"><option value="viewer">Viewer</option><option value="admin" @selected(old('role') === 'admin')>Administrator</option></select></div>
                </div>
                <div class="form-actions"><button class="button small" type="submit">Send invitation</button></div>
            </form>
            @if($pendingInvites->isNotEmpty())
                <h3 style="margin-top:22px">Pending invitations</h3>
                @foreach($pendingInvites as $invite)<div class="list-row"><div>{{ $invite->email }}</div><span class="badge neutral">{{ ucfirst($invite->role) }}</span></div>@endforeach
            @endif
        </section>
    @endif
</div>
@endsection
