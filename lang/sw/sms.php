<?php

declare(strict_types=1);

/**
 * Swahili SMS strings.
 * Status: machine_draft — REQUIRES native-speaker review before go-live.
 * All strings must be ≤ 160 GSM-7 chars (single segment) or clearly labelled multi-segment.
 */
return [
    'invoice.sent'         => 'WMS: Ankara :invoice_number ya :amount inahitajika :due_date. Jibu LIPA kulipa.',
    'invoice.overdue'      => 'WMS: Ankara :invoice_number (:amount) imechelewa siku :days. Tafadhali lipa.',
    'invoice.paid'         => 'WMS: Malipo ya :amount yamepokelewa kwa ankara :invoice_number. Asante!',
    'invoice.final'        => 'ONYO LA MWISHO: Ankara :invoice_number (:amount) imechelewa. Huduma inaweza kusimamishwa.',

    'payment.received'     => 'WMS: Tumepokelewa :amount. Kumbukumbu: :ref. Asante!',
    'payment.failed'       => 'WMS: Malipo ya :amount hayakufanikiwa. Tafadhali jaribu tena.',

    'schedule.reminder'    => 'WMS: Ukusanyaji umepangwa tarehe :date. Hakikisha taka ziko nje kabla ya saa 12 asubuhi.',
    'schedule.missed'      => 'WMS: Tulukosa ukusanyaji wako :date. Jibu KOSEKANA au piga simu :phone.',
    'schedule.rescheduled' => 'WMS: Ukusanyaji wako umebadilishwa kutoka :old_date hadi :new_date.',

    'subscription.suspended' => 'WMS: Huduma yako ya ukusanyaji imesimamishwa kwa ankara ya zamani. Lipa kuendelea.',
    'subscription.resumed'   => 'WMS: Huduma yako ya ukusanyaji imeendelea. Ukusanyaji ujao: :date.',

    'ticket.opened'        => 'WMS: Tiketi :reference imefunguliwa. Tutajibu ndani ya masaa :hours.',
    'ticket.replied'       => 'WMS: Taarifa ya tiketi :reference. Angalia portal.',
    'ticket.resolved'      => 'WMS: Tiketi :reference imetatuliwa. Jibu TATHMINI :number (1-5).',

    'register.otp'         => 'Nambari yako ya uthibitishaji WMS ni: :code. Halali kwa dakika :minutes.',
    'register.welcome'     => 'Karibu WMS, :name! Piga :ussd_code kusimamia akaunti yako.',

    'pickup.submitted'     => 'WMS: Ombi la ukusanyaji limepokelewa. Kumb: :ref.',
    'pickup.scheduled'     => 'WMS: Ukusanyaji umethibitishwa tarehe :date. Kumb: :ref.',

    'dumping.received'     => 'WMS: Ripoti ya utupaji imepokelewa. Kumb: :ref.',
];
