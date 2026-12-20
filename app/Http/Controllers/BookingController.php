<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Package;
use App\Services\SeatHoldService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BookingController extends Controller
{
    /**
     * Store a new booking (Strictly authenticated)
     */
    public function store(Request $request, SeatHoldService $holds)
    {
        // Free up seats from holds that ran out, so they can be booked again.
        $holds->releaseExpired();

        // 1. Strict Server-Side Validation
        $request->validate([
            'firstname'        => 'required|string|max:100',
            'lastname'         => 'nullable|string|max:100',
            'email'            => 'required|email|max:150',
            'phone'            => ['required', 'string', 'regex:/^(?:\+?88|01)?\d{9,11}$/'],
            'journey_date'     => 'required|date|after_or_equal:today',
            'return_date'      => 'nullable|date|after_or_equal:journey_date',
            'transport_type'   => 'required|string|in:flight,bus,train,tour',
            'seats'            => 'required|integer|min:1|max:20',
            'selected_seats'   => 'nullable|string|max:255',
            'promo_code'       => 'nullable|string|max:50',
            'room_type'        => 'nullable|string|max:50',
            'accommodation'    => 'nullable|string|max:100',
            'from_city'        => 'nullable|string|max:100',
            'to_city'          => 'nullable|string|max:100',
            'package_id'       => 'nullable|exists:packages,id',
            'package_title'    => 'nullable|string|max:150',
            'additional'       => 'nullable|string|max:1000',
        ], [
            'journey_date.after_or_equal' => 'Booking date must be today or an upcoming date. Past dates are not permitted.',
            'phone.regex'                 => 'Please enter a valid mobile number (e.g., 017xxxxxxxx or +8801xxxxxxxxx).',
            'return_date.after_or_equal'  => 'Return date must be equal to or after the departure date.',
        ]);

        $seats = (int) $request->seats;

        // Chosen seats must match the number of seats being paid for.
        $seatList = SeatHoldService::parseSeats($request->selected_seats);
        if ($seatList && count($seatList) !== $seats) {
            return back()->withErrors([
                'selected_seats' => 'You picked ' . count($seatList) . ' seat(s) on the map but asked for ' . $seats . '. Please make them match.',
            ])->withInput();
        }

        // Limit unpaid bookings so one account cannot block a whole service.
        if ($limitError = $this->unpaidLimitError($holds)) {
            return back()->withErrors(['seats' => $limitError])->withInput();
        }

        // 2. Verified Server-Side Pricing & Capacity Check (Zero Forgery & No Overselling)
        $package = null;
        $fromCity = $request->from_city ?? 'Dhaka';
        $toCity = $request->to_city ?? 'Destination';

        if ($request->filled('package_id')) {
            $package = Package::find($request->package_id);
            if ($package) {
                // Gate against overselling seats
                if ($package->available_seats < $seats) {
                    return back()->withErrors([
                        'seats' => "Sorry, only {$package->available_seats} seat(s) are currently available for this service.",
                    ])->withInput();
                }

                $unitPrice = (float) $package->price;
                $title = $package->title;
                $fromCity = $request->filled('from_city') ? $request->from_city : ($package->from_location ?? $fromCity);
                $toCity = $request->filled('to_city') ? $request->to_city : ($package->to_location ?? $package->location ?? $toCity);
            }
        } else {
            // Custom ticket: the price is always worked out here, never taken
            // from the form or the link.
            $title = $request->package_title ?: (ucfirst($request->transport_type) . ' Travel Ticket');
            $unitPrice = \App\Support\TicketPricing::customUnitPrice($request->transport_type, $title);
        }

        $isRoundTrip = ($request->input('trip_mode') === 'roundtrip') || ($request->filled('return_date') && $request->input('trip_mode') !== 'oneway');

        $returnDate = $request->return_date;
        // For tour packages, if return date is not set, default return date to 3 days after journey date
        if ($request->transport_type === 'tour' && empty($returnDate)) {
            $returnDate = Carbon::parse($request->journey_date)->addDays(3)->toDateString();
        }

        // Calculate base price (bus/train round trips count outbound + return tickets)
        if ($request->transport_type !== 'tour' && $isRoundTrip) {
            $baseTotal = $unitPrice * $seats * 2;
        } else {
            $baseTotal = $unitPrice * $seats;
        }

        $discountAmount = 0.00;
        $appliedPromo = null;

        // Promo Code Validation & Application
        if ($request->filled('promo_code')) {
            $code = strtoupper(trim($request->promo_code));
            if ($code === 'SMART15') {
                $appliedPromo = 'SMART15';
                $discountAmount = round($baseTotal * 0.15, 2);
            } elseif ($code === 'STUDENT2026') {
                $appliedPromo = 'STUDENT2026';
                $discountAmount = round($baseTotal * 0.20, 2);
            } elseif ($code === 'VIVA500') {
                $appliedPromo = 'VIVA500';
                $discountAmount = min($baseTotal, 500.00);
            }
        }

        $totalPrice = max(0.00, round($baseTotal - $discountAmount, 2));

        // 3. Generate Unique Boarding Pass / Ticket Code
        $bookingCode = 'TKT-' . date('Y') . '-' . strtoupper(Str::random(6));

        // Normalise chosen seats ("a1 , A2" -> "A1, A2")
        $selectedSeats = $seatList ? implode(', ', $seatList) : null;

        // 4. Save Booking record inside atomic transaction
        $booking = DB::transaction(function () use (
            $request, $package, $bookingCode, $returnDate, $fromCity, $toCity,
            $seats, $seatList, $selectedSeats, $appliedPromo, $discountAmount, $unitPrice, $totalPrice, $title, $holds
        ) {
            if ($package) {
                // Lock the service row: two people booking the last seats at the
                // same moment are handled one after the other, never both.
                $package = Package::whereKey($package->id)->lockForUpdate()->first();

                if ($package->available_seats < $seats) {
                    throw ValidationException::withMessages([
                        'seats' => "Sorry, only {$package->available_seats} seat(s) are currently available for this service.",
                    ]);
                }

                if ($seatList) {
                    $taken = $holds->conflictingSeats($package->id, $request->journey_date, $seatList);
                    if ($taken) {
                        throw ValidationException::withMessages([
                            'selected_seats' => 'Seat(s) ' . implode(', ', $taken) . ' were just taken by another passenger. Please choose different seats.',
                        ]);
                    }
                }
            }

            $bookingRecord = Booking::create([
                'user_id'          => auth()->id(),
                'package_id'       => $package ? $package->id : null,
                'booking_code'     => $bookingCode,
                'transport_type'   => $request->transport_type,
                'passenger_name'   => trim($request->firstname . ' ' . $request->lastname),
                'firstname'        => $request->firstname,
                'lastname'         => $request->lastname,
                'email'            => $request->email,
                'phone'            => $request->phone,
                'journey_date'     => $request->journey_date,
                'return_date'      => $returnDate,
                'check_in_date'    => $request->journey_date, // backward compatibility
                'check_out_date'   => $returnDate ?? $request->journey_date,
                'from_city'        => $fromCity,
                'to_city'          => $toCity,
                'destination'      => $toCity,
                'accommodation'    => $request->accommodation ?? 'Standard',
                'rooms'            => $seats,
                'seats'            => $seats,
                'selected_seats'   => $selectedSeats,
                'room_type'        => $request->room_type ?? 'Standard Class',
                'promo_code'       => $appliedPromo,
                'discount_amount'  => $discountAmount,
                'unit_price'       => $unitPrice,
                'total_price'      => $totalPrice,
                'package_price'    => $unitPrice,
                'package_title'    => $title,
                'package_location' => $toCity,
                'status'           => Booking::STATUS_PENDING, // seats held until payment
                'hold_expires_at'  => $holds->newHoldExpiry(),
                'payment_status'   => 'unpaid',
                'refund_status'    => 'none',
                'special_notes'    => $request->additional,
                'additional'       => $request->additional,
            ]);

            // Reserve the seats now; they come back if the hold expires.
            if ($package) {
                $package->decrement('available_seats', $seats);
            }

            return $bookingRecord;
        });

        // 5. Redirect straight to checkout/invoice page
        $successMsg = "Seats reserved for ticket {$bookingCode}. Complete payment within {$holds->holdMinutes()} minutes to confirm.";
        if ($discountAmount > 0) {
            $successMsg .= " Promo code {$appliedPromo} applied (৳" . number_format($discountAmount, 2) . " discount saved)!";
        }

        return redirect()->route('payment.checkout', $booking->id)
            ->with('success', $successMsg);
    }

    /**
     * User Dashboard: View All Booked Tickets (Upcoming, Past, Cancelled)
     */
    public function myBookings(SeatHoldService $holds)
    {
        $holds->releaseExpired();

        $user = auth()->user();
        $today = Carbon::today()->toDateString();

        // 1. Upcoming Trips (journey_date >= today and not cancelled)
        $upcomingBookings = Booking::where('user_id', $user->id)
            ->where(function ($q) use ($today) {
                $q->where('journey_date', '>=', $today)
                  ->orWhere('check_in_date', '>=', $today);
            })
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
            ->orderBy('journey_date', 'asc')
            ->get();

        // 2. Past Trips (journey_date < today or status completed)
        $pastBookings = Booking::where('user_id', $user->id)
            ->where(function ($q) use ($today) {
                $q->where(function ($sub) use ($today) {
                    $sub->where('journey_date', '<', $today)
                        ->orWhere('check_in_date', '<', $today);
                })->orWhere('status', 'completed');
            })
            ->whereNotIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
            ->orderBy('journey_date', 'desc')
            ->get();

        // 3. Cancelled, Expired & Refund Tickets
        $cancelledBookings = Booking::where('user_id', $user->id)
            ->whereIn('status', [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED])
            ->latest()
            ->get();

        $totalBookings = Booking::where('user_id', $user->id)->count();
        $totalSpent = Booking::where('user_id', $user->id)
            ->where('payment_status', 'paid')
            ->sum('total_price');

        return view('user.dashboard', compact(
            'upcomingBookings',
            'pastBookings',
            'cancelledBookings',
            'totalBookings',
            'totalSpent'
        ));
    }

    /**
     * View & Print e-Ticket / Boarding Pass
     */
    public function showTicket(Booking $booking)
    {
        // Authorize: Only the owner or an admin can view this ticket
        if ($booking->user_id !== auth()->id() && !auth()->user()->is_admin) {
            abort(403, 'Unauthorized access to this travel ticket.');
        }

        return view('user.ticket', compact('booking'));
    }

    /**
     * Cancel Ticket & Request Refund
     */
    public function cancel(Request $request, Booking $booking)
    {
        // Authorize
        if ($booking->user_id !== auth()->id() && !auth()->user()->is_admin) {
            abort(403, 'Unauthorized access.');
        }

        if (!$booking->canBeCancelled()) {
            return back()->with('error', 'This ticket cannot be cancelled as the journey date has already passed or it is already cancelled.');
        }

        $request->validate([
            'reason'        => 'nullable|string|max:500',
            'cancel_reason' => 'nullable|string|max:500',
        ]);

        $reason = $request->input('reason') ?: ($request->input('cancel_reason') ?: 'Cancelled by passenger');

        $cancelled = DB::transaction(function () use ($booking, $reason) {
            // Lock the row and check again, so two cancel requests at the same
            // moment cannot both return the seats.
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->canBeCancelled()) {
                return false;
            }

            $locked->status = Booking::STATUS_CANCELLED;
            $locked->hold_expires_at = null;
            $locked->refund_status = ($locked->payment_status === 'paid') ? 'requested' : 'none';
            $locked->cancellation_reason = $reason;
            $locked->save();

            if ($locked->package_id) {
                Package::where('id', $locked->package_id)->increment('available_seats', $locked->seats);
            }

            return true;
        });

        if (! $cancelled) {
            return back()->with('error', 'This ticket has already been cancelled.');
        }

        $booking->refresh();

        $msg = ($booking->payment_status === 'paid')
            ? 'Your booking has been cancelled and a refund request has been submitted to the admin team.'
            : 'Your booking has been cancelled successfully.';

        return back()->with('success', $msg);
    }

    /**
     * Message explaining why the user cannot make another unpaid booking, or
     * null when they can.
     */
    protected function unpaidLimitError(SeatHoldService $holds): ?string
    {
        $userId = auth()->id();

        $activeHolds = Booking::where('user_id', $userId)
            ->where('status', Booking::STATUS_PENDING)
            ->where('hold_expires_at', '>', now())
            ->count();

        if ($activeHolds >= config('smarttrip.max_active_holds', 3)) {
            return "You already have {$activeHolds} unpaid seat holds. Pay for or cancel one before booking more.";
        }

        $unpaidUpcoming = Booking::where('user_id', $userId)
            ->whereIn('status', [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED])
            ->where('payment_status', '!=', 'paid')
            ->whereDate('journey_date', '>=', Carbon::today())
            ->count();

        if ($unpaidUpcoming >= config('smarttrip.max_unpaid_bookings', 5)) {
            return "You have {$unpaidUpcoming} upcoming bookings that are not paid yet. Pay for or cancel some before booking more.";
        }

        return null;
    }

    /**
     * Live seat map for a service on a date: sold seats and seats on hold.
     * Public and anonymous: returns seat labels only, never passenger data.
     */
    public function seatMap(Request $request, SeatHoldService $holds)
    {
        $data = $request->validate([
            'package_id' => 'required|integer|exists:packages,id',
            'date'       => 'required|date',
        ]);

        $holds->releaseExpired();

        $map = $holds->seatMap((int) $data['package_id'], Carbon::parse($data['date'])->toDateString());

        return response()->json($map + ['hold_minutes' => $holds->holdMinutes()]);
    }

    /**
     * Public QR Code & PNR Ticket Verification Portal
     * Accessible by conductors, inspectors, or travelers scanning the QR code
     */
    public function verifyTicket(Request $request, $code = null)
    {
        $searchCode = $code ?: $request->query('code');
        $booking = null;

        if ($searchCode) {
            $searchCode = strtoupper(trim($searchCode));
            $booking = Booking::with('package')->where('booking_code', $searchCode)->first();
        }

        return view('verify_ticket', compact('booking', 'searchCode'));
    }
}
