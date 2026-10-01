<?php

declare(strict_types=1);

/**
 * English SMS notification strings.
 * Each string must fit within SMS segment limits.
 * GSM-7 single segment = 160 chars max.
 */
return [
    // Invoicing
    'invoice.sent'         => 'WMS: Invoice :invoice_number for :amount is due :due_date. Reply PAY to pay or BALANCE for account info.',
    'invoice.overdue'      => 'WMS: Invoice :invoice_number (:amount) is :days days overdue. Please pay to avoid suspension.',
    'invoice.paid'         => 'WMS: Payment of :amount received for invoice :invoice_number. Thank you!',
    'invoice.final'        => 'FINAL NOTICE: Invoice :invoice_number (:amount) is overdue. Service may be suspended. Pay now.',

    // Payments
    'payment.received'     => 'WMS: Received :amount. Ref: :ref. Thank you!',
    'payment.failed'       => 'WMS: Payment of :amount could not be processed. Please try again or contact support.',

    // Scheduling
    'schedule.reminder'    => 'WMS: Collection scheduled for :date. Ensure waste is out by 6am.',
    'schedule.missed'      => 'WMS: We missed your collection on :date. Reply MISSED to report or call :phone.',
    'schedule.rescheduled' => 'WMS: Your collection has moved from :old_date to :new_date.',

    // Subscription
    'subscription.suspended' => 'WMS: Your collection service has been paused due to overdue invoice. Pay to resume.',
    'subscription.resumed'   => 'WMS: Your collection service has been resumed. Next pickup: :date.',

    // Tickets
    'ticket.opened'        => 'WMS: Ticket :reference opened. We will respond within :hours hrs.',
    'ticket.replied'       => 'WMS: Update on ticket :reference. Check portal or reply to this SMS.',
    'ticket.resolved'      => 'WMS: Ticket :reference resolved. Reply RATE :number (1-5) to rate our service.',

    // Registration
    'register.otp'         => 'Your WMS verification code is: :code. Valid for :minutes minutes.',
    'register.welcome'     => 'Welcome to WMS, :name! Dial :ussd_code to manage your account.',

    // Pickup
    'pickup.submitted'     => 'WMS: Pickup request received. Ref: :ref. We will contact you to confirm.',
    'pickup.scheduled'     => 'WMS: Pickup confirmed for :date. Ref: :ref.',

    // Dumping
    'dumping.received'     => 'WMS: Dumping report received. Ref: :ref. Our team will investigate.',
];
