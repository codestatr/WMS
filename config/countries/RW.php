<?php

declare(strict_types=1);

/**
 * Rwanda Country Pack
 * [VERIFY] all regulatory/tax items against official RW sources before go-live.
 */
return [
    'iso2'    => 'RW',
    'iso3'    => 'RWA',
    'name'    => 'Rwanda',
    'name_rw' => 'Rwanda',

    'locales'        => ['rw', 'en', 'fr'],
    'default_locale' => 'rw',
    'fallback_chain' => ['fr', 'en'],

    'currency' => [
        'code'              => 'RWF',
        'symbol'            => 'RF',
        'decimals'          => 0,
        'rounding'          => 0,
        'minor_unit_factor' => 1,
    ],

    'timezone'   => 'Africa/Kigali',
    'utc_offset' => '+02:00',

    'date_format'          => 'd/m/Y',
    'datetime_format'      => 'd/m/Y H:i',
    'number_decimal_sep'   => ',',   // French convention
    'number_thousands_sep' => '.',

    'ethiopian_calendar' => false,

    // [VERIFY] with RURA Rwanda
    'phone' => [
        'dial_code'    => '+250',
        'local_prefix' => '0',
        'e164_prefix'  => '250',
        'valid_mobile_prefixes' => [
            '72','73','78','79',   // MTN [VERIFY]
            '72','73','78','79',   // Airtel [VERIFY]
        ],
        'mask_pattern'   => '250XXXXX####',
        'display_format' => '0### ### ###',
    ],

    // [VERIFY] against Organic Law on Administrative Entities
    'admin_levels' => [
        1 => ['label_key' => 'area.province', 'label_en' => 'Province',  'label_rw' => 'Intara'],
        2 => ['label_key' => 'area.district', 'label_en' => 'District',  'label_rw' => 'Akarere'],
        3 => ['label_key' => 'area.sector',   'label_en' => 'Sector',    'label_rw' => 'Umurenge'],
        4 => ['label_key' => 'area.cell',     'label_en' => 'Cell',      'label_rw' => 'Akagari'],
        5 => ['label_key' => 'area.village',  'label_en' => 'Village',   'label_rw' => 'Umudugudu'],
    ],

    'tax' => [
        'vat' => [
            'name'       => 'VAT',
            'label_key'  => 'tax.vat',
            'registered_label' => 'TIN',
            'rates'      => [], // [VERIFY] with RRA
            'adapter_key' => 'rw_rra',
        ],
    ],
    'tax_invoice_adapter' => 'rw_rra',  // [VERIFY] RRA EBM API

    'payment_providers' => [
        'mtn_momo_rw'    => ['name' => 'MTN Mobile Money', 'adapter' => 'MtnMomoRwAdapter'],
        'airtel_money_rw' => ['name' => 'Airtel Money',   'adapter' => 'AirtelMoneyRwAdapter'],
        'cash'           => ['name' => 'Cash',             'adapter' => 'CashAdapter'],
        'bank_transfer'  => ['name' => 'Bank Transfer',    'adapter' => 'BankTransferAdapter'],
    ],
    'default_payment_provider' => 'mtn_momo_rw',

    'sms_providers'  => ['africas_talking' => ['name' => "Africa's Talking", 'adapter' => 'AfricasTalkingSmsAdapter']],
    'ussd_providers' => ['africas_talking' => ['name' => "Africa's Talking", 'adapter' => 'AfricasTalkingUssdAdapter']],

    'customer_id_label' => 'Indangamuntu / Passport',
    'tax_id_label'      => 'TIN',

    'address_format' => "{building}\n{cell}, {sector}\n{district}, {province}\n{country}",

    // [VERIFY] with REMA and relevant ministries
    'compliance_templates' => [
        'transporter_licence' => ['label' => 'REMA Waste Transporter Licence', 'renewal_days' => 365],
        'business_licence'    => ['label' => 'RDB Business Registration',       'renewal_days' => 365],
        'vehicle_inspection'  => ['label' => 'Vehicle Technical Inspection',    'renewal_days' => 365],
        'insurance'           => ['label' => 'Insurance Certificate',           'renewal_days' => 365],
    ],

    'data_protection' => [
        'regulator'    => 'NCSA Rwanda',   // [VERIFY]
        'law'          => 'Law on Personal Data Protection and Privacy', // [VERIFY]
        'register_url' => '',
    ],

    // [VERIFY] dates/names
    'holidays' => [
        ['month' => 1,  'day' => 1,  'name_en' => "New Year's Day",     'name_rw' => 'Umwaka Mushya'],
        ['month' => 2,  'day' => 1,  'name_en' => 'Heroes Day',         'name_rw' => 'Ku Bavandimwe'],
        ['month' => 4,  'day' => 7,  'name_en' => 'Genocide Memorial',  'name_rw' => 'Kwibuka'],
        ['month' => 5,  'day' => 1,  'name_en' => 'Labour Day',         'name_rw' => 'Umunsi w\'akazi'],
        ['month' => 7,  'day' => 1,  'name_en' => 'Independence Day',   'name_rw' => 'Kwigoboka'],
        ['month' => 7,  'day' => 4,  'name_en' => 'Liberation Day',     'name_rw' => 'Umuganura'],
        ['month' => 8,  'day' => 1,  'name_en' => 'Harvest Day',        'name_rw' => 'Umuganura'],
        ['month' => 12, 'day' => 25, 'name_en' => 'Christmas Day',      'name_rw' => 'Noheli'],
        ['month' => 12, 'day' => 26, 'name_en' => 'Boxing Day',         'name_rw' => 'Noheli ya kabiri'],
    ],
];
