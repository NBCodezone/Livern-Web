<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Super admin Nami console: the hosted copy of the Nami test dashboard and the
 * server-side proxy that replaces proxy.php. The proxy only forwards HTTPS calls
 * to allow-listed Nami hosts, needs a signed-in super admin and a CSRF token, and
 * adds the client_secret on the server so it never reaches the browser.
 */
class NamiConsoleController extends Controller
{
    public function show(Request $request): Response
    {
        return response()->view('super-admin.nami-console', [
            'user' => $request->user(),
            'console' => [
                'proxyUrl' => route('super-admin.nami.proxy'),
                'csrf' => csrf_token(),
                'serverSecret' => filled(config('nami.client_secret')),
            ],
            'oauthUrl' => config('nami.oauth_url'),
            'apiUrl' => config('nami.api_url'),
            'clientId' => (string) config('nami.client_id'),
        ])->header('Cache-Control', 'no-store')
            ->header('X-Frame-Options', 'DENY')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function proxy(Request $request): Response|JsonResponse
    {
        $url = (string) $request->query('url', '');
        $parts = parse_url($url);
        $allowed = config('nami.console.allowed_hosts', []);

        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || ! in_array($parts['host'] ?? '', $allowed, true)
            || isset($parts['user']) || isset($parts['port'])) {
            return response()->json(['error' => 'proxy: only https://'.implode(' and https://', $allowed).' are allowed'], 400);
        }

        $method = strtoupper($request->method());
        $contentType = (string) $request->header('Content-Type', '');
        $body = in_array($method, ['GET', 'HEAD'], true) ? '' : $request->getContent();
        $body = $this->withServerSecret($parts, $contentType, $body);

        Log::info('nami-console proxy', [
            'user_id' => $request->user()->id,
            'method' => $method,
            'host' => $parts['host'],
            'path' => $parts['path'] ?? '/',
        ]);

        $pending = Http::accept('application/json')->timeout(config('nami.console.timeout', 30));
        if ($authorization = $request->header('Authorization')) {
            $pending = $pending->withHeaders(['Authorization' => $authorization]);
        }
        if ($body !== '') {
            $pending = $pending->withBody($body, $contentType ?: 'application/json');
        }

        try {
            $response = $pending->send($method, $url);
        } catch (ConnectionException $e) {
            return response()->json(['error' => 'proxy: could not reach Nami ('.$e->getMessage().')'], 502);
        }

        return response($response->body(), $response->status())
            ->header('Content-Type', $response->header('Content-Type') ?: 'application/json')
            ->header('Cache-Control', 'no-store');
    }

    /** Fill in the client_secret for the service-token call when the page leaves it empty. */
    private function withServerSecret(array $parts, string $contentType, string $body): string
    {
        $oauthHost = parse_url((string) config('nami.oauth_url'), PHP_URL_HOST);
        if (($parts['host'] ?? '') !== $oauthHost || rtrim($parts['path'] ?? '', '/') !== '/oauth/token'
            || ! str_contains($contentType, 'application/x-www-form-urlencoded')) {
            return $body;
        }

        parse_str($body, $form);
        $clientId = (string) config('nami.client_id');
        if (($form['client_secret'] ?? '') === '' && filled(config('nami.client_secret'))
            && in_array($form['client_id'] ?? '', ['', $clientId], true)) {
            $form['client_id'] = $clientId;
            $form['client_secret'] = (string) config('nami.client_secret');

            return http_build_query($form);
        }

        return $body;
    }
}
