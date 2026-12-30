<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Jobs\Marketplace\ProcessMarketplaceWebhookJob;
use App\Models\MarketplaceWebhookLog;
use App\Models\Store;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarketplaceWebhookController extends Controller
{
    public function shopee(Request $request, ShopeeConnector $connector): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) ($request->header('Authorization') ?? $request->header('X-Shopee-Signature', ''));

        if (! $connector->verifyWebhookSignature($request->fullUrl(), $rawBody, $signature)) {
            return response()->json(['message' => 'Invalid Shopee webhook signature'], 401);
        }

        $payload = json_decode($rawBody, true) ?? [];
        $eventCode = isset($payload['code']) ? (string) $payload['code'] : null;
        $externalShopId = isset($payload['shop_id']) ? (string) $payload['shop_id'] : null;

        return $this->ingest('shopee', $rawBody, $payload, $eventCode, $externalShopId, $request);
    }

    public function tiktok(Request $request, TikTokShopConnector $connector): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = (string) ($request->header('x-tts-signature') ?? $request->header('Authorization', ''));

        if (! $connector->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['message' => 'Invalid TikTok Shop webhook signature'], 401);
        }

        $payload = json_decode($rawBody, true) ?? [];
        $eventCode = isset($payload['type']) ? (string) $payload['type'] : null;
        $externalShopId = isset($payload['shop_id']) ? (string) $payload['shop_id'] : null;

        return $this->ingest('tiktok', $rawBody, $payload, $eventCode, $externalShopId, $request);
    }

    private function ingest(
        string $provider,
        string $rawBody,
        array $payload,
        ?string $eventCode,
        ?string $externalShopId,
        Request $request
    ): JsonResponse {
        $payloadHash = hash('sha256', $rawBody);
        $idempotencyKey = (string) (
            $request->header('X-Idempotency-Key')
            ?? $payload['event_id']
            ?? hash('sha256', $provider.'|'.$rawBody)
        );

        $existing = MarketplaceWebhookLog::query()
            ->where('idempotency_key', $idempotencyKey)
            ->orWhere(function ($q) use ($provider, $payloadHash) {
                $q->where('provider', $provider)->where('payload_hash', $payloadHash);
            })
            ->first();

        if ($existing) {
            return response()->json([
                'status' => 'duplicate_ignored',
                'idempotency_key' => $idempotencyKey,
            ], 200);
        }

        $storeId = $externalShopId
            ? Store::query()->where('platform', $provider)->where('external_shop_id', $externalShopId)->value('id')
            : null;

        try {
            $log = MarketplaceWebhookLog::create([
                'provider' => $provider,
                'store_id' => $storeId,
                'event_code' => $eventCode,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'status' => 'received',
            ]);
        } catch (QueryException) {
            return response()->json([
                'status' => 'duplicate_ignored',
                'idempotency_key' => $idempotencyKey,
            ], 200);
        }

        ProcessMarketplaceWebhookJob::dispatch($log->id, $payload)
            ->onQueue((string) config('marketplace.webhook.queue', 'default'));

        return response()->json([
            'status' => 'accepted',
            'idempotency_key' => $idempotencyKey,
        ], 202);
    }
}
