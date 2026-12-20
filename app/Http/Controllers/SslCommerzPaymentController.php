<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Package;
use App\Models\Payment;
use App\Services\SeatHoldService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SslCommerzPaymentController extends Controller
{
    /**
     * Show Checkout page for a specific booking
     */
    public function checkout(Booking $booking)
    {
        // Authorize: Owner or Admin
        if ($booking->user_id !== auth()->id() && !auth()->user()->is_admin) {
            abort(403, 'Unauthorized access to this booking checkout.');
        }

        app(SeatHoldService::class)->releaseExpired();
        $booking->refresh();

        return view('payment', compact('booking'));
    }

    /**
     * Decide which SSLCOMMERZ URL to use (sandbox or live)
     */
    protected function getGatewayUrl(): string
    {
        $isSandbox = filter_var(
            env('SSLCZ_SANDBOX', true),
            FILTER_VALIDATE_BOOLEAN
        );

        return $isSandbox
            ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';
    }

    /**
     * Initiate Payment dynamically for a booking
     */
    public function payNow(Request $request)
    {
        $bookingId = $request->input('booking_id');
        $booking = Booking::findOrFail($bookingId);

        // Check ownership
        if ($booking->user_id !== auth()->id() && !auth()->user()->is_admin) {
            abort(403, 'Unauthorized access.');
        }

        if ($booking->payment_status === 'paid') {
            return redirect()->route('booking.ticket', $booking->id)
                ->with('info', 'This ticket has already been paid for.');
        }

        if ($response = $this->rejectIfHoldExpired($booking)) {
            return $response;
        }

        $storeId = env('SSLCZ_STORE_ID', 'testbox');
        $storePasswd = env('SSLCZ_STORE_PASSWD', 'qwerty');
        $tranId = 'TRX_' . $booking->id . '_' . time();

        $post_data = [
            'store_id'         => $storeId,
            'store_passwd'     => $storePasswd,
            'total_amount'     => $booking->total_price,
            'currency'         => 'BDT',
            'tran_id'          => $tranId,
            'success_url'      => route('payment.success'),
            'fail_url'         => route('payment.fail'),
            'cancel_url'       => route('payment.cancel'),
            'ipn_url'          => route('payment.ipn'),
            'cus_name'         => $booking->passenger_name ?? $booking->firstname ?? auth()->user()->name,
            'cus_email'        => $booking->email ?? auth()->user()->email,
            'cus_add1'         => $booking->from_city ?? 'Dhaka',
            'cus_phone'        => $booking->phone ?? auth()->user()->phone ?? '01700000000',
            'ship_name'        => 'SmartTrip BD',
            'ship_add1'        => 'Dhaka',
            'product_profile'  => 'non-physical-goods',
            'product_category' => 'travel',
            'emi_option'       => 0,
            'value_a'          => (string) $booking->id, // for reference in the SSLCommerz panel only; never trusted on return
        ];

        // Store initiated transaction record
        Payment::create([
            'booking_id'     => $booking->id,
            'user_id'        => $booking->user_id,
            'tran_id'        => $tranId,
            'amount'         => $booking->total_price,
            'status'         => 'Initiated',
            'payment_method' => 'SSLCommerz',
        ]);

        // Attempt SSLCOMMERZ API Call
        $direct_api_url = $this->getGatewayUrl();

        $handle = curl_init();
        curl_setopt($handle, CURLOPT_URL, $direct_api_url);
        curl_setopt($handle, CURLOPT_TIMEOUT, 4);
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($handle, CURLOPT_POST, 1);
        curl_setopt($handle, CURLOPT_POSTFIELDS, $post_data);
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 2);

        $content = curl_exec($handle);
        $code    = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error   = curl_error($handle);
        curl_close($handle);

        if ($code === 200 && !$error && !empty($content)) {
            $sslcommerzResponse = json_decode($content, true);

            if (!empty($sslcommerzResponse['GatewayPageURL'])) {
                return redirect()->away($sslcommerzResponse['GatewayPageURL']);
            }
        }

        // Demo fallback when the SSLCommerz sandbox cannot be reached. Only in
        // sandbox mode, and the page carries a signature only this server can
        // make, so the success page cannot be faked.
        if (! config('smarttrip.demo_gateway')) {
            return redirect()->route('payment.checkout', $booking->id)
                ->with('error', 'The payment gateway is not reachable right now. Please try again in a moment or choose cash on boarding.');
        }

        $payment = Payment::where('tran_id', $tranId)->first();

        return view('payment_gateway_mock', [
            'booking'  => $booking,
            'tran_id'  => $tranId,
            'amount'   => $booking->total_price,
            'demo_sig' => $this->demoSignature($payment),
        ]);
    }

    /**
     * Payment Success Callback.
     * Trusts nothing in the request except the transaction ID this site
     * created. The payment counts only after it is verified, and nobody is
     * logged in from here: if the browser lost its session on the way back
     * from the gateway, the ticket page simply asks the user to sign in.
     */
    public function success(Request $request)
    {
        $payment = $this->findOurPayment($request->input('tran_id'));

        if (! $payment) {
            return redirect()->route('my.bookings')
                ->with('error', 'We could not match this payment to a booking. If money was taken, please contact support.');
        }

        $booking = $payment->booking;

        if ($payment->status !== 'Success') {
            if (! $this->verifyPayment($request, $payment)) {
                Log::warning('Unverified payment callback', ['tran_id' => $payment->tran_id, 'ip' => $request->ip()]);

                return redirect()->route('payment.checkout', $booking->id)
                    ->with('error', 'We could not verify this payment with the gateway, so the booking is not paid yet. Please try again.');
            }

            $payment->update([
                'status'   => 'Success',
                'raw_data' => json_encode($request->except(['demo_sig'])),
            ]);

            $this->markPaid($booking);
        }

        return redirect()->route('booking.ticket', $booking->id)
            ->with('success', "Payment successful! Your ticket {$booking->booking_code} is now verified and ready for travel.");
    }

    /**
     * Payment Failed Callback
     */
    public function fail(Request $request)
    {
        return $this->closeUnpaid($request, 'Failed', 'error',
            'Payment transaction failed or was declined. Please try again or select Cash on Boarding.');
    }

    /**
     * Payment Cancelled Callback
     */
    public function cancel(Request $request)
    {
        return $this->closeUnpaid($request, 'Cancelled', 'info',
            'Payment was cancelled. You can retry whenever you are ready.');
    }

    /**
     * SSLCommerz IPN (Instant Payment Notification) Webhook.
     * Counts only when SSLCommerz's validation API confirms the payment.
     */
    public function ipn(Request $request)
    {
        $payment = $this->findOurPayment($request->input('tran_id'));

        if (! $payment) {
            return response('IPN IGNORED', 200);
        }

        if ($payment->status !== 'Success' && $request->filled('val_id') && $this->verifyPayment($request, $payment)) {
            $payment->update([
                'status'   => 'Success',
                'raw_data' => json_encode($request->all()),
            ]);
            $this->markPaid($payment->booking);

            return response('IPN SUCCESS', 200);
        }

        return response('IPN PROCESSED', 200);
    }

    /**
     * Mark one of our started payments as failed or cancelled and send the
     * user back to checkout. Unknown transaction IDs change nothing.
     */
    protected function closeUnpaid(Request $request, string $status, string $flashType, string $message)
    {
        $payment = $this->findOurPayment($request->input('tran_id'));

        if (! $payment) {
            return redirect()->route('my.bookings')->with($flashType, $message);
        }

        if ($payment->status === 'Initiated') {
            $payment->update([
                'status'   => $status,
                'raw_data' => json_encode($request->except(['demo_sig'])),
            ]);
        }

        return redirect()->route('payment.checkout', $payment->booking_id)->with($flashType, $message);
    }

    /** A payment this site started, with its booking. */
    protected function findOurPayment($tranId): ?Payment
    {
        if (! is_string($tranId) || $tranId === '') {
            return null;
        }

        $payment = Payment::with('booking')->where('tran_id', $tranId)->first();

        return ($payment && $payment->booking) ? $payment : null;
    }

    /**
     * True only if the payment is confirmed: by SSLCommerz's validation API
     * (status valid, same transaction, same amount, in Taka), or by this
     * server's own signature on the demo payment page.
     */
    protected function verifyPayment(Request $request, Payment $payment): bool
    {
        if ($request->filled('demo_sig')) {
            return config('smarttrip.demo_gateway')
                && hash_equals($this->demoSignature($payment), (string) $request->input('demo_sig'));
        }

        $valId = $request->input('val_id');
        if (! is_string($valId) || $valId === '') {
            return false;
        }

        $result = $this->validateWithGateway($valId);

        return is_array($result)
            && in_array($result['status'] ?? '', ['VALID', 'VALIDATED'], true)
            && ($result['tran_id'] ?? null) === $payment->tran_id
            && abs((float) ($result['amount'] ?? 0) - (float) $payment->amount) < 0.01
            && strtoupper((string) ($result['currency'] ?? 'BDT')) === 'BDT';
    }

    /** Ask SSLCommerz whether a payment is genuine. */
    protected function validateWithGateway(string $valId): ?array
    {
        $isSandbox = filter_var(env('SSLCZ_SANDBOX', true), FILTER_VALIDATE_BOOLEAN);
        $url = $isSandbox
            ? 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php'
            : 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php';

        try {
            $response = Http::timeout(8)->get($url, [
                'val_id'       => $valId,
                'store_id'     => env('SSLCZ_STORE_ID', 'testbox'),
                'store_passwd' => env('SSLCZ_STORE_PASSWD', 'qwerty'),
                'format'       => 'json',
                'v'            => 1,
            ]);

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::warning('SSLCommerz validation failed', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /** Signature for the demo payment page, tied to one payment and amount. */
    protected function demoSignature(Payment $payment): string
    {
        return hash_hmac(
            'sha256',
            $payment->tran_id . '|' . number_format((float) $payment->amount, 2, '.', '') . '|' . $payment->booking_id,
            (string) config('app.key')
        );
    }

    /**
     * Cash on Boarding / Pay Later Option
     */
    public function cashOnBoarding(Booking $booking)
    {
        if ($booking->user_id !== auth()->id() && !auth()->user()->is_admin) {
            abort(403, 'Unauthorized.');
        }

        if ($response = $this->rejectIfHoldExpired($booking)) {
            return $response;
        }

        $booking->payment_status = 'unpaid';
        $booking->confirmHold();
        $booking->save();

        Payment::create([
            'booking_id'     => $booking->id,
            'user_id'        => $booking->user_id,
            'tran_id'        => 'CASH_' . $booking->id . '_' . time(),
            'amount'         => $booking->total_price,
            'status'         => 'Pending (Cash on Boarding)',
            'payment_method' => 'Cash',
        ]);

        return redirect()->route('booking.ticket', $booking->id)
            ->with('success', "Booking confirmed! You may pay ৳" . number_format($booking->total_price, 2) . " in cash at the counter or upon boarding.");
    }

    /**
     * Stop payment for a booking whose seat hold has run out.
     */
    protected function rejectIfHoldExpired(Booking $booking)
    {
        app(SeatHoldService::class)->releaseExpired();
        $booking->refresh();

        if ($booking->status === Booking::STATUS_EXPIRED) {
            return redirect()->route('payment.checkout', $booking->id)
                ->with('error', 'Your seat hold has expired and the seats were released. Please make a new booking.');
        }

        return null;
    }

    /**
     * Record a successful online payment. Normally this confirms the hold.
     * If the gateway reports payment after the hold already expired, the
     * seats are re-reserved when still available; otherwise a refund is queued.
     */
    protected function markPaid(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $booking->payment_status = 'paid';

            if ($booking->status === Booking::STATUS_EXPIRED) {
                $package = $booking->package_id
                    ? Package::whereKey($booking->package_id)->lockForUpdate()->first()
                    : null;

                if (! $package || $package->available_seats >= $booking->seats) {
                    $package?->decrement('available_seats', $booking->seats);
                    $booking->confirmHold();
                } else {
                    $booking->refund_status = 'requested';
                    $booking->cancellation_reason = 'Payment received after the seat hold expired and the seats were sold.';
                }
            } elseif ($booking->status === Booking::STATUS_CANCELLED) {
                // Paid after the passenger had already cancelled: keep it
                // cancelled and queue a refund so the money goes back.
                $booking->refund_status = 'requested';
                $booking->cancellation_reason = trim(($booking->cancellation_reason ?? '') . ' (Payment arrived after cancellation; refund queued.)');
            } elseif (in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_CONFIRMED], true)) {
                $booking->confirmHold();
            }

            $booking->save();
        });

        $booking->refresh();
    }
}
