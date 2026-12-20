<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Attacks found in the security review, each of which must now fail.
 */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $alice;
    protected User $bob;
    protected Package $bus;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 10:00:00');

        $this->admin = User::forceCreate(['name' => 'Admin', 'email' => 'admin@test.com', 'phone' => '01700000000', 'password' => bcrypt('password123'), 'is_admin' => true]);
        $this->alice = User::forceCreate(['name' => 'Alice', 'email' => 'alice@test.com', 'phone' => '01711111111', 'password' => bcrypt('password123'), 'is_admin' => false]);
        $this->bob = User::forceCreate(['name' => 'Bob', 'email' => 'bob@test.com', 'phone' => '01722222222', 'password' => bcrypt('password123'), 'is_admin' => false]);

        $this->bus = Package::create([
            'type' => 'bus', 'title' => 'Green Line AC', 'from_location' => 'Dhaka', 'to_location' => "Cox's Bazar",
            'location' => "Cox's Bazar", 'departure_time' => '08:00 AM', 'available_seats' => 10, 'price' => 1500,
            'description' => 'AC coach',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function book(User $user, array $overrides = [])
    {
        return $this->actingAs($user)->post('/booking/store', array_merge([
            'firstname'      => 'Test',
            'email'          => $user->email,
            'phone'          => '01812345678',
            'transport_type' => 'bus',
            'journey_date'   => '2026-12-24',
            'seats'          => 2,
            'selected_seats' => 'A1, A2',
            'package_id'     => $this->bus->id,
        ], $overrides));
    }

    /** A booking for Alice, created directly, with no session left behind. */
    protected function aliceBooking(array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'user_id'        => $this->alice->id,
            'booking_code'   => 'TKT-SEC-' . uniqid(),
            'transport_type' => 'bus',
            'passenger_name' => 'Alice',
            'firstname'      => 'Alice',
            'email'          => 'alice@test.com',
            'phone'          => '01711111111',
            'journey_date'   => '2026-12-24',
            'seats'          => 1,
            'unit_price'     => 1500,
            'total_price'    => 1500,
            'status'         => Booking::STATUS_PENDING,
            'hold_expires_at'=> now()->addMinutes(10),
            'payment_status' => 'unpaid',
        ], $overrides));
    }

    // ---------------------------------------------------------------
    // 1. Payment pages must never log anyone in
    // ---------------------------------------------------------------

    public function test_payment_pages_cannot_log_in_as_another_user(): void
    {
        foreach (['/success', '/fail', '/cancel'] as $path) {
            $this->get($path . '?value_b=' . $this->admin->id);
            $this->assertGuest();

            $this->post($path, ['value_b' => $this->admin->id]);
            $this->assertGuest();
        }

        $this->get('/admin/dashboard')->assertRedirect(route('login'));
    }

    public function test_payment_pages_ignore_unknown_transactions_and_write_nothing(): void
    {
        $booking = $this->aliceBooking();

        $this->post('/success', ['tran_id' => 'MADE_UP', 'value_a' => $booking->id]);
        $this->post('/fail', ['tran_id' => 'MADE_UP_2']);
        $this->post('/ipn', ['tran_id' => 'MADE_UP_3', 'status' => 'VALID', 'value_a' => $booking->id]);

        $this->assertSame('unpaid', $booking->fresh()->payment_status);
        $this->assertSame(0, Payment::count());
    }

    // ---------------------------------------------------------------
    // 2. A booking is paid only after real verification
    // ---------------------------------------------------------------

    public function test_success_page_without_proof_does_not_mark_paid(): void
    {
        $booking = $this->aliceBooking();
        $this->startPayment($booking, 'TRX_NO_PROOF');

        $this->post('/success', ['tran_id' => 'TRX_NO_PROOF', 'amount' => 1500, 'value_a' => $booking->id])
            ->assertRedirect(route('payment.checkout', $booking->id));

        $this->assertSame('unpaid', $booking->fresh()->payment_status);
        $this->assertDatabaseHas('payments', ['tran_id' => 'TRX_NO_PROOF', 'status' => 'Initiated']);
    }

    public function test_wrong_or_borrowed_demo_signature_is_rejected(): void
    {
        $booking = $this->aliceBooking();
        $other = $this->aliceBooking();
        $this->startPayment($booking, 'TRX_A');
        $borrowed = $this->demoSignature($this->startPayment($other, 'TRX_B'));

        $this->post('/success', ['tran_id' => 'TRX_A', 'demo_sig' => 'not-a-real-signature']);
        $this->post('/success', ['tran_id' => 'TRX_A', 'demo_sig' => $borrowed]);

        $this->assertSame('unpaid', $booking->fresh()->payment_status);
    }

    public function test_demo_signature_is_refused_when_demo_gateway_is_off(): void
    {
        config(['smarttrip.demo_gateway' => false]);
        $booking = $this->aliceBooking();

        $this->payWithDemoGateway($booking, 'TRX_DEMO_OFF');

        $this->assertSame('unpaid', $booking->fresh()->payment_status);
    }

    public function test_gateway_validation_must_match_transaction_and_amount(): void
    {
        $booking = $this->aliceBooking();
        $payment = $this->startPayment($booking, 'TRX_VAL');

        // First answer: VALID, but for less money than the booking costs.
        // Second answer: correct transaction and amount.
        Http::fake(['*validationserverAPI.php*' => Http::sequence()
            ->push(['status' => 'VALID', 'tran_id' => 'TRX_VAL', 'amount' => '50.00', 'currency' => 'BDT'])
            ->push(['status' => 'VALID', 'tran_id' => 'TRX_VAL', 'amount' => '1500.00', 'currency' => 'BDT']),
        ]);
        $this->post('/success', ['tran_id' => 'TRX_VAL', 'val_id' => 'v1']);
        $this->assertSame('unpaid', $booking->fresh()->payment_status);

        // Correct amount and transaction: accepted.
        $this->post('/success', ['tran_id' => 'TRX_VAL', 'val_id' => 'v2'])
            ->assertRedirect(route('booking.ticket', $booking->id));

        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertSame('Success', $payment->fresh()->status);
    }

    public function test_ipn_needs_gateway_validation(): void
    {
        $booking = $this->aliceBooking();
        $this->startPayment($booking, 'TRX_IPN');

        $this->post('/ipn', ['tran_id' => 'TRX_IPN', 'status' => 'VALID']);
        $this->assertSame('unpaid', $booking->fresh()->payment_status);

        Http::fake(['*validationserverAPI.php*' => Http::response([
            'status' => 'VALIDATED', 'tran_id' => 'TRX_IPN', 'amount' => '1500', 'currency' => 'BDT',
        ])]);
        $this->post('/ipn', ['tran_id' => 'TRX_IPN', 'status' => 'VALID', 'val_id' => 'v3'])->assertOk();

        $this->assertSame('paid', $booking->fresh()->payment_status);
    }

    public function test_paying_after_cancelling_queues_a_refund(): void
    {
        $booking = $this->aliceBooking(['status' => Booking::STATUS_CANCELLED, 'hold_expires_at' => null]);

        $this->payWithDemoGateway($booking, 'TRX_AFTER_CANCEL');

        $booking->refresh();
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->status);
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('requested', $booking->refund_status);
    }

    // ---------------------------------------------------------------
    // 4. Prices come from the server
    // ---------------------------------------------------------------

    public function test_custom_ticket_price_ignores_price_sent_by_browser(): void
    {
        $this->actingAs($this->alice)->post('/booking/store', [
            'firstname' => 'Alice', 'email' => 'alice@test.com', 'phone' => '01711111111',
            'transport_type' => 'flight', 'journey_date' => '2026-12-24', 'seats' => 1,
            'package_price' => 50, 'price' => 50, 'package_title' => 'Cheap Flight',
        ])->assertRedirect();

        $booking = Booking::latest('id')->firstOrFail();
        $this->assertEquals(3800, $booking->unit_price);
        $this->assertEquals(3800, $booking->total_price);
    }

    public function test_radar_flight_is_charged_its_board_price(): void
    {
        $this->actingAs($this->alice)->post('/booking/store', [
            'firstname' => 'Alice', 'email' => 'alice@test.com', 'phone' => '01711111111',
            'transport_type' => 'flight', 'journey_date' => '2026-12-24', 'seats' => 1,
            'package_price' => 50, 'package_title' => 'Biman Bangladesh Airlines BG-401',
        ]);

        $this->assertEquals(4500, Booking::latest('id')->firstOrFail()->unit_price);
    }

    public function test_booking_page_shows_server_price_not_link_price(): void
    {
        $this->actingAs($this->alice)
            ->get('/booking?title=Biman%20Bangladesh%20Airlines%20BG-401&type=flight&price=1')
            ->assertOk()
            ->assertSee('id="hiddenUnitPrice" value="4500"', false);
    }

    // ---------------------------------------------------------------
    // 5 & 6. Seat blocking
    // ---------------------------------------------------------------

    public function test_chosen_seats_must_match_seat_count(): void
    {
        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'A1, A2, A3, A4'])
            ->assertSessionHasErrors('selected_seats');

        $this->assertSame(0, Booking::count());
        $this->assertSame(10, $this->bus->fresh()->available_seats);
    }

    public function test_active_hold_limit(): void
    {
        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'A1']);
        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'A2']);
        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'A3']);
        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'A4'])
            ->assertSessionHasErrors('seats');

        $this->assertSame(3, Booking::where('user_id', $this->alice->id)->count());
    }

    public function test_unpaid_booking_limit_counts_cash_on_boarding(): void
    {
        foreach (range(1, 5) as $i) {
            $this->aliceBooking(['status' => Booking::STATUS_CONFIRMED, 'hold_expires_at' => null]);
        }

        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'B1'])
            ->assertSessionHasErrors('seats');

        // Paying for one frees a slot.
        Booking::where('user_id', $this->alice->id)->first()->update(['payment_status' => 'paid']);
        $this->book($this->alice, ['seats' => 1, 'selected_seats' => 'B1'])
            ->assertSessionHasNoErrors();
    }

    // ---------------------------------------------------------------
    // 7-10. Cancel, login, ticket verification
    // ---------------------------------------------------------------

    public function test_cancelling_twice_returns_seats_once(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();
        $this->assertSame(8, $this->bus->fresh()->available_seats);

        $this->actingAs($this->alice)->post(route('booking.cancel', $booking));
        $this->actingAs($this->alice)->post(route('booking.cancel', $booking));

        $this->assertSame(10, $this->bus->fresh()->available_seats);
        $this->assertSame(Booking::STATUS_CANCELLED, $booking->fresh()->status);
    }

    public function test_login_is_rate_limited(): void
    {
        RateLimiter::clear('login:alice@test.com|127.0.0.1');

        foreach (range(1, 5) as $i) {
            $this->post('/login', ['email' => 'alice@test.com', 'password' => 'wrong-' . $i]);
        }

        // Even the right password is refused until the wait is over.
        $this->post('/login', ['email' => 'alice@test.com', 'password' => 'password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));

        Carbon::setTestNow(now()->addMinutes(2));
        $this->post('/login', ['email' => 'alice@test.com', 'password' => 'password123']);
        $this->assertAuthenticatedAs($this->alice);
    }

    public function test_public_ticket_check_masks_phone_number(): void
    {
        $booking = $this->aliceBooking(['booking_code' => 'TKT-2026-MASK01', 'phone' => '01711223344', 'status' => Booking::STATUS_CONFIRMED]);

        $this->get('/verify-ticket/TKT-2026-MASK01')
            ->assertOk()
            ->assertDontSee('01711223344')
            ->assertSee('017•••••344');

        $this->actingAs($this->alice)->get('/verify-ticket/TKT-2026-MASK01')
            ->assertSee('01711223344');
    }

    // ---------------------------------------------------------------
    // Low-severity items
    // ---------------------------------------------------------------

    public function test_cannot_make_yourself_admin_through_forms(): void
    {
        $this->post('/register', [
            'name' => 'Mallory', 'email' => 'mallory@test.com',
            'password' => 'Str0ng!Pass', 'password_confirmation' => 'Str0ng!Pass',
            'terms' => '1', 'is_admin' => '1',
        ]);
        $this->assertFalse(User::where('email', 'mallory@test.com')->firstOrFail()->is_admin);

        $this->actingAs($this->alice)->put('/profile', ['name' => 'Alice', 'is_admin' => '1']);
        $this->assertFalse($this->alice->fresh()->is_admin);
    }

    public function test_logout_needs_a_post_request(): void
    {
        $this->actingAs($this->alice)->get('/logout')->assertStatus(405);
        $this->assertAuthenticatedAs($this->alice);

        $this->actingAs($this->alice)->post('/logout');
        $this->assertGuest();
    }
}
