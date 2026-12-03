<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'LIVERN') · LIVERN</title>
    <style>
        :root{font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:#14251e;background:#f4f7f5;font-synthesis:none}
        *{box-sizing:border-box}body{margin:0}a{color:#176b4a;text-decoration:none}a:hover{text-decoration:underline}
        .topbar{height:72px;background:#fff;border-bottom:1px solid #e3ebe6;display:flex;align-items:center;justify-content:space-between;padding:0 max(24px,calc((100vw - 1180px)/2));gap:20px}
        .brand{font-size:20px;font-weight:800;letter-spacing:-.04em;color:#163d2e}.brand span{color:#53a77d}
        .nav{display:flex;align-items:center;gap:18px;font-size:14px}.nav form{margin:0}.nav button{background:none;border:0;color:#51655b;padding:0;font:inherit;cursor:pointer}
        .container{max-width:1180px;margin:0 auto;padding:34px 24px 72px}.narrow{max-width:520px;margin:32px auto}
        h1{font-size:clamp(28px,4vw,40px);line-height:1.1;letter-spacing:-.045em;margin:0 0 10px}h2{font-size:19px;letter-spacing:-.025em;margin:0 0 16px}h3{font-size:15px;margin:0 0 12px}
        p{line-height:1.6}.muted{color:#718078}.eyebrow{text-transform:uppercase;letter-spacing:.12em;color:#438264;font-size:11px;font-weight:800}
        .grid{display:grid;gap:18px}.grid-2{grid-template-columns:repeat(2,minmax(0,1fr))}.grid-3{grid-template-columns:repeat(3,minmax(0,1fr))}.grid-4{grid-template-columns:repeat(4,minmax(0,1fr))}
        .card{background:#fff;border:1px solid #e2eae5;border-radius:16px;padding:22px;box-shadow:0 5px 22px rgba(34,68,49,.035);min-width:0}
        .hero{padding:42px;background:linear-gradient(130deg,#e7f4eb,#f8fbf8 66%);border:1px solid #dcebe0;border-radius:24px}
        .hero p{max-width:650px;color:#586b60;font-size:17px}.hero-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:24px}
        .button{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#176b4a;border:1px solid #176b4a;border-radius:9px;color:#fff;padding:11px 16px;font-weight:700;font-size:14px;cursor:pointer;text-decoration:none}
        .button:hover{background:#11583c;color:#fff;text-decoration:none}.button.secondary{background:#fff;color:#245a41;border-color:#cfddd3}.button.small{font-size:12px;padding:8px 11px}
        label{display:block;font-size:13px;font-weight:650;margin:13px 0 6px}input,select{width:100%;border:1px solid #d5e0d9;border-radius:8px;background:#fff;color:#17261f;padding:11px 12px;font:inherit}
        input:focus,select:focus{outline:3px solid #cce8d7;border-color:#55956f}.check{display:flex;align-items:center;gap:9px;font-weight:500}.check input{width:auto}
        .form-actions{margin-top:18px}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}
        .metric{font-size:30px;font-weight:800;letter-spacing:-.04em;margin:3px 0}.metric-label{font-size:12px;color:#738078}
        .badge{display:inline-flex;border-radius:999px;background:#eef5f0;color:#37664c;padding:5px 9px;font-size:11px;font-weight:750}
        .badge.warn{background:#fff3dd;color:#865b0b}.badge.neutral{background:#eff1f0;color:#66736c}
        .section-head{display:flex;align-items:center;justify-content:space-between;gap:14px;margin-bottom:14px}
        .list{display:grid;gap:0}.list-row{display:flex;justify-content:space-between;align-items:center;gap:14px;padding:13px 0;border-top:1px solid #edf1ee}
        .list-row:first-child{border-top:0}.list-main{font-weight:650}.list-sub{font-size:12px;color:#748078;margin-top:3px}
        .notice{padding:12px 14px;border:1px solid #cce5d2;border-radius:10px;background:#f0faf2;color:#245b38;margin:0 0 18px}
        .notice.error{border-color:#f0ceca;background:#fff5f4;color:#9e3327}.notice.warning{border-color:#f2dfb6;background:#fff9eb;color:#735213}
        .errors{margin:0 0 16px;padding:12px 18px;border-radius:10px;background:#fff3f1;color:#9e3327}
        .table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;font-size:13px}th,td{text-align:left;padding:11px 8px;border-bottom:1px solid #edf1ee;vertical-align:top}th{font-size:11px;text-transform:uppercase;letter-spacing:.08em;color:#758078}
        .event-time{font-variant-numeric:tabular-nums;white-space:nowrap;color:#718078;font-size:12px}.empty{padding:18px 0;color:#758078;text-align:center}
        .stack{display:grid;gap:18px}.inline-form{display:flex;gap:10px;align-items:end}.inline-form .grow{flex:1}
        .footer{color:#87938c;text-align:center;font-size:12px;padding:24px}
        @media(max-width:850px){.grid-4{grid-template-columns:repeat(2,minmax(0,1fr))}.grid-3{grid-template-columns:repeat(2,minmax(0,1fr))}.grid-2{grid-template-columns:1fr}}
        @media(max-width:580px){.topbar{height:auto;min-height:64px;padding:14px 18px;align-items:flex-start}.nav{gap:10px;flex-wrap:wrap;justify-content:flex-end;font-size:12px}.container{padding:24px 16px 54px}.hero{padding:26px 22px}.grid-4,.grid-3{grid-template-columns:1fr 1fr}.card{padding:18px}.form-grid{grid-template-columns:1fr}.inline-form{align-items:stretch;flex-direction:column}}
    </style>
</head>
<body>
<header class="topbar">
    <a class="brand" href="{{ route('home') }}">LIVERN<span>.</span></a>
    <nav class="nav" aria-label="Main navigation">
        @auth
            @if(auth()->user()->hasVerifiedEmail())
                <a href="{{ route('dashboard') }}">My households</a>
                @if(auth()->user()->is_staff)<a href="{{ route('admin.index') }}">Operations</a>@endif
                @if(auth()->user()->is_super_admin && config('nami.console.enabled'))<a href="{{ route('super-admin.nami') }}">Nami console</a>@endif
            @endif
            <span class="muted">{{ auth()->user()->name }}</span>
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
        @else
            <a href="{{ route('login') }}">Sign in</a>
            <a class="button small" href="{{ route('register') }}">Create account</a>
        @endauth
    </nav>
</header>
<main class="container">
    @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
    @if(session('error'))<div class="notice error" role="alert">{{ session('error') }}</div>@endif
    @if($errors->any())
        <div class="errors" role="alert"><strong>Please check the form:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
</main>
<footer class="footer">LIVERN · Family activity insights</footer>
</body>
</html>
