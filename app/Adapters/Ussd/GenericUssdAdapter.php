<?php

declare(strict_types=1);

namespace App\Adapters\Ussd;

/**
 * GenericUssdAdapter
 *
 * Accepts a flexible field mapping for USSD providers that don't follow
 * the Africa's Talking format exactly. Configure field aliases via constructor.
 */
class GenericUssdAdapter implements UssdProviderInterface
{
    /** @param array<string,string> $fieldMap  Maps canonical → provider field name */
    public function __construct(
        private array $fieldMap = []
    ) {}

    public function parseRequest(array $post): array
    {
        $get = function (string $canonical) use ($post): string {
            $alias = $this->fieldMap[$canonical] ?? $canonical;
            return trim((string) ($post[$alias] ?? $post[$canonical] ?? ''));
        };

        $text      = $get('text');
        $parts     = $text === '' ? [] : explode('*', $text);
        $lastInput = $text === '' ? '' : end($parts);

        // E.164 normalise
        $rawPhone = $get('phoneNumber');
        $clean    = preg_replace('/[^\d+]/', '', $rawPhone);
        $msisdn   = str_starts_with($clean, '+') ? $clean : '+' . $clean;

        return [
            'session_id'   => $get('sessionId'),
            'service_code' => $get('serviceCode'),
            'msisdn'       => $msisdn ?: $rawPhone,
            'text'         => $text,
            'last_input'   => $lastInput,
            'network_code' => $get('networkCode'),
        ];
    }

    public function formatResponse(string $text, bool $continue): string
    {
        return ($continue ? 'CON' : 'END') . ' ' . $text;
    }

    public function providerSlug(): string
    {
        return 'generic';
    }
}
