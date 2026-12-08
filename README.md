# Bangla QR Merchant Acquiring (Laravel 12)

An acquirer-side back office and merchant portal for Bangla QR payments: onboard merchants, issue
static and dynamic EMVCo-style QR codes, ingest payment notifications from your PSP / switch,
calculate MDR, and settle merchants to their bank accounts.

## Panels

| Panel | URL | Who | What they do |
|---|---|---|---|
| Admin | `/admin` | Administrators | Everything staff can do, plus: set merchant MDR, suspend / reactivate, manage staff accounts, generate settlement batches, post demo payments |
| Staff | `/staff` | Operations team | Review and approve / reject applications, browse and export transactions, mark settlements paid |
| Onboarding manager | `/manager` | Onboarding managers | Run the application pipeline: SLA-aware queue, bulk or single assignment to staff reviewers, KYC checklist, request more information from the merchant, approve with an MDR (within a configured range) or reject with a reason, full audit timeline, team workload and approval metrics |
| Acquirer officer | `/officer` | Acquiring operations | Exception monitoring (failure-rate spikes, high-value payments, 7/14/30-day windows), suspend / reactivate merchants, generate settlement batches and record payouts, transaction search with minimum-amount filter and CSV export |
| Customer | `/customer` | Merchants | Business and bank profile, create / print / download QR codes, transactions, settlement statements |

Merchants self-register at `/register`; the application waits as **pending** until staff or an admin approves it.

## Install

Requires PHP 8.2+, Composer, and the `sqlite3`, `mbstring`, `xmlwriter` extensions.

macOS / Linux:
```bash
./install.sh bangla-qr
cd bangla-qr && php artisan serve
```

Windows PowerShell (no `&&`; run the commands one per line):
```powershell
powershell -ExecutionPolicy Bypass -File .\install.ps1 bangla-qr
cd bangla-qr
php artisan serve
```
On Windows, enable `pdo_sqlite`, `sqlite3`, `mbstring`, `fileinfo` and `xmlwriter` in `php.ini` first.

`install.sh` runs `composer create-project laravel/laravel ^12.0`, copies `overlay/` on top
(it replaces `bootstrap/app.php`, `app/Models/User.php` and `AppServiceProvider.php`),
installs `bacon/bacon-qr-code`, appends the `BQR_*` settings to `.env`, migrates, seeds and runs the tests.

Demo logins (password `password`): `admin@bangla-qr.test`, `staff@bangla-qr.test`, `manager@bangla-qr.test`,
`officer@bangla-qr.test`, `merchant@bangla-qr.test` (also `spice@…` approved, `books@…` pending).

## Onboarding workflow

`pending` -> (manager requests info) `info_requested` -> merchant edits their profile and saves -> back to `pending` (KYC checks reset)
-> `approved` or `rejected`. Approval by the manager requires all four KYC checks (`config/bangla_qr.php` -> `onboarding.kyc`)
and an MDR between `mdr_min` and `mdr_max`. Applications older than `sla_hours` (48) are flagged *Past SLA*.
Admins create manager accounts under Admin -> Staff. Admins and staff keep their direct approve / reject controls,
which are not gated by the KYC checklist; every decision from any panel is written to the application timeline.

### Adding the manager panel to an existing install

Copy `overlay/*` over your project, then:

```
php artisan migrate
php artisan db:seed --class=OnboardingDemoSeeder
```

## Acquirer officer panel

The officer owns what happens *after* a merchant is live. Role rules are enforced server-side:

| Action | Admin | Staff | Manager | Officer |
|---|:-:|:-:|:-:|:-:|
| Approve / reject applications (direct) | yes | yes | via onboarding panel | no |
| Suspend / reactivate merchants | yes | no | no | yes |
| Generate settlement batches | yes | no | no | yes |
| Record settlement payouts | yes | yes | no | yes |

Exception thresholds are in `config/bangla_qr.php` under `risk`: `failure_rate_pct` (30), `min_attempts` (5) and `high_value` (BDT 50,000).
`App\Services\RiskMonitor` computes both reports. Admins create officer accounts under Admin -> Staff.

### Adding the officer panel to an existing install

No migration is needed. Copy `overlay/*` over your project, then:

```
php artisan db:seed --class=AcquiringDemoSeeder
```

This adds `officer@bangla-qr.test` plus a merchant with a failure spike and an 85,000 payment, and a suspended merchant, so the exception screens have something to show.

## How the money flows

1. A payer scans the merchant's QR in any participating wallet or bank app.
2. Your PSP / switch notifies this system: `POST /api/v1/psp/callback`.
3. `PaymentService` checks the merchant is approved and the QR is valid (dynamic QR: exact amount, unexpired, single use),
   computes `MDR = amount x merchant.mdr_percent`, and stores `net = amount - MDR`. Idempotent on `txn_ref`.
4. `SettlementService` batches every unsettled successful transaction into a settlement; staff pay it out
   and record the bank / EFT reference. Merchants see the same statement.

### Callback contract

```http
POST /api/v1/psp/callback
Content-Type: application/json
X-Signature: <hex HMAC-SHA256 of the raw request body, key = BQR_PSP_SECRET>

{ "txn_ref": "PSP123", "merchant_code": "BQ12345678", "qr_reference": "INV9XK2LM0QA",
  "amount": 500.00, "channel": "bkash", "status": "success",
  "payer_name": "A. Rahman", "payer_account": "01712345678", "paid_at": "2026-12-07T14:03:00+06:00" }
```

`201` created, `200` duplicate (same `txn_ref`), `401` bad signature, `422` rejected (inactive merchant, wrong amount, expired / used QR).
`channel` is one of `bkash, nagad, rocket, upay, bank_app, card` (edit `config/bangla_qr.php`). `qr_reference` is only needed for dynamic QR.

## Before going live: things to verify

* **QR payload.** `App\Services\BanglaQrGenerator` produces the EMVCo merchant-presented layout
  (tags 00, 01, 26, 52, 53, 54, 58, 59, 60, 62, 63 with CRC-16/CCITT-FALSE; the CRC is unit-tested against the standard check value).
  The merchant-account template (`BQR_GUI`, `BQR_ACCOUNT_TAG`, and what goes in the sub-tags) is a placeholder:
  align it with the identifiers and templates your institution is assigned under the Bangladesh Bank Bangla QR specification
  and your switch, and test with real scheme apps. Bangla-script names (tag 64 / alternate language) are not implemented.
* **Callbacks.** Replace the shared-secret HMAC with whatever your PSP/switch actually uses (mTLS, IP allow-list, their signature scheme), and turn off `BQR_ALLOW_SIMULATION`.
* **Compliance & data.** KYC document upload / verification, AML screening, audit logging, bank-account encryption at rest,
  reconciliation files, refunds / chargebacks and automated EFT payout files are not included.
* **Scale.** Dashboard aggregates are computed live; add summary tables or caching for large volumes.

## Layout

```
app/Services/        BanglaQrGenerator, PaymentService, SettlementService
app/Http/Controllers Auth/ Admin/ Backoffice/ (shared by admin+staff) Customer/ Api/
app/Http/Middleware  RoleMiddleware (role:admin|staff|customer), VerifyPspSignature
routes/web.php       /admin, /staff share one route set; /customer separate
routes/api.php       PSP callback
tests/               QR generator, role access, merchant workflow, callback + settlement
```

Run tests with `php artisan test`.
