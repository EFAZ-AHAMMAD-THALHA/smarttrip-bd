# SmartTrip BD

**Smart Travel & Ticket Booking for Bangladesh.** A web platform for booking intercity
bus seats, express train tickets, domestic flights and guided holiday tour packages, with
digital e-tickets, QR ticket verification and an admin portal.

Developer: **Md. Efaz Ahammad Thalha** (Full-Stack Developer), Department of Computer
Science & Engineering, Sonargaon University.

## Features

- Search and filter bus, train, flight and tour services by route, budget and type
- Seat selection, one-way and round-trip booking, promo codes and fare breakdown
- Payment flow with a mock SSLCommerz gateway (bKash, Nagad, cards)
- Printable e-tickets with booking codes and public QR ticket verification
- Traveller dashboard: upcoming trips, history, cancellations and refunds, profile
- Admin portal: dashboard stats, package management with images, bookings and messages
- Validation for dates, Bangladeshi phone numbers and strong passwords
- Feature tests with PHPUnit

## Tech stack

PHP 8.2+, Laravel 12, Blade, Bootstrap 5.3, SQLite or MySQL, PHPUnit.

## Run it locally

```bash
composer install
cp .env.example .env
php artisan key:generate
```

In `.env`, set `DB_CONNECTION=sqlite` and remove the other `DB_*` lines (or fill them in
for MySQL). For SQLite, create the database file, then set up and start the app:

```bash
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Open http://127.0.0.1:8000, or the folder's `.test` address if you use Laravel Herd.

### Demo accounts (local only)

| Role | Email | Password |
|---|---|---|
| Admin | admin@travel.com | password123 |
| Traveller | user@travel.com | password123 |

Promo codes: `STUDENT2026` (20%), `SMART15` (15%), `VIVA500` (৳500 off).

## Tests

```bash
php artisan test
```
