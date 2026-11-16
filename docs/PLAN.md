# RideME — Whole Application Plan (Laravel)

One plan for the complete product: car, bike, bus and cycle sharing with seat booking, subscriptions, fleet owners, intercity travel and rental.
Sources: your feature list and `RideShare Commute — Business Proposal.pdf`.

---

## 1. Feature checklist — your list against this plan

| # | Your feature | Covered by | Section |
|---|---|---|---|
| 1 | Office-going owner of a bike or car posts a route with seats and time; customer books if they like the price | Route plans (service type `commute`, driver type `office_owner`), seat booking | 5.3, 5.5 |
| 2 | Driver offers weekly / monthly / yearly route plans with time, seats and fare; passenger sees them and subscribes | Plan options on every route plan; subscriptions that reserve the seat on every trip in the period | 5.3, 5.6 |
| 3 | Bus on a timed route with per-seat fare; everyone picks a seat and a fixed time | Service type `bus`: timetable, seat layout, seat selection, QR ticket | 5.4 |
| 4 | Car owner / bus owner whose vehicle is driven by a driver watches all operations; the driver only follows the route plan and sees pickups and passenger info | Fleets: owner dashboard, hired drivers, vehicle assignment, live tracking, earnings; restricted hired-driver role | 4, 5.2 |
| 5 | A driver registers with his own vehicle and sets his own route and fare | Independent driver onboarding + route plans | 5.1, 5.3 |
| 6 | Routes at any time, not only office hours | Route plans take any time, any days or specific dates; one-off trips allowed | 5.3 |
| 7 | Intercity and city-to-city | Route scope `intra_city` / `intercity`; advance booking, luggage and cancellation rules | 5.4 |
| 8 | Minimum and maximum fare by vehicle type and category, changeable by admin | Fare rules per vehicle category × class × service × scope, with history | 5.7 |
| 9 | Rent a bike, cycle or car, with driver or self-drive | Rental listings, availability, rental bookings, deposit, handover photos, damage claims | 5.8 |
| 10 | Verify driving licence, NID or passport for security | KYC for every role, document review, expiry tracking | 5.1 |
| 11 | Car, bike, bus and cycle | Vehicle categories; cycles are rental-only (no passenger seat, no licence needed) | 5.2 |

**Added because the features above do not work safely without them:** phone-OTP login, wallet and payment gateway, commission and payouts, cancellation and refund rules, boarding code, live trip tracking, SOS, women-only option, two-way ratings, punctuality score, demand map, disputes, notifications, admin audit log.

---

## 2. Architecture

| Part | Choice |
|---|---|
| Backend | Latest stable Laravel, PHP 8.3, MySQL 8.4 (both already in Laragon), Redis for cache and queues |
| API | REST `/api/v1`, JSON, Laravel Sanctum tokens; OpenAPI docs generated with `dedoc/scramble` |
| Passenger + driver client | Mobile app (Flutter) consuming the API — needed for background GPS, push and QR scanning. Separate codebase; this plan defines the API it uses |
| Fleet owner dashboard | Filament panel at `/owner` |
| Admin | Filament panel at `/admin` |
| Realtime | Laravel Reverb (live location, seat map updates, trip status) |
| Authorization | `spatie/laravel-permission` + Laravel Policies |
| Files | Private S3-compatible storage; documents and handover photos served by signed short-lived URLs |
| Tests | Pest; heavy coverage on money, seat locking and state changes |

Code shape: controllers → Form Requests → Action classes per domain → API Resources. Domains: `Auth`, `Kyc`, `Fleet`, `Geo`, `Fare`, `RoutePlan`, `Trip`, `Booking`, `Subscription`, `Rental`, `Wallet`, `Payment`, `Safety`, `Rating`, `Notification`, `Admin`. Each third-party service sits behind an interface with a fake driver for local work and tests.

---

## 3. Authentication

**App users (passenger, driver, owner) — phone + SMS code**
- `POST /auth/otp/request` → 6-digit code, stored hashed, 5-minute life; 1 per minute and 5 per hour per phone, plus per-IP limit.
- `POST /auth/otp/verify` → account created on first login; returns a Sanctum token (one per device, 60 days). Five wrong tries burn the code. No hint whether a phone is registered.
- `logout`, `logout-all`, device list, `GET/PATCH /me`.
- Fleet owners also get email + password + two-factor for the `/owner` web panel.
- Suspended users lose all tokens; an `active` middleware guards every route.

**Admins** — separate table and guard, email + password + TOTP two-factor, Filament login.

---

## 4. Authorization

A user can hold several roles at once (an office-going owner is a passenger on other days).

| Role | Granted when | Can do |
|---|---|---|
| `passenger` | Sign-up | Search, book seats, subscribe, rent, pay, rate |
| `driver` (independent) | Admin approves licence + NID/passport + vehicle papers | Register vehicles, post route plans and fares, run trips, earn |
| `hired_driver` | A fleet owner invites them and admin approves their licence + NID | See only assigned trips, stops and passenger pickup info; start/arrive/board/complete. Cannot set fares, edit routes or see earnings |
| `fleet_owner` | Admin approves owner KYC + vehicle papers | Add vehicles and hired drivers, assign driver to vehicle, create route plans and fares, watch live trips, see earnings and payouts |
| `rental_owner` | Admin approves KYC + vehicle papers | List vehicles for rent, accept bookings, do handovers |
| Admin: `super_admin`, `verifier`, `operations`, `finance`, `support` | Created by super admin | Verifier: KYC only. Operations: geography, routes, trips, disputes. Finance: fares, commission, payouts, refunds. Support: read + suspend |

Driver **type** (`professional`, `office_owner`, `biker`) is a field that sets rules: seats (all / 2–3 / 1), fare cap, trips per day, helmet confirmation.

Enforcement in three layers:
1. Route middleware: `auth:sanctum`, `active`, `role:…`, `kyc.approved`, token abilities per role.
2. Policies: ownership and state — your own vehicle, route plan, booking, rental; a hired driver only for trips assigned to them; a fleet owner only for their fleet; self-drive rental only for a renter with an approved licence of the right class.
3. Form Requests: fare inside admin limits, seats within the vehicle's layout, women-only respected.

Every admin write, KYC decision and money adjustment goes to `audit_logs`.

---

## 5. Modules

### 5.1 Verification (KYC)
- Passenger: phone only to ride; NID/passport required for self-drive rental and for high wallet limits.
- Driver: NID or passport, driving licence (class must match vehicle category), photo.
- Vehicle: registration, fitness, tax token, insurance, route permit for buses. Cycles: ownership proof and photos only.
- Admin review queue with approve / reject + reason; expiry dates tracked, reminders sent, automatic suspension on expiry.

### 5.2 Vehicles and fleets
- Vehicle **category**: car, bike, microbus, bus, cycle. **Class**: e.g. sedan / SUV, AC / non-AC bus, gear / non-gear cycle. Seats, plate, photos.
- A vehicle belongs to a user or to a fleet. A fleet has many vehicles and many hired drivers; an assignment links driver ↔ vehicle for a date range.
- Bus and microbus have a **seat layout** (rows, columns, seat numbers, women-reserved seats).
- Owner dashboard: live map of running trips, today's schedule, seats sold, driver punctuality, incidents, earnings per vehicle and driver, payouts.

### 5.3 Route plans (car and bike seat sharing)
- A route plan = vehicle + driver + origin and destination + ordered pickup points with times + direction + days of week or specific dates + **any time of day** + seats offered + fare per seat + minimum seats to confirm + women-only flag.
- **Plan options** per route: single day, weekly, monthly, yearly — each with its own price, validated against the fare rules and discount limits.
- Trips (one per route per date) are generated automatically 30 days ahead; yearly subscriptions extend the horizon.
- Passenger **commute requests** and a **demand map** (counts only) show drivers where seats are wanted; the app suggests high-demand slots and return trips.
- Matching: same corridor and direction, arrival window covers the wanted time, days overlap, fare within the passenger's limit; ranked by punctuality then fare.

### 5.4 Bus and intercity
- Bus route plan: timetable with stops and per-stop times, **segment fares** (board at any stop, pay for the distance travelled), seat layout.
- Passenger picks the exact seat on a live seat map; the seat is held for a few minutes during payment, then released.
- **QR ticket**; the driver or helper scans to board.
- Scope `intercity`: advance booking window, boarding and dropping points per city, luggage allowance and extra-luggage fee, tiered cancellation refund by hours before departure. Cars and microbuses can post intercity trips too.

### 5.5 Booking and trip execution
- Booking statuses: pending → confirmed → boarded → completed, or no-show / cancelled (by passenger, driver or system).
- Seat count is protected by a database lock so the last seat cannot be sold twice.
- Minimum-seat activation: a trip confirms only when enough seats are booked by the cutoff, otherwise everyone is refunded.
- Trip day: driver starts trip → arrives at stop → passenger gives boarding code or QR → no-show allowed only after the wait limit (2–3 minutes) and still charged → complete.
- Live location streamed to passengers and the owner; arrival compared with the window to update the driver's punctuality score.
- Driver cancellation: refund or credit, backup-match offer to affected passengers, penalty for repeat cancelling.

### 5.6 Subscriptions
- Weekly, monthly or yearly on a route plan; reserves the seat on every matching trip in the period.
- Pause / skip days (within limits), cancel with pro-rata refund rules, auto-renew from wallet, renewal reminders.
- If the driver ends the plan or is suspended: replacement match or pro-rata refund.

### 5.7 Fares and commission
- `fare_rules`: vehicle category × class × service type (commute / bus / intercity / rental) × scope × driver type → minimum and maximum per km (or per hour/day for rental), base fare, effective date. Admin edits create a new dated row; old bookings keep their basis.
- Corridor distance comes from the maps API and can be overridden by admin.
- Maximum discount for weekly / monthly / yearly plans set by admin.
- `commission_rules` per service type; optional fleet-owner monthly fee. Commission is computed server-side only; all money is stored as whole paisa.

### 5.8 Rental
- Listing: vehicle (car, bike, cycle), mode **with driver / self-drive / both**, price per hour and per day, security deposit, pickup location, rules, availability calendar.
- Rental booking: period, mode, price, deposit hold, status (requested → accepted → handed over → returned → closed, or cancelled / disputed).
- Self-drive requires the renter's approved licence of the right class (not for cycles) and NID/passport.
- Handover and return: timestamped photos, odometer and fuel readings, signed checklist by both sides.
- Late return fees, damage claim with evidence, admin decision, deduction from deposit.

### 5.9 Wallet and payments
- In-app wallet per user; top-up and direct pay through the payment gateway; cash allowed as an admin setting.
- Double-entry `wallet_transactions`; refunds, credits, penalties, deposits (hold / release / deduct).
- Driver and owner earnings ledger, commission deducted, scheduled payouts to mobile banking or bank, payout statements.

### 5.10 Safety and trust
- Boarding code / QR, live trip share link, SOS button (alerts admin and emergency contact with location), women-only routes and seats, two-way ratings with tags, report and dispute flow, phone numbers masked until a booking is confirmed.

### 5.11 Notifications
- Push, SMS and in-app: booking confirmed, trip confirmed or cancelled, driver arriving, renewal due, document expiring, payout sent.

### 5.12 Admin panel
- KYC queue, users, fleets, vehicles; cities, areas, pickup points; fare and commission rules; route plans, trips, bookings, subscriptions, rentals; disputes and damage claims; refunds and payouts; SOS console; reports (seat fill, on-time rate, renewals, revenue); settings; audit log.

---

## 6. Data model

- **Identity:** `users`, `otp_codes`, `admins`, `devices`, `emergency_contacts`
- **KYC:** `driver_profiles`, `owner_profiles`, `documents` (polymorphic: user, driver, vehicle)
- **Fleet:** `fleets`, `fleet_drivers`, `vehicles`, `vehicle_categories`, `vehicle_classes`, `vehicle_assignments`, `seat_layouts`, `seats`
- **Geography:** `cities`, `areas`, `pickup_points`, `corridors`
- **Fares:** `fare_rules`, `commission_rules`, `plan_discount_rules`
- **Supply and demand:** `route_plans`, `route_stops`, `segment_fares`, `route_plan_options`, `commute_requests`
- **Operations:** `trips`, `trip_seats`, `bookings`, `booking_seats`, `tickets`, `subscriptions`, `subscription_skips`, `cancellations`
- **Rental:** `rental_listings`, `rental_availability`, `rental_bookings`, `rental_handovers`, `handover_photos`, `damage_claims`
- **Money:** `wallets`, `wallet_transactions`, `payments`, `refunds`, `payouts`, `earnings`
- **Safety:** `trip_locations`, `sos_alerts`, `trip_shares`, `ratings`, `reports`, `disputes`
- **System:** `notifications`, `settings`, `audit_logs`

About 55 tables.

---

## 7. API (`/api/v1`)

| Group | Main endpoints |
|---|---|
| Auth | `auth/otp/request`, `auth/otp/verify`, `auth/logout`, `me`, `devices` |
| KYC | `kyc/documents`, `driver/profile`, `owner/profile` |
| Reference | `cities`, `areas`, `pickup-points`, `vehicle-categories`, `fare-rules` |
| Vehicles and fleet | `vehicles`, `fleet`, `fleet/drivers`, `fleet/assignments`, `fleet/live`, `fleet/earnings` |
| Route plans | `route-plans` (CRUD, pause, resume), `route-plans/{id}/options`, `route-plans/suggestions` |
| Demand | `commute-requests`, `demand` |
| Search | `search/rides`, `search/buses`, `search/intercity`, `search/rentals` |
| Trips (passenger) | `trips/{id}`, `trips/{id}/seats`, `trips/{id}/bookings`, `trips/{id}/track` |
| Bookings | `bookings`, `bookings/{id}`, `bookings/{id}/cancel`, `bookings/{id}/ticket` |
| Subscriptions | `subscriptions`, `subscriptions/{id}/pause`, `skip`, `cancel`, `renew` |
| Trips (driver) | `driver/trips`, `start`, `stops/{stop}/arrive`, `bookings/{id}/board`, `no-show`, `location`, `complete`, `cancel` |
| Rental | `rental-listings`, `rental-bookings`, `accept`, `handover`, `return`, `damage-claims` |
| Wallet | `wallet`, `wallet/transactions`, `wallet/topup`, `payments/{id}`, `payouts` |
| Safety | `sos`, `trip-shares`, `ratings`, `reports` |
| Notifications | `notifications` |
| Webhooks | `webhooks/payment/{provider}` (signature-checked, idempotent) |

Conventions: one error shape, cursor pagination, `Idempotency-Key` on booking and payment calls, throttling per token, Bangla and English messages.

---

## 8. Third-party API integrations

| Need | Interface | Candidates (to confirm: access, pricing, contracts) |
|---|---|---|
| SMS (OTP, alerts) | `SmsGateway` | A Bangladeshi bulk SMS gateway with approved sender ID |
| Payments, top-up, refunds | `PaymentGateway` | bKash, Nagad, or SSLCommerz as aggregator |
| Payouts | `PayoutGateway` | Gateway disbursement API, or manual bank batch at first |
| Maps: distance, routing, geocoding, ETA | `MapsProvider` | Barikoi or Google Maps Platform |
| Push | Laravel notification channel | Firebase Cloud Messaging |
| NID check | `IdentityVerifier` | Government NID verification service if access is granted; manual review otherwise |
| Storage | Laravel filesystem | Any S3-compatible store |

All calls run in queued jobs with retries and are logged.

---

## 9. Setup

1. Put Laragon's PHP 8.3 and MySQL 8.4 on PATH; install Composer (Laragon's composer folder is empty); start Redis.
2. Move the PDF to `docs/`; `composer create-project laravel/laravel .`; `git init`.
3. `php artisan install:api`; install Filament (two panels), `spatie/laravel-permission`, Reverb, Scramble, Pest, Pint, Larastan.
4. `config/rideme.php` + a `settings` table for business values (commission, wait limit, cutoffs, cash allowed, seat-hold minutes, deposit rules).
5. Seeders: roles and permissions, super admin, vehicle categories and classes, cities, areas, pickup points, fare and commission rules.
6. CI: Pint, Larastan, Pest on every push. Staging server with sandbox keys for SMS and payments.

---

## 10. Order of work (one release, built in dependency order)

1. Setup, auth, roles and policies, admin shell
2. KYC, vehicles, fleets and hired drivers
3. Geography, fare and commission rules
4. Route plans, trip generation, commute requests, demand map, search
5. Booking, seat locking, minimum-seat activation, cancellation
6. Wallet, payment gateway, refunds, payouts
7. Subscriptions (weekly, monthly, yearly)
8. Trip execution, live tracking, boarding code, SOS, ratings
9. Bus: seat layout, seat map, segment fares, QR tickets
10. Intercity rules
11. Rental: listings, bookings, deposit, handover, damage claims
12. Owner dashboard, admin reports, notifications, API docs, security review, deploy

**Size, stated plainly:** this is roughly five products sharing one account, payment and fleet core. A rough estimate for the Laravel backend and both web panels is 9–12 developer-months; the Flutter app is a comparable effort on top. I have not validated these numbers against a team.

---

## 11. Risks that affect the build

| Risk | Handling in the design |
|---|---|
| BRTA ride-sharing licensing, VAT, TIN; bus route permits | Legal check before launch; permit stored as a vehicle document |
| Seat oversell, double payment | Row locks, seat holds, idempotency keys, webhook verification |
| Self-drive theft and damage | Deposit hold, verified licence, handover photos, claim flow; insurance terms needed from a lawyer |
| Identity document leak | Private storage, signed URLs, access log |
| Late rides | Arrival windows, punctuality score, backup match |
| Empty marketplace across many services at once | Demand map and minimum-seat activation; admin can switch each service on per city in `settings` |

---

## 12. Decisions needed

1. Mobile app in Flutter by a second developer, or should I plan a web app (PWA) as the passenger and driver client?
2. Payment provider: one aggregator (SSLCommerz) or direct bKash/Nagad?
3. Is cash allowed, and for which services? (Rental deposits realistically need in-app payment.)
4. Commission only, a fleet-owner monthly fee, or both?
5. Launch city and first corridors (seed data).

---

## 13. Website (added)

The website is the passenger, driver and owner client for now; the mobile app can follow on the same API.

**Public pages (marketing):** Home (search box, live numbers, services tabs, how-it-works by user type, fare estimator from the published limits, safety, earn, FAQ), Services, Features, About, Contact (messages land in the admin panel).

**Accounts:** sign up as passenger, driver, fleet owner or rental owner with mobile number + password; the number is confirmed by SMS code; drivers and owners go straight to their application (documents and vehicles). The mobile API keeps SMS-code login.

**Signed-in area (`/app`), by role**

| User | Screens |
|---|---|
| Everyone | Dashboard, find a ride, trip page with route map, bookings, plans, ride requests, rentals, wallet, profile, notifications, SOS, drive-or-earn applications |
| Driver | My trips (manifest, start, arrive, board by code, no-show, complete, cancel, share location), my routes, post a route, demand map |
| Hired driver | My trips only |
| Fleet owner | Fleet overview (drivers, vehicles, daily operations, earnings), routes with an assigned driver |
| Rental owner | My listings, rental requests (accept, hand over, take back, damage claim, settle) |

**Maps:** every route is shown on Google Maps with the start, each pickup point and the end. With `GOOGLE_MAPS_API_KEY` set, an interactive map with lettered markers and the driving line is used; without it, Google's embedded directions map.

**Marketing follow-ups not built:** Bangla version, blog/SEO pages, analytics, real photos and testimonials, app-store links.
