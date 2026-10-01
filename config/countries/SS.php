<?php

declare(strict_types=1);

/**
 * South Sudan Country Pack — SKELETON
 * [VERIFY] everything against official SS sources before go-live.
 */
return [
    'iso2'    => 'SS',
    'iso3'    => 'SSD',
    'name'    => 'South Sudan',
    '_skeleton' => true,

    'locales'        => ['en', 'ar'],
    'default_locale' => 'en',
    'fallback_chain' => ['en'],

    'currency' => [
        'code'              => 'SSP',
        'symbol'            => '£',
        'decimals'          => 2,
        'rounding'          => 0,
        'minor_unit_factor' => 100,
    ],

    'timezone'   => 'Africa/Juba',
    'utc_offset' => '+02:00',

    'date_format'          => 'd/m/Y',
    'datetime_format'      => 'd/m/Y H:i',
    'number_decimal_sep'   => '.',
    'number_thousands_sep' => ',',
    'ethiopian_calendar'   => false,

    'phone' => [
        'dial_code'    => '+211',
        'local_prefix' => '0',
        'e164_prefix'  => '211',
        'valid_mobile_prefixes' => [], // [VERIFY]
        'mask_pattern'   => '211XXXXX####',
        'display_format' => '0## ### ####',
    ],

    'admin_levels' => [
        1 => ['label_key' => 'area.state',   'label_en' => 'State'],
        2 => ['label_key' => 'area.county',  'label_en' => 'County'],
        3 => ['label_key' => 'area.payam',   'label_en' => 'Payam'],
        4 => ['label_key' => 'area.boma',    'label_en' => 'Boma'],
    ],

    'tax'                   => ['vat' => ['rates' => [], 'adapter_key' => 'ss_manual']],
    'tax_invoice_adapter'   => 'manual',
    'payment_providers'     => ['cash' => ['name' => 'Cash', 'adapter' => 'CashAdapter']],
    'default_payment_provider' => 'cash',
    'sms_providers'         => [],
    'ussd_providers'        => [],
    'customer_id_label'     => 'National ID',
    'tax_id_label'          => '',  // [VERIFY]
    'address_format'        => "{building}\n{payam}, {county}\n{state}\n{country}",
    'compliance_templates'  => [],
    'data_protection'       => ['regulator' => '', 'law' => '', 'register_url' => ''],
    'holidays'              => [],
];
