<?php

declare(strict_types=1);

/**
 * Ethiopia Country Pack
 * [VERIFY] all regulatory/tax items against official ET sources before go-live.
 */
return [
    'iso2'    => 'ET',
    'iso3'    => 'ETH',
    'name'    => 'Ethiopia',
    'name_am' => 'ኢትዮጵያ',

    'locales'        => ['am', 'om', 'ti', 'so', 'en'],
    'default_locale' => 'am',
    'fallback_chain' => ['en'],

    'currency' => [
        'code'              => 'ETB',
        'symbol'            => 'Br',
        'decimals'          => 2,
        'rounding'          => 0,
        'minor_unit_factor' => 100,
    ],

    'timezone'   => 'Africa/Addis_Ababa',
    'utc_offset' => '+03:00',

    'date_format'          => 'd/m/Y',
    'datetime_format'      => 'd/m/Y H:i',
    'number_decimal_sep'   => '.',
    'number_thousands_sep' => ',',

    // Ethiopian calendar display is optional; Gregorian is the system default
    'ethiopian_calendar'       => true,
    'ethiopian_calendar_opt_in' => true,  // user preference in portal

    'phone' => [
        'dial_code'    => '+251',
        'local_prefix' => '0',
        'e164_prefix'  => '251',
        'valid_mobile_prefixes' => [
            '91','92','93','94','95',  // Ethio Telecom [VERIFY]
            '70','71',                 // Safaricom ET [VERIFY]
        ],
        'mask_pattern'   => '251XXXXX####',
        'display_format' => '0## ### ####',
    ],

    // [VERIFY] against Ethiopia administrative structure legislation
    'admin_levels' => [
        1 => ['label_key' => 'area.region',  'label_en' => 'Region',  'label_am' => 'ክልል'],
        2 => ['label_key' => 'area.zone',    'label_en' => 'Zone',    'label_am' => 'ዞን'],
        3 => ['label_key' => 'area.woreda',  'label_en' => 'Woreda',  'label_am' => 'ወረዳ'],
        4 => ['label_key' => 'area.kebele',  'label_en' => 'Kebele',  'label_am' => 'ቀበሌ'],
    ],

    'tax' => [
        'vat' => [
            'name'       => 'VAT',
            'label_key'  => 'tax.vat',
            'registered_label' => 'TIN',
            'rates'      => [], // [VERIFY] with ERCA
            'adapter_key' => 'et_erca',
        ],
    ],
    'tax_invoice_adapter' => 'et_erca',  // [VERIFY] ERCA API

    'payment_providers' => [
        'telebirr'     => ['name' => 'telebirr',    'adapter' => 'TelebirrEtAdapter'],
        'cbe_birr'     => ['name' => 'CBE Birr',    'adapter' => 'CbeBirrEtAdapter'],
        'cash'         => ['name' => 'Cash',         'adapter' => 'CashAdapter'],
        'bank_transfer' => ['name' => 'Bank Transfer', 'adapter' => 'BankTransferAdapter'],
    ],
    'default_payment_provider' => 'telebirr',

    'sms_providers'  => ['africas_talking' => ['name' => "Africa's Talking", 'adapter' => 'AfricasTalkingSmsAdapter']],
    'ussd_providers' => ['africas_talking' => ['name' => "Africa's Talking", 'adapter' => 'AfricasTalkingUssdAdapter']],

    'customer_id_label' => 'National ID / Kebele ID',  // [VERIFY]
    'tax_id_label'      => 'TIN',

    'address_format' => "{building}\n{kebele}, {woreda}\n{zone}, {region}\n{country}",

    // [VERIFY] with EPA Ethiopia and relevant ministries
    'compliance_templates' => [
        'transporter_licence' => ['label' => 'EPA Waste Transporter Permit', 'renewal_days' => 365],
        'business_licence'    => ['label' => 'Trade/Investment Licence',     'renewal_days' => 365],
        'vehicle_inspection'  => ['label' => 'Vehicle Roadworthiness',       'renewal_days' => 365],
        'insurance'           => ['label' => 'Insurance Certificate',        'renewal_days' => 365],
    ],

    'data_protection' => [
        'regulator'    => '',  // [VERIFY] Ethiopia data protection authority
        'law'          => '',  // [VERIFY]
        'register_url' => '',
    ],

    // [VERIFY] dates/names against official government sources
    'holidays' => [
        ['month' => 1,  'day' => 7,  'name_en' => 'Ethiopian Christmas',   'name_am' => 'ገና'],
        ['month' => 1,  'day' => 19, 'name_en' => 'Timkat',                'name_am' => 'ጥምቀት'],
        ['month' => 3,  'day' => 2,  'name_en' => 'Adwa Victory Day',      'name_am' => 'የአድዋ ድል በዓል'],
        ['month' => 4,  'day' => 6,  'name_en' => 'Ethiopian Good Friday', 'name_am' => 'ስቅለት'],
        ['month' => 5,  'day' => 1,  'name_en' => 'Labour Day',            'name_am' => 'የሠራተኞች ቀን'],
        ['month' => 5,  'day' => 5,  'name_en' => 'Patriots Victory Day',  'name_am' => 'የአርበኞች ቀን'],
        ['month' => 5,  'day' => 28, 'name_en' => 'Downfall of Derg',      'name_am' => 'የደርግ ውድቀት'],
        ['month' => 9,  'day' => 11, 'name_en' => 'Ethiopian New Year',    'name_am' => 'እንቁጣጣሽ'],
        ['month' => 9,  'day' => 27, 'name_en' => 'Finding of the True Cross', 'name_am' => 'መስቀል'],
    ],
];
