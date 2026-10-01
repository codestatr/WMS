<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * Seeds default notification templates (email + SMS) for all Tier-1 locales.
 * All seeded as machine_draft — must be reviewed and approved before production use.
 */
class NotificationTemplatesSeeder extends BaseSeeder
{
    public function run(): void
    {
        // Load templates from lang files
        $templates = $this->buildTemplates();
        $inserted  = 0;

        foreach ($templates as $tpl) {
            $this->upsert('notification_templates', [
                'tenant_id'   => null,          // global default
                'slug'        => $tpl['slug'],
                'channel'     => $tpl['channel'],
                'locale_code' => $tpl['locale'],
                'subject'     => $tpl['subject'] ?? '',
                'body'        => $tpl['body'],
                'status'      => 'machine_draft',
            ], ['slug', 'channel', 'locale_code']);

            $inserted++;
        }

        $this->info("Seeded {$inserted} notification templates (all machine_draft).");
    }

    private function buildTemplates(): array
    {
        $templates = [];
        $locales   = ['en', 'sw'];

        foreach ($locales as $locale) {
            $smsFile = dirname(__DIR__, 2) . "/lang/{$locale}/sms.php";
            if (!file_exists($smsFile)) continue;

            $smsStrings = require $smsFile;
            foreach ($smsStrings as $slug => $body) {
                $templates[] = [
                    'slug'    => $slug,
                    'channel' => 'sms',
                    'locale'  => $locale,
                    'body'    => $body,
                    'subject' => '',
                ];
            }

            // Email templates (subject + body variants)
            $emailTemplates = $this->emailTemplates($locale);
            foreach ($emailTemplates as $et) {
                $templates[] = array_merge($et, ['locale' => $locale, 'channel' => 'email']);
            }
        }

        return $templates;
    }

    private function emailTemplates(string $locale): array
    {
        $templates = [
            'en' => [
                [
                    'slug'    => 'invoice.sent',
                    'subject' => 'Invoice :invoice_number — :amount due :due_date',
                    'body'    => "Dear :customer_name,\n\nPlease find attached invoice :invoice_number for :amount, due on :due_date.\n\nTo pay online, visit your customer portal or reply PAY to our SMS.\n\nThank you for using our service.\n\n:company_name",
                ],
                [
                    'slug'    => 'invoice.overdue',
                    'subject' => 'OVERDUE: Invoice :invoice_number — :days days past due',
                    'body'    => "Dear :customer_name,\n\nInvoice :invoice_number for :amount is now :days days overdue.\n\nPlease settle this invoice immediately to avoid service interruption.\n\nIf you have already paid, please forward your receipt to our support team.\n\n:company_name",
                ],
                [
                    'slug'    => 'payment.received',
                    'subject' => 'Payment received — :amount',
                    'body'    => "Dear :customer_name,\n\nWe have received your payment of :amount (Ref: :ref).\n\nThank you!\n\n:company_name",
                ],
                [
                    'slug'    => 'schedule.reminder',
                    'subject' => 'Collection reminder — :date',
                    'body'    => "Dear :customer_name,\n\nThis is a reminder that your waste collection is scheduled for :date.\n\nPlease ensure your bins are accessible.\n\n:company_name",
                ],
                [
                    'slug'    => 'ticket.opened',
                    'subject' => 'Support ticket :reference opened',
                    'body'    => "Dear :customer_name,\n\nYour support ticket :reference has been received.\n\nSubject: :subject\n\nWe will respond within :hours hours.\n\n:company_name",
                ],
                [
                    'slug'    => 'ticket.replied',
                    'subject' => 'Update on ticket :reference',
                    'body'    => "Dear :customer_name,\n\nThere is a new update on your support ticket :reference.\n\nPlease log in to your customer portal to view the full reply.\n\n:company_name",
                ],
                [
                    'slug'    => 'register.welcome',
                    'subject' => 'Welcome to :company_name',
                    'body'    => "Dear :name,\n\nWelcome to :company_name! Your account has been created.\n\nYou can manage your account, view invoices, and request pickups at:\n:portal_url\n\nDial :ussd_code for quick access via USSD.\n\n:company_name",
                ],
                [
                    'slug'    => 'register.otp',
                    'subject' => 'Your verification code',
                    'body'    => "Your :company_name verification code is: :code\n\nThis code is valid for :minutes minutes.\n\nIf you did not request this, please ignore this email.",
                ],
                [
                    'slug'    => 'compliance.expiry',
                    'subject' => 'Compliance document expiring in :days days',
                    'body'    => "Dear :name,\n\n:document_name expires on :expiry_date (:days days remaining).\n\nPlease renew before the expiry date to remain compliant.\n\nNote: :verify_note\n\n:company_name",
                ],
            ],
            'sw' => [
                [
                    'slug'    => 'invoice.sent',
                    'subject' => 'Ankara :invoice_number — :amount inahitajika :due_date',
                    'body'    => "Mpendwa :customer_name,\n\nTafadhali angalia ankara :invoice_number ya :amount, inayohitajika :due_date.\n\nKulipa mtandaoni, tembelea portal yako au jibu LIPA kwa SMS.\n\nAsante,\n:company_name",
                ],
                [
                    'slug'    => 'payment.received',
                    'subject' => 'Malipo yamepokelewa — :amount',
                    'body'    => "Mpendwa :customer_name,\n\nTumepokelewa malipo yako ya :amount (Kumb: :ref).\n\nAsante!\n\n:company_name",
                ],
                [
                    'slug'    => 'register.welcome',
                    'subject' => 'Karibu :company_name',
                    'body'    => "Mpendwa :name,\n\nKaribu :company_name! Akaunti yako imeundwa.\n\nDial :ussd_code kwa USSD.\n\n:company_name",
                ],
                [
                    'slug'    => 'register.otp',
                    'subject' => 'Nambari yako ya uthibitishaji',
                    'body'    => "Nambari yako ya uthibitishaji :company_name ni: :code\n\nNambari hii ni halali kwa dakika :minutes.",
                ],
            ],
        ];

        return $templates[$locale] ?? [];
    }
}
