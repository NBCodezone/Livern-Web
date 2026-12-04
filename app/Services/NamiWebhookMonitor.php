<?php

namespace App\Services;

use App\Models\NamiPlace;
use App\Models\NamiPushReceipt;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Shows operations whether the Nami Push API (webhook) is delivering: verified deliveries
 * come from nami_push_receipts, rejected ones (bad signature, wrong client, not a JWT...)
 * are kept in the cache because they are never stored as receipts.
 */
class NamiWebhookMonitor
{
    private const REJECTIONS_KEY = 'nami.webhook.rejections';

    private const REJECTIONS_KEPT = 20;

    /** A delivery within this many hours counts as "working". */
    private const RECENT_HOURS = 24;

    public function recordRejection(Request $request, int $status, string $reason): void
    {
        $rejections = Cache::get(self::REJECTIONS_KEY, []);
        array_unshift($rejections, [
            'at' => now()->toIso8601String(),
            'status' => $status,
            'reason' => Str::limit($reason, 200),
            'content_type' => Str::limit((string) $request->header('Content-Type'), 60),
            'bytes' => strlen($request->getContent()),
            'user_agent' => Str::limit((string) $request->userAgent(), 120),
        ]);

        Cache::put(self::REJECTIONS_KEY, array_slice($rejections, 0, self::REJECTIONS_KEPT), now()->addDays(7));
    }

    /**
     * @return array{
     *     status: 'working'|'quiet'|'waiting',
     *     webhook_url: string,
     *     client_id_set: bool,
     *     linked_places: int,
     *     last_delivery: ?NamiPushReceipt,
     *     recent_count: int,
     *     recent_outcomes: Collection<string, int>,
     *     receipts: Collection<int, NamiPushReceipt>,
     *     rejections: list<array{at: string, status: int, reason: string, content_type: string, bytes: int, user_agent: string}>
     * }
     */
    public function summary(): array
    {
        $since = now()->subHours(self::RECENT_HOURS);
        $lastDelivery = NamiPushReceipt::latest('id')->first();
        $recentOutcomes = NamiPushReceipt::where('created_at', '>=', $since)
            ->selectRaw('outcome, count(*) as total')
            ->groupBy('outcome')
            ->pluck('total', 'outcome')
            ->map(fn ($total): int => (int) $total);

        return [
            'status' => match (true) {
                $lastDelivery === null => 'waiting',
                $lastDelivery->created_at->gte($since) => 'working',
                default => 'quiet',
            },
            'webhook_url' => route('api.nami.webhook'),
            'client_id_set' => filled(config('nami.client_id')),
            'linked_places' => NamiPlace::count(),
            'last_delivery' => $lastDelivery,
            'recent_count' => $recentOutcomes->sum(),
            'recent_outcomes' => $recentOutcomes,
            'receipts' => NamiPushReceipt::with('household')->latest('id')->limit(15)->get(),
            'rejections' => Cache::get(self::REJECTIONS_KEY, []),
        ];
    }
}
