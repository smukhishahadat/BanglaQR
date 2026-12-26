# Bangla QR Merchant Acquiring (Laravel 12)

An acquirer-side back office and merchant portal for Bangla QR payments: onboard merchants, issue
static and dynamic EMVCo-style QR codes, ingest payment notifications from your PSP / switch,
calculate MDR, settle merchants to their bank accounts, and let third parties create QR codes through an API.

## Panels

| Panel | URL | Who | What they do |
|---|---|---|---|
| Admin | `/admin` | Administrators | Everything staff can do (including onboarding as a maker), plus: set merchant MDR, suspend / reactivate, manage staff accounts, generate settlement batches, post demo payments |
| Staff | `/staff` | Operations team | Onboard merchants through the dashboard (maker) and track them, review self-registered applications, browse and export transactions, view settlements and raise refunds |
| Onboarding manager | `/manager` | Onboarding managers | Run the application pipeline: SLA-aware queue, bulk or single assignment to staff reviewers, KYC checklist, request more information from the merchant, approve with an MDR (within a configured range), reject with a reason, or send a dashboard-onboarded application back to its maker, full audit timeline, team workload and approval metrics |
| Acquiring officer | `/officer` | Field sales and onboarding | Lodge merchant applications (quick form, full form, CSV bulk upload), collect documents, record field verification, submit to the onboarding manager, issue QR codes and track the stand delivery, schedule visits, request terminals, see targets and commission |
| Risk officer | `/risk` | Operations and risk | Exception monitoring (failure-rate spikes, high-value payments, 7/14/30-day windows), suspend / reactivate merchants, generate settlement batches, transaction search and CSV export |
| Accounts manager | `/accounts` | Finance | Approve, hold and pay settlements (with a bank payout file), decide and complete refunds, see what is owed to merchants and payers |
| Analytics (admin) | `/admin/analytics` | Management | Period-over-period KPIs, trends, payment mix, merchant funnel and retention, customers, risk, team and partner performance |
| API clients (admin) | `/admin/api-clients` | Integrations | Create API keys for third parties, link them to merchants, set permissions, IP allow-list, rate limit and webhook |
| Merchant | `/merchant` | Merchants (business owners) | Dashboard, QR codes per counter, transactions, settlements, refund requests, outlets and cashiers, reports, profile and KYC status |
| Customer | `/customer` | People who pay | Scan & Pay, payment history and statements, saved merchants, linked wallets and banks, limits and PIN, disputes, support |

Merchants either self-register at `/register` or are onboarded by staff through the dashboard; either way the onboarding manager works the queue (see *Maker-checker onboarding* below).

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
`acquiring@bangla-qr.test` (acquiring officer), `risk@bangla-qr.test`, `accounts@bangla-qr.test`, `merchant@bangla-qr.test` (also `spice@…` approved, `books@…` pending).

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

## Maker-checker onboarding (dashboard)

Back-office users can onboard a merchant on the merchant's behalf. A second person, the onboarding manager, decides.

```
Staff / Admin (maker)                          Onboarding manager (checker)
Onboard merchant -> Save draft
                 -> Submit  ------------------>  Review + KYC checklist
                                                   |-- Approve       -> merchant is live, can issue QR codes
                                                   |-- Reject        -> final, reason required
        <-- Send back to maker (reason) <---------'
Fix and Resubmit  ------------------------------>  back in the queue, KYC restarts
```

* **Maker** (`/staff/onboarding`, `/admin/onboarding`): creates the merchant's login and application, saves drafts, submits when every required field is filled. Staff see only their own onboardings; admins see all. A submitted application is locked until the manager decides or sends it back.
* **Checker** (`/manager/applications`): drafts are invisible until submitted. The manager completes the KYC checklist, grants MDR inside the allowed band (the maker's proposal is pre-filled), and approves, rejects or sends back. Every step is on the application timeline.
* **Controls:** admin and staff cannot approve or reject a dashboard-onboarded merchant through the shared merchants screen; a person cannot decide an application they onboarded; the SLA clock starts at submission and pauses while an application is with the maker.
* Merchants who register themselves at `/register` keep the existing flow: the manager can request information from the merchant instead of sending back to a maker.

### Adding maker-checker to an existing install

Copy `overlay/*` over your project, then:

```
php artisan migrate
php artisan db:seed --class=MakerCheckerDemoSeeder
```

The seeder adds four dashboard-onboarded applications (a draft, a recent submission, one sent back, one past SLA). It needs the staff and manager demo users to exist.

## Risk and operations panel

The risk officer owns what happens *after* a merchant is live. Role rules are enforced server-side:

| Action | Admin | Staff | Manager | Risk officer |
|---|:-:|:-:|:-:|:-:|
| Approve / reject self-registered applications directly | yes | yes | via onboarding panel | no |
| Suspend / reactivate merchants | yes | no | no | yes |
| Generate settlement batches | yes | no | no | yes |
| Approve, hold, pay settlements | yes | no | no | no (accounts does) |

Exception thresholds are in `config/bangla_qr.php` under `risk`: `failure_rate_pct` (30), `min_attempts` (5) and `high_value` (BDT 50,000).
`App\Services\RiskMonitor` computes both reports. Admins create risk-officer accounts under Admin -> Users & roles.

### Adding the risk panel to an existing install

No migration is needed. Copy `overlay/*` over your project, then:

```
php artisan db:seed --class=AcquiringDemoSeeder
```

This adds `risk@bangla-qr.test` plus a merchant with a failure spike and an 85,000 payment, and a suspended merchant, so the exception screens have something to show.

## Acquiring Officer portal

> **Naming:** earlier versions called the operations and risk role "officer". That role is now **`risk`** (`/risk`, "Risk officer"), and **`officer`** (`/officer`) is the field Acquiring Officer. The migration `2026_01_09_…` converts existing accounts from `officer` to `risk` automatically. Anyone with a bookmark to `/officer` as a risk officer must use `/risk` now.

The portal follows the design mockup: *Acquiring Officer* under the logo, the branch and city and the officer's employee ID in the top bar, and a search over the officer's own applications (name, application number, NID, phone, trade licence).

* **Pipeline**: every application sits in a stage computed from what has been done: **Submitted** (lodged, nothing collected) → **Doc check** (some documents in) → **Field visit** (documents complete, premises not yet verified) → **Ready to submit** → **With manager** → **Approved** → **QR issued** (or **Rejected**). KYC reads *Pending / Incomplete / Verified*, or *Mismatch* when rejected.
* **Dashboard**: applications this month against last month, approvals and approval rate (approvals decided this month over applications lodged this month, capped at 100%), pending KYC with how many are older than 3 days (`officer.stale_days`), QR codes issued with this week's, and progress against the monthly target. Below: the pipeline, recent applications, a **Quick application** (name, category, owner phone) and *Today's tasks*, built from what actually needs doing: missing documents, today's visits, applications ready to submit, approved merchants waiting for a QR, stands not yet delivered, applications sent back by the manager, and stale applications.
* **New application**: the full form shared with admin and staff. A quick application only has a phone number, so it starts with a placeholder login (`<phone>@pending.invalid`). It cannot be submitted until the officer adds the owner's real email and a password.
* **My merchants / KYC review**: the officer's own applications only, filterable by stage and searchable. The application page has the documents checklist, field verification (a clean result also closes any scheduled field-verification visit), visits, QR codes and the timeline. **Submit to manager** is enabled only when the details are complete, every document is collected and the premises are verified. The officer records what was *collected*; the onboarding manager still does the final KYC verification and the approval. A rejected application can be **reopened** as a draft and sent again.
* **QR issuance**: issue the first QR for an approved merchant, print it or download the SVG, and mark the stand delivered. QR codes remember who issued them.
* **Visit schedule**: book field verifications, stand deliveries, training and follow-ups; complete them with an outcome.
* **Terminal requests**: request QR stands, soundboxes or POS terminals for approved merchants. Admin and staff fulfil them under *Terminal requests* (approve, dispatch, deliver, or reject with a reason).
* **Targets & commission**: monthly target progress and six months of applications, approvals, QR codes and estimated commission (a rate per approval plus a rate per QR). Administrators set the employee ID, branch, target and rates under *Users & roles* → *Officer profile*. Commission figures are estimates; payroll is separate.
* **Bulk upload**: a CSV (template provided, up to 200 rows) becomes draft applications with generated logins. The generated passwords are shown once on the result page and are not stored where they can be read again.

An officer can only see and change the applications they lodged. They cannot approve or reject anything; that stays with the onboarding manager.

### Updating an existing install

Copy `overlay/*` over your project, then:

```
php artisan migrate
php artisan db:seed --class=AcquiringOfficerDemoSeeder
```

The migration renames the old `officer` role to `risk`. The seeder adds `acquiring@bangla-qr.test` (password `password`) with applications in every stage, a visit booked for today and two terminal requests.

## Settlements and refunds (accounts manager)

**Settlements**: money out needs a second person.

```
Risk officer / admin             Accounts manager
Generate batch  ------------->    Approve (not the person who generated it)
                                    |  Hold (reason)  <->  Release (needs approval again)
                                    v
                                  Pay: record the bank / EFT reference after the transfer
```

* Approved batches can be downloaded as a bank payout file (CSV).
* Approval and payment are refused for a suspended merchant or one with no bank account on file.
* Staff and risk officers can see settlements but have no approve or pay routes.

**Refunds**: requested by the merchant (from their transactions) or raised by staff, risk officers or admins on a merchant's behalf.

```
Requested -> Approved -> Refunded (payer paid back through the PSP, reference recorded)
         \-> Rejected (reason required)
```

* Only successful payments within 30 days, up to the amount still left on the payment (partial refunds allowed; rejected ones free the amount). Set `refunds.window_days` in `config/bangla_qr.php`.
* Whoever raised a refund cannot decide it. Only accounts and admin decide and complete refunds.
* **Recovery:** approved and refunded refunds are deducted from the merchant's next settlement. By default the merchant gets the MDR share on the refunded amount back (`refunds.return_mdr`). If refunds exceed a batch's net, nothing is created and everything carries forward to the next run.
* A settlement shows its refund deductions; the merchant sees the same in their statement.

### Adding the accounts panel to an existing install

Copy `overlay/*` over your project, then:

```
php artisan migrate
php artisan db:seed --class=AccountsDemoSeeder
```

This adds `accounts@bangla-qr.test` (password `password`), sample refunds in each state, and puts one existing pending settlement to approved and another on hold. **Behaviour change:** officers and staff can no longer mark settlements as paid; use the accounts login (or admin).

## Merchant portal

The shell follows the design mockup: the shop name with a *Verified merchant* pill (amber with the status while not yet approved), an **outlet picker**, and business initials on the avatar.

* **Dashboard**: today's collection with change against yesterday at the same time of day, payments received and average, the amount waiting for settlement, refunds this week and how many await approval. *Sales today by hour* highlights the peak hour; *My shop QR* has Download, Share (the phone's share sheet where supported, otherwise it copies the code) and Print; *Recent payments* shows the masked payer and the counter; *Settlement summary* is gross collection less fees and refunds, with the account it is paid to.
* **Outlets & cashiers**: add outlets and the counters (cashiers) at each. Create one QR per counter (*My QR Codes* → choose outlet and counter). Every payment on that QR is credited to that outlet and counter, and the top-bar picker then scopes the dashboard, transactions, QR codes and reports to one outlet. Payments on a QR with no counter appear under *All outlets* only. A cashier with history is deactivated rather than deleted.
* **Reports**: collection, average payment, fees, refunds and net for any date range, by outlet, by counter and by day, with a CSV (also behind *Download statement*).
* **Request refund**: look a payment up by its reference (or pick a recent one); accounts approves it and it is deducted from the next settlement.
* **Profile & KYC**: business details, bank account, and the verification checks the onboarding team has completed (read-only). Document upload is not built.
* **Support**: FAQ and contact details (`BQR_SUPPORT_PHONE`, `BQR_SUPPORT_EMAIL`, `BQR_SUPPORT_HOURS`).

Two honest differences from the mockup: the "Next settlement" card shows a time only if you set `BQR_SETTLEMENT_SCHEDULE` (for example `Daily, 10:00`), because settlements are generated by an officer rather than on a clock; otherwise it says how many batches are being processed. And **cashiers do not sign in**; they are records for attribution and reporting.

### Updating an existing install

Copy `overlay/*` over your project, then `php artisan migrate` (adds outlets and cashiers). Optionally `php artisan db:seed --class=MerchantPortalDemoSeeder` adds two outlets, three counters and a day of hourly sales to the demo merchant (`merchant@bangla-qr.test`).

## Customer portal (people who pay)

> **Naming:** "Customer" means the person who pays. Business owners are **Merchants** (`/merchant`). Earlier versions called merchant owners "customers"; the migration `2026_01_07_…` renames those accounts' role to `merchant` automatically, and the URL moves from `/customer` to `/merchant`.

Customers sign up at `/register/customer` (or sign in with `customer@bangla-qr.test` / `password`, demo PIN `1234`).

* **Home**: spent this month against the limit, payments made, linked accounts, open disputes, spending by category (groceries, food & dining, transport, other, from the merchant's category code), linked accounts and recent payments.
* **Scan & Pay**: camera scan (browsers with `BarcodeDetector`: recent Chrome, Edge, Safari), photo upload, or typing a QR ID. It accepts the raw Bangla QR string, `BQR-0012841`, a bill reference (`INV…`) or a QR's public id. A bill QR has a fixed amount and can be paid once; a static QR asks for the amount. Payment needs a verified account and the PIN.
* **Payment history & statements**: filter by month, status or merchant; receipts; a monthly statement to print or download as CSV.
* **Saved merchants**: save from a receipt, pay again without scanning.
* **Linked accounts**: wallets (bKash, Nagad, Rocket, Upay) and bank accounts. Only the last four digits are stored. A new account is verified with a one-time code before it can be paid from. Up to 5 accounts; one default.
* **Limits & security**: monthly and per-payment limits (changing them needs the PIN), a 4 to 6 digit PIN (five wrong tries lock payments for 15 minutes), pause all payments, change password.
* **Disputes**: report a completed payment within 60 days. Staff, risk officers, accounts or admins work them in the back office (*Disputes* in the menu): take into review, **uphold and request a refund** (it enters the normal refund workflow, where accounts decides it; the person who raised it cannot approve it), resolve without a refund, or reject. The customer sees the outcome and the refund status.

**Two things to know before going live.**

1. *Scan & Pay simulates the issuer.* It records the payment the way the switch's callback would. It does not move money from a real wallet or bank. A production deployment would call the issuer in `App\Services\CustomerPaymentService` and record the payment only on confirmation.
2. *Account verification needs an SMS or issuer integration.* With `BQR_DEMO_VERIFY=true` (the default outside production) the one-time code is shown on screen. With it off, new accounts cannot be verified. Support contact details come from `BQR_SUPPORT_PHONE`, `BQR_SUPPORT_EMAIL` and `BQR_SUPPORT_HOURS`.

Not built: merchant-side visibility of disputes, a support ticket inbox, and push or SMS notifications.

### Updating an existing install

Copy `overlay/*` over your project, then:

```
php artisan migrate
php artisan db:seed --class=CustomerDemoSeeder
```

The migration converts existing merchant owners from role `customer` to `merchant`. **Anyone with a bookmark to `/customer` as a merchant must use `/merchant` now.**

## Admin portal

The shell follows the design mockup and is shared by every panel (each role only sees its own menu).

* **Sidebar**: grouped as Payments (Transactions, QR codes, Settlements, Refunds), Merchants (All merchants, Onboarding) and System (Reports, Users & roles, API clients, Audit log).
* **Top bar**: global search (merchants, QR IDs like `BQR-0012841`, transaction references), today's date, a **system status** pill and the user menu with sign-out. The pill is real: it turns amber ("Needs attention") when queued jobs have been waiting over 10 minutes, queue jobs failed in the last hour, or partner webhooks failed in the last hour. Hover it for the reason.
* **Dashboard** (admin and staff): five KPIs for the chosen period (7, 14 or 30 days) with change against the previous period, a daily volume chart, a preview of the latest static QR with Download and Print, recent transactions, and alerts that link to the thing that needs attention. *Export* downloads the period's transactions as CSV; *Generate QR* issues a QR for an approved merchant.
* **QR codes**: every QR across all merchants (portal, dashboard and partner API), searchable by `BQR-` ID, merchant, label or reference; detail page with SVG download and print. Admin and staff can issue; admin and risk officer can disable.
* **Reports** (admin): volume, success rate, average payment, MDR, refunds and payouts for any date range, with breakdowns by channel, top merchants and day, and a per-merchant CSV.
* **Analytics** (admin): a business view of the acquiring book, at `/admin/analytics`. Pick a period (7 days to 12 months, this or last month, or custom dates) and optionally filter by channel, merchant category and city. Everything is compared with the equal-length period just before it, and every chart is server-rendered SVG, so it works offline and prints cleanly.
  * **Headline**: payment volume (GPV), net revenue (MDR after the MDR returned on refunds, with the take rate), transactions, success rate, average ticket, active merchants (and what share of approved merchants they are), refund rate and disputes opened, each with its change and a sparkline.
  * **What stands out**: a short list generated by plain rules: volume up or down, success-rate drops, the biggest channel, one merchant or the top ten carrying too much volume, dormant merchants, refunds above 3% of volume, open disputes and applications past the onboarding SLA.
  * **Trends** by day, week or month (chosen from the period length): volume, net revenue, success rate and payment count, each with the previous period dashed behind it.
  * **Payment mix**: channels (donut and table with success rate and average ticket), where payments come from (PSP or switch, customer portal, partner-created QR), merchant categories and cities.
  * **Merchants**: onboarding funnel (created, submitted, approved, took a first payment), concentration (largest merchant, top ten, how many merchants make 80% of volume), retention by first-payment month for the last six months, and dormant or never-paid merchants.
  * **Customers**: active, new and repeat customers, payments and spend per customer. Only customer-portal payments carry a customer identity.
  * **Risk and service**: refund and dispute volumes and handling times, settlement payout lag, what is owed to merchants.
  * **Team and partners**: acquiring-officer leaderboard, onboarding decision time against the SLA, and API-partner QR codes, volume and webhook delivery.
  * **When people pay**: a weekday-by-hour heatmap and the busiest slot. Hours are in the system timezone, so set `APP_TIMEZONE=Asia/Dhaka` to read them in Bangladesh time.
  * **Export** downloads the trend table as CSV. No migration is needed; copy `overlay/*` over your project.
* **Audit log** (admin): who changed what. Merchant decisions and MDR changes, settlement generation, approval, hold and payout, refund requests and decisions, API client creation, key rotation and revocation, user creation and (de)activation, QR disablement, and sign-ins and failures. It is recorded by model observers, so it catches every path, never stores secrets (a rotated API key is logged as "rotated"), and can't block the action it records.

Not built: the mockup also shows **Terminals** and **Settings**. The system does not model terminal devices (only *requests* for them, see the Acquiring Officer portal) and has no editable settings store, so they are left out of the menu rather than linking to empty pages. The "Pending settlement" card shows how many batches await approval where the mockup shows the next run time, because settlements are generated by an officer rather than on a schedule.

### Updating an existing install

Copy `overlay/*` over your project, then `php artisan migrate` (adds the audit log table). No seeder is needed.

## Third-party API

Third parties (marketplaces, ERPs, POS vendors, PSPs) create Bangla QR codes for merchants through a REST API under `/api/partner/v1`.

* **Access** is managed by an admin under *API clients*: a bearer key (shown once, stored as a SHA-256 hash), permissions (`qr:create`, `qr:read`, `qr:disable`, `transactions:read`, `merchants:read`), the merchants the client is linked to, an optional IP allow-list, a per-minute rate limit and a webhook URL.
* **Create a QR**: `POST /api/partner/v1/qr` with `merchant_code`, `type` (`static` or `dynamic`), `label`, and for dynamic `amount` / `expires_in`. The response carries the Bangla QR `payload`, an SVG `image_url`, the bill `reference` and status. An `external_ref` makes retries idempotent.
* **Also**: list and fetch QR codes, download the image, disable a QR, list the client's payments and linked merchants.
* **Webhooks**: `payment.succeeded` / `payment.failed` for payments on dynamic QR codes the client created, HMAC-signed (`X-BQR-Signature`), queued with retries and a delivery log with *Resend* in the admin. **Run a worker:** `php artisan queue:work`.
* **Isolation**: a client only sees and controls QR codes it created, and only for linked, approved merchants. Merchants see "Created by <client> (API)" in their QR list.
* **Docs**: `docs/partner-api.md` (guide, error codes, signature verification in PHP / Node / Python) and `public/openapi/partner-api.yaml` (OpenAPI 3, import into Postman). The spec is also served at `/openapi/partner-api.yaml`.

Quick check after install: the seeder prints a demo key (`Demo Marketplace`) once. Then

```
curl -H "Authorization: Bearer <key>" http://127.0.0.1:8000/api/partner/v1/merchants
```

Limits to know about: payments on **static** QR codes can't be attributed to a client (the scheme doesn't say which printed code was scanned), so webhooks cover dynamic QR codes and static payments are reconciled by the merchant. There is no sandbox environment; use a test merchant.

### Adding the partner API to an existing install

Copy `overlay/*` over your project, then:

```
php artisan migrate
php artisan db:seed --class=PartnerApiDemoSeeder
php artisan queue:work
```

The migration gives existing QR codes a public id. Nothing else about existing QR codes changes.

## How the money flows

1. A payer scans the merchant's QR in any participating wallet or bank app.
2. Your PSP / switch notifies this system: `POST /api/v1/psp/callback`.
3. `PaymentService` checks the merchant is approved and the QR is valid (dynamic QR: exact amount, unexpired, single use),
   computes `MDR = amount x merchant.mdr_percent`, and stores `net = amount - MDR`. Idempotent on `txn_ref`.
4. `SettlementService` batches every unsettled successful transaction into a settlement, less approved refunds. Accounts approves it and pays it out, recording the bank / EFT reference. Merchants see the same statement.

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
app/Http/Controllers Auth/ Admin/ Backoffice/ (shared by admin+staff) MerchantPortal/ Customer/ Api/
app/Http/Middleware  RoleMiddleware (role:admin|staff|merchant|customer), VerifyPspSignature
routes/web.php       /admin, /staff share one route set; /merchant and /customer separate
routes/api.php       PSP callback
tests/               QR generator, role access, merchant workflow, callback + settlement
```

Run tests with `php artisan test`.
