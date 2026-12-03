{{--
    Loading screen after sign-in: shown while a home's past data is loaded from Nami (first time,
    or when the saved data is more than 10 minutes old). Calls the live endpoint with fill=1 until
    the history is complete, shows what was found (devices, door sensors, motion days, rest nights),
    then reloads the page with everything in place. "Continue" hides it; loading goes on in the background.
    $progress: NamiIntegrationService::progress(); $liveUrl: live endpoint.
--}}
@php
    $firstLoad = ! $progress['history_complete'];
@endphp
<style>
    #ld{position:fixed;inset:0;z-index:60;background:rgba(244,247,245,.94);backdrop-filter:blur(3px);display:flex;align-items:center;justify-content:center;padding:20px}
    #ld .box{width:min(560px,100%);background:#fff;border:1px solid #dfe7e2;border-radius:20px;box-shadow:0 18px 50px rgba(20,37,30,.12);padding:26px 28px}
    #ld h2{margin:6px 0 4px;font-size:22px}#ld .lead{margin:0 0 18px;color:#5f6e66;font-size:14px}
    #ld ol{list-style:none;margin:0;padding:0;display:grid;gap:12px}
    #ld li{display:grid;grid-template-columns:26px 1fr;gap:10px;align-items:start;font-size:14px}
    #ld li .ic{width:22px;height:22px;border-radius:50%;border:2px solid #cfdcd4;display:flex;align-items:center;justify-content:center;font-size:12px;color:#fff;margin-top:1px}
    #ld li.run .ic{border-color:#2f8f63;border-top-color:transparent;animation:ld-spin .9s linear infinite}
    #ld li.ok .ic{background:#2f8f63;border-color:#2f8f63}#ld li.ok .ic::after{content:'✓'}
    #ld li.warn .ic{background:#e3a21a;border-color:#e3a21a}#ld li.warn .ic::after{content:'!'}
    #ld li b{display:block;font-weight:650}#ld li small{display:block;color:#6d7c74;font-size:12.5px;margin-top:2px;line-height:1.45}
    #ld .bar{height:8px;background:#e8efeb;border-radius:999px;overflow:hidden;margin-top:7px}#ld .bar i{display:block;height:100%;width:0;background:#2f8f63;border-radius:999px;transition:width .5s}
    #ld .foot{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:20px;font-size:12px;color:#7b8982}
    @keyframes ld-spin{to{transform:rotate(360deg)}}
    @media(prefers-reduced-motion:reduce){#ld li.run .ic{animation:none;border-top-color:#2f8f63}}
</style>
<div id="ld" role="dialog" aria-modal="true" aria-labelledby="ld-title">
    <div class="box">
        <div class="eyebrow">{{ $household->name }}</div>
        <h2 id="ld-title">{{ $firstLoad ? 'Loading your home’s history' : 'Loading the latest data' }}</h2>
        <p class="lead">{{ $firstLoad ? 'LIVERN is collecting past activity, rest and device data from Nami. This takes about a minute the first time.' : 'Getting the newest activity and device states from Nami.' }}</p>
        <ol aria-live="polite">
            <li id="ld-connect" class="run"><span class="ic"></span><div><b>Connecting to Nami</b><small>Signing in to your home securely.</small></div></li>
            <li id="ld-devices"><span class="ic"></span><div><b>Devices and door sensors</b><small>Waiting…</small></div></li>
            <li id="ld-history"><span class="ic"></span><div><b>Motion history</b><small>Waiting…</small><div class="bar"><i></i></div></div></li>
            <li id="ld-rest"><span class="ic"></span><div><b>Rest (sleep) insights</b><small>Waiting…</small></div></li>
            <li id="ld-doors"><span class="ic"></span><div><b>Door history</b><small>Waiting…</small></div></li>
        </ol>
        <div class="foot"><span id="ld-note">This screen closes by itself when everything is loaded.</span><button type="button" class="button secondary small" id="ld-skip">Continue</button></div>
    </div>
</div>
<script>
(function () {
    var el = document.getElementById('ld');
    var url = @json($liveUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) + '?fill=1';
    var token = document.querySelector('meta[name=csrf-token]').getAttribute('content');
    var tz = @json($household->time_zone);
    var started = Date.now(), done = false, LIMIT = 5 * 60 * 1000;
    window.livernLoading = true; // live mode waits until loading is finished
    function step(id, cls, text) {
        var li = document.getElementById(id);
        li.className = cls;
        if (text !== undefined) li.querySelector('small').textContent = text;
    }
    function day(iso) { return new Date(iso).toLocaleDateString([], { day: 'numeric', month: 'short', timeZone: tz }); }
    function close(reload) {
        done = true;
        window.livernLoading = false;
        if (reload) { location.reload(); } else { el.remove(); }
    }
    document.getElementById('ld-skip').addEventListener('click', function () { close(false); });
    function show(p) {
        var doors = p.door_sensors || [];
        step('ld-devices', 'ok', p.devices + ' device(s)' + (doors.length ? ' · ' + doors.map(function (d) {
            return d.name + ': ' + (d.open === true ? 'open' : d.open === false ? 'closed' : 'state unknown') + (d.online === false ? ' (offline)' : '') + (d.low_battery ? ' · battery low' : '');
        }).join(', ') : ' · no door sensors'));
        var pct = Math.round(100 * Math.min(p.history_days_loaded, p.history_days_target) / Math.max(1, p.history_days_target));
        document.querySelector('#ld-history .bar i').style.width = pct + '%';
        step('ld-history', p.history_complete ? 'ok' : 'run', p.history_days_loaded + ' of ' + p.history_days_target + ' days loaded' + (p.history_complete ? '' : '…'));
        step('ld-rest', p.history_complete ? 'ok' : 'run', p.rest_nights ? p.rest_nights + ' night(s) of rest from Nami' : (p.history_complete ? 'Nami has no rest insights yet; LIVERN estimates rest from motion.' : 'Checking…'));
        step('ld-doors', doors.length ? 'ok' : 'ok', !doors.length ? 'No door sensors in this home.'
            : p.door_history_since ? 'Recorded since ' + day(p.door_history_since) + '. Nami keeps no door history, so LIVERN stores every open and close from then on.'
            : 'Recording starts now. Nami keeps no door history, so LIVERN stores every open and close from now on.');
    }
    function again(ms) {
        if (Date.now() - started < LIMIT) { setTimeout(round, ms); return; }
        document.getElementById('ld-note').textContent = 'Still loading in the background. You can continue.';
    }
    function round() {
        if (done) return;
        fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401 || r.status === 419) { location.reload(); throw new Error('signed out'); }
                if (!r.ok) throw new Error('http ' + r.status);
                return r.json();
            })
            .then(function (res) {
                if (done) return;
                var p = res.progress;
                if (res.reason === 'failed') {
                    step('ld-connect', 'warn', 'Nami could not be reached. Showing the data saved so far; LIVERN keeps retrying in the background.');
                    show(p);
                    document.getElementById('ld-note').textContent = 'You can continue with the saved data.';
                    return;
                }
                step('ld-connect', 'ok', 'Connected.');
                show(p);
                if (res.reason === 'busy' || !p.history_complete) {
                    again(res.reason === 'busy' ? 2000 : 200); // busy: another sync for this home is running
                    return;
                }
                document.getElementById('ld-note').textContent = 'Done. Opening your dashboard…';
                setTimeout(function () { close(true); }, 600);
            })
            .catch(function () {
                if (done) return;
                step('ld-connect', 'warn', 'Connection problem. Retrying…');
                again(3000);
            });
    }
    round();
})();
</script>
