@extends('layouts.app')

@section('title', 'Booking Checkout & Payment | SmartTrip BD')

@section('content')
<div class="py-5 bg-slate-50" style="min-height: calc(100vh - 160px);">
    <div class="container-xl" style="max-width: 780px;">

        @if(isset($booking))

        @if($booking->isOnHold())
        <!-- Seat Hold Countdown -->
        <div class="hold-timer p-3 p-md-4 mb-4 d-flex flex-wrap align-items-center gap-3" id="holdTimer"
             data-seconds-left="{{ $booking->holdSecondsLeft() }}"
             data-hold-seconds="{{ config('smarttrip.hold_minutes') * 60 }}">
            <div class="brand-icon-box flex-shrink-0" style="width: 48px; height: 48px; font-size: 1.5rem;">
                <i class='bx bx-time-five'></i>
            </div>
            <div class="flex-grow-1" style="min-width: 220px;">
                <div class="fw-bold text-dark">Your seats are on hold</div>
                <div class="small text-secondary">
                    Complete payment before the timer ends, or the seats go back on sale.
                </div>
                <div class="progress rounded-pill mt-2" role="progressbar" aria-label="Hold time left">
                    <div class="progress-bar rounded-pill" id="holdProgress" style="width: 100%"></div>
                </div>
            </div>
            <div class="text-center">
                <div class="hold-clock" id="holdClock" aria-live="polite">--:--</div>
                <div class="small text-secondary">min left</div>
            </div>
        </div>
        @elseif($booking->status === \App\Models\Booking::STATUS_EXPIRED)
        <div class="alert alert-warning border-0 rounded-4 p-4 mb-4 d-flex gap-3 align-items-start">
            <i class='bx bx-time fs-2'></i>
            <div>
                <div class="fw-bold">This seat hold has expired</div>
                <div class="small mb-2">Payment was not completed in time, so the seats were released for other passengers.</div>
                <a href="{{ $booking->package_id ? route('booking', ['package_id' => $booking->package_id]) : route('explore') }}" class="btn btn-sm btn-primary-gradient rounded-pill px-3">Book again</a>
            </div>
        </div>
        @endif

        <!-- Ticket Checkout Card -->
        <div class="bg-white rounded-4 border shadow-md overflow-hidden mb-4">
            <!-- Header -->
            <div class="ticket-header d-flex justify-content-between align-items-center">
                <div>
                    <span class="badge {{ $booking->transport_type === 'flight' ? 'badge-flight' : ($booking->transport_type === 'bus' ? 'badge-bus' : ($booking->transport_type === 'train' ? 'badge-train' : 'badge-tour')) }} badge-pill mb-2">
                        {{ strtoupper($booking->transport_type) }} TICKET
                    </span>
                    <h4 class="fw-bold mb-0 text-white">{{ $booking->package_title ?? 'Travel Reservation' }}</h4>
                </div>
                <div class="text-end">
                    <span class="small text-white-50 d-block">Booking Reference</span>
                    <span class="badge bg-warning text-dark px-3 py-1.5 fw-bold rounded-pill">{{ $booking->booking_code }}</span>
                </div>
            </div>

            <div class="p-4 p-md-5">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <span class="text-secondary small d-block">Primary Passenger</span>
                        <strong class="text-dark fs-6">{{ $booking->passenger_name }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-secondary small d-block">Contact Info</span>
                        <span class="text-dark fw-medium">{{ $booking->phone }}</span>
                        <span class="text-muted small d-block">{{ $booking->email }}</span>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-secondary small d-block">Travel Route</span>
                        <strong class="text-primary fs-6">{{ $booking->from_city }} ➔ {{ $booking->to_city }}</strong>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-secondary small d-block">Departure Date</span>
                        <strong class="text-dark">{{ \Carbon\Carbon::parse($booking->journey_date ?? $booking->check_in_date)->format('D, M d, Y') }}</strong>
                        @if($booking->return_date)
                            <span class="text-muted small d-block">Return: {{ \Carbon\Carbon::parse($booking->return_date)->format('M d, Y') }}</span>
                        @endif
                    </div>
                    <div class="col-sm-6">
                        <span class="text-secondary small d-block">Seat & Accommodation</span>
                        <span class="badge bg-light text-dark border px-2.5 py-1.5 fw-semibold">
                            {{ $booking->seats }} Seat(s)
                            @if($booking->selected_seats)
                                ({{ $booking->selected_seats }})
                            @endif
                            • {{ $booking->room_type }}
                        </span>
                    </div>
                    <div class="col-sm-6">
                        <span class="text-secondary small d-block">Payment Status</span>
                        @if($booking->payment_status === 'paid')
                            <span class="badge badge-status-confirmed badge-pill">Paid & Confirmed ✅</span>
                        @else
                            <span class="badge badge-status-pending badge-pill">Awaiting Payment ⏳</span>
                        @endif
                    </div>
                </div>

                <hr class="my-4">

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <span class="text-secondary small">Base Fare: ৳{{ number_format($booking->unit_price * $booking->seats, 2) }}</span>
                        @if($booking->discount_amount > 0)
                            <div class="text-success small fw-semibold">
                                <i class='bx bxs-discount me-1'></i>Promo Code ({{ $booking->promo_code }}): -৳{{ number_format($booking->discount_amount, 2) }}
                            </div>
                        @endif
                        <h5 class="fw-bold text-dark mt-1">Total Payable Amount:</h5>
                    </div>
                    <h2 class="fw-bold text-primary mb-0">৳{{ number_format($booking->total_price, 2) }}</h2>
                </div>

                <!-- Payment Action Options -->
                @if($booking->status !== \App\Models\Booking::STATUS_EXPIRED)
                <div class="row g-3" id="paymentOptions">
                    <div class="col-md-7">
                        <form method="POST" action="{{ route('payment.pay') }}">
                            @csrf
                            <input type="hidden" name="booking_id" value="{{ $booking->id }}">
                            <button type="submit" class="btn btn-primary-gradient btn-lg w-100 py-3 rounded-3 shadow-sm">
                                <i class='bx bxs-credit-card fs-4'></i>
                                <span>Pay via SSLCommerz (bKash/Cards)</span>
                            </button>
                        </form>
                        <small class="text-secondary text-center d-block mt-2" style="font-size: 0.775rem;">
                            Supports bKash, Nagad, Rocket, Visa, Mastercard & Internet Banking
                        </small>
                    </div>

                    <div class="col-md-5">
                        <form method="POST" action="{{ route('payment.cash', $booking->id) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-secondary btn-lg w-100 py-3 rounded-3 fw-semibold">
                                <i class='bx bx-money me-1'></i>
                                <span>Pay at Terminal</span>
                            </button>
                        </form>
                        <small class="text-secondary text-center d-block mt-2" style="font-size: 0.775rem;">
                            Pay directly at the transport counter or terminal
                        </small>
                    </div>
                </div>
                @endif

            </div>
        </div>

        @else
        <!-- Standalone Info Card -->
        <div class="bg-white rounded-4 border shadow-sm text-center p-5">
            <div class="brand-icon-box mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.75rem;">
                <i class='bx bx-receipt'></i>
            </div>
            <h4 class="fw-bold text-dark mb-2">No Active Checkout Order</h4>
            <p class="text-secondary small mb-4">Please book an available bus, train, or holiday tour to generate a payment order.</p>
            <div class="d-flex justify-content-center gap-3">
                <a href="{{ route('explore') }}" class="btn btn-primary-gradient px-4 py-2 rounded-pill">Explore Trips</a>
                <a href="{{ route('my.bookings') }}" class="btn btn-outline-secondary px-4 py-2 rounded-pill">My Bookings</a>
            </div>
        </div>
        @endif

        <div class="text-center text-secondary small mt-4">
            <i class='bx bx-shield-quarter text-success me-1 align-middle'></i>
            <span>256-Bit Bank-Grade SSL Encryption • Guaranteed Seat Reservation</span>
        </div>

    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const box = document.getElementById('holdTimer');
    if (!box) { return; }

    const total = parseInt(box.dataset.holdSeconds, 10) || 600;
    const deadline = Date.now() + (parseInt(box.dataset.secondsLeft, 10) || 0) * 1000;
    const clock = document.getElementById('holdClock');
    const bar = document.getElementById('holdProgress');
    const options = document.getElementById('paymentOptions');

    function tick() {
        const left = Math.max(0, Math.round((deadline - Date.now()) / 1000));
        const m = String(Math.floor(left / 60)).padStart(2, '0');
        const s = String(left % 60).padStart(2, '0');
        clock.textContent = `${m}:${s}`;
        bar.style.width = `${Math.min(100, (left / total) * 100)}%`;
        box.classList.toggle('is-urgent', left <= 60);

        if (left === 0) {
            clearInterval(timer);
            if (options) { options.style.opacity = '0.4'; options.style.pointerEvents = 'none'; }
            clock.textContent = '00:00';
            // Reload: the server releases the hold and shows the expired notice.
            setTimeout(() => window.location.reload(), 1500);
        }
    }

    const timer = setInterval(tick, 1000);
    tick();
})();
</script>
@endpush
