<?php

declare(strict_types=1);

/**
 * English USSD strings.
 * Keep every string short — USSD screens max ~182 chars total (GSM-7, 160 per segment).
 * The full menu + options must fit in one segment where possible.
 */
return [
    // Navigation
    'back'              => 'Back',
    'exit'              => 'Exit',
    'cancel'            => 'Cancel',
    'confirm'           => 'Confirm',
    'invalid_choice'    => 'Invalid. Try again.',
    'invalid_amount'    => 'Invalid amount.',
    'invalid_task'      => 'Task not found.',
    'goodbye'           => 'Thank you. Goodbye.',

    // Customer main
    'my_balance'        => 'My Balance',
    'pay_bill'          => 'Pay Bill',
    'request_pickup'    => 'Request Pickup',
    'report_dumping'    => 'Report Dumping',
    'my_schedule'       => 'My Schedule',
    'register'          => 'Register',
    'language'          => 'Language',

    // Balance / payments
    'balance_outstanding' => 'Outstanding',
    'last_payment'        => 'Last payment',
    'no_payments_yet'     => 'No payments recorded',
    'enter_amount'        => 'Enter amount (KES):',
    'confirm_payment'     => 'Confirm payment',
    'payment_prompt_sent' => 'Payment prompt sent to',
    'too_many_prompts'    => 'Too many requests. Try again in 1 hour.',

    // Pickup
    'select_waste_type'     => 'Select waste type:',
    'enter_preferred_date'  => 'Enter preferred date',
    'pickup_submitted'      => 'Pickup request submitted. We will contact you shortly.',
    'type'                  => 'Type',
    'date'                  => 'Date',

    // Waste types
    'waste.bulky'    => 'Bulky items',
    'waste.e_waste'  => 'E-Waste',
    'waste.garden'   => 'Garden waste',
    'waste.other'    => 'Other',

    // Missed / dumping
    'enter_missed_date' => 'Enter missed collection date',
    'missed_submitted'  => 'Missed collection reported. Thank you.',
    'enter_landmark'    => 'Enter location/landmark for dumping report:',
    'dumping_submitted' => 'Dumping reported. Thank you.',

    // Registration
    'enter_name'          => 'Enter your full name:',
    'registration_complete' => 'Registration received. Await confirmation.',
    'already_registered'  => 'Already registered. Dial again to continue.',
    'not_registered'      => 'Not registered. Select Register.',

    // Schedule
    'next_collections' => 'Next collections',
    'no_schedules'     => 'No upcoming collections found.',

    // Language
    'select_language' => 'Select language',
    'language_set'    => 'Language set',

    // Collector
    'collector.welcome'           => 'Collector Menu',
    'collector.my_jobs'           => 'My Jobs',
    'collector.confirm_collection'=> 'Confirm Collection',
    'collector.my_earnings'       => 'My Earnings',
    'collector.todays_jobs'       => "Today's jobs",
    'collector.enter_task_id'     => 'Enter task ID to confirm:',
    'collector.confirmed'         => 'Collection confirmed:',
    'collector.earnings'          => 'Pending earnings',

    // Misc
    'no_jobs_today' => 'No jobs assigned today.',
];
