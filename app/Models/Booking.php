<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';     // seats on hold, waiting for payment
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';     // hold ran out before payment

    protected $fillable = [
        'user_id',
        'package_id',
        'booking_code',
        'transport_type',
        'passenger_name',
        'firstname',
        'lastname',
        'email',
        'phone',
        'journey_date',
        'return_date',
        'check_in_date',
        'check_out_date',
        'from_city',
        'to_city',
        'accommodation',
        'rooms',
        'seats',
        'selected_seats',
        'room_type',
        'promo_code',
        'discount_amount',
        'unit_price',
        'total_price',
        'status',
        'hold_expires_at',
        'payment_status',
        'refund_status',
        'cancellation_reason',
        'special_notes',
        'additional',
        'destination',
        'package_title',
        'package_location',
        'package_price',
    ];

    protected $casts = [
        'journey_date' => 'date',
        'return_date' => 'date',
        'check_in_date' => 'date',
        'check_out_date' => 'date',
        'hold_expires_at' => 'datetime',
        'unit_price' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_price' => 'decimal:2',
        'package_price' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function package()
    {
        return $this->belongsTo(Package::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    // Helper to check if ticket can be cancelled (today or upcoming + not yet cancelled)
    public function canBeCancelled(): bool
    {
        $travelDate = $this->journey_date ?? $this->check_in_date;
        if (!$travelDate) {
            return false;
        }

        return ! in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_EXPIRED], true)
            && \Carbon\Carbon::parse($travelDate)->startOfDay()->greaterThanOrEqualTo(\Carbon\Carbon::today());
    }

    /**
     * Seats are reserved and the hold has not run out yet.
     */
    public function isOnHold(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->hold_expires_at !== null
            && $this->hold_expires_at->isFuture();
    }

    /**
     * Still pending and unpaid, but the hold time has passed.
     */
    public function holdHasExpired(): bool
    {
        return $this->status === self::STATUS_PENDING
            && $this->payment_status !== 'paid'
            && $this->hold_expires_at !== null
            && ! $this->hold_expires_at->isFuture();
    }

    public function holdSecondsLeft(): int
    {
        if (! $this->isOnHold()) {
            return 0;
        }

        return (int) max(0, now()->diffInSeconds($this->hold_expires_at, false));
    }

    /**
     * Payment (online or cash) confirms the booking and ends the hold.
     */
    public function confirmHold(): void
    {
        $this->status = self::STATUS_CONFIRMED;
        $this->hold_expires_at = null;
    }
}
