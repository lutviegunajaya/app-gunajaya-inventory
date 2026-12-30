<?php

namespace App\Services\Marketplace;

use App\Models\Store;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopeeConnector
{
    private string $partnerId;

    private string $partnerKey;

    private string $baseUrl;

    private string $webhookSecret;

    private int $timeout;

    public function __construct()
    {
        $this->partnerId = (string) config('marketplace.shopee.partner_id', '');
        $this->partnerKey = (string) config('marketplace.shopee.partner_key', '');
        $this->baseUrl = rtrim((string) config('marketplace.shopee.base_url', 'https://partner.shopeemobile.com'), '/');
        $this->webhookSecret = (string) config('marketplace.shopee.webhook_secret', $this->partnerKey);
        $this->timeout = (int) config('marketplace.shopee.timeout', 15);
    }

    /**
     * Generate Shopee OAuth2 authorization / re-authorization URL (365-day store auth).
     */
    public function getAuthUrl(string $redirectUri): string
    {
        $path = '/api/v2/shop/auth_partner';
        $timestamp = time();
        $sign = $this->signPublic($path, $timestamp);

        return $this->baseUrl.$path.'?'.http_build_query([
            'partner_id' => (int) $this->partnerId,
            'timestamp' => $timestamp,
            'sign' => $sign,
            'redirect' => $redirectUri,
        ]);
    }

    /**
     * Exchange authorization code for access_token (4h) and refresh_token (30d).
     */
    public function exchangeCodeForToken(Store $store, string $code, string $shopId): array
    {
        $path = '/api/v2/auth/token/get';
        $timestamp = time();

        $response = Http::timeout($this->timeout)
            ->post($this->baseUrl.$path.'?'.http_build_query([
                'partner_id' => (int) $this->partnerId,
                'timestamp' => $timestamp,
                'sign' => $this->signPublic($path, $timestamp),
            ]), [
                'code' => $code,
                'shop_id' => (int) $shopId,
                'partner_id' => (int) $this->partnerId,
            ]);

        $data = $this->unwrapResponse($response, 'Shopee token exchange failed');
        $this->persistTokens($store, $data, isInitialAuth: true);

        return $data;
    }

    /**
     * Refresh Shopee access_token and refresh_token.
     */
    public function refreshToken(Store $store): array
    {
        $credentials = $store->credentials_encrypted ?? [];
        $refreshToken = $credentials['refresh_token'] ?? null;

        if (! $refreshToken) {
            throw new RuntimeException("Shopee refresh_token missing for store {$store->id}");
        }

        $path = '/api/v2/auth/access_token/get';
        $timestamp = time();

        $response = Http::timeout($this->timeout)
            ->post($this->baseUrl.$path.'?'.http_build_query([
                'partner_id' => (int) $this->partnerId,
                'timestamp' => $timestamp,
                'sign' => $this->signPublic($path, $timestamp),
            ]), [
                'refresh_token' => $refreshToken,
                'shop_id' => (int) $store->external_shop_id,
                'partner_id' => (int) $this->partnerId,
            ]);

        $data = $this->unwrapResponse($response, 'Shopee token refresh failed');
        $this->persistTokens($store, $data, isInitialAuth: false);

        return $data;
    }

    /**
     * Verify Shopee webhook HMAC-SHA256 signature: base_string = url + "|" + rawBody.
     */
    public function verifyWebhookSignature(string $url, string $rawBody, string $signature): bool
    {
        if ($this->webhookSecret === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $url.'|'.$rawBody, $this->webhookSecret);

        return hash_equals($expected, $signature);
    }

    public function getOrderDetail(Store $store, array $orderSnList, array $optionalFields = []): array
    {
        $query = [
            'order_sn_list' => implode(',', $orderSnList),
        ];

        if ($optionalFields !== []) {
            $query['response_optional_fields'] = implode(',', $optionalFields);
        }

        return $this->shopGet($store, '/api/v2/order/get_order_detail', $query);
    }

    public function getShippingParameter(Store $store, string $orderSn): array
    {
        return $this->shopGet($store, '/api/v2/logistics/get_shipping_parameter', [
            'order_sn' => $orderSn,
        ]);
    }

    public function shipOrder(Store $store, string $orderSn, array $params = []): array
    {
        return $this->shopPost($store, '/api/v2/logistics/ship_order', array_merge([
            'order_sn' => $orderSn,
        ], $params));
    }

    public function createShippingDocument(Store $store, array $orderList): array
    {
        return $this->shopPost($store, '/api/v2/logistics/create_shipping_document', [
            'order_list' => $orderList,
        ]);
    }

    public function downloadShippingDocument(Store $store, array $orderList): Response
    {
        $path = '/api/v2/logistics/download_shipping_document';
        $query = $this->buildShopQuery($store, $path);

        return Http::timeout($this->timeout)
            ->post($this->baseUrl.$path.'?'.http_build_query($query), [
                'order_list' => $orderList,
            ]);
    }

    public function getTrackingInfo(Store $store, string $orderSn): array
    {
        return $this->shopGet($store, '/api/v2/logistics/get_tracking_info', [
            'order_sn' => $orderSn,
        ]);
    }

    public function getEscrowDetail(Store $store, string $orderSn): array
    {
        return $this->shopGet($store, '/api/v2/payment/get_escrow_detail', [
            'order_sn' => $orderSn,
        ]);
    }

    private function shopGet(Store $store, string $path, array $extraQuery = []): array
    {
        $query = array_merge($this->buildShopQuery($store, $path), $extraQuery);
        $response = Http::timeout($this->timeout)->get($this->baseUrl.$path, $query);

        return $this->unwrapResponse($response, "Shopee GET {$path} failed");
    }

    private function shopPost(Store $store, string $path, array $body = []): array
    {
        $query = $this->buildShopQuery($store, $path);
        $response = Http::timeout($this->timeout)
            ->post($this->baseUrl.$path.'?'.http_build_query($query), $body);

        return $this->unwrapResponse($response, "Shopee POST {$path} failed");
    }

    private function buildShopQuery(Store $store, string $path): array
    {
        $credentials = $store->credentials_encrypted ?? [];
        $accessToken = (string) ($credentials['access_token'] ?? '');
        $timestamp = time();

        return [
            'partner_id' => (int) $this->partnerId,
            'timestamp' => $timestamp,
            'access_token' => $accessToken,
            'shop_id' => (int) $store->external_shop_id,
            'sign' => $this->signShop($path, $timestamp, $accessToken, (string) $store->external_shop_id),
        ];
    }

    private function signPublic(string $path, int $timestamp): string
    {
        return hash_hmac('sha256', $this->partnerId.$path.$timestamp, $this->partnerKey);
    }

    private function signShop(string $path, int $timestamp, string $accessToken, string $shopId): string
    {
        return hash_hmac('sha256', $this->partnerId.$path.$timestamp.$accessToken.$shopId, $this->partnerKey);
    }

    private function persistTokens(Store $store, array $data, bool $isInitialAuth): void
    {
        $credentials = $store->credentials_encrypted ?? [];
        $credentials['access_token'] = $data['access_token'] ?? ($credentials['access_token'] ?? null);
        $credentials['refresh_token'] = $data['refresh_token'] ?? ($credentials['refresh_token'] ?? null);

        $expireIn = (int) ($data['expire_in'] ?? 14400); // default 4 hours
        $now = now('Asia/Jakarta');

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
        if (! empty($json['error'])) {
            throw new RuntimeException("{$context}: {$json['error']} - ".($json['message'] ?? ''));
        }

        return $json;
    }
}
