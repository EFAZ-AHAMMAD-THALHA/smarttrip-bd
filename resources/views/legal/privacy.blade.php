@extends('legal.layout')

@section('title', 'Privacy Policy | SmartTrip BD')
@section('legal_title', 'Privacy Policy')

@section('legal_toc')
<a href="#summary">1. Summary</a>
<a href="#collect">2. What we collect</a>
<a href="#why">3. Why we use it</a>
<a href="#payments">4. Payments</a>
<a href="#sharing">5. Who can see it</a>
<a href="#cookies">6. Cookies and sessions</a>
<a href="#keep">7. How long we keep it</a>
<a href="#security">8. How it is protected</a>
<a href="#rights">9. Your choices</a>
<a href="#children">10. Children</a>
<a href="#changes">11. Changes</a>
<a href="#contact">12. Contact</a>
@endsection

@section('legal_switch')
<a href="{{ route('terms') }}"><i class='bx bx-file'></i>Read the Terms of Service</a>
@endsection

@section('legal_body')
<section id="summary">
    <h2>1. Summary</h2>
    <p>SmartTrip BD collects only what it needs to create your account, book your trip and issue your ticket. It does not sell your information, show ads or track you across other websites.</p>
    <p>SmartTrip BD is an academic project. Please do not enter real payment details; the payment step runs in test mode.</p>
</section>

<section id="collect">
    <h2>2. What we collect</h2>
    <div class="table-responsive">
        <table class="table legal-table">
            <thead><tr><th>Information</th><th>When</th></tr></thead>
            <tbody>
                <tr><td>Name, email address, password and phone number (optional)</td><td>When you create an account</td></tr>
                <tr><td>Address and emergency contact (optional)</td><td>When you fill in your profile</td></tr>
                <tr><td>Passenger names, travel dates, routes, seats and number of travellers</td><td>When you make a booking</td></tr>
                <tr><td>Payment status, amount and the transaction ID from the payment provider</td><td>When you pay</td></tr>
                <tr><td>Name, email, phone and your message</td><td>When you use the contact form</td></tr>
                <tr><td>Session cookie and basic request data (IP address, browser)</td><td>While you use the site</td></tr>
            </tbody>
        </table>
    </div>
    <p>Passwords are stored only in hashed form, so nobody, including administrators, can read them.</p>
</section>

<section id="why">
    <h2>3. Why we use it</h2>
    <ul>
        <li>to create and secure your account and keep you signed in;</li>
        <li>to hold seats, confirm bookings and issue e-tickets with QR codes;</li>
        <li>to let staff verify tickets at boarding;</li>
        <li>to process cancellations and refund requests;</li>
        <li>to answer your questions sent through the contact form;</li>
        <li>to produce totals for the admin dashboard, such as revenue and bookings per month. These reports use counts and sums, not individual profiles.</li>
    </ul>
</section>

<section id="payments">
    <h2>4. Payments</h2>
    <p>Online payments are handled by <strong>SSLCommerz</strong>, a Bangladeshi payment gateway, which runs in sandbox (test) mode in this project. Card numbers and mobile banking PINs are entered on SSLCommerz's page and never reach SmartTrip BD. We receive only the result: whether the payment succeeded, the amount and a transaction reference.</p>
</section>

<section id="sharing">
    <h2>5. Who can see it</h2>
    <ul>
        <li><strong>You</strong> can see your profile, bookings and tickets.</li>
        <li><strong>SmartTrip BD administrators</strong> can see bookings and contact messages so they can manage trips, refunds and support.</li>
        <li><strong>The transport operator</strong> for your trip would receive the passenger details needed for boarding.</li>
        <li><strong>The payment provider</strong> receives the booking amount and reference needed to take the payment.</li>
    </ul>
    <p>We do not sell or rent personal information, and we do not share it for advertising.</p>
</section>

<section id="cookies">
    <h2>6. Cookies and sessions</h2>
    <p>The site uses a small number of essential cookies: a session cookie that keeps you signed in, and a security token that protects forms from forged requests. Sessions end after {{ (int) config('session.lifetime', 120) }} minutes of inactivity. There are no advertising or third-party tracking cookies.</p>
    <p>Pages load fonts, icons and some images from public content networks (Google Fonts, jsDelivr, unpkg and Unsplash), which can see your IP address when your browser fetches those files.</p>
</section>

<section id="keep">
    <h2>7. How long we keep it</h2>
    <ul>
        <li>Account details are kept while your account is open.</li>
        <li>Booking and payment records are kept so tickets, refunds and reports stay correct. In a real service these would be kept for as long as tax and accounting rules require.</li>
        <li>Expired seat holds stay in your booking history marked <em>Hold expired</em>; no payment is taken for them.</li>
        <li>Because this is a demonstration system, the database may be reset at any time, which deletes all accounts and bookings.</li>
    </ul>
</section>

<section id="security">
    <h2>8. How it is protected</h2>
    <ul>
        <li>passwords are hashed with bcrypt;</li>
        <li>admin pages are available only to administrator accounts;</li>
        <li>every form is protected against cross-site request forgery;</li>
        <li>repeated wrong passwords are slowed down: after 5 failed sign-ins the account waits a minute;</li>
        <li>online payments are confirmed with the payment gateway before a booking is marked paid;</li>
        <li>seat booking runs inside database transactions, so two people cannot buy the same seat.</li>
    </ul>
    <p>No system is perfectly secure, so please use a password you do not use anywhere else.</p>
</section>

<section id="rights">
    <h2>9. Your choices</h2>
    <ul>
        <li>You can view and update your name, phone, address and emergency contact on your profile page.</li>
        <li>You can ask for a copy of your information, a correction, or for your account to be deleted, through the <a href="{{ route('contact') }}">contact page</a>.</li>
        <li>You can cancel upcoming bookings yourself from <em>My Bookings</em>.</li>
    </ul>
</section>

<section id="children">
    <h2>10. Children</h2>
    <p>Accounts are for people aged 18 and over. Children's names may appear on bookings as passengers, entered by the adult who books.</p>
</section>

<section id="changes">
    <h2>11. Changes</h2>
    <p>This policy may change as the project develops. The date at the top always shows the current version.</p>
</section>

<section id="contact">
    <h2>12. Contact</h2>
    <p>For privacy questions or requests, use the <a href="{{ route('contact') }}">contact page</a> or email <a href="mailto:support@smarttripbd.com">support@smarttripbd.com</a>.</p>
</section>
@endsection
