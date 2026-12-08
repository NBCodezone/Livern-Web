{{-- One family member row. Needs $member (with pivot role). --}}
<div class="list-row"><div><div class="list-main">{{ $member->name }}</div><div class="list-sub">{{ $member->email }}</div></div><span class="badge neutral">{{ ucfirst($member->pivot->role) }}</span></div>
