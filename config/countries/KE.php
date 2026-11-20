<?php

/**
 * Kenya country pack.
 *
 * [VERIFY] all values against KRA, CBK, CA and Communications Authority documentation.
 */
return [
    'currency_code'       => 'KES',
    'default_locale'      => 'en',    // English is the default; users can choose Swahili
    'timezone'            => 'Africa/Nairobi',
    'phone_prefix'        => '+254',
    'phone_format_regex'  => '/^\+2547[0-9]{8}$/',   // [VERIFY] Safaricom/Airtel ranges
    'national_id_label'   => 'National ID / Passport',
    'fiscal_year_start'   => '07-01',  // [VERIFY] Kenya govt FY is Jul-Jun

    'tax_rates' => [
        'vat'              => 16.0,    // [VERIFY] current KRA VAT rate
        'withholding_tax'  => 5.0,     // [VERIFY]
    ],

    'payment_providers' => [
        'mpesa' => [
            'name'           => 'M-Pesa (Safaricom)',
            'adapter'        => 'MpesaDaraja',
            'sandbox_url'    => 'https://sandbox.safaricom.co.ke',
            'production_url' => 'https://api.safaricom.co.ke',
            // [VERIFY] Daraja API version and endpoint paths
        ],
        'airtel_money' => [
            'name'    => 'Airtel Money',
            'adapter' => 'GenericMobileMoney',  // placeholder
        ],
    ],

    'ussd_providers' => [
        'africas_talking' => [
            'name'    => "Africa's Talking",
            'adapter' => 'AfricasTalkingUssd',
        ],
    ],

    'fiscal_device' => [
        'name'    => 'KRA eTIMS',
        'adapter' => 'KraTimsAdapter',
        // [VERIFY] current eTIMS API base URL and version
    ],

    'admin_area_levels' => [
        1 => 'County',
        2 => 'Sub-county',
        3 => 'Ward',
        4 => 'Village / Estate',
    ],

    'holidays_file' => 'KE_holidays.php',
    'is_skeleton'   => false,
];
