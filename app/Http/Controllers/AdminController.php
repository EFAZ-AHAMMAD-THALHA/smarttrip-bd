<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ContactMessage;
use App\Models\Package;
use App\Services\SeatHoldService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function index(SeatHoldService $holds)
    {
        $holds->releaseExpired();

        $totalBookings = Booking::count();
        $totalPackages = Package::count();
        $totalContacts = ContactMessage::count();
        $totalRevenue = Booking::where('payment_status', 'paid')->sum('total_price');
        $pendingRefunds = Booking::where('refund_status', 'requested')->count();
        $recentBookings = Booking::latest()->take(6)->get();

        return view('admin.dashboard', compact(
            'totalBookings',
            'totalPackages',
            'totalContacts',
            'totalRevenue',
            'pendingRefunds',
            'recentBookings'
        ));
    }

    public function bookings(Request $request)
    {
        $query = Booking::query();

        // Filter by Transport Type
        if ($request->filled('type') && $request->type !== 'all') {
            $query->where('transport_type', $request->type);
        }

        // Filter by Status
        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        // Filter by Payment Status
        if ($request->filled('payment_status') && $request->payment_status !== 'all') {
            $query->where('payment_status', $request->payment_status);
        }

        // Search by Booking Code, Passenger Name, Phone or Email
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('booking_code', 'like', "%{$search}%")
                  ->orWhere('passenger_name', 'like', "%{$search}%")
                  ->orWhere('firstname', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $bookings = $query->latest()->paginate(12)->withQueryString();

        return view('admin.bookings', compact('bookings'));
    }

    public function updateBookingStatus(Request $request, Booking $booking)
    {
        $request->validate([
            'status'         => 'required|in:pending,confirmed,completed,cancelled',
            'payment_status' => 'required|in:unpaid,paid,refunded',
        ]);

        $inactive = [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED];

        try {
            DB::transaction(function () use ($request, $booking, $inactive) {
                $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
                $wasActive = ! in_array($booking->status, $inactive, true);
                $willBeActive = ! in_array($request->status, $inactive, true);

                // Keep the service's seat count in step with the booking:
                // cancelling gives seats back, reactivating takes them again.
                if ($booking->package_id && $wasActive !== $willBeActive) {
                    $package = Package::whereKey($booking->package_id)->lockForUpdate()->first();

                    if ($package && $willBeActive) {
                        if ($package->available_seats < $booking->seats) {
                            throw new \RuntimeException("Cannot reactivate: only {$package->available_seats} seat(s) left on this service.");
                        }
                        $package->decrement('available_seats', $booking->seats);
                    } elseif ($package) {
                        $package->increment('available_seats', $booking->seats);
                    }
                }

                $booking->status = $request->status;
                $booking->payment_status = $request->payment_status;

                // An admin decision ends any running seat hold.
                if ($request->status !== Booking::STATUS_PENDING) {
                    $booking->hold_expires_at = null;
                }

                if ($request->status === 'cancelled' && $booking->refund_status === 'none' && $request->payment_status === 'refunded') {
                    $booking->refund_status = 'refunded';
                }

                $booking->save();
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Booking #{$booking->booking_code} status updated successfully.");
    }

    public function processRefund(Request $request, Booking $booking)
    {
        $request->validate([
            'action' => 'required|in:approve,reject',
        ]);

        if ($request->action === 'approve') {
            DB::transaction(function () use ($booking) {
                // Normally already cancelled; if not, give its seats back now.
                if ($booking->package_id && ! in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
                    Package::whereKey($booking->package_id)->increment('available_seats', $booking->seats);
                }

                $booking->refund_status = 'refunded';
                $booking->payment_status = 'refunded';
                $booking->status = 'cancelled';
                $booking->hold_expires_at = null;
                $booking->save();
            });

            return back()->with('success', "Refund of ৳" . number_format($booking->total_price, 2) . " approved and marked as refunded for Ticket #{$booking->booking_code}.");
        } else {
            $booking->refund_status = 'rejected';
            $booking->save();

            return back()->with('info', "Refund request for Ticket #{$booking->booking_code} was rejected.");
        }
    }

    public function destroyBooking(Booking $booking)
    {
        $code = $booking->booking_code;

        // Restore package seats if booking was active
        if ($booking->package_id && ! in_array($booking->status, [Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
            Package::where('id', $booking->package_id)->increment('available_seats', $booking->seats);
        }

        $booking->delete();
        return back()->with('success', "Booking #{$code} deleted successfully.");
    }

    /**
     * Business analytics: revenue trend, booking mix, top routes and
     * booking outcomes (incl. seat-hold conversion). Aggregated in PHP so
     * it works the same on SQLite and MySQL.
     */
    public function analytics(Request $request, SeatHoldService $holds)
    {
        $holds->releaseExpired();

        $months = (int) $request->query('months', 6);
        $months = in_array($months, [3, 6, 12], true) ? $months : 6;

        $start = Carbon::now()->startOfMonth()->subMonths($months - 1);
        $bookings = Booking::where('created_at', '>=', $start)->get([
            'id', 'transport_type', 'from_city', 'to_city', 'status',
            'payment_status', 'refund_status', 'total_price', 'created_at',
        ]);

        // 1. Revenue & bookings per month (paid revenue only)
        $monthKeys = collect(range(0, $months - 1))->map(fn ($i) => $start->copy()->addMonths($i));
        $revenueByMonth = $monthKeys->map(function (Carbon $m) use ($bookings) {
            $inMonth = $bookings->filter(fn ($b) => $b->created_at->format('Y-m') === $m->format('Y-m'));
            return [
                'label'    => $m->format('M Y'),
                'revenue'  => round((float) $inMonth->where('payment_status', 'paid')->sum('total_price'), 2),
                'bookings' => $inMonth->count(),
            ];
        })->values();

        // 2. Booking mix by transport type
        $types = ['flight' => 'Flight', 'bus' => 'Bus', 'train' => 'Train', 'tour' => 'Tour'];
        $byType = collect($types)->map(fn ($label, $type) => [
            'label'    => $label,
            'bookings' => $bookings->where('transport_type', $type)->count(),
            'revenue'  => round((float) $bookings->where('transport_type', $type)->where('payment_status', 'paid')->sum('total_price'), 2),
        ])->values();

        // 3. Top routes (real bookings only: expired holds are left out)
        $topRoutes = $bookings
            ->where('status', '!=', Booking::STATUS_EXPIRED)
            ->groupBy(fn ($b) => ($b->from_city ?: '?') . ' → ' . ($b->to_city ?: '?'))
            ->map(fn ($group, $route) => [
                'route'    => $route,
                'bookings' => $group->count(),
                'revenue'  => round((float) $group->where('payment_status', 'paid')->sum('total_price'), 2),
            ])
            ->sortByDesc('bookings')
            ->take(5)
            ->values();

        // 4. Outcomes
        $statusLabels = [
            Booking::STATUS_CONFIRMED => 'Confirmed',
            Booking::STATUS_COMPLETED => 'Completed',
            Booking::STATUS_PENDING   => 'On hold',
            Booking::STATUS_CANCELLED => 'Cancelled',
            Booking::STATUS_EXPIRED   => 'Expired hold',
        ];
        $byStatus = collect($statusLabels)->map(fn ($label, $status) => [
            'label' => $label,
            'count' => $bookings->where('status', $status)->count(),
        ])->values();

        $total = $bookings->count();
        $expired = $bookings->where('status', Booking::STATUS_EXPIRED)->count();
        $onHold = $bookings->where('status', Booking::STATUS_PENDING)->count();
        $cancelled = $bookings->where('status', Booking::STATUS_CANCELLED)->count();
        $paid = $bookings->where('payment_status', 'paid');
        $decided = $total - $onHold; // holds still running have no outcome yet

        $kpis = [
            'revenue'           => round((float) $paid->sum('total_price'), 2),
            'bookings'          => $total,
            'avg_ticket'        => $paid->count() ? round((float) $paid->avg('total_price'), 2) : 0,
            'cancellation_rate' => ($total - $expired) > 0 ? round($cancelled / ($total - $expired) * 100, 1) : 0,
            'hold_conversion'   => $decided > 0 ? round(($decided - $expired) / $decided * 100, 1) : 0,
            'refunds_pending'   => $bookings->where('refund_status', 'requested')->count(),
        ];

        return view('admin.analytics', compact(
            'months', 'revenueByMonth', 'byType', 'topRoutes', 'byStatus', 'kpis'
        ));
    }

    public function contacts()
    {
        $contacts = ContactMessage::latest()->paginate(10)->withQueryString();
        return view('admin.contacts', compact('contacts'));
    }

    public function destroyContact(ContactMessage $contact)
    {
        $contact->delete();
        return back()->with('success', 'Customer inquiry message deleted successfully.');
    }
}
