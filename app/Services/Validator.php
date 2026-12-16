<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\{Database, Translator};

/**
 * Validator — server-side validation service.
 *
 * All error messages are translated via the i18n engine.
 * No user input is ever reflected back unsanitised.
 *
 * Usage:
 *   $v = new Validator($data, $translator);
 *   $v->required('name')->minLength('name', 2)->maxLength('name', 150)
 *     ->required('email')->email('email')
 *     ->required('phone')->phone('phone', 'KE');
 *
 *   if ($v->fails()) {
 *       return response()->json(['errors' => $v->errors()], 422);
 *   }
 */
class Validator
{
    private array      $data;
    private Translator $translator;
    private ?Database  $db;
    private ?int       $tenantId;

    /**
     * Simple factory used by tests and lightweight call sites.
     *
     * @param array<string,mixed> $data
     * @param array<string, string[]> $rules
     * @return array<string, string[]>
     */
    public static function make(array $data, array $rules): array
    {
        $validator = new self($data, new Translator(base_path('lang')));

        foreach ($rules as $field => $fieldRules) {
            foreach ($fieldRules as $rule) {
                if ($rule === 'required') {
                    $validator->required($field);
                    continue;
                }

                if ($rule === 'email') {
                    $validator->email($field);
                    continue;
                }

                if ($rule === 'numeric') {
                    $validator->numeric($field);
                    continue;
                }

                if (str_starts_with($rule, 'min:')) {
                    $validator->min($field, (float) substr($rule, 4));
                    continue;
                }

                if (str_starts_with($rule, 'max:')) {
                    $validator->maxLength($field, (int) substr($rule, 4));
                    continue;
                }
            }
        }

        return $validator->errors();
    }

    /** @var array<string, string[]> field → error messages */
    private array $errors = [];

    /** @var string Currently focused field */
    private string $field = '';

    public function __construct(array $data, Translator $translator, ?Database $db = null, ?int $tenantId = null)
    {
        $this->data       = $data;
        $this->translator = $translator;
        $this->db         = $db;
        $this->tenantId   = $tenantId;
    }

    // ── Field focus ───────────────────────────────────────────────────────────

    public function field(string $field): static
    {
        $this->field = $field;
        return $this;
    }

    // ── Rules ─────────────────────────────────────────────────────────────────

    public function required(string $field, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value === null || $value === '') {
            $this->addError($field, 'validation.required', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function email(string $field, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->addError($field, 'validation.email', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function minLength(string $field, int $min, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && mb_strlen((string) $value) < $min) {
            $this->addError($field, 'validation.min_length', [':field' => $label ?? $field, ':min' => $min]);
        }
        return $this;
    }

    public function maxLength(string $field, int $max, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && mb_strlen((string) $value) > $max) {
            $this->addError($field, 'validation.max_length', [':field' => $label ?? $field, ':max' => $max]);
        }
        return $this;
    }

    public function numeric(string $field, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !is_numeric($value)) {
            $this->addError($field, 'validation.numeric', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function integer(string $field, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !ctype_digit((string) $value)) {
            $this->addError($field, 'validation.numeric', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function min(string $field, int|float $min, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && (float) $value < $min) {
            $this->addError($field, 'validation.min_value', [':field' => $label ?? $field, ':min' => $min]);
        }
        return $this;
    }

    public function max(string $field, int|float $max, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && (float) $value > $max) {
            $this->addError($field, 'validation.max_value', [':field' => $label ?? $field, ':max' => $max]);
        }
        return $this;
    }

    public function in(string $field, array $allowed, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !in_array($value, $allowed, true)) {
            $this->addError($field, 'validation.in', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function date(string $field, string $format = 'Y-m-d', ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '') {
            $d = \DateTime::createFromFormat($format, (string) $value);
            if (!$d || $d->format($format) !== $value) {
                $this->addError($field, 'validation.date', [':field' => $label ?? $field]);
            }
        }
        return $this;
    }

    public function phone(string $field, string $iso2 = 'KE', ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '') {
            // Minimum check: 7–15 digits after stripping formatting
            $digits = preg_replace('/[^\d+]/', '', (string) $value);
            if (!preg_match('/^\+?\d{7,15}$/', $digits)) {
                $this->addError($field, 'validation.phone', [':field' => $label ?? $field]);
            }
        }
        return $this;
    }

    public function confirmed(string $field, ?string $confirmField = null, ?string $label = null): static
    {
        $confirmKey = $confirmField ?? $field . '_confirmation';
        if ($this->value($field) !== $this->value($confirmKey)) {
            $this->addError($field, 'validation.confirmed', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function password(string $field, ?string $label = null): static
    {
        $value = (string) ($this->value($field) ?? '');
        $config = config('auth');

        // Count Unicode characters rather than UTF-8 bytes, and let accented
        // letters satisfy the same case rules as ASCII letters.
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
        $hasUpper = preg_match('/\\p{Lu}/u', $value) === 1;
        $hasLower = preg_match('/\\p{Ll}/u', $value) === 1;
        $hasDigit = preg_match('/\\p{N}/u', $value) === 1;
        $hasSpecial = preg_match('/[^\\p{L}\\p{N}]/u', $value) === 1;

        $minLength = (int) ($config['min_length'] ?? 10);
        if ($this->db && $this->tenantId) {
            $tenantMin = $this->db->scalar(
                "SELECT value FROM tenant_settings WHERE tenant_id=? AND `key`='min_password_length' LIMIT 1",
                [$this->tenantId]
            );
            if ($tenantMin !== null && ctype_digit((string) $tenantMin)) {
                $minLength = min(128, max(8, (int) $tenantMin));
            }
        }
        $missing = [];
        if ($length < $minLength) $missing[] = "at least {$minLength} characters";
        if (($config['require_upper'] ?? true) && !$hasUpper) $missing[] = 'an uppercase letter';
        if (($config['require_lower'] ?? true) && !$hasLower) $missing[] = 'a lowercase letter';
        if (($config['require_digit'] ?? true) && !$hasDigit) $missing[] = 'a number';
        if (($config['require_special'] ?? true) && !$hasSpecial) $missing[] = 'a symbol';

        if ($missing) {
            $this->addError($field, 'auth.password.weak_detail', [':requirements' => implode(', ', $missing)]);
        }
        return $this;
    }

    /**
     * Unique check against a DB table.
     * Optionally exclude a specific ID (for edit forms).
     */
    public function unique(
        string  $field,
        string  $table,
        string  $column,
        ?int    $excludeId = null,
        ?int    $tenantId  = null,
        ?string $label     = null
    ): static {
        if ($this->db === null) {
            return $this;
        }

        $value = $this->value($field);
        if ($value === null || $value === '') {
            return $this;
        }

        $sql      = "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ? AND deleted_at IS NULL";
        $bindings = [(string) $value];

        if ($tenantId !== null) {
            $sql      .= ' AND tenant_id = ?';
            $bindings[] = $tenantId;
        }

        if ($excludeId !== null) {
            $sql      .= ' AND id != ?';
            $bindings[] = $excludeId;
        }

        $count = (int) $this->db->scalar($sql, $bindings);

        if ($count > 0) {
            $this->addError($field, 'validation.unique', [':field' => $label ?? $field]);
        }

        return $this;
    }

    public function url(string $field, ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !filter_var($value, FILTER_VALIDATE_URL)) {
            $this->addError($field, 'validation.url', [':field' => $label ?? $field]);
        }
        return $this;
    }

    public function regex(string $field, string $pattern, string $messageKey = 'validation.invalid', ?string $label = null): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !preg_match($pattern, (string) $value)) {
            $this->addError($field, $messageKey, [':field' => $label ?? $field]);
        }
        return $this;
    }

    // ── Conditional rules ─────────────────────────────────────────────────────

    /** Apply rules only if the field is present and non-empty. */
    public function sometimes(string $field, callable $callback): static
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '') {
            $callback($this, $field);
        }
        return $this;
    }

    // ── Results ───────────────────────────────────────────────────────────────

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function passes(): bool
    {
        return empty($this->errors);
    }

    /** @return array<string, string[]> */
    public function errors(): array
    {
        return $this->errors;
    }

    /** First error for a field, or null. */
    public function error(string $field): ?string
    {
        return $this->errors[$field][0] ?? null;
    }

    /** All errors as a flat list of strings. */
    public function allErrors(): array
    {
        $flat = [];
        foreach ($this->errors as $messages) {
            foreach ($messages as $msg) {
                $flat[] = $msg;
            }
        }
        return $flat;
    }

    // ── Sanitise helpers ──────────────────────────────────────────────────────

    /** Return a validated and trimmed string value, or null. */
    public function string(string $field, ?string $default = null): ?string
    {
        $v = $this->value($field);
        return $v !== null && $v !== '' ? trim((string) $v) : $default;
    }

    public function int(string $field, ?int $default = null): ?int
    {
        $v = $this->value($field);
        return ($v !== null && $v !== '') ? (int) $v : $default;
    }

    public function float(string $field, ?float $default = null): ?float
    {
        $v = $this->value($field);
        return ($v !== null && $v !== '') ? (float) $v : $default;
    }

    public function bool(string $field): bool
    {
        $v = $this->value($field);
        return in_array(strtolower((string) ($v ?? '')), ['1', 'true', 'yes', 'on'], true);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function value(string $field): mixed
    {
        return $this->data[$field] ?? null;
    }

    private function addError(string $field, string $messageKey, array $params = []): void
    {
        // Validator rules conventionally pass placeholders with their leading
        // colon; Translator expects bare parameter names.
        $normalised = [];
        foreach ($params as $key => $value) {
            $normalised[ltrim((string) $key, ':%{}')] = $value;
        }
        $this->errors[$field][] = $this->translator->t($messageKey, $normalised);
    }
}
