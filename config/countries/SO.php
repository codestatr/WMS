<?php

declare(strict_types=1);

/**
 * Somalia Country Pack — SKELETON
 * [VERIFY] everything against official SO sources before go-live.
 */
return [
    'iso2'    => 'SO',
    'iso3'    => 'SOM',
    'name'    => 'Somalia',
    '_skeleton' => true,

    'locales'        => ['so', 'ar', 'en'],
    'default_locale' => 'so',
    'fallback_chain' => ['ar', 'en'],

    'currency' => [
        'code'              => 'SOS',
        'symbol'            => 'Sh.So.',
        'decimals'          => 2,
        'rounding'          => 0,
        'minor_unit_factor' => 100,
    ],

    'timezone'   => 'Africa/Mogadishu',
    'utc_offset' => '+03:00',

    'date_format'          => 'd/m/Y',
    'datetime_format'      => 'd/m/Y H:i',
    'number_decimal_sep'   => '.',
    'number_thousands_sep' => ',',
    'ethiopian_calendar'   => false,

    'phone' => [
        'dial_code'    => '+252',
        'local_prefix' => '0',
        'e164_prefix'  => '252',
        'valid_mobile_prefixes' => [], // [VERIFY]
        'mask_pattern'   => '252XXXXX####',
        'display_format' => '## ### ####',
    ],

    'admin_levels' => [
        1 => ['label_key' => 'area.region',   'label_en' => 'Region'],
        2 => ['label_key' => 'area.district', 'label_en' => 'District'],
    ],

    'tax'                   => ['vat' => ['rates' => [], 'adapter_key' => 'so_manual']],
    'tax_invoice_adapter'   => 'manual',
    'payment_providers'     => ['cash' => ['name' => 'Cash', 'adapter' => 'CashAdapter']],
    'default_payment_provider' => 'cash',
    'sms_providers'         => [],
    'ussd_providers'        => [],
    'customer_id_label'     => 'National ID',
    'tax_id_label'          => '',  // [VERIFY]
    'address_format'        => "{building}\n{district}\n{region}\n{country}",
    'compliance_templates'  => [],
    'data_protection'       => ['regulator' => '', 'law' => '', 'register_url' => ''],
    'holidays'              => [],
];
