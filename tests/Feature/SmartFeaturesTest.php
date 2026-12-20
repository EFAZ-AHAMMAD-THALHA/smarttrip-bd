<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Package;
use App\Models\User;
use App\Services\SeatHoldService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for the three SmartTrip BD features:
 *  1. Budget Trip Finder
 *  2. Seat hold with countdown
 *  3. Admin analytics
 */
class SmartFeaturesTest extends TestCase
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
        $this->alice = User::forceCreate(['name' => 'Alice Rahman', 'email' => 'alice@test.com', 'phone' => '01711111111', 'password' => bcrypt('password123'), 'is_admin' => false]);
        $this->bob = User::forceCreate(['name' => 'Bob Karim', 'email' => 'bob@test.com', 'phone' => '01722222222', 'password' => bcrypt('password123'), 'is_admin' => false]);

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

    // ------------------------------------------------------------------
    // 2. Seat hold
    // ------------------------------------------------------------------

    public function test_new_booking_holds_seats_for_configured_minutes(): void
    {
        $this->book($this->alice)->assertRedirect();

        $booking = Booking::firstOrFail();
        $this->assertSame(Booking::STATUS_PENDING, $booking->status);
        $this->assertTrue($booking->isOnHold());
        $this->assertEquals(now()->addMinutes(config('smarttrip.hold_minutes')), $booking->hold_expires_at);
        $this->assertSame(600, $booking->holdSecondsLeft());
        $this->assertSame(8, $this->bus->fresh()->available_seats);
    }

    public function test_held_seat_cannot_be_booked_by_someone_else(): void
    {
        $this->book($this->alice);

        $this->book($this->bob, ['seats' => 1, 'selected_seats' => 'A2'])
            ->assertSessionHasErrors('selected_seats');

        $this->assertSame(1, Booking::count());
        $this->assertSame(8, $this->bus->fresh()->available_seats);
    }

    public function test_same_seat_on_another_date_is_free(): void
    {
        $this->book($this->alice);
        $this->book($this->bob, ['seats' => 1, 'selected_seats' => 'A2', 'journey_date' => '2026-12-25'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Booking::count());
    }

    public function test_expired_hold_is_released_once_and_seats_go_back_on_sale(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();

        Carbon::setTestNow(now()->addMinutes(11));

        $this->artisan('bookings:release-holds')->expectsOutput('Released 1 expired seat hold(s).')->assertExitCode(0);
        $this->artisan('bookings:release-holds')->expectsOutput('Released 0 expired seat hold(s).');

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
        $this->assertSame(10, $this->bus->fresh()->available_seats); // restored exactly once

        // The seats can now be booked by someone else.
        $this->book($this->bob)->assertSessionHasNoErrors();
        $this->assertSame(8, $this->bus->fresh()->available_seats);
    }

    public function test_hold_is_released_without_scheduler_when_next_booking_arrives(): void
    {
        $this->book($this->alice);
        Carbon::setTestNow(now()->addMinutes(10)->addSecond());

        $this->book($this->bob)->assertSessionHasNoErrors(); // same seats A1, A2

        $this->assertSame(Booking::STATUS_EXPIRED, Booking::where('user_id', $this->alice->id)->first()->status);
    }

    public function test_cannot_pay_for_an_expired_hold(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();
        Carbon::setTestNow(now()->addMinutes(15));

        $this->actingAs($this->alice)->post('/pay-now', ['booking_id' => $booking->id])
            ->assertRedirect(route('payment.checkout', $booking->id))
            ->assertSessionHas('error');

        $this->actingAs($this->alice)->post(route('payment.cash', $booking->id))
            ->assertSessionHas('error');

        $this->assertSame(Booking::STATUS_EXPIRED, $booking->fresh()->status);
    }

    public function test_cash_on_boarding_confirms_hold(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();

        $this->actingAs($this->alice)->post(route('payment.cash', $booking->id))
            ->assertRedirect(route('booking.ticket', $booking->id));

        $booking->refresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertNull($booking->hold_expires_at);

        // A confirmed booking is never released.
        Carbon::setTestNow(now()->addHour());
        $this->artisan('bookings:release-holds');
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);
    }

    public function test_online_payment_confirms_hold(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();

        $this->payWithDemoGateway($booking, 'TRX_HOLD_1');

        $booking->refresh();
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertNull($booking->hold_expires_at);
    }

    public function test_late_payment_rereserves_seats_when_still_available(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();
        Carbon::setTestNow(now()->addMinutes(20));
        $this->artisan('bookings:release-holds');
        $this->assertSame(10, $this->bus->fresh()->available_seats);

        $this->payWithDemoGateway($booking, 'TRX_LATE_1');

        $booking->refresh();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertSame(8, $this->bus->fresh()->available_seats);
    }

    public function test_seat_map_api_reports_sold_and_held_seats_without_personal_data(): void
    {
        $this->book($this->alice); // A1, A2 on hold
        $this->book($this->bob, ['seats' => 1, 'selected_seats' => 'B3']);
        $this->actingAs($this->bob)->post(route('payment.cash', Booking::where('user_id', $this->bob->id)->first()->id));

        $response = $this->getJson('/api/seat-map?package_id=' . $this->bus->id . '&date=2026-12-24')
            ->assertOk()
            ->assertExactJson(['sold' => ['B3'], 'held' => ['A1', 'A2'], 'hold_minutes' => 10]);

        $this->assertStringNotContainsString('alice', strtolower($response->getContent()));
    }

    public function test_seat_labels_are_normalised(): void
    {
        $this->assertSame(['A1', 'B2'], SeatHoldService::parseSeats(' a1 ,B2, a1, ,bad seat'));
        $this->assertSame([], SeatHoldService::parseSeats(null));
    }

    public function test_my_bookings_lists_expired_hold_under_cancelled(): void
    {
        $this->book($this->alice);
        Carbon::setTestNow(now()->addMinutes(30));

        $this->actingAs($this->alice)->get('/my-bookings')
            ->assertOk()
            ->assertSee('Hold expired');
    }

    // ------------------------------------------------------------------
    // 1. Budget Trip Finder
    // ------------------------------------------------------------------

    public function test_trip_finder_costs_transport_and_tours_and_respects_budget(): void
    {
        $tour = Package::create([
            'type' => 'tour', 'title' => 'Sylhet Tea Tour', 'from_location' => 'Dhaka', 'to_location' => 'Sylhet',
            'location' => 'Sylhet', 'departure_time' => '07:00 AM', 'available_seats' => 20, 'price' => 6000, 'description' => 'Tour',
        ]);

        // 2 people, 2 days, budget comfort (1200/person/day)
        // Bus:  1500 x 2 ways x 2 people = 6000 + 1200 x 2 days x 2 people = 4800 -> 10800
        // Tour: 6000 x 2 people = 12000
        $response = $this->get('/trip-finder?budget=11000&travellers=2&days=2&from=Dhaka&comfort=budget&mode=any')
            ->assertOk()
            ->assertSee('Green Line AC')
            ->assertDontSee('Sylhet Tea Tour');

        $results = $response->viewData('results');
        $this->assertCount(1, $results);
        $this->assertEquals(10800, $results[0]['total']);
        $this->assertEquals(200, $results[0]['left_over']);
        $this->assertSame(98, $results[0]['budget_used']);

        $results = $this->get('/trip-finder?budget=20000&travellers=2&days=2&from=Dhaka&comfort=budget&mode=tour')->viewData('results');
        $this->assertCount(1, $results);
        $this->assertEquals(12000, $results[0]['total']);
        $this->assertSame($tour->id, $results[0]['package']->id);
    }

    public function test_trip_finder_suggests_closest_options_when_nothing_fits(): void
    {
        $response = $this->get('/trip-finder?budget=1000&travellers=1&days=1&from=Dhaka&comfort=budget&mode=any')->assertOk();

        $this->assertCount(0, $response->viewData('results'));
        $this->assertCount(1, $response->viewData('nearMisses'));
        $response->assertSee('Nothing fits');
    }

    public function test_trip_finder_skips_services_without_enough_seats(): void
    {
        $this->bus->update(['available_seats' => 1]);

        $results = $this->get('/trip-finder?budget=50000&travellers=2&days=1&from=Dhaka&comfort=budget&mode=any')->viewData('results');
        $this->assertCount(0, $results);
    }

    public function test_trip_finder_validates_input(): void
    {
        $this->get('/trip-finder?budget=100&travellers=2&days=2&from=Dhaka&comfort=budget&mode=any')
            ->assertSessionHasErrors('budget');
        $this->get('/trip-finder?budget=5000&travellers=2&days=2&from=Dhaka&comfort=luxury&mode=any')
            ->assertSessionHasErrors('comfort');
    }

    // ------------------------------------------------------------------
    // 3. Admin analytics
    // ------------------------------------------------------------------

    public function test_analytics_is_admin_only(): void
    {
        $this->get('/admin/analytics')->assertRedirect('/login');
        $this->actingAs($this->alice)->get('/admin/analytics')->assertRedirect();
        $this->actingAs($this->admin)->get('/admin/analytics')->assertOk()->assertSee('Revenue & bookings by month', false);
    }

    public function test_analytics_figures_are_correct(): void
    {
        $make = fn (array $a) => Booking::create(array_merge([
            'user_id' => $this->alice->id, 'booking_code' => 'TKT-' . uniqid(), 'transport_type' => 'bus',
            'passenger_name' => 'Alice', 'firstname' => 'Alice', 'email' => 'alice@test.com', 'phone' => '01711111111',
            'journey_date' => '2026-12-24', 'seats' => 1, 'unit_price' => 1000, 'total_price' => 1000,
            'from_city' => 'Dhaka', 'to_city' => "Cox's Bazar", 'status' => 'confirmed', 'payment_status' => 'paid',
        ], $a));

        $make([]);                                                                  // paid 1000
        $make(['total_price' => 3000, 'transport_type' => 'flight']);                // paid 3000
        $make(['status' => 'cancelled', 'payment_status' => 'unpaid']);              // cancelled
        $make(['status' => 'expired', 'payment_status' => 'unpaid']);                // expired hold
        $make(['status' => 'pending', 'payment_status' => 'unpaid', 'hold_expires_at' => now()->addMinutes(5)]); // still on hold

        $view = $this->actingAs($this->admin)->get('/admin/analytics?months=3')->assertOk();
        $kpis = $view->viewData('kpis');

        $this->assertEquals(4000, $kpis['revenue']);
        $this->assertSame(5, $kpis['bookings']);
        $this->assertEquals(2000, $kpis['avg_ticket']);
        $this->assertEquals(25.0, $kpis['cancellation_rate']); // 1 of 4 non-expired
        $this->assertEquals(75.0, $kpis['hold_conversion']);   // 4 decided, 1 expired

        $top = $view->viewData('topRoutes');
        $this->assertSame("Dhaka → Cox's Bazar", $top[0]['route']);
        $this->assertSame(4, $top[0]['bookings']); // expired hold left out

        $byType = collect($view->viewData('byType'))->keyBy('label');
        $this->assertSame(1, $byType['Flight']['bookings']);
        $this->assertSame(4, $byType['Bus']['bookings']);
    }

    // ------------------------------------------------------------------
    // Admin status changes keep seat counts correct
    // ------------------------------------------------------------------

    protected function confirmedBooking(int $seats = 2): Booking
    {
        $this->book($this->alice, ['seats' => $seats, 'selected_seats' => '']);
        $booking = Booking::latest('id')->firstOrFail();
        $this->actingAs($this->alice)->post(route('payment.cash', $booking->id));

        return $booking->fresh();
    }

    protected function adminSetStatus(Booking $booking, string $status, string $payment = 'unpaid')
    {
        return $this->actingAs($this->admin)->post(route('bookings.updateStatus', $booking->id), [
            'status' => $status, 'payment_status' => $payment,
        ]);
    }

    public function test_admin_cancel_returns_seats_once(): void
    {
        $booking = $this->confirmedBooking(2);
        $this->assertSame(8, $this->bus->fresh()->available_seats);

        $this->adminSetStatus($booking, 'cancelled')->assertSessionHas('success');
        $this->assertSame(10, $this->bus->fresh()->available_seats);

        // Saving "cancelled" again must not add seats twice.
        $this->adminSetStatus($booking, 'cancelled');
        $this->assertSame(10, $this->bus->fresh()->available_seats);
    }

    public function test_admin_reactivating_takes_seats_again(): void
    {
        $booking = $this->confirmedBooking(2);
        $this->adminSetStatus($booking, 'cancelled');

        $this->adminSetStatus($booking, 'confirmed')->assertSessionHas('success');
        $this->assertSame(8, $this->bus->fresh()->available_seats);
        $this->assertSame('confirmed', $booking->fresh()->status);
    }

    public function test_admin_cannot_reactivate_when_service_is_full(): void
    {
        $booking = $this->confirmedBooking(2);
        $this->adminSetStatus($booking, 'cancelled');
        $this->bus->update(['available_seats' => 1]);

        $this->adminSetStatus($booking, 'confirmed')->assertSessionHas('error');
        $this->assertSame('cancelled', $booking->fresh()->status);
        $this->assertSame(1, $this->bus->fresh()->available_seats);
    }

    public function test_admin_cancelling_a_hold_returns_seats_and_ends_hold(): void
    {
        $this->book($this->alice);
        $booking = Booking::firstOrFail();

        $this->adminSetStatus($booking, 'cancelled');

        $booking->refresh();
        $this->assertSame('cancelled', $booking->status);
        $this->assertNull($booking->hold_expires_at);
        $this->assertSame(10, $this->bus->fresh()->available_seats);

        // The expired-hold job must not touch it again later.
        Carbon::setTestNow(now()->addHour());
        $this->artisan('bookings:release-holds')->expectsOutput('Released 0 expired seat hold(s).');
        $this->assertSame(10, $this->bus->fresh()->available_seats);
    }

    public function test_switching_between_active_statuses_keeps_seats(): void
    {
        $booking = $this->confirmedBooking(2);

        $this->adminSetStatus($booking, 'completed', 'paid');
        $this->adminSetStatus($booking, 'confirmed', 'paid');
        $this->assertSame(8, $this->bus->fresh()->available_seats);
    }
}
