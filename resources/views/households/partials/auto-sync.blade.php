{{--
    Live mode. $syncUrls: live endpoints of the households on this page; $versions: their current
    data versions; $syncStale: true when any household's data is over two minutes old.
    While the tab is visible it checks every 10 seconds. Each check refreshes from Nami when the data
    is over 30 seconds old (the Nami webhook adds changes instantly). When a version changes, the
    sections marked data-live are updated in place: no reload, scroll position and open forms are kept.
--}}
@if(!empty($syncUrls))
<style>
    #live-pill{position:fixed;right:16px;bottom:16px;z-index:40;display:flex;align-items:center;gap:7px;background:#fff;border:1px solid #dfe7e2;border-radius:999px;padding:6px 12px;font-size:12px;color:#4f6158;box-shadow:0 6px 18px rgba(20,37,30,.1)}
    #live-pill i{width:8px;height:8px;border-radius:50%;background:#2f8f63;box-shadow:0 0 0 0 rgba(47,143,99,.5);animation:live-pulse 2s infinite}
    #live-pill.busy i{background:#e3a21a;animation:none}#live-pill.off i{background:#a3302a;animation:none}
    @keyframes live-pulse{0%{box-shadow:0 0 0 0 rgba(47,143,99,.45)}70%{box-shadow:0 0 0 8px rgba(47,143,99,0)}100%{box-shadow:0 0 0 0 rgba(47,143,99,0)}}
    [data-live].live-flash{animation:live-flash 1.2s ease-out}@keyframes live-flash{from{box-shadow:0 0 0 3px #cce8d7;border-radius:16px}to{box-shadow:0 0 0 0 transparent}}
    @media(prefers-reduced-motion:reduce){#live-pill i,[data-live].live-flash{animation:none}}
</style>
<div id="live-pill" role="status" aria-live="polite"><i></i><span>Live</span></div>
<script>
(function () {
    var urls = @json(array_values($syncUrls), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    var versions = @json(array_values($versions ?? []));
    var stale = @json((bool) ($syncStale ?? false));
    var INTERVAL = 10000;
    var pill = document.getElementById('live-pill'), label = pill.querySelector('span');
    var token = document.querySelector('meta[name=csrf-token]').getAttribute('content');
    var busy = false, timer = null;

    function status(text, cls) { pill.className = cls || ''; label.textContent = text; }
    function clock() { var d = new Date(); return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }); }

    function check() {
        return Promise.all(urls.map(function (url) {
            return fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) {
                    if (r.status === 401 || r.status === 419) { location.reload(); throw new Error('signed out'); }
                    return r.ok ? r.json() : { version: null, reason: 'http_' + r.status };
                })
                .catch(function () { return { version: null, reason: 'offline' }; });
        }));
    }

    // Replace each data-live section with the newly rendered one, unless someone is typing in it.
    function refresh() {
        return fetch(location.href, { headers: { 'Accept': 'text/html' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error('http ' + r.status); return r.text(); })
            .then(function (html) {
                var next = new DOMParser().parseFromString(html, 'text/html');
                document.querySelectorAll('[data-live]').forEach(function (el) {
                    var fresh = next.querySelector('[data-live="' + el.getAttribute('data-live') + '"]');
                    if (!fresh || el.contains(document.activeElement) && /INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName)) return;
                    if (fresh.innerHTML === el.innerHTML) return;
                    el.innerHTML = fresh.innerHTML;
                    el.classList.remove('live-flash'); void el.offsetWidth; el.classList.add('live-flash');
                });
                document.dispatchEvent(new CustomEvent('livern:updated'));
            });
    }

    function tick() {
        if (busy || document.hidden || window.livernLoading) return;
        busy = true;
        status('Checking…', 'busy');
        check().then(function (results) {
            var changed = false, failed = false;
            results.forEach(function (r, i) {
                if (r.reason === 'failed' || r.version === null) failed = true;
                if (r.version && r.version !== versions[i]) { changed = true; versions[i] = r.version; }
            });
            return (changed ? refresh() : Promise.resolve()).then(function () {
                status(failed ? 'Nami unreachable · showing saved data' : 'Live · ' + clock(), failed ? 'off' : '');
            });
        }).catch(function () { status('Offline · retrying', 'off'); })
          .then(function () { busy = false; });
    }

    status('Live · ' + clock());
    if (stale) tick();
    timer = setInterval(tick, INTERVAL);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
})();
</script>
@endif
