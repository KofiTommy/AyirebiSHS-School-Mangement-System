# Ghana Spa Online Booking Platform — Design Spec

**Date:** 2026-10-26
**Status:** Draft, pending user review
**Workspace:** `C:\xampp\htdocs\www.2026semester1.com` (XAMPP, PHP + MySQL)

---

## 1. Overview

A full online booking platform for a spa in Ghana. Clients browse services, see real-time availability, pay with Mobile Money or card via Paystack, and manage their booking — all **without creating an account**. The spa owner runs the business from an admin dashboard.

## 2. Goals

- Let clients book and pay for treatments entirely online, 24/7
- Guarantee no double-bookings via a single source of truth for availability
- Fit Ghanaian habits: phone-first identity, MoMo-first payments, SMS confirmations
- Give the spa owner a complete back office (services, staff, schedule, revenue)

## 3. Non-goals (explicitly out of scope)

- Customer accounts, loyalty points, gift cards, wallet balances (revisit later if needed)
- WhatsApp confirmations in v1 (phase 2 — via Twilio or WhatsApp Business API)
- Online refunds — cancellations are handled by receptionist via MoMo reversal (policy decision, see §7)
- Multi-branch support — single location only
- Home-service bookings

## 4. Tech approach

**PHP + MySQL, same stack as the rest of `www.2026semester1.com`.**

- Server: Apache via XAMPP (existing)
- Backend: plain PHP (matching existing pages like `executive-dashboard.php`), no framework
- Frontend: server-rendered PHP pages + modern vanilla JS (fetch for calendar/slot updates); no React build step
- Database: MySQL (existing XAMPP instance), new schema `spa_booking`
- Payments: **Paystack** standard checkout — MTN MoMo, Telecel Cash, AirtelTigo Money, cards. Paystack is the recommended Ghana gateway and handles MoMo orchestration.
- SMS: **mNotify** or **Arkesel** Ghana gateway (OTP codes + booking confirmations)
- Email: SMTP fallback for receipts (diaspora clients booking for family)

Rationale: zero new infrastructure, cheap local hosting options in Ghana, existing auth/admin patterns in this repo carry over. A React frontend was considered and rejected as overkill for a single spa.

**Layout:** the spa site lives in a dedicated subdirectory, e.g. `spa/` inside this workspace (final URL path decided at implementation; XAMPP vhost `spa.local` possible).

## 5. Client-facing site

Pages (server-rendered PHP):

| Page | Purpose |
|---|---|
| `index.php` | Hero, featured treatments, testimonials, "Book Now" CTA |
| `services.php` | All treatments: name, description, duration, price in ₵ |
| `book.php` | The booking flow (§6) |
| `manage.php?ref=XXXX` | View / reschedule / cancel an existing booking via secret link |
| `about.php`, `gallery.php`, `contact.php` | Story, photos, map, opening hours |

Design direction: calm, warm, premium spa aesthetic; mobile-first (most Ghanaian clients will book from a phone); fast on slow connections (optimized images, minimal JS).

## 6. Booking flow (guest model, no accounts)

1. **Pick service** — from `services.php` or the booking form. Service has price (₵), duration, and eligible staff list.
2. **Pick staff** — specific staff member or "Any available".
3. **Pick slot** — live calendar (weekly view) showing only genuinely free slots, computed from:
   - confirmed bookings,
   - staff working hours + breaks + time off,
   - a configurable buffer between appointments (default 15 min),
   - spa opening hours (closed days greyed out).
4. **Enter details** — name + Ghana phone number (10 digits, validated). Phone is the client identity.
5. **Verify** — 6-digit OTP sent by SMS to the phone number; must be entered to proceed. Prevents fake bookings and proves MoMo ownership.
6. **Pay** — Paystack checkout (MoMo prompt or card). Slot is held (soft-locked) from step 5; **released after 15 minutes** if payment isn't completed.
7. **Confirmed** — booking status → `confirmed`, slot hard-locked. Confirmation SMS + email with booking reference (e.g. `SPA-4F8K2`) and a secret manage link `manage.php?ref=...`.

**Manage booking:** from the secret link (or by entering phone number + OTP), the client can:
- view booking & receipt,
- **reschedule** — pick a new free slot (same rules as step 3),
- **cancel** — per policy in §7.

No passwords anywhere. The secret link in the SMS is the capability to manage that booking; OTP gates phone-number-based lookups.

## 7. Cancellation & no-show policy

- Free cancellation/reschedule up to **24 hours** before the appointment.
- Inside 24 hours: cancellation allowed but **non-refundable** (receptionist may discretion-refund via MoMo reversal — manual, out of system scope).
- No-show: booking marked `no-show` by receptionist; no refund.
- Admin can override any of this.

## 8. Admin dashboard

Server-rendered PHP, protected by the existing admin-auth pattern in this repo (`admin-global-search.php`, `online-voting-admin.php` style). Suggested path `spa/admin/`.

- **Calendar view** — day/week grid of all bookings; statuses: `pending_payment`, `confirmed`, `completed`, `cancelled`, `no_show`.
- **Bookings list** — filterable by date/status/staff/service; actions: confirm (for manual payments), complete, cancel, mark no-show, refund note.
- **Manual booking** — receptionist books a walk-in/phone client; payment marked `pay_at_spa` or `paid_momo_manual`.
- **Services** — CRUD: name, description, duration, price ₵, buffer, active/inactive, eligible staff.
- **Staff** — CRUD: name, photo, services they perform, working hours, breaks, time off.
- **Hours** — spa opening days/hours, holidays.
- **Customers** — auto-built list grouped by phone number with full booking history (no client accounts needed for this).
- **Reports** — daily/weekly/monthly revenue, bookings per service, payment-method split (MoMo vs card vs pay-at-spa), no-show rate. Export CSV.

## 9. Data model (MySQL, schema `spa_booking`)

Core tables:

- `services` — id, name, slug, description, duration_min, buffer_min, price_ghs, active
- `staff` — id, name, photo, active
- `staff_services` — staff_id, service_id
- `staff_hours` — staff_id, weekday, start, end; plus `staff_time_off` (staff_id, date, note)
- `spa_hours` — weekday, open, close; `spa_holidays` (date, name)
- `bookings` — id, reference (unique, e.g. `SPA-4F8K2`), service_id, staff_id (nullable = any), client_name, client_phone, slot_start, slot_end, status, price_ghs, payment_method, paystack_reference, manage_token (hashed), created_at, updated_at
- `payments` — id, booking_id, provider (paystack/manual), provider_ref, amount_ghs, status, paid_at
- `otp_codes` — phone, code_hash, purpose (booking / lookup), expires_at, consumed_at
- `admin_users` — reuse existing admin auth from this repo if compatible; otherwise minimal spa-specific admin table

**Availability rule (single source of truth):** a slot of length L starting at T for staff S is bookable iff it falls inside spa hours, inside S's working hours, doesn't overlap S's time off, doesn't overlap any hard-locked booking for S, and any overlapping soft-lock for S is older than 15 minutes. Enforced in one shared PHP function used by both the public calendar and the admin manual booking — never by the UI alone.

## 10. Notifications

| Event | Channel |
|---|---|
| OTP code | SMS (mNotify/Arkesel) |
| Booking confirmed (with manage link) | SMS + email |
| Reminder 24h before | SMS |
| Cancellation / reschedule | SMS (+email) |
| Payment receipt | Email (PDF optional, phase 2) |

Failure handling: SMS failures are logged and retried once; confirmations always also visible at the manage link, so an SMS outage never hides a booking.

## 11. Security

- OTP: 6 digits, 10-minute expiry, max 5 attempts, rate-limited per phone (one code per 60s).
- Manage tokens: random 128-bit, stored hashed, revocable on reschedule (new token issued).
- All SQL via prepared statements (PDO). All output escaped.
- Admin dashboard behind existing repo admin auth + CSRF tokens on all admin mutations.
- Paystack webhook signature verification for payment confirmation (never trust the browser redirect alone).
- Secrets (Paystack keys, SMS API keys) in a config file outside web root or via environment; never in git.

## 12. Error handling

- Paystack failure/abandon → slot soft-lock expires, client sees "payment not completed — your slot was released" with a retry link.
- Double-submit / two clients race for one slot → database unique constraint + the availability function decide; loser gets "this slot was just taken, please pick another".
- SMS gateway down → booking still completes; confirmation retried, receipt available via manage link after OTP lookup.
- Admin double-books manually → same availability function blocks it; admin can force-override with a logged reason.

## 13. Testing

- Unit-test the **availability function** exhaustively (overlaps, buffers, time off, holidays, soft-lock expiry) — it is the heart of the system.
- Integration: Paystack test mode (test MoMo flow), SMS sandbox.
- Regression HTML/PHP test pages in `tests/` following this repo's existing pattern (e.g. `tests/voting-button-layout.html`).
- Manual checklist: full booking on a phone over mobile data; OTP expiry path; reschedule inside/outside 24h window.

## 14. Build phases

1. **Phase 1:** data model, availability engine, client site + booking flow, Paystack, SMS, admin dashboard core (calendar, bookings, services, staff, hours).
2. **Phase 2:** reports polish, email receipts, WhatsApp confirmations, gift cards (only if the spa asks).

Phase 1 is the entire commitment of this spec. Phase 2 items are noted so they don't get built accidentally (YAGNI).
