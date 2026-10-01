<?php

declare(strict_types=1);

namespace App\Core;

/**
 * PSR-3 compatible file logger.
 * Levels: debug, info, notice, warning, error, critical, alert, emergency.
 * Never logs sensitive values (passwords, tokens, full MSISDNs).
 */
class Logger
{
    private string $logPath;
    private bool   $debug;

    private const LEVELS = [
        'debug'     => 0,
        'info'      => 1,
        'notice'    => 2,
        'warning'   => 3,
        'error'     => 4,
        'critical'  => 5,
        'alert'     => 6,
        'emergency' => 7,
    ];

    public function __construct(string $logPath, bool $debug = false)
    {
        $this->logPath = $logPath;
        $this->debug   = $debug;
    }

    public static function getInstance(): static
    {
        return Application::getInstance()->make(static::class);
    }

    public function debug(string $message, array $context = []): void     { $this->log('debug',     $message, $context); }
    public function info(string $message, array $context = []): void      { $this->log('info',      $message, $context); }
    public function notice(string $message, array $context = []): void    { $this->log('notice',    $message, $context); }
    public function warning(string $message, array $context = []): void   { $this->log('warning',   $message, $context); }
    public function error(string $message, array $context = []): void     { $this->log('error',     $message, $context); }
    public function critical(string $message, array $context = []): void  { $this->log('critical',  $message, $context); }
    public function alert(string $message, array $context = []): void     { $this->log('alert',     $message, $context); }
    public function emergency(string $message, array $context = []): void { $this->log('emergency', $message, $context); }

    private function log(string $level, string $message, array $context): void
    {
        $configuredLevel = env('LOG_LEVEL', 'error');

        if ((self::LEVELS[$level] ?? 0) < (self::LEVELS[$configuredLevel] ?? 4)) {
            return;
        }

        $timestamp = date('Y-m-d H:i:s');
        $ctxStr    = empty($context) ? '' : ' ' . json_encode($this->redact($context), JSON_UNESCAPED_UNICODE);
        $line      = "[{$timestamp}] [{$level}] {$message}{$ctxStr}" . PHP_EOL;

        $dir = dirname($this->logPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        // A logging failure must never corrupt an HTTP response (for example,
        // by printing PHP's "Permission denied" warning before a redirect).
        // Fall back to PHP's configured error log when the app log is not writable.
        if (@file_put_contents($this->logPath, $line, FILE_APPEND | LOCK_EX) === false) {
            error_log(rtrim($line));
        }
    }

    /**
     * Remove known-sensitive keys from context before logging.
     * We redact but do NOT throw; logging must never fail silently.
     */
    private function redact(array $context): array
    {
        $sensitive = [
            'password', 'password_hash', 'secret', 'token', 'key',
            'api_key', 'secret_key', 'access_token', 'msisdn',
            'phone', 'national_id', 'tax_id', 'card_number',
        ];

        foreach ($context as $k => $v) {
            if (in_array(strtolower((string) $k), $sensitive, true)) {
                $context[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $context[$k] = $this->redact($v);
            }
        }

        return $context;
    }
}
