<?php

declare(strict_types=1);

namespace App\Adapters\Payment;

use App\Core\Database;
use App\Services\SecretsService;

/**
 * AdapterRegistry — resolves the correct payment/mobile-money adapter for a tenant.
 *
 * Secrets (API keys, passwords) are decrypted on demand from tenant_secrets.
 * The result is cached per-request (not persisted).
 */
class AdapterRegistry
{
    private Database       $db;
    private SecretsService $secrets;

    /** @var array<string, MobileMoneyInterface> per-tenant cache */
    private array $cache = [];

    public function __construct(Database $db, SecretsService $secrets)
    {
        $this->db      = $db;
        $this->secrets = $secrets;
    }

    /**
     * Resolve the default mobile-money adapter for a tenant.
     * Returns the mock adapter when no live credentials are configured.
     */
    public function momoForTenant(int $tenantId): MobileMoneyInterface
    {
        $cacheKey = "momo.{$tenantId}";
        if (isset($this->cache[$cacheKey])) {
            return $this->cache[$cacheKey];
        }

        $setting = $this->db->selectOne(
            "SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'default_payment_provider' LIMIT 1",
            [$tenantId]
        );

        $provider = $setting['value'] ?? 'mock';

        $adapter = match ($provider) {
            'mpesa_daraja' => $this->buildMpesaDaraja($tenantId),
            default        => new MockMobileMoneyAdapter($this->callbackBaseUrl($tenantId)),
        };

        $this->cache[$cacheKey] = $adapter;
        return $adapter;
    }

    // ── Adapter factories ─────────────────────────────────────────────────────

    private function buildMpesaDaraja(int $tenantId): MobileMoneyInterface
    {
        $consumerKey    = $this->secrets->get($tenantId, 'mpesa_consumer_key')    ?? '';
        $consumerSecret = $this->secrets->get($tenantId, 'mpesa_consumer_secret') ?? '';
        $passkey        = $this->secrets->get($tenantId, 'mpesa_passkey');
        if (!$passkey) {
            // Migrate the old plaintext setting on first use, then remove it.
            $legacyPasskey = $this->db->scalar(
                "SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'mpesa_passkey' LIMIT 1",
                [$tenantId]
            );
            if ($legacyPasskey) {
                $this->secrets->put($tenantId, 'mpesa_passkey', (string) $legacyPasskey);
                $this->db->statement(
                    "DELETE FROM tenant_settings WHERE tenant_id = ? AND `key` = 'mpesa_passkey'",
                    [$tenantId]
                );
                $passkey = (string) $legacyPasskey;
            }
        }
        $passkey ??= '';
        $initiatorName = $this->secrets->get($tenantId, 'mpesa_initiator_name') ?? '';
        $initiatorPassword = $this->secrets->get($tenantId, 'mpesa_initiator_password') ?? '';
        $shortcode      = $this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'mpesa_shortcode' LIMIT 1",
            [$tenantId]
        ) ?? '';

        $env = $this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'mpesa_env' LIMIT 1",
            [$tenantId]
        ) ?? 'sandbox';

        if (!$consumerKey || !$consumerSecret || !$passkey || !$shortcode) {
            // Fall back to mock when credentials absent
            return new MockMobileMoneyAdapter($this->callbackBaseUrl($tenantId));
        }

        $transactionType = $this->db->scalar(
            "SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'mpesa_transaction_type' LIMIT 1",
            [$tenantId]
        ) ?? 'CustomerPayBillOnline';

        return new MpesaDarajaAdapter(
            $consumerKey,
            $consumerSecret,
            $passkey,
            (string) $shortcode,
            $env === 'production',
            $this->mpesaCallbackBaseUrl($tenantId),
            (string) $initiatorName,
            (string) $initiatorPassword,
            (string) $transactionType
        );
    }

    private function callbackBaseUrl(int $tenantId): string
    {
        $domain = $this->db->scalar(
            "SELECT COALESCE(domain, CONCAT(slug, '.', ?)) FROM tenants WHERE id = ? LIMIT 1",
            [parse_url(config('app.url'), PHP_URL_HOST), $tenantId]
        );
        $appUrl = (string) config('app.url', 'https://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'https';
        $host = $domain ?: parse_url($appUrl, PHP_URL_HOST);
        if (!$host) {
            throw new \RuntimeException('APP_URL or tenant domain must contain a valid host for payment callbacks.');
        }
        return $scheme . '://' . $host;
    }

    private function mpesaCallbackBaseUrl(int $tenantId): string
    {
        if (!$this->secrets->has($tenantId, 'callback_secret')) {
            $legacySecret = $this->db->scalar(
                "SELECT value FROM tenant_settings WHERE tenant_id = ? AND `key` = 'callback_secret' LIMIT 1",
                [$tenantId]
            );
            $secret = $legacySecret ?: bin2hex(random_bytes(32));
            $this->secrets->put($tenantId, 'callback_secret', (string) $secret);
            if ($legacySecret) {
                $this->db->statement(
                    "DELETE FROM tenant_settings WHERE tenant_id = ? AND `key` = 'callback_secret'",
                    [$tenantId]
                );
            }
        }
        $secret = $this->secrets->get($tenantId, 'callback_secret');

        return $this->callbackBaseUrl($tenantId) . '/payment/callback/mpesa_daraja/' . rawurlencode((string) $secret);
    }
}
