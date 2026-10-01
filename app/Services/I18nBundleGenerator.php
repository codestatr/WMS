<?php

declare(strict_types=1);

namespace App\Services;

/**
 * I18nBundleGenerator
 *
 * Generates per-locale JSON bundles for JavaScript consumption.
 *
 * Output: public/js/i18n/{locale}.json
 *
 * Called by a cron job or deploy step whenever translations change.
 * JS usage:  window.WMS_I18N['common.hello'] → translated string
 */
class I18nBundleGenerator
{
    private string $langPath;
    private string $outputPath;

    private const JS_DOMAINS = ['common', 'auth', 'billing', 'driver', 'errors'];

    public function __construct(string $langPath, string $outputPath)
    {
        $this->langPath   = rtrim($langPath, '/\\');
        $this->outputPath = rtrim($outputPath, '/\\');
    }

    /**
     * Generate bundles for all locales that have at least the 'common' catalogue.
     *
     * @return string[] List of generated file paths
     */
    public function generateAll(): array
    {
        $localeDirs = glob($this->langPath . '/*', GLOB_ONLYDIR);
        $generated  = [];

        foreach ($localeDirs as $dir) {
            $locale = basename($dir);
            $path   = $this->generateForLocale($locale);
            if ($path) {
                $generated[] = $path;
            }
        }

        return $generated;
    }

    public function generateForLocale(string $locale): ?string
    {
        $bundle = [];

        foreach (self::JS_DOMAINS as $domain) {
            $file = $this->langPath . "/{$locale}/{$domain}.php";
            if (!file_exists($file)) {
                continue;
            }

            $strings = require $file;
            if (!is_array($strings)) {
                continue;
            }

            foreach ($strings as $key => $value) {
                $bundle["{$domain}.{$key}"] = $value;
            }
        }

        if (empty($bundle)) {
            return null;
        }

        $outputDir = $this->outputPath . '/i18n';
        if (!is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        $outputFile = $outputDir . "/{$locale}.json";
        file_put_contents(
            $outputFile,
            json_encode($bundle, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );

        return $outputFile;
    }
}
