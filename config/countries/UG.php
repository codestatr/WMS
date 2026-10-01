<?php

/**
 * Uganda country pack — skeleton.
 * [VERIFY] all values against URA, BOU documentation.
 */
return [
    'currency_code'       => 'UGX',
    'default_locale'      => 'en',
    'timezone'            => 'Africa/Kampala',
    'phone_prefix'        => '+256',
    'phone_format_regex'  => '/^\+2567[0-9]{8}$/', // [VERIFY]
    'national_id_label'   => 'National ID',
    'fiscal_year_start'   => '07-01', // [VERIFY]
    'tax_rates'           => ['vat' => 18.0], // [VERIFY]
    'payment_providers'   => [
        'mtn_momo' => ['name' => 'MTN Mobile Money', 'adapter' => 'GenericMobileMoney'],
        'airtel'   => ['name' => 'Airtel Money', 'adapter' => 'GenericMobileMoney'],
    ],
    'ussd_providers'      => ['africas_talking' => ['name' => "Africa's Talking", 'adapter' => 'AfricasTalkingUssd']],
    'fiscal_device'       => ['name' => 'URA EFRIS', 'adapter' => null], // [VERIFY] EFRIS adapter not yet built
    'admin_area_levels'   => [1 => 'District', 2 => 'County', 3 => 'Sub-county', 4 => 'Parish'],
    'is_skeleton'         => true,
];
