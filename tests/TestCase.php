<?php

namespace Tests;

use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A payment started by the site, as payNow() creates it before going to the gateway. */
    protected function startPayment(Booking $booking, string $tranId): Payment
    {
        return Payment::create([
            'booking_id'     => $booking->id,
            'user_id'        => $booking->user_id,
            'tran_id'        => $tranId,
            'amount'         => $booking->total_price,
            'status'         => 'Initiated',
            'payment_method' => 'SSLCommerz',
        ]);
    }

    /** The signature the demo payment page carries for this payment. */
    protected function demoSignature(Payment $payment): string
    {
        return hash_hmac(
            'sha256',
            $payment->tran_id . '|' . number_format((float) $payment->amount, 2, '.', '') . '|' . $payment->booking_id,
            (string) config('app.key')
        );
    }

    /** Post the demo payment page's "Authorize payment" form. */
    protected function payWithDemoGateway(Booking $booking, string $tranId)
    {
        $payment = $this->startPayment($booking, $tranId);

        return $this->post('/success', [
            'tran_id'  => $tranId,
            'amount'   => $payment->amount,
            'demo_sig' => $this->demoSignature($payment),
        ]);
    }
}
