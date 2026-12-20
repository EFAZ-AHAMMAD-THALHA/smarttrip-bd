@extends('legal.layout')

@section('title', 'Terms of Service | SmartTrip BD')
@section('legal_title', 'Terms of Service')

@section('legal_toc')
<a href="#about">1. About these terms</a>
<a href="#account">2. Your account</a>
<a href="#booking">3. Booking and seat holds</a>
<a href="#payment">4. Prices and payment</a>
<a href="#tickets">5. Tickets and boarding</a>
<a href="#cancel">6. Cancellations and refunds</a>
<a href="#operators">7. Operators and schedules</a>
<a href="#use">8. Acceptable use</a>
<a href="#liability">9. Limits of responsibility</a>
<a href="#changes">10. Changes to these terms</a>
<a href="#contact">11. Contact</a>
@endsection

@section('legal_switch')
<a href="{{ route('privacy') }}"><i class='bx bx-shield-quarter'></i>Read the Privacy Policy</a>
@endsection

@section('legal_body')
<section id="about">
    <h2>1. About these terms</h2>
    <p>These terms explain the rules for using SmartTrip BD, a website for searching and booking bus, train, flight and holiday package trips in Bangladesh. By creating an account or making a booking, you agree to them.</p>
    <p>SmartTrip BD is an academic project. The trips, operators, prices and schedules shown are sample data for demonstration, and no real journey is sold.</p>
</section>

<section id="account">
    <h2>2. Your account</h2>
    <ul>
        <li>You need an account to book. Give your real name and a working email address so tickets and updates reach you.</li>
        <li>Choose a strong password and keep it to yourself. You are responsible for bookings made from your account.</li>
        <li>You must be at least 18 years old to create an account. A child may travel on a booking made by an adult.</li>
        <li>We may suspend an account that is used for fraud, fake bookings or to harm other users.</li>
    </ul>
</section>

<section id="booking">
    <h2>3. Booking and seat holds</h2>
    <ul>
        <li>When you choose seats and submit a booking, those seats are <strong>held for you for {{ config('smarttrip.hold_minutes', 10) }} minutes</strong>. Nobody else can pick them during that time.</li>
        <li>Complete payment, or choose cash on boarding, before the countdown ends. If the hold runs out, the booking is marked <em>Hold expired</em> and the seats go back on sale.</li>
        <li>A booking is <strong>confirmed</strong> only after payment succeeds or cash on boarding is chosen within the hold time.</li>
        <li>To keep seats fair for everyone, one account can have at most {{ config('smarttrip.max_active_holds', 3) }} unpaid seat holds and {{ config('smarttrip.max_unpaid_bookings', 5) }} unpaid upcoming bookings (including cash on boarding) at a time.</li>
        <li>Check the passenger name, route, date and seats before paying. The passenger name must match the photo ID you carry.</li>
    </ul>
</section>

<section id="payment">
    <h2>4. Prices and payment</h2>
    <ul>
        <li>Prices are shown in Bangladeshi Taka (৳) and include the fare for the number of seats or travellers you choose. Any discount code is applied before you pay.</li>
        <li>Online payment goes through <strong>SSLCommerz</strong> (bKash, Nagad, Rocket and cards). In this project it runs in <strong>sandbox mode</strong>, so no real money is taken.</li>
        <li>SmartTrip BD never sees or stores your card number or mobile banking PIN. These are entered on the payment provider's page.</li>
        <li>With <strong>cash on boarding</strong>, you pay the full amount at the counter or when boarding. Your seat is confirmed, but the payment shows as pending until then.</li>
        <li>If a payment succeeds after a hold has already expired, the system re-reserves the seats if they are still free. If they are not, a refund request is opened automatically.</li>
    </ul>
</section>

<section id="tickets">
    <h2>5. Tickets and boarding</h2>
    <ul>
        <li>After confirmation you get an e-ticket with a booking code and a QR code. You can open it any time from <em>My Bookings</em>.</li>
        <li>Staff can check a ticket by scanning the QR code or entering the booking code on the verify page.</li>
        <li>Arrive at the counter, station or airport early. For flights, follow the airline's check-in and baggage rules.</li>
        <li>A ticket is for the named passenger and the booked journey only. It cannot be sold or transferred.</li>
    </ul>
</section>

<section id="cancel">
    <h2>6. Cancellations and refunds</h2>
    <ul>
        <li>You can cancel a booking from <em>My Bookings</em> up to the day of travel. Past journeys cannot be cancelled.</li>
        <li>When you cancel, your seats are released straight away so other travellers can book them.</li>
        <li>If you paid online, cancelling opens a <strong>refund request</strong>. The admin team reviews it, normally within 24 hours, and the refund goes back to the original payment method.</li>
        <li>Bookings paid by cash on boarding have nothing to refund. Cancelling simply frees the seats.</li>
        <li>If an operator cancels a trip, you will be offered another trip or a full refund.</li>
    </ul>
</section>

<section id="operators">
    <h2>7. Operators and schedules</h2>
    <p>Trips are run by the bus, train, airline and tour operators listed with each service. Departure times, live flight status and seat counts are shown as accurately as the system allows, but operators can change times, vehicles or gates. Live flight information on the home page is a demonstration feature and must not be used for real travel decisions.</p>
</section>

<section id="use">
    <h2>8. Acceptable use</h2>
    <p>Please do not:</p>
    <ul>
        <li>make bookings you do not intend to use, to block seats from others;</li>
        <li>use automated tools to scrape the site or create bookings;</li>
        <li>try to access other users' accounts, tickets or admin pages;</li>
        <li>upload or send anything unlawful, abusive or harmful through the contact form.</li>
    </ul>
</section>

<section id="liability">
    <h2>9. Limits of responsibility</h2>
    <p>Because SmartTrip BD is an academic demonstration, it is provided as it is, without any promise that it will always be available or free of errors. SmartTrip BD is not responsible for delays, cancellations or service problems caused by operators, weather, traffic or events outside its control.</p>
</section>

<section id="changes">
    <h2>10. Changes to these terms</h2>
    <p>These terms may be updated as the project develops. The date at the top of this page shows the latest version. If you keep using the site after a change, the new terms apply.</p>
</section>

<section id="contact">
    <h2>11. Contact</h2>
    <p>Questions about these terms can be sent through the <a href="{{ route('contact') }}">contact page</a> or to <a href="mailto:support@smarttripbd.com">support@smarttripbd.com</a>.</p>
</section>
@endsection
