<?php

namespace App\Support;

/**
 * Unit prices for custom tickets (bookings that are not tied to a listed
 * service). Always worked out on the server; prices sent by the browser are
 * ignored.
 */
class TicketPricing
{
    public const DEFAULTS = [
        'flight' => 3800.00,
        'bus'    => 1200.00,
        'train'  => 650.00,
        'tour'   => 2500.00,
    ];

    public static function customUnitPrice(?string $type, ?string $title = null): float
    {
        if ($type === 'flight' && ($flight = FlightBoard::findByTitle($title))) {
            return (float) $flight['price'];
        }

        return self::DEFAULTS[$type] ?? self::DEFAULTS['bus'];
    }
}
