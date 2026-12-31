<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Store;
use App\Services\Marketplace\ShopeeConnector;
use App\Services\Marketplace\TikTokShopConnector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MarketplaceOAuthController extends Controller
{
    private const SESSION_KEY = 'marketplace_oauth_state';

    /**
     * Initiate OAuth authorization for a Shopee or TikTok store.
     */
    public function authorize(Request $request, Store $store): RedirectResponse
    {
        if (! in_array($store->platform, ['shopee', 'tiktok', 'tiktok_shop'], true)) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', "Platform {$store->platform} tidak mendukung OAuth marketplace.");
        }

        $oauthPlatform = $store->platform === 'tiktok_shop' ? 'tiktok' : $store->platform;

        $state = Str::random(40);
        $request->session()->put(self::SESSION_KEY, [
            'state' => $state,
            'store_id' => $store->id,
            'platform' => $oauthPlatform,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(15)->timestamp,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'store_oauth_authorize_initiated',
            'table_name' => 'stores',
            'record_id' => $store->id,
            'new_values' => [
                'platform' => $store->platform,
            ],
        ]);

        if ($store->platform === 'shopee') {
            $partnerId = config('marketplace.shopee.partner_id');
            $partnerKey = config('marketplace.shopee.partner_key');
            $redirectUri = config('marketplace.shopee.redirect_uri')
                ?: route('admin.oauth.callback', ['platform' => 'shopee']);

            if (empty($partnerId) || empty($partnerKey)) {
                return redirect()
                    ->route('admin.users.index')
                    ->with('error', 'Kredensial Shopee (SHOPEE_PARTNER_ID / SHOPEE_PARTNER_KEY) belum dikonfigurasi.');
            }

            $timestamp = now()->timestamp;
            $path = '/api/v2/shop/auth_partner';
            $sign = hash_hmac('sha256', "{$partnerId}{$path}{$timestamp}", (string) $partnerKey);
            $baseUrl = rtrim((string) config('marketplace.shopee.base_url'), '/');

            $query = http_build_query([
                'partner_id' => $partnerId,
                'timestamp' => $timestamp,
                'sign' => $sign,
                'redirect' => $redirectUri,
                'state' => $state,
            ]);

            return redirect()->away("{$baseUrl}{$path}?{$query}");
        }

        $appKey = config('marketplace.tiktok.app_key');
        if (empty($appKey)) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', 'Kredensial TikTok Shop (TIKTOK_APP_KEY) belum dikonfigurasi.');
        }

        $authUrl = rtrim((string) config('marketplace.tiktok.auth_url'), '/');
        $query = http_build_query([
            'app_key' => $appKey,
            'state' => $state,
        ]);

        return redirect()->away("{$authUrl}/oauth/authorize?{$query}");
    }

    /**
     * Handle OAuth callback from Shopee or TikTok Shop with state validation, token exchange, and audit logging.
     */
    public function callback(
        Request $request,
        string $platform,
        ShopeeConnector $shopee,
        TikTokShopConnector $tiktok
    ): RedirectResponse {
        $sessionData = $request->session()->pull(self::SESSION_KEY);
        $incomingState = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        $isValidState = is_array($sessionData)
            && ! empty($sessionData['state'])
            && hash_equals((string) $sessionData['state'], $incomingState)
            && ($sessionData['platform'] ?? null) === $platform
            && (int) ($sessionData['expires_at'] ?? 0) >= now()->timestamp;

        if (! $isValidState) {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'store_oauth_callback_failed',
                'table_name' => 'stores',
                'record_id' => $sessionData['store_id'] ?? null,
                'new_values' => [
                    'platform' => $platform,
                    'reason' => 'invalid_or_expired_state',
                ],
            ]);

            return redirect()
                ->route('admin.users.index')
                ->with('error', 'Callback OAuth gagal: state tidak valid atau telah kedaluwarsa.');
        }

        $oauthError = (string) $request->query('error', '');
        if ($oauthError !== '') {
            $oauthErrorDesc = (string) $request->query('error_description', $oauthError);

            Log::warning('WH-OAuth-Callback: otorisasi ditolak atau gagal dari marketplace', [
                'store_id' => $sessionData['store_id'] ?? null,
                'platform' => $platform,
                'error' => Str::limit($oauthError, 100),
            ]);

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'store_oauth_callback_failed',
                'table_name' => 'stores',
                'record_id' => $sessionData['store_id'] ?? null,
                'new_values' => [
                    'platform' => $platform,
                    'reason' => Str::limit("marketplace_error: {$oauthErrorDesc}", 200),
                ],
            ]);

            return redirect()
                ->route('admin.users.index')
                ->with('error', "Otorisasi OAuth {$platform} dibatalkan atau ditolak: ".Str::limit($oauthErrorDesc, 150));
        }

        if ($code === '') {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'store_oauth_callback_failed',
                'table_name' => 'stores',
                'record_id' => $sessionData['store_id'] ?? null,
                'new_values' => [
                    'platform' => $platform,
                    'reason' => 'missing_code',
                ],
            ]);

            return redirect()
                ->route('admin.users.index')
                ->with('error', 'Callback OAuth gagal: kode otorisasi kosong.');
        }

        $store = Store::find($sessionData['store_id'] ?? null);
        if (! $store) {
            return redirect()
                ->route('admin.users.index')
                ->with('error', 'Toko untuk callback OAuth tidak ditemukan.');
        }

        try {
            if ($platform === 'shopee') {
                if (empty(config('marketplace.shopee.partner_id')) || empty(config('marketplace.shopee.partner_key'))) {
                    throw new \RuntimeException('Kredensial Shopee (SHOPEE_PARTNER_ID / SHOPEE_PARTNER_KEY) belum dikonfigurasi.');
                }

                $shopId = (string) ($request->query('shop_id') ?: $store->external_shop_id ?: '');
                if ($shopId === '') {
                    throw new \RuntimeException('shop_id Shopee tidak ditemukan pada callback maupun data toko.');
                }

                $shopee->exchangeCodeForToken($store, $code, $shopId);

                $store->forceFill([
                    'external_shop_id' => $store->external_shop_id ?: $shopId,
                    'sync_status' => 'connected',
                ])->save();
            } else {
                if (empty(config('marketplace.tiktok.app_key')) || empty(config('marketplace.tiktok.app_secret'))) {
                    throw new \RuntimeException('Kredensial TikTok Shop (TIKTOK_APP_KEY / TIKTOK_APP_SECRET) belum dikonfigurasi.');
                }

                $tiktok->exchangeCodeForToken($store, $code);

                $store->forceFill([
                    'sync_status' => 'connected',
                ])->save();
            }
        } catch (Throwable $e) {
            Log::warning('WH-OAuth-Callback: pertukaran token gagal', [
                'store_id' => $store->id,
                'platform' => $platform,
                'error' => Str::limit($e->getMessage(), 200),
            ]);

            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'store_oauth_callback_failed',
                'table_name' => 'stores',
                'record_id' => $store->id,
                'new_values' => [
                    'platform' => $platform,
                    'reason' => Str::limit($e->getMessage(), 200),
                ],
            ]);

            return redirect()
                ->route('admin.users.index')
                ->with('error', "Pertukaran token OAuth {$platform} gagal: ".Str::limit($e->getMessage(), 150));
        }

        $store->refresh();

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'store_oauth_token_exchanged',
            'table_name' => 'stores',
            'record_id' => $store->id,
            'new_values' => [
                'platform' => $platform,
                'external_shop_id' => $store->external_shop_id,
                'access_token_expires_at' => $store->access_token_expires_at?->toIso8601String(),
                'refresh_token_expires_at' => $store->refresh_token_expires_at?->toIso8601String(),
                'auth_expire_at' => $store->auth_expire_at?->toIso8601String(),
            ],
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "Otorisasi OAuth {$platform} untuk {$store->name} berhasil dan token terenkripsi telah disimpan.");
    }
}
