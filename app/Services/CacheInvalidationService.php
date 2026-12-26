<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class CacheInvalidationService
{
    public const DOMAIN_ORDERS = 'orders';

    public const DOMAIN_STOCK = 'stock';

    public const DOMAIN_ADS = 'ads';

    public const DOMAIN_RECONCILIATION = 'reconciliation';

    /**
     * @var list<string>
     */
    public const DOMAINS = [
        self::DOMAIN_ORDERS,
        self::DOMAIN_STOCK,
        self::DOMAIN_ADS,
        self::DOMAIN_RECONCILIATION,
    ];

    /**
     * Get the current cache version for a domain.
     */
    public function getVersion(string $domain): int
    {
        return (int) Cache::get($this->versionKey($domain), 1);
    }

    /**
     * Build a deterministic version suffix for a set of domains.
     *
     * @param  list<string>  $domains
     */
    public function versionSuffix(array $domains): string
    {
        $parts = [];
        foreach ($domains as $domain) {
            $parts[] = "{$domain}:{$this->getVersion($domain)}";
        }

        return implode('|', $parts);
    }

    /**
     * Bump the cache version for one or more domains.
     */
    public function bump(string ...$domains): void
    {
        foreach ($domains as $domain) {
            $key = $this->versionKey($domain);
            $next = $this->getVersion($domain) + 1;
            Cache::forever($key, $next);
        }
    }

    public function invalidateOrders(): void
    {
        $this->bump(self::DOMAIN_ORDERS);
    }

    public function invalidateStock(): void
    {
        $this->bump(self::DOMAIN_STOCK);
    }

    public function invalidateAds(): void
    {
        $this->bump(self::DOMAIN_ADS);
    }

    public function invalidateReconciliation(): void
    {
        $this->bump(self::DOMAIN_RECONCILIATION);
    }

    public function invalidateAll(): void
    {
        $this->bump(...self::DOMAINS);
    }

    protected function versionKey(string $domain): string
    {
        return "cache_version:{$domain}";
    }
}
