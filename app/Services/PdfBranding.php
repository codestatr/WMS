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
        $logoHtml = '';

        if ($logoPath) {
            $file = storage_path((string)$logoPath);
            if (is_file($file) && @getimagesize($file) !== false) {
                $mime = mime_content_type($file) ?: 'image/png';
                $logoHtml = '<img src="data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($file)) . '" alt="' . $nameHtml . '">';
            }
        }

        $watermarkMark = $logoHtml ?: '<!-- ASSET NEEDED: official WMS product logo. --><div class="pdf-brand-asset-needed">Official logo needed</div>';
        $watermark = '<div class="pdf-brand-watermark">' . $watermarkMark . '<span>' . $nameHtml . '</span></div>';
        $headerLogo = $logoHtml
            ? '<img src="' . self::extractImageSource($logoHtml) . '" alt="' . $nameHtml . '">'
            : '<!-- ASSET NEEDED: official WMS product logo. --><div class="pdf-brand-asset-needed">Official logo needed</div>';
        $header = '<div class="pdf-brand-header"><div class="pdf-brand-header-logo">' . $headerLogo
            . '</div><strong>' . $nameHtml . '</strong><span>' . $titleHtml . '</span></div>';
        $tenantColor = $tenant instanceof TenantScope
            ? $tenant->primaryColor()
            : (is_array($tenant) ? ($tenant['primary_color'] ?? null) : null);
        $brand = is_string($tenantColor) && preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $tenantColor)
            ? $tenantColor
            : \theme_color('sidebar-active-bg');
        $hex = ltrim($brand, '#');
        if (strlen($hex) === 3) $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        $luminance = (0.2126 * hexdec(substr($hex, 0, 2)) + 0.7152 * hexdec(substr($hex, 2, 2)) + 0.0722 * hexdec(substr($hex, 4, 2))) / 255;
        $brandText = $luminance > 0.58 ? '#0F172A' : '#FFFFFF';
        $surface = \theme_color('surface');
        $border = \theme_color('surface-border');
        $muted = \theme_color('text-muted');
        $styles = "<style>.pdf-brand-watermark{position:fixed;top:38%;left:10%;right:10%;width:80%;text-align:center;opacity:.16;z-index:0;font-size:38px;font-weight:700;color:{$brand}}.pdf-brand-watermark img{display:block;width:120px;height:120px;object-fit:contain;margin:0 auto 10px}.pdf-brand-asset-needed{display:inline-block;min-width:120px;padding:14px;border:1px dashed {$border};border-radius:8px;color:{$muted};font-size:10px;font-weight:400}.pdf-brand-watermark span{display:block}.pdf-brand-header{position:relative;z-index:2;display:block;width:100%;border-bottom:1px solid {$brand};padding:0 0 10px;margin-bottom:14px;background:{$surface};color:{$brand};font-size:14px;text-align:center}.pdf-brand-header-logo{display:block;width:100%;text-align:center;margin:0 auto 6px}.pdf-brand-header img{display:block;width:64px;height:64px;object-fit:contain;border-radius:50%;margin:0 auto}.pdf-brand-header strong{display:block;width:100%;font-size:18px;line-height:1.2;overflow-wrap:break-word}.pdf-brand-header span{display:block;width:100%;margin-top:4px;color:{$muted};font-size:10px;font-weight:400}h1,h2,h3,.pdf-title,.section-title{color:{$brand}!important}.header,.pdf-header{border-color:{$brand}!important}.amount,.summary-total{color:{$brand}!important;border-color:{$brand}!important}th,.table-header{background-color:{$brand}!important;color:{$brandText}!important}body>table,body>div:not(.pdf-brand-watermark):not(.pdf-brand-header){position:relative;z-index:1}</style>";

        $html = preg_replace('/<\/head>/i', $styles . '</head>', $html, 1) ?? $html;
        $html = preg_replace('/<body([^>]*)>/i', '<body$1>' . $watermark . $header, $html, 1) ?? ($watermark . $header . $html);
        return $html;
    }

    private static function extractImageSource(string $imageHtml): string
    {
        return (string)preg_replace('/^.*src="([^"]+)".*$/s', '$1', $imageHtml);
    }
}
