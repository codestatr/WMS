<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * NotificationService — dispatch email, SMS, and in-app notifications.
 *
 * All sends go through the notification_queue table (async).
 * For immediate in-app notifications, also writes to the notifications table.
 *
 * Templates are stored in notification_templates (per tenant, per locale, per channel).
 * Machine-draft templates are flagged for native-speaker review.
 *
 * Usage:
 *   $ns->send($tenantId, 'invoice.sent', 'email', $recipient, ['invoice_number' => 'INV-00001'], 'en');
 *   $ns->sendInApp($tenantId, $userId, 'Payment received', 'email');
 */
class NotificationService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Queue a notification (email or SMS) using a named template.
     *
     * @param string $templateSlug  e.g. 'invoice.sent', 'payment.received'
     * @param string $channel       'email' | 'sms'
     * @param string $recipient     email address or E.164 phone
     * @param array  $params        Named placeholder values
     * @param string $locale
     * @param string|null $refType  Reference type for audit
     * @param int|null    $refId
     */
    public function send(
        int    $tenantId,
        string $templateSlug,
        string $channel,
        string $recipient,
        array  $params   = [],
        string $locale   = 'en',
        ?string $refType = null,
        ?int    $refId   = null
    ): void {
        // Load template (tenant-specific first, then global, then fallback locale)
        $tpl = $this->loadTemplate($tenantId, $templateSlug, $channel, $locale);

        if (!$tpl) {
            // No template — log and skip rather than throw
            error_log("[NotificationService] No template for slug={$templateSlug} channel={$channel} locale={$locale}");
            return;
        }

        $subject = $this->interpolate($tpl['subject'] ?? '', $params);
        $body    = $this->interpolate($tpl['body'],          $params);

        $this->queue($tenantId, $channel, $recipient, $locale, $subject, $body, $refType, $refId);
    }

    /**
     * Queue a raw notification (without template lookup).
     */
    public function sendRaw(
        int    $tenantId,
        string $channel,
        string $recipient,
        string $subject,
        string $body,
        string $locale   = 'en',
        ?string $refType = null,
        ?int    $refId   = null
    ): void {
        $this->queue($tenantId, $channel, $recipient, $locale, $subject, $body, $refType, $refId);
    }

    /**
     * Create an in-app notification for a user or customer.
     */
    public function sendInApp(
        int    $tenantId,
        ?int   $userId,
        ?int   $customerId,
        string $subject,
        string $body,
        string $locale = 'en'
    ): void {
        $this->db->insert(
            "INSERT INTO notifications
                (tenant_id, user_id, customer_id, channel, subject, body, locale, is_read, created_at)
             VALUES (?,?,?,'in_app',?,?,?,0,NOW())",
            [$tenantId, $userId, $customerId, $subject, $body, $locale]
        );
    }

    // ── Template management (admin) ────────────────────────────────────────────

    /**
     * Upsert a notification template.
     * Status defaults to 'machine_draft' so it needs native-speaker review.
     */
    public function upsertTemplate(
        int    $tenantId,
        string $slug,
        string $channel,
        string $locale,
        string $subject,
        string $body,
        string $status = 'machine_draft'
    ): void {
        $this->db->statement(
            "INSERT INTO notification_templates
                (tenant_id, slug, channel, locale_code, subject, body, status, created_at, updated_at)
             VALUES (?,?,?,?,?,?,?,NOW(),NOW())
             ON DUPLICATE KEY UPDATE subject=VALUES(subject), body=VALUES(body),
                                     status=VALUES(status), updated_at=NOW()",
            [$tenantId, $slug, $channel, $locale, $subject, $body, $status]
        );
    }

    /**
     * List all templates for a tenant (for the admin UI).
     */
    public function listTemplates(int $tenantId, ?string $channel = null): array
    {
        $bindings = [$tenantId];
        $where    = '(tenant_id = ? OR tenant_id IS NULL)';
        if ($channel) { $where .= ' AND channel = ?'; $bindings[] = $channel; }

        return $this->db->select(
            "SELECT * FROM notification_templates WHERE {$where} ORDER BY slug, channel, locale_code",
            $bindings
        );
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function queue(
        int $tenantId, string $channel, string $recipient, string $locale,
        string $subject, string $body, ?string $refType, ?int $refId
    ): void {
        $this->db->insert(
            "INSERT INTO notification_queue
                (tenant_id, channel, recipient, locale, subject, body,
                 status, reference_type, reference_id, created_at, updated_at)
             VALUES (?,?,?,?,?,?,'pending',?,?,NOW(),NOW())",
            [$tenantId, $channel, $recipient, $locale, $subject, $body, $refType, $refId]
        );
    }

    private function loadTemplate(int $tenantId, string $slug, string $channel, string $locale): ?array
    {
        // Priority: tenant+locale → tenant+fallback → global+locale → global+fallback
        $fallbacks = $this->buildFallbackChain($locale);

        foreach ($fallbacks as $loc) {
            $tpl = $this->db->selectOne(
                "SELECT * FROM notification_templates
                 WHERE slug = ? AND channel = ? AND locale_code = ?
                   AND (tenant_id = ? OR tenant_id IS NULL)
                 ORDER BY tenant_id DESC LIMIT 1",
                [$slug, $channel, $loc, $tenantId]
            );
            if ($tpl) return $tpl;
        }

        return null;
    }

    private function buildFallbackChain(string $locale): array
    {
        $chains = [
            'lg' => ['lg','sw','en'], 'rw' => ['rw','fr','en'],
            'om' => ['om','am','en'], 'ti' => ['ti','am','en'],
            'so' => ['so','ar','en'], 'rn' => ['rn','fr','en'],
            'am' => ['am','en'],      'fr' => ['fr','en'],
            'sw' => ['sw','en'],      'ar' => ['ar','en'],
        ];
        return $chains[$locale] ?? [$locale, 'en'];
    }

    private function interpolate(string $template, array $params): string
    {
        if (empty($params)) return $template;
        $search  = [];
        $replace = [];
        foreach ($params as $k => $v) {
            $search[]  = ':' . $k;    $replace[] = (string)$v;
            $search[]  = '%' . $k . '%'; $replace[] = (string)$v;
            $search[]  = '{' . $k . '}'; $replace[] = (string)$v;
        }
        return str_replace($search, $replace, $template);
    }
}
