<?php

namespace App\Services\Marketplace;

use App\Models\Store;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class TikTokShopConnector
{
    private string $appKey;

    private string $appSecret;

    private string $baseUrl;

    private string $authUrl;

    private string $webhookSecret;

    private int $timeout;

    public function __construct()
    {
        $this->appKey = (string) config('marketplace.tiktok.app_key', '');
        $this->appSecret = (string) config('marketplace.tiktok.app_secret', '');
        $this->baseUrl = rtrim((string) config('marketplace.tiktok.base_url', 'https://open-api.tiktokglobalshop.com'), '/');
        $this->authUrl = rtrim((string) config('marketplace.tiktok.auth_url', 'https://auth.tiktok-shops.com'), '/');
        $this->webhookSecret = (string) config('marketplace.tiktok.webhook_secret', $this->appSecret);
        $this->timeout = (int) config('marketplace.tiktok.timeout', 15);
    }

    /**
     * Generate TikTok Shop OAuth2 authorization / re-authorization URL.
     */
    public function getAuthUrl(string $state): string
    {
        return $this->authUrl.'/oauth/authorize?'.http_build_query([
            'app_key' => $this->appKey,
            'state' => $state,
        ]);
    }

    /**
     * Exchange authorization code for access_token, refresh_token, and shop_cipher.
     */
    public function exchangeCodeForToken(Store $store, string $authCode): array
    {
        $response = Http::timeout($this->timeout)
            ->get($this->authUrl.'/api/v2/token/get', [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
                'auth_code' => $authCode,
                'grant_type' => 'authorized_code',
            ]);

        $data = $this->unwrapResponse($response, 'TikTok Shop token exchange failed');
        $this->persistTokens($store, $data['data'] ?? $data, isInitialAuth: true);

        return $data;
    }

    /**
     * Refresh TikTok Shop access_token and refresh_token.
     */
    public function refreshToken(Store $store): array
    {
        $credentials = $store->credentials_encrypted ?? [];
        $refreshToken = $credentials['refresh_token'] ?? null;

        if (! $refreshToken) {
            throw new RuntimeException("TikTok Shop refresh_token missing for store {$store->id}");
        }

        $response = Http::timeout($this->timeout)
            ->get($this->authUrl.'/api/v2/token/refresh', [
                'app_key' => $this->appKey,
                'app_secret' => $this->appSecret,
                'refresh_token' => $refreshToken,
                'grant_type' => 'refresh_token',
            ]);

        $data = $this->unwrapResponse($response, 'TikTok Shop token refresh failed');
        $this->persistTokens($store, $data['data'] ?? $data, isInitialAuth: false);

        return $data;
    }

    /**
     * Verify TikTok Shop webhook HMAC-SHA256 signature: HMAC(app_key + rawBody, webhookSecret).
     */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        if ($this->webhookSecret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $this->appKey.$rawBody, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }

    public function getOrderDetail(Store $store, array $orderIds): array
    {
        return $this->shopGet($store, '/order/202309/orders', [
            'ids' => implode(',', $orderIds),
        ]);
    }

    public function createShippingDocument(Store $store, string $packageId, string $documentType = 'SHIPPING_LABEL'): array
    {
        return $this->shopPost($store, "/fulfillment/202309/packages/{$packageId}/shipping_documents", [
            'document_type' => $documentType,
        ]);
    }

    public function downloadShippingDocument(Store $store, string $packageId, string $documentType = 'SHIPPING_LABEL'): array
    {
        return $this->shopGet($store, "/fulfillment/202309/packages/{$packageId}/shipping_documents", [
            'document_type' => $documentType,
        ]);
    }

    public function getTrackingInfo(Store $store, string $orderId): array
    {
        return $this->shopGet($store, "/fulfillment/202309/orders/{$orderId}/tracking");
    }

    public function getSettlementDetail(Store $store, string $orderId): array
    {
        return $this->shopGet($store, "/finance/202309/orders/{$orderId}/statement_transactions");
    }

    private function shopGet(Store $store, string $path, array $extraQuery = []): array
    {
        $credentials = $store->credentials_encrypted ?? [];
        $accessToken = (string) ($credentials['access_token'] ?? '');
        $query = $this->buildSignedQuery($store, $path, $extraQuery);

        $response = Http::timeout($this->timeout)
            ->withHeaders(['x-tts-access-token' => $accessToken])
            ->get($this->baseUrl.$path, $query);

        return $this->unwrapResponse($response, "TikTok Shop GET {$path} failed");
    }

    private function shopPost(Store $store, string $path, array $body = [], array $extraQuery = []): array
    {
        $credentials = $store->credentials_encrypted ?? [];
        $accessToken = (string) ($credentials['access_token'] ?? '');
        $query = $this->buildSignedQuery($store, $path, $extraQuery);

        $response = Http::timeout($this->timeout)
            ->withHeaders(['x-tts-access-token' => $accessToken])
            ->post($this->baseUrl.$path.'?'.http_build_query($query), $body);

        return $this->unwrapResponse($response, "TikTok Shop POST {$path} failed");
    }

    private function buildSignedQuery(Store $store, string $path, array $extraQuery = []): array
    {
        $credentials = $store->credentials_encrypted ?? [];
        $params = array_merge([
            'app_key' => $this->appKey,
            'timestamp' => time(),
            'shop_cipher' => (string) ($credentials['shop_cipher'] ?? ''),
        ], $extraQuery);

        ksort($params);
        $base = $this->appSecret.$path;
        foreach ($params as $key => $value) {
            if ($key !== 'sign' && $key !== 'access_token') {
                $base .= $key.$value;
            }
        }
        $base .= $this->appSecret;
        $params['sign'] = hash_hmac('sha256', $base, $this->appSecret);

        return $params;
    }

    private function persistTokens(Store $store, array $data, bool $isInitialAuth): void
    {
        $credentials = $store->credentials_encrypted ?? [];
        $credentials['access_token'] = $data['access_token'] ?? ($credentials['access_token'] ?? null);
        $credentials['refresh_token'] = $data['refresh_token'] ?? ($credentials['refresh_token'] ?? null);
        if (! empty($data['shop_cipher'])) {
            $credentials['shop_cipher'] = $data['shop_cipher'];
        }

        $now = now('Asia/Jakarta');
        $expireIn = (int) ($data['access_token_expire_in'] ?? 14400);

        $update = [
            'credentials_encrypted' => $credentials,
            'access_token_expires_at' => $now->copy()->addSeconds($expireIn),
            'refresh_token_expires_at' => $now->copy()->addDays(30),
            'sync_status' => 'healthy',
        ];

        if ($isInitialAuth) {
            $update['auth_expire_at'] = $now->copy()->addDays(365);
        }

        $store->update($update);
    }

    private function unwrapResponse(Response $response, string $context): array
    {
        if (! $response->successful()) {
            throw new RuntimeException("{$context}: HTTP {$response->status()}");
        }

        $json = $response->json() ?? [];
        if (isset($json['code']) && (int) $json['code'] !== 0) {
            throw new RuntimeException("{$context}: {$json['code']} - ".($json['message'] ?? ''));
        }

        return $json;
    }
}
