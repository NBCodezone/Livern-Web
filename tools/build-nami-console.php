<?php

/**
 * Builds the super admin Nami console (resources/views/super-admin/nami-console.php)
 * from the original test dashboard, which is left untouched.
 *
 *   php tools/build-nami-console.php "../Dash board/nami-dashboard.html"
 *
 * Re-run it after the original dashboard changes. Every replacement must match
 * exactly once, otherwise the build stops and nothing is written.
 */
$source = $argv[1] ?? __DIR__.'/../../Dash board/nami-dashboard.html';
$target = __DIR__.'/../resources/views/super-admin/nami-console.php';

$html = @file_get_contents($source);
if ($html === false) {
    fwrite(STDERR, "Cannot read {$source}\n");
    exit(1);
}
$html = str_replace("\r\n", "\n", $html);
if (str_contains($html, '<?')) {
    fwrite(STDERR, "The source contains '<?' and cannot be used as a PHP view safely.\n");
    exit(1);
}

$replacements = [
    // Title, CSRF/config block for the page script.
    '<title>nami API test dashboard</title>' => '<title>Nami console · LIVERN super admin</title>
<meta name="robots" content="noindex, nofollow">',
    '</head>' => '<script>window.LIVERN = <?= json_encode($console, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?>;</script>
</head>',

    // Header: product name, signed-in user, back link and sign out.
    '<h1>nami API test dashboard</h1>' => '<h1>Nami console <small style="font-weight:400;color:var(--text-secondary)">LIVERN super admin</small></h1>',
    "  </header>\n" => '    <span class="pill" title="Signed in"><?= e($user->email) ?></span>
    <a class="pill" href="<?= e(route(\'admin.index\')) ?>" style="text-decoration:none">← LIVERN Operations</a>
    <form method="post" action="<?= e(route(\'logout\')) ?>" style="margin:0" onsubmit="try{sessionStorage.clear()}catch(e){}">
      <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
      <button class="ghost" type="submit">Sign out</button>
    </form>
  </header>
',

    // Settings: server URLs and client_id come from .env; the secret stays on the server.
    '<input id="oauthUrl" value="https://app.nami.surf">' => '<input id="oauthUrl" value="<?= e($oauthUrl) ?>">',
    '<input id="apiUrl" value="https://mangahume.nami.surf">' => '<input id="apiUrl" value="<?= e($apiUrl) ?>">',
    '<input id="clientId" autocomplete="off" placeholder="from nami (Bitwarden link)">' => '<input id="clientId" autocomplete="off" value="<?= e($clientId) ?>" placeholder="from nami (Bitwarden link)">',
    '<input id="clientSecret" type="password" autocomplete="off" placeholder="never saved by this page">' => '<input id="clientSecret" type="password" autocomplete="off" placeholder="<?= $console[\'serverSecret\'] ? \'Stored on the LIVERN server. Leave empty\' : \'Not set on the server. Enter it here\' ?>">',
    '<input type="checkbox" id="useProxy" checked> Send through local proxy.php (avoids CORS)' => '<input type="checkbox" id="useProxy" checked disabled> Send through the LIVERN server proxy (required)',
    '<div class="warnbox">Local testing only. In the real app the client_secret and tokens live on your backend, never in a web page or mobile app.</div>' => '<div class="warnbox">Super admin test tool. The client_secret stays on the LIVERN server. Tokens are kept in this browser tab only and are cleared when you sign out or close the tab. Every call is logged on the server. Use synthetic test homes until the DPA is signed.</div>',

    // Proxy: same-origin Laravel route with CSRF instead of proxy.php.
    '"proxy.php?url=" + encodeURIComponent(fullUrl)' => 'window.LIVERN.proxyUrl + "?url=" + encodeURIComponent(fullUrl)',
    'if (token) headers["Authorization"] = "Bearer " + token;' => 'if (token) headers["Authorization"] = "Bearer " + token;
  if ($("useProxy").checked) headers["X-CSRF-TOKEN"] = window.LIVERN.csrf;',
    '"Could not reach proxy.php. Start the page with: php -S localhost:8080 (in the folder with both files)."' => '"Could not reach the LIVERN server proxy. Check the connection, then reload the page."',
    '"Blocked by the browser (CORS). Tick \'Send through local proxy.php\'."' => '"Blocked by the browser (CORS). Use the LIVERN server proxy."',
    '404: "not found for this client (wrong place id, or place not linked)" }' => '404: "not found for this client (wrong place id, or place not linked)", 419: "LIVERN session expired – reload the page and sign in again", 429: "too many calls – wait a minute" }',
    '$("useProxy").checked = s.useProxy !== false;' => '$("useProxy").checked = true;',

    // Nami rejects /v1/device-motion-events windows shorter than 24 h (param_out_of_range).
    // Ask for at least 24 h (newest events come first) and drop events that ended before the range.
    'let url = api(`${path}?from=${from}&to=${to}`);' => 'let url = api(`${path}?from=${path === "/v1/device-motion-events" ? Math.min(from, to - 86400) : from}&to=${to}`);',
    'let url = api(`/v1/device-motion-events?from=${from}&to=${to}`);' => 'let url = api(`/v1/device-motion-events?from=${Math.min(from, to - 86400)}&to=${to}`);',
    '(j?.events || []).forEach((e) => { if (e.device_id === id) events.push(e); });' => '(j?.events || []).forEach((e) => { if (e.device_id === id && (e.is_current || !e.ended_at || Date.parse(e.ended_at) / 1000 >= from)) events.push(e); });',

    // Service token: the server fills in the secret when the field is empty.
    'need($("clientId").value.trim() && $("clientSecret").value.trim(), 1, "Enter client_id and client_secret.");' => 'need($("clientId").value.trim() && ($("clientSecret").value.trim() || window.LIVERN.serverSecret), 1, "Enter client_id and client_secret.");',
];

foreach ($replacements as $needle => $replacement) {
    $count = substr_count($html, $needle);
    if ($count !== 1) {
        fwrite(STDERR, "Expected exactly one match, found {$count}: {$needle}\n");
        exit(1);
    }
    $html = str_replace($needle, $replacement, $html);
}

// Tokens and history live for this tab only (shared or hosted computers).
$html = str_replace('localStorage', 'sessionStorage', $html);

$header = "<?php /* Generated by tools/build-nami-console.php from the Nami test dashboard. Edit the builder, not this file. */ ?>\n";
if (! is_dir(dirname($target))) {
    mkdir(dirname($target), 0775, true);
}
file_put_contents($target, $header.$html);
echo "Wrote {$target}\n";
