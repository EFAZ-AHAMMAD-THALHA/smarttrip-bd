<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Package;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Seat hold: new bookings reserve their seats for a limited time
 * (config smarttrip.hold_minutes). Unpaid holds that run out are
 * marked "expired" and their seats go back on sale.
 */
class SeatHoldService
{
    public function holdMinutes(): int
    {
        return max(1, (int) config('smarttrip.hold_minutes', 10));
    }

    public function newHoldExpiry(): Carbon
    {
        return now()->addMinutes($this->holdMinutes());
    }

    /**
     * Release every hold that has run out. Safe to call often: it runs from
     * the scheduler every minute and also before seat-sensitive actions, so
     * the demo works even when no scheduler is running.
     *
     * @return int number of bookings released
     */
    public function releaseExpired(): int
    {
        $ids = Booking::query()
            ->where('status', Booking::STATUS_PENDING)
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->where('payment_status', '!=', 'paid')
            ->pluck('id');

        $released = 0;

        foreach ($ids as $id) {
            $released += DB::transaction(function () use ($id) {
                // Re-read under lock so two workers never release the same hold twice.
                $booking = Booking::whereKey($id)->lockForUpdate()->first();

                if (! $booking || ! $booking->holdHasExpired()) {
                    return 0;
                }

                $booking->status = Booking::STATUS_EXPIRED;
                $booking->save();

                if ($booking->package_id) {
                    Package::whereKey($booking->package_id)->increment('available_seats', $booking->seats);
                }

                return 1;
            });
        }

        return $released;
    }

    /**
     * Seat labels already taken on a service for a travel date.
     * "sold" = confirmed or completed bookings; "held" = active, unexpired holds.
     *
     * @return array{sold: array<int,string>, held: array<int,string>}
     */
    public function seatMap(int $packageId, string $journeyDate, ?int $ignoreBookingId = null): array
    {
        $bookings = Booking::query()
            ->where('package_id', $packageId)
            ->whereDate('journey_date', $journeyDate)
            ->whereNotNull('selected_seats')
            ->when($ignoreBookingId, fn ($q) => $q->whereKeyNot($ignoreBookingId))
            ->where(function ($q) {
                $q->whereIn('status', [Booking::STATUS_CONFIRMED, Booking::STATUS_COMPLETED])
                  ->orWhere(function ($held) {
                      $held->where('status', Booking::STATUS_PENDING)
                           ->where('hold_expires_at', '>', now());
                  });
            })
            ->get(['status', 'selected_seats']);

        $sold = new Collection();
        $held = new Collection();

        foreach ($bookings as $booking) {
            $seats = self::parseSeats($booking->selected_seats);
            if ($booking->status === Booking::STATUS_PENDING) {
                $held = $held->merge($seats);
            } else {
                $sold = $sold->merge($seats);
            }
        }

        return [
            'sold' => $sold->unique()->sort()->values()->all(),
            'held' => $held->diff($sold)->unique()->sort()->values()->all(),
        ];
    }

    /**
     * Which of the requested seats are already sold or held by someone else.
     *
     * @param array<int,string> $requested
     * @return array<int,string>
     */
    public function conflictingSeats(int $packageId, string $journeyDate, array $requested): array
    {
        $map = $this->seatMap($packageId, $journeyDate);
        $taken = array_merge($map['sold'], $map['held']);

        return array_values(array_intersect($requested, $taken));
    }

    /**
     * "a1, A2 ,b3" -> ['A1', 'A2', 'B3']
     *
     * @return array<int,string>
     */
    public static function parseSeats(?string $seats): array
    {
        if ($seats === null || trim($seats) === '') {
            return [];
        }

        return collect(explode(',', $seats))
            ->map(fn ($s) => strtoupper(trim($s)))
            ->filter(fn ($s) => preg_match('/^[A-Z]{1,2}\d{1,2}$/', $s))
            ->unique()
            ->values()
            ->all();
    }
}
