<?php

/**
 * Tanzania country pack — skeleton.
 * [VERIFY] all values against TRA, BOT documentation.
 */
return [
    'currency_code'       => 'TZS',
    'default_locale'      => 'sw',
    'timezone'            => 'Africa/Dar_es_Salaam',
    'phone_prefix'        => '+255',
    'phone_format_regex'  => '/^\+2557[0-9]{8}$/', // [VERIFY]
    'national_id_label'   => 'NIDA / Passport',
    'fiscal_year_start'   => '07-01', // [VERIFY]
    'tax_rates'           => ['vat' => 18.0], // [VERIFY]
    'payment_providers'   => [
        'vodacom_mpesa' => ['name' => 'Vodacom M-Pesa TZ', 'adapter' => 'GenericMobileMoney'],
        'tigo_pesa'     => ['name' => 'Tigo Pesa', 'adapter' => 'GenericMobileMoney'],
        'airtel'        => ['name' => 'Airtel Money', 'adapter' => 'GenericMobileMoney'],
    ],
    'ussd_providers'      => ['africas_talking' => ['name' => "Africa's Talking", 'adapter' => 'AfricasTalkingUssd']],
    'fiscal_device'       => ['name' => 'TRA VFD', 'adapter' => null], // [VERIFY] VFD adapter not yet built
    'admin_area_levels'   => [1 => 'Region', 2 => 'District', 3 => 'Ward', 4 => 'Village'],
    'is_skeleton'         => true,
];
