<?php

declare(strict_types=1);

/**
 * Burundi Country Pack — SKELETON
 * [VERIFY] everything against official BI sources before go-live.
 */
return [
    'iso2'    => 'BI',
    'iso3'    => 'BDI',
    'name'    => 'Burundi',
    '_skeleton' => true,

    'locales'        => ['rn', 'fr', 'en'],
    'default_locale' => 'fr',
    'fallback_chain' => ['fr', 'en'],

    'currency' => [
        'code'              => 'BIF',
        'symbol'            => 'Fr',
        'decimals'          => 0,
        'rounding'          => 0,
        'minor_unit_factor' => 1,
    ],

    'timezone'   => 'Africa/Bujumbura',
    'utc_offset' => '+02:00',

    'date_format'          => 'd/m/Y',
    'datetime_format'      => 'd/m/Y H:i',
    'number_decimal_sep'   => ',',
    'number_thousands_sep' => '.',
    'ethiopian_calendar'   => false,

    'phone' => [
        'dial_code'    => '+257',
        'local_prefix' => '0',
        'e164_prefix'  => '257',
        'valid_mobile_prefixes' => [], // [VERIFY]
        'mask_pattern'   => '257XXXXX####',
        'display_format' => '## ## ## ##',
    ],

    'admin_levels' => [
        1 => ['label_key' => 'area.province',  'label_en' => 'Province'],
        2 => ['label_key' => 'area.commune',   'label_en' => 'Commune'],
        3 => ['label_key' => 'area.colline',   'label_en' => 'Colline'],
    ],

    'tax'                   => ['vat' => ['rates' => [], 'adapter_key' => 'bi_manual']],
    'tax_invoice_adapter'   => 'manual',
    'payment_providers'     => ['cash' => ['name' => 'Cash', 'adapter' => 'CashAdapter']],
    'default_payment_provider' => 'cash',
    'sms_providers'         => [],
    'ussd_providers'        => [],
    'customer_id_label'     => 'CIN / Passeport',
    'tax_id_label'          => 'NIF',  // [VERIFY]
    'address_format'        => "{building}\n{colline}, {commune}\n{province}\n{country}",
    'compliance_templates'  => [],
    'data_protection'       => ['regulator' => '', 'law' => '', 'register_url' => ''],
    'holidays'              => [],
];
