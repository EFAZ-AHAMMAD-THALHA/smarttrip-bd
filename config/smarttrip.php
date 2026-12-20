<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Seat Hold
    |--------------------------------------------------------------------------
    | A new booking holds its seats for this many minutes. If the passenger
    | has not paid (or chosen cash on boarding) by then, the hold expires and
    | the seats go back on sale.
    */
    'hold_minutes' => (int) env('SMARTTRIP_HOLD_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Booking Limits (stop one account blocking a whole coach)
    |--------------------------------------------------------------------------
    | max_active_holds:    unpaid seat holds a user can have at the same time.
    | max_unpaid_bookings: upcoming bookings not paid yet (holds plus cash on
    |                      boarding) a user can have at the same time.
    */
    'max_active_holds'    => (int) env('SMARTTRIP_MAX_ACTIVE_HOLDS', 3),
    'max_unpaid_bookings' => (int) env('SMARTTRIP_MAX_UNPAID_BOOKINGS', 5),

    /*
    |--------------------------------------------------------------------------
    | Payments
    |--------------------------------------------------------------------------
    | demo_gateway: when SSLCommerz cannot be reached, show the built-in demo
    | payment page instead. Only ever allowed in sandbox mode, and every demo
    | payment carries a signature only this server can make.
    */
    'demo_gateway' => filter_var(env('SMARTTRIP_DEMO_GATEWAY', true), FILTER_VALIDATE_BOOLEAN)
        && filter_var(env('SSLCZ_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Budget Trip Finder
    |--------------------------------------------------------------------------
    | Estimated cost per person per day at the destination (stay + food +
    | local transport) for each comfort level, in Taka. Tour packages are
    | all-inclusive, so these costs are only added to transport-only trips.
    */
    'trip_finder' => [
        'comfort_levels' => [
            'budget'   => ['label' => 'Budget',   'daily_cost' => 1200, 'hint' => 'Guest houses, local food'],
            'standard' => ['label' => 'Standard', 'daily_cost' => 2500, 'hint' => '3-star hotels, restaurants'],
            'comfort'  => ['label' => 'Comfort',  'daily_cost' => 4500, 'hint' => 'Resorts, fine dining'],
        ],
        'max_travellers' => 10,
        'max_days'       => 14,
        'max_results'    => 12,
    ],

];
