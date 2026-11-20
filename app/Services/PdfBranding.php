<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\TenantScope;

final class PdfBranding
{
    public static function decorate(string $html, TenantScope|array|null $tenant, string $documentTitle = ''): string
    {
        $name = $tenant instanceof TenantScope
            ? $tenant->productName()
            : (string)($tenant['product_name'] ?? $tenant['name'] ?? 'WMS');
        $logoPath = $tenant instanceof TenantScope
            ? $tenant->logoPath()
            : ($tenant['logo_path'] ?? null);
        $nameHtml = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $titleHtml = htmlspecialchars($documentTitle, ENT_QUOTES, 'UTF-8');
        $contact = [];
        $contactLabels = [
            'contact_phone' => 'Phone',
            'contact_email' => 'Email',
            'contact_website' => 'Web',
            'contact_address' => 'Address',
            'registration_number' => 'Reg. no.',
            'tax_id' => 'Tax ID',
            'postal_address' => 'Postal',
            'company_city' => 'City',
            'support_url' => 'Support',
            'facebook_url' => 'Facebook',
            'linkedin_url' => 'LinkedIn',
            'instagram_url' => 'Instagram',
        ];
        $contactDetails = wms_brand_contact_details($tenant);
        foreach ($contactDetails as $key => $value) {
            if (isset($contactLabels[$key])) $contact[] = $contactLabels[$key] . ': ' . $value;
        }
        $contactText = implode('  ·  ', $contact);
        if (function_exists('mb_strlen') && mb_strlen($contactText, 'UTF-8') > 440) {
            $contactText = mb_substr($contactText, 0, 437, 'UTF-8') . '…';
        } elseif (strlen($contactText) > 440) {
            $contactText = substr($contactText, 0, 437) . '...';
        }
        $contactHtml = htmlspecialchars($contactText, ENT_QUOTES, 'UTF-8');
        $taglineHtml = htmlspecialchars(trim((string)($contactDetails['brand_tagline'] ?? '')), ENT_QUOTES, 'UTF-8');
        $footerNoteHtml = htmlspecialchars(trim((string)($contactDetails['footer_note'] ?? '')), ENT_QUOTES, 'UTF-8');
        $logoPosition = in_array($contactDetails['logo_position'] ?? 'left', ['left', 'center', 'right'], true)
            ? (string)($contactDetails['logo_position'] ?? 'left') : 'left';
        $logoSize = in_array($contactDetails['logo_size'] ?? 'medium', ['small', 'medium', 'large'], true)
            ? (string)($contactDetails['logo_size'] ?? 'medium') : 'medium';
        $logoClass = 'pdf-brand-logo-' . $logoPosition . ' pdf-brand-size-' . $logoSize;
        $headerHeight = $logoPosition === 'center' ? '122px' : ($logoSize === 'large' ? '92px' : ((strlen($contactText) > 140 || $taglineHtml !== '') ? '90px' : '76px'));
        $footerMinHeight = $footerNoteHtml !== '' ? '38px' : '25px';
        $footerContact = [];
        foreach (['contact_phone', 'contact_email', 'contact_website', 'support_url'] as $key) {
            if (!empty($contactDetails[$key])) $footerContact[] = $contactDetails[$key];
        }
        $footerContactText = implode('  ·  ', $footerContact);
        if (function_exists('mb_strlen') && mb_strlen($footerContactText, 'UTF-8') > 100) {
            $footerContactText = mb_substr($footerContactText, 0, 97, 'UTF-8') . '…';
        } elseif (strlen($footerContactText) > 100) {
            $footerContactText = substr($footerContactText, 0, 97) . '...';
        }
        $footerContactHtml = htmlspecialchars($footerContactText, ENT_QUOTES, 'UTF-8');
        $contactSpan = $contactHtml !== '' ? '<small class="pdf-brand-contact">' . $contactHtml . '</small>' : '';
        $logoHtml = '';

        if ($logoPath) {
            $file = storage_path((string)$logoPath);
            if (is_file($file) && @getimagesize($file) !== false) {
                $mime = mime_content_type($file) ?: 'image/png';
                $logoHtml = '<img src="data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($file)) . '" alt="' . $nameHtml . '">';
            }
        }

        $mark = $logoHtml
            ? '<span class="pdf-brand-mark">' . $logoHtml . '</span>'
            : '<span class="pdf-brand-mark"><b>' . self::monogram($name) . '</b></span>';
        $taglineSpan = $taglineHtml !== '' ? '<small class="pdf-brand-tagline">' . $taglineHtml . '</small>' : '';
        $header = '<div class="pdf-brand-header ' . $logoClass . '"><i class="pdf-brand-orange"></i><i class="pdf-brand-violet"></i>'
            . $mark . '<div class="pdf-brand-copy"><strong>' . $nameHtml . '</strong>' . $taglineSpan . '<span>' . $titleHtml
            . '</span>' . $contactSpan . '</div><b class="pdf-brand-orbit"></b></div>';

        $tenantColor = $tenant instanceof TenantScope
            ? $tenant->primaryColor()
            : (is_array($tenant) ? ($tenant['primary_color'] ?? null) : null);
        $brand = is_string($tenantColor) && preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $tenantColor)
            ? $tenantColor
            : \theme_color('sidebar-active-bg');
        $accent = (string)($contactDetails['document_accent_color'] ?? '');
        if (($contactDetails['document_accent_mode'] ?? 'system') === 'custom'
            && preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $accent)) {
            $brand = $accent;
        }
        $hex = ltrim($brand, '#');
        if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        $luminance = (0.2126 * hexdec(substr($hex, 0, 2)) + 0.7152 * hexdec(substr($hex, 2, 2)) + 0.0722 * hexdec(substr($hex, 4, 2))) / 255;
        $brandText = \theme_contrast_text($brand);
        $paper = \theme_color('surface');
        $text = \theme_color('text');
        $sidebar = \theme_color('sidebar-bg');
        $sidebarText = \theme_color('sidebar-text');
        $accentColor = \theme_color('chart-accent');
        $borderColor = \theme_color('surface-border');
        $muted = \theme_color('text-muted');

        $footerDetail = '';
        $html = preg_replace_callback(
            '/<(div|p)\b([^>]*\bclass=["\'][^"\']*\bfooter\b[^"\']*["\'][^>]*)>(.*?)<\/\1>/is',
            static function (array $matches) use (&$footerDetail): string {
                $footerDetail = trim($matches[3]);
                return '';
            },
            $html,
            1
        ) ?? $html;
        $footerDetail = preg_replace('/<[^>]*>/', ' ', $footerDetail) ?? $footerDetail;
        $footerDetail = html_entity_decode($footerDetail, ENT_QUOTES, 'UTF-8');
        $footerParts = preg_split('/\s*[·|]\s*/u', $footerDetail, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $footerParts = array_filter($footerParts, static function (string $part) use ($name, $documentTitle): bool {
            $part = trim($part);
            return $part !== ''
                && ($name === '' || stripos($part, $name) === false)
                && ($documentTitle === '' || stripos($part, $documentTitle) === false);
        });
        $footerDetail = htmlspecialchars(implode(' · ', $footerParts), ENT_QUOTES, 'UTF-8');
        $footerPosition = $documentTitle === 'Payment Receipt' ? '8px' : '-18px';
        $footer = '<div class="pdf-brand-footer"><table class="pdf-brand-footer-head"><tr>'
            . '<td><strong>' . $nameHtml . '</strong><span class="pdf-brand-footer-title">' . $titleHtml . '</span></td>'
            . '<td class="pdf-brand-footer-page"></td></tr></table>'
            . '<table class="pdf-brand-footer-meta"><tr>'
            . '<td class="pdf-brand-footer-contact">' . $footerContactHtml . '</td>'
            . '<td class="pdf-brand-footer-detail">' . $footerDetail . '</td></tr></table>'
            . ($footerNoteHtml !== '' ? '<div class="pdf-brand-footer-note">' . $footerNoteHtml . '</div>' : '')
            . '</div>';

        $styles = "<style>.pdf-brand-footer{position:fixed;left:0;right:0;bottom:{$footerPosition};box-sizing:border-box;min-height:34px;padding:5px 10px 5px 13px;border-top:2px solid {$brand};border-left:4px solid {$accentColor};background:{$paper};color:{$text};font:8px Arial,sans-serif}.pdf-brand-footer table{width:100%;border-collapse:collapse;margin:0}.pdf-brand-footer td{border:0;padding:1px 0;vertical-align:middle}.pdf-brand-footer-head td:first-child{font-size:8px;text-align:left}.pdf-brand-footer-head td:last-child{width:65px;color:{$brand};font-size:8px;font-weight:bold;text-align:right}.pdf-brand-footer-head td:last-child:after{content:'Page ' counter(page)}.pdf-brand-footer-title{margin-left:7px;color:{$muted};font-weight:400}.pdf-brand-footer-meta{font-size:7px;color:{$muted}}.pdf-brand-footer-meta td{width:50%;max-width:50%;overflow:hidden}.pdf-brand-footer-contact{text-align:left}.pdf-brand-footer-detail{text-align:right}.pdf-brand-footer-note{margin-top:3px;padding-top:2px;border-top:1px solid {$borderColor};color:{$muted};font-size:7px;text-align:left}.pdf-brand-header{position:relative;display:block;box-sizing:border-box;width:100%;height:{$headerHeight};min-height:0;overflow:hidden;margin:0 0 16px;padding:10px 16px;background:{$sidebar};color:{$sidebarText};border-left:5px solid {$brand};font-family:Arial,sans-serif}.pdf-brand-copy{position:relative;z-index:2;margin-left:54px;padding-top:2px}.pdf-brand-copy strong{display:block;max-width:75%;overflow:hidden;color:{$sidebarText};font-size:16px;line-height:1.25}.pdf-brand-copy span{display:block;margin-top:5px;color:{$sidebarText};font-size:9px;letter-spacing:.8px;text-transform:uppercase}.pdf-brand-copy .pdf-brand-tagline{display:block;margin-top:3px;color:{$accentColor};font-size:8px;line-height:1.2}.pdf-brand-copy .pdf-brand-contact{display:block;max-width:88%;margin-top:5px;color:{$sidebarText};font-size:8px;line-height:1.25;letter-spacing:0;text-transform:none;white-space:normal;word-wrap:break-word;overflow-wrap:anywhere}.pdf-brand-mark{position:absolute;z-index:2;left:16px;top:13px;width:40px;height:40px;text-align:center}.pdf-brand-header img{width:40px;height:40px;object-fit:contain;border-radius:50%;background:{$paper}}.pdf-brand-logo-right .pdf-brand-mark{left:auto;right:18px}.pdf-brand-logo-center .pdf-brand-mark{left:50%;margin-left:-20px}.pdf-brand-logo-center .pdf-brand-copy{margin-left:0;text-align:center;padding-top:42px}.pdf-brand-logo-center .pdf-brand-copy strong{max-width:100%}.pdf-brand-size-small .pdf-brand-mark{width:32px;height:32px}.pdf-brand-size-small .pdf-brand-mark img,.pdf-brand-size-small .pdf-brand-mark b{width:32px;height:32px}.pdf-brand-size-large .pdf-brand-mark{width:52px;height:52px;left:12px;top:10px}.pdf-brand-size-large .pdf-brand-mark img,.pdf-brand-size-large .pdf-brand-mark b{width:52px;height:52px}.pdf-brand-logo-right.pdf-brand-size-large .pdf-brand-mark{left:auto;right:12px}.pdf-brand-logo-center.pdf-brand-size-large .pdf-brand-mark{left:50%;margin-left:-26px}.pdf-brand-size-large .pdf-brand-mark b{padding-top:16px}.pdf-brand-size-small .pdf-brand-mark b{padding-top:7px}.pdf-brand-mark b{display:inline-block;box-sizing:border-box;width:38px;height:38px;padding-top:10px;border:1px solid {$accentColor};border-radius:50%;color:{$accentColor};font-size:14px}.pdf-brand-orange{position:absolute;left:0;bottom:0;width:0;height:0;border-style:solid;border-width:0 0 29px 39px;border-color:transparent transparent {$accentColor} transparent}.pdf-brand-violet{position:absolute;right:0;top:0;width:68px;height:68px;border-radius:0 0 0 68px;background:{$brand}}.pdf-brand-orbit{position:absolute;right:13px;top:13px;width:28px;height:28px;border:2px solid {$sidebarText};border-radius:50%;opacity:.85}h1,h2,h3,.pdf-title,.section-title{color:{$text}!important}.header,.pdf-header{border-color:{$brand}!important}.amount,.summary-total{color:{$brand}!important;border-color:{$brand}!important}th,.table-header{background-color:{$sidebar}!important;color:{$sidebarText}!important;border-bottom:2px solid {$brand}!important}</style>";

        $html = preg_replace('/<\/head>/i', $styles . '</head>', $html, 1) ?? $html;
        $html = preg_replace('/<body([^>]*)>/i', '<body$1>' . $header . $footer, $html, 1) ?? ($header . $footer . $html);
        return $html;
    }

    private static function monogram(string $name): string
    {
        $words = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = '';
        foreach (array_slice($words, 0, 2) as $word) {
            $letters .= function_exists('mb_substr') ? mb_substr($word, 0, 1, 'UTF-8') : substr($word, 0, 1);
        }
        return htmlspecialchars(strtoupper($letters ?: 'W'), ENT_QUOTES, 'UTF-8');
    }
}
