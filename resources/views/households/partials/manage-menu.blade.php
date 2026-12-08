{{-- Burger button and side menu for a household: full lists and management pages. Needs $household and $role. --}}
@php
    $menuLinks = [
        'View' => [
            ['households.show', 'Dashboard', '▦'],
            ['households.all.devices', 'Doors & devices', '◧'],
            ['households.all.door-history', 'Door history', '⇆'],
            ['households.all.activity', 'All activity', '≡'],
            ['households.all.alerts', 'All alerts', '!'],
            ['households.summary', 'Today’s summary', '☀'],
        ],
        'Manage' => [
            ['households.manage.sensors', $role === 'admin' ? 'Home & sensors · pair devices' : 'Home & sensors', '⌂'],
            ['households.manage.family', $role === 'admin' ? 'Family & invitations' : 'Family', '☺'],
            ['households.manage.alerts', 'Alert settings', '⚙'],
        ],
    ];
@endphp
<style>
    .menu-btn{display:inline-flex;align-items:center;gap:8px;background:#fff;border:1px solid #cfddd3;border-radius:9px;color:#245a41;padding:10px 13px;font:inherit;font-size:14px;font-weight:700;cursor:pointer}
    .menu-btn:hover{background:#f0f7f2}.menu-btn .bars{display:grid;gap:3px}.menu-btn .bars i{display:block;width:16px;height:2px;border-radius:2px;background:currentColor}
    .drawer-backdrop{position:fixed;inset:0;background:rgba(20,37,30,.35);z-index:60;opacity:0;pointer-events:none;transition:opacity .2s}
    .drawer{position:fixed;top:0;right:0;bottom:0;width:min(330px,88vw);background:#fff;z-index:61;transform:translateX(100%);transition:transform .22s ease;display:flex;flex-direction:column;box-shadow:-12px 0 32px rgba(20,37,30,.15)}
    .drawer-open .drawer{transform:none}.drawer-open .drawer-backdrop{opacity:1;pointer-events:auto}
    .drawer-head{display:flex;align-items:center;justify-content:space-between;padding:18px 20px;border-bottom:1px solid #e3ebe6}
    .drawer-head strong{font-size:16px}.drawer-close{background:none;border:0;font-size:24px;line-height:1;color:#51655b;cursor:pointer;padding:4px 8px}
    .drawer nav{overflow:auto;padding:8px 12px 20px}.drawer h4{margin:16px 10px 6px;font-size:11px;text-transform:uppercase;letter-spacing:.1em;color:#738078}
    .drawer a{display:flex;align-items:center;gap:12px;padding:11px 10px;border-radius:9px;color:#14251e;font-weight:600;font-size:14px}
    .drawer a:hover{background:#f0f7f2;text-decoration:none}.drawer a.active{background:#e7f4eb;color:#176b4a}
    .drawer a span{width:22px;text-align:center;color:#438264}
    @media(prefers-reduced-motion:reduce){.drawer,.drawer-backdrop{transition:none}}
</style>
<button type="button" class="menu-btn" data-menu-open aria-controls="household-menu" aria-expanded="false">
    <span class="bars" aria-hidden="true"><i></i><i></i><i></i></span> Menu
</button>
<div class="drawer-backdrop" data-menu-close></div>
<aside class="drawer" id="household-menu" aria-label="{{ $household->name }} menu" aria-hidden="true">
    <div class="drawer-head"><strong>{{ $household->name }}</strong><button type="button" class="drawer-close" data-menu-close aria-label="Close menu">×</button></div>
    <nav>
        @foreach($menuLinks as $group => $links)
            <h4>{{ $group }}</h4>
            @foreach($links as [$name, $text, $icon])
                <a href="{{ route($name, $household) }}" @class(['active' => request()->routeIs($name)]) tabindex="-1"><span aria-hidden="true">{{ $icon }}</span>{{ $text }}</a>
            @endforeach
        @endforeach
        <h4>Account</h4>
        <a href="{{ route('dashboard') }}" tabindex="-1"><span aria-hidden="true">⇄</span>All my households</a>
    </nav>
</aside>
<script>
(function () {
    var root = document.documentElement, drawer = document.getElementById('household-menu');
    var opener = document.querySelector('[data-menu-open]');
    function set(open) {
        root.classList.toggle('drawer-open', open);
        drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        opener.setAttribute('aria-expanded', open ? 'true' : 'false');
        drawer.querySelectorAll('a').forEach(function (a) { a.tabIndex = open ? 0 : -1; });
        if (open) { drawer.querySelector('.drawer-close').focus(); } else { opener.focus(); }
    }
    opener.addEventListener('click', function () { set(true); });
    document.querySelectorAll('[data-menu-close]').forEach(function (el) { el.addEventListener('click', function () { set(false); }); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && root.classList.contains('drawer-open')) set(false); });
})();
</script>
