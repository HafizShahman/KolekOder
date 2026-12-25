<?php

return [
    // Staff seats (owner included) for shops not on a plan yet (legacy shops).
    'staff_seats' => (int) env('KOLEKODER_STAFF_SEATS', 5),

    'billing' => [
        // Days after a paid period ends before the shop is suspended.
        'grace_days' => (int) env('KOLEKODER_GRACE_DAYS', 7),
        // Invoices are issued this many days before the period ends.
        'invoice_days_before' => 7,
        // Reminder emails go out when an invoice is still open this many days before it is due, and on grace.
        'remind_days_before' => [3, 1],
        'period_months' => 1,
        // Plan payment through the platform Billplz account. Off until Billplz has
        // verified it: owners are asked to email the admin to renew instead.
        'online_payment' => (bool) env('KOLEKODER_ONLINE_PAYMENT', false),
    ],
];
