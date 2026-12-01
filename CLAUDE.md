# Property Basket — Claude Context File

This file is read automatically by Claude Code at the start of every session.
Keep it current. Update it whenever a phase completes or the stack changes.

---

## Project Overview

**Property Basket** is a South African proptech SaaS platform.
Multi-sided marketplace: Agencies → Agents → Listings → Leads → Tenants/Buyers.

**Stack**
- Laravel 12 (PHP 8.2) + MySQL 8 — API/SSR backend
- Inertia.js v3 + React 19 + TypeScript — SPA frontend (no separate API)
- Tailwind CSS v4 — utility-first styling
- Vite 7 + `@vitejs/plugin-react` v5 (pinned — v6 requires Vite 8)
- Spatie Laravel Permission v6 — role/permission gate

**Local environment**
- XAMPP on Windows: `C:\xampp\htdocs\property-basket\`
- Dev server: `http://localhost` (Apache) or `php artisan serve`
- DB: MySQL 8 · database `property_basket`
- Run frontend: `npm run dev` (Vite HMR)
- Build: `npm run build`
- Seed: `php artisan db:seed`

**Dev gotchas (read before debugging "site broken" reports)**
- **MySQL must be running** — start it from XAMPP Control Panel or `C:\xampp\mysql_start.bat`. `[2002] connection refused on 127.0.0.1:3306` = MySQL is down.
- **Vite hot file** (`public/hot`) — present while `npm run dev` runs. If Vite crashes or HMR goes stale but the hot file lingers, every page renders a blank white screen because Laravel tries to fetch assets from `http://127.0.0.1:5173` and they never come back. Fix: stop `npm run dev` (Ctrl+C) and delete `public/hot`; Laravel will fall back to the built bundle in `public/build/`.
- **For routine testing prefer the built bundle** — run `npm run build` once, leave `npm run dev` stopped. Only start the dev server when actively editing TSX.
- **Vite must bind to IPv4** — `vite.config.js` pins `server.host = '127.0.0.1'`. If it ever drifts back to `[::1]:5173`, the browser can't reach it and you get the same white screen.

---

## Roles

| Enum value    | Description                              |
|---------------|------------------------------------------|
| `super_admin` | Platform owner — full access             |
| `agency_admin`| Agency owner/manager                     |
| `agent`       | Field agent under an agency              |
| `landlord`    | Property owner listing through an agency |
| `tenant`      | Renter/buyer searching properties        |
| `contractor`  | Maintenance/repair contractor            |

---

## Key Architecture Patterns

**Inertia rendering** — every controller returns `Inertia::render('Folder/Page', [...props])`.
The React page lives at `resources/js/Pages/Folder/Page.tsx`.

**Layouts** — wrap pages in `<AgentLayout>` / `<AgencyLayout>` / `<PublicLayout>` / `<AuthLayout>`.
All layouts use `<AppLogo>` component (see below).

**Agent scoping** — `ResolvesAgent` trait in `app/Http/Controllers/Agent/Concerns/`.
Finds `AgencyAgent` pivot record. Abort 403 if not linked.

**Agency scoping** — `ResolvesAgency` trait (same pattern).

**Commission math** — `App\Services\CommissionService`.

**Logo** — `resources/js/Components/AppLogo.tsx`.
- `variant="dark"` (default) → `public/images/logo.png` (full, black, light bg)
- `variant="white"` → icon-only white + white text span (dark bg)

---

## Demo Credentials (password: `password` for all)

| Role          | Email                            | Notes                         |
|---------------|----------------------------------|-------------------------------|
| super_admin   | admin@propertybasket.local       | Full platform access          |
| agency_admin  | owner@sandton-realty.test        | Sandton Realty                |
| agent         | sipho@sandton-realty.test        | Phase 4 demo data loaded      |
| agent         | aisha@sandton-realty.test        | Sandton Realty                |
| agency_admin  | owner@atlantic-seaboard.test     | Atlantic Seaboard Properties  |
| agency_admin  | owner@winelands.test             | Winelands Estates             |
| landlord      | lerato@example.test              |                               |
| tenant        | tshepo.khumalo@example.test      |                               |
| contractor    | themba@plumbpro.test             |                               |

---

## File Map — Key Files

```
app/
  Enums/Role.php                          — Role enum
  Models/                                 — Eloquent models
  Http/Controllers/
    Admin/                                — 11 super admin controllers
                                              (Overview, Agencies, Landlords, Contractors, Users,
                                               Roles, Subscriptions, Transactions, Announcements,
                                               Settings, System)
    Contractor/                           — 7 contractor controllers
                                              (Dashboard, Requests, Jobs, Quotes, Invoices,
                                               Finance, Messages)
    Agent/                                — 8 agent controllers
    Agency/                               — Agency admin controllers
    Landlord/                             — 6 landlord controllers
    Auth/                                 — Login / Register / Invite
    Public/                               — Public-facing pages
  Services/
    CommissionService.php
    PaystackService.php (stub)
  
database/
  migrations/                             — All migrations (run ✓)
  seeders/
    DatabaseSeeder.php                    — Calls all seeders
    RolesAndPermissionsSeeder.php
    SuperAdminSeeder.php
    DemoDataSeeder.php
    Phase3DemoSeeder.php
    Phase4DemoSeeder.php
    Phase5DemoSeeder.php
    Phase6DemoSeeder.php
    Phase7DemoSeeder.php
    Phase8DemoSeeder.php

resources/js/
  Components/
    AppLogo.tsx                           — Shared logo (icon + 2-line wordmark)
    ListingForm.tsx                       — Shared 6-step listing wizard
                                              (used by Agency/Agent/Landlord create pages)
    InviteAgentModal.tsx                  — Shared invite modal (Agency Overview + Agents page)
    NewLeadModal.tsx                      — Add-deal modal opened from Agent pipeline columns
                                              + Agent overview "New Lead"
    LeadDetailsModal.tsx                  — Click any kanban card / table row →
                                              contact details + listing context + quick actions
    NotificationBell.tsx                  — Shared bell + unread dropdown (every dashboard, via Dashboard/Shell)
    PushNotifications.tsx                 — Web push: per-device switch (in the bell) + one-time prompt
    InviteTenantModal.tsx                 — Shared (Agent + Landlord via submitUrlBase prop)
    LandlordInviteTenantModal.tsx         — Wraps above; resend-vs-new modes
    AddContractorModal.tsx                — Agency private contractor add
    ScheduleViewingModal.tsx              — Viewings calendar create
    DebitOrderModal.tsx                   — Tenant debit-order mandate
    NewQuoteModal.tsx                     — Contractor quote builder
    NewInvoiceModal.tsx                   — Contractor invoice w/ locked quote + deviations
    RequestDetailsModal.tsx               — Contractor job viewer (photos + embedded quote form)
    ErrorBoundary.tsx                     — Class boundary (variant="global"|"section")
    NetworkErrorToast.tsx                 — Inertia error toast (mounted near root)
    Skeleton.tsx                          — Spinner + skeleton primitives
  Layouts/
    AdminLayout.tsx                       — Super admin sidebar layout
    AgentLayout.tsx                       — Agent sidebar layout
    ContractorLayout.tsx                  — Contractor sidebar layout
    AgencyLayout.tsx                      — Agency sidebar layout
    LandlordLayout.tsx                    — Landlord sidebar layout
    TenantLayout.tsx                      — Tenant sidebar layout
    PublicLayout.tsx                      — Public nav layout
    AuthLayout.tsx                        — Auth split-panel layout
  Pages/
    Contractor/                           — 7 pages (Phase 7 ✓)
      Overview.tsx
      Requests.tsx
      Jobs.tsx                — 4-column kanban
      Quotes.tsx
      Invoices.tsx
      Finance.tsx             — earnings + payouts
      Messages.tsx
    Admin/                                — 11 pages (Phase 8 ✓)
      Overview.tsx
      Agencies.tsx
      Landlords.tsx
      Contractors.tsx
      Users.tsx
      Roles.tsx               — permissions matrix
      Subscriptions.tsx       — plan tier cards
      Transactions.tsx        — Paystack charges + KPIs
      Announcements.tsx       — broadcast composer + recent
      Settings.tsx            — tabbed platform settings
      System.tsx              — health + incidents
    Landlord/                             — 6 pages (Phase 6 ✓)
      Overview.tsx
      Properties.tsx
      Tenants.tsx
      Maintenance.tsx
      Finance.tsx
      Messages.tsx
    Tenant/                               — 6 pages (Phase 5 ✓)
      Overview.tsx
      Lease.tsx
      Payments.tsx
      Maintenance.tsx
      Documents.tsx
      Messages.tsx
    Agent/                                — 8 pages (Phase 4 ✓)
      Overview.tsx
      Pipeline.tsx
      Listings.tsx
      Viewings.tsx
      Inspections.tsx
      Messages.tsx
      Commission.tsx
      Analytics.tsx
    Agency/                               — 9 pages (Phase 3 ✓)
    Public/                               — Home, Properties, Agencies
    Auth/                                 — Login, Register, AcceptInvite

routes/web.php                            — All routes (public + agency + agent)
```

---

## Phases Status

| Phase | Scope                              | Status      |
|-------|------------------------------------|-------------|
| 1     | Auth, roles, invite flow           | ✅ Complete |
| 2     | Public site, listings, inquiries   | ✅ Complete |
| 3     | Agency Admin dashboard (9 views)   | ✅ Complete |
| 4     | Agent dashboard (8 views)          | ✅ Complete |
| 5     | Tenant dashboard (6 views)         | ✅ Complete |
| 6     | Landlord dashboard (6 views)       | ✅ Complete |
| 7     | Contractor dashboard (7 views)     | ✅ Complete |
| 8     | Super Admin dashboard (11 views)   | ✅ Complete |
| 9     | Polish, tests, deployment          | ✅ Complete |

---

## Agent Pipeline — drag-and-drop

`resources/js/Pages/Agent/Pipeline.tsx` is a Kanban ↔ Table dual view backed by `Inquiry` rows scoped to the logged-in agent.

- **Kanban view** — 5 columns (`new`, `qualified`, `viewing`, `offer`, `closed`). Cards are HTML5-draggable; dropping on a column calls `PATCH /agent/pipeline/leads/{inquiry}/status` (`Agent\PipelineController::updateLeadStatus`). UI updates optimistically via `moveCardLocally()`; on server error a `router.reload({ only: ['columns'] })` rolls back.
- **Table view** — flat list with an inline status `<select>` that calls the same PATCH endpoint.
- **Click vs drag disambiguation** — after a drop, browsers fire a synthetic `click` on the underlying card. Without suppression that click pops the LeadDetailsModal on the wrong card. Mitigation: `dragEndAtRef` timestamp set by `markDragEnd()` from **both** `onCardDragEnd` AND `onColumnDrop` (the drag-end handler may not fire if the source DOM node was unmounted by the optimistic move). Clicks within 500 ms of either event are ignored. If you add another drop path, call `markDragEnd()` from it too.
- **New leads** — `+ Add deal` per column + global `Add Deal` button open `<NewLeadModal>`; POST `/agent/pipeline/leads` creates an `Inquiry` with `source='agent_manual'`, `allocation_method='manual'`, `assigned_to=$user->id`.
- **Cross-dashboard sync** — agent-side status changes write to the same `inquiries` table the agency pipeline reads from, so the agency view updates on next reload.

---

## Conventions

- Currency: ZAR (`R`), format with `R X,XXX` (no decimals for display)
- Timezone: `Africa/Johannesburg` (SAST = UTC+2)
- Font: Plus Jakarta Sans
- Brand colour: rebranded purple → **orange `#F26A1B`** (Tailwind token `brand-500`, defined in `resources/css/app.css @theme`). Ramp: 50 `#FFF4EC`, 100 `#FFE2CC`, 500 `#F26A1B`, 600 `#E15A12`, 700 `#B8470A`. Matches the marketing landing page `property-basket-overview.html`.
- Display headings (`h1/h2/h3`) use **Space Grotesk**; body text stays Plus Jakarta Sans (both set in `app.css`)
- Ink scale: `ink-50` … `ink-900` (grays)
- `success` = `#10B981`, `warning` = `#F59E0B`, `danger` = `#EF4444`
- Always use `shadow-soft` on cards, `shadow-lift` on hover
- Money helper pattern: `fmtMoney(n)` — `>= 1m` → `R X.Xm`, `>= 1k` → `R Xk`

---

## Paystack Integration

`App\Services\PaystackService` is dual-mode:

- **Stub** — default when `PAYSTACK_SECRET_KEY` is empty. Returns deterministic fake identifiers so the platform demos end-to-end without network access. `verifyTransaction` marks the matching `RentPayment` paid instantly.
- **Live** — set `PAYSTACK_SECRET_KEY=sk_test_xxx` (or `sk_live_xxx`) and `PAYSTACK_STUB=false` in `.env`. All methods call the real `https://api.paystack.co` REST API via Laravel's `Http` facade.

`isStub()` returns the current mode. Service auto-detects but you can force either via env.

### Rent payment flow

1. Tenant clicks "Pay now" on `/tenant/payments`
2. `POST /tenant/payments/pay` → `PaystackController::initialize` → `PaystackService::initializePayment()` returns Paystack `authorization_url`
3. Browser redirected to Paystack hosted checkout (or in stub mode, straight to the callback URL with `?stub=1`)
4. After payment, Paystack redirects to `GET /payments/paystack/callback?reference=…`
5. Callback verifies the reference; on success marks `RentPayment.status=paid` + fires `RentPaymentReceived` notification (which attaches the PDF receipt)
6. User lands back on `/tenant/payments` with a flash banner

### Webhook (server-to-server)

`POST /webhooks/paystack` — Paystack signs with HMAC SHA512 in `X-Paystack-Signature`. `verifyWebhook()` checks against `PAYSTACK_SECRET_KEY`. CSRF excluded in `bootstrap/app.php`. Handles `charge.success`, `transfer.success`, `transfer.failed/reversed`.

### Commission payouts

`Agency\CommissionController::runPayout` → `PaystackService::runPayoutBatch(batch)` → POST `/transfer/bulk` in live mode. Each agent's `paystack_recipient_code` must be set first via `createTransferRecipient(user, ['account_number'=>..., 'bank_code'=>...])`.

### Conventions

- Money on Paystack API is **integer kobo** (× 100). Service handles conversion.
- Currency hard-coded to `ZAR`.
- Channel mapping: `card` → `paystack_card`; `bank`/`bank_transfer`/`ussd` → `paystack_eft`.
- Failed verify keeps `RentPayment.status=pending` so the tenant can retry.

### Tests

Use Laravel's `Http::fake()` to mock Paystack:
```php
config(['services.paystack.secret_key' => 'sk_test_X', 'services.paystack.stub' => false]);
Http::fake([
    'api.paystack.co/transaction/initialize' => Http::response([
        'status' => true,
        'data'   => ['authorization_url' => '...', 'access_code' => 'a', 'reference' => 'R'],
    ], 200),
]);
```
See `tests/Feature/PaystackIntegrationTest.php` for stub-mode, live-mode, webhook-signature, and bulk-transfer examples.

---

## Email Notifications

All notifications live in `app/Notifications/`. Each extends Laravel's `Notification`, implements `via()` (typically `['mail', 'database']`) and `toMail()` (returns a `MailMessage`).

| Notification | Triggered from | Recipient(s) |
|---|---|---|
| `WelcomeUser` | `Auth\RegisterController::store`, `Auth\InvitationController::accept` | New user (role-specific body) |
| `UserInvited` | `Agency\AgentsController::invite` | Anonymous, routed by email |
| `InquiryReceived` | `InquiryService::createFromWebsite` | Assigned agent |
| `RentPaymentReceived` | *(not wired yet — call from wherever rent gets marked paid)* | Tenant — PDF receipt attached |
| `CommissionApproved` | `Agency\CommissionController::approve` | Each affected agent |
| `CommissionPaid` | `Agency\CommissionController::runPayout` | Each agent in the batch |
| `MaintenanceRequestSubmitted` | `Tenant\MaintenanceController::store` | Lease's agent + landlord |
| `MaintenanceJobAccepted` | `Contractor\JobsController::start` | Tenant |
| `MaintenanceJobCompleted` | `Contractor\JobsController::complete` | Tenant + agent + landlord |
| `MaintenanceInvoicePaid` | *(not wired — call when invoice is marked paid)* | Contractor |
| `InspectionCompleted` | *(not wired — call when both signatures captured + status=completed)* | Tenant + agent/landlord — PDF report attached |

Default driver is `MAIL_MAILER=log` so rendered HTML lands in `storage/logs/laravel.log` for dev/test. Swap to `smtp`/`ses`/`mailgun` in `.env` for production.

The default Laravel notification template is themed via `resources/views/vendor/mail/` (purple action buttons, "🏡 Property Basket" header pill, brand from-name).

To attach a PDF to a `MailMessage`:
```php
$pdfBinary = app(PdfService::class)->rentReceipt($payment, download: true)->getContent();
$message->attachData($pdfBinary, "filename.pdf", ['mime' => 'application/pdf']);
```

`Notification::route('mail', $email)->notify(new X(...))` sends to an anonymous address (useful for invitations to people without a User row).

In tests, prepend `Notification::fake();` then assert with `Notification::assertSentTo($user, X::class)` or `Notification::assertSentOnDemand(X::class, $closure)`.

---

## PDF Generation

Uses `barryvdh/laravel-dompdf` (pure PHP, no external binaries). The shared `App\Services\PdfService` exposes four methods, each loads a Blade template from `resources/views/pdfs/` wrapped in the `<x-pdf-layout>` anonymous component (`resources/views/components/pdf-layout.blade.php`).

| Method | Template | Endpoint |
|--------|----------|----------|
| `rentReceipt(RentPayment)` | `pdfs.rent-receipt` | `GET /tenant/payments/{payment}/receipt.pdf` |
| `maintenanceInvoice(MaintenanceInvoice)` | `pdfs.maintenance-invoice` | `GET /contractor/invoices/{invoice}/pdf` |
| `leaseAgreement(Lease)` | `pdfs.lease-agreement` | `GET /tenant/lease/agreement.pdf` |
| `inspectionReport(Inspection)` | `pdfs.inspection-report` | `GET /agent/inspections/{inspection}/pdf` |

All return `application/pdf` inline. Append `?download=1` to force a download.

Per-role guards in each controller: tenant only sees own lease/payments; contractor only sees own invoices; agent only sees inspections for their agency.

The shared layout sets A4 + 28mm margins, a header with the Property Basket brand line + doc metadata, a footer with page numbers + generation timestamp + POPIA notice. Uses `DejaVu Sans` (built into dompdf, supports Unicode/R rand symbol).

To add a new PDF: write `views/pdfs/x.blade.php` using `<x-pdf-layout :title="..." :docMeta="...">...</x-pdf-layout>`, add a method to `PdfService`, expose a controller endpoint, wire the UI link.

> **DB portability heads-up:** ORDER BY in controllers must avoid MySQL's `FIELD()` because the test suite runs on SQLite. Use `CASE WHEN ... THEN 1 WHEN ... THEN 2 ELSE 99 END` instead. Several controllers were patched during the PDF work; remaining `FIELD()` calls should be migrated when touched.

---

## Error Handling

Three layers — all are always-on once mounted.

1. **`<ErrorBoundary variant="global">`** wraps the root `<App />` in `app.tsx`. Any uncaught React error in any page renders a clean "Something went wrong" page with **Reload** and **Go home** buttons. Stack trace logs to console.

2. **`<NetworkErrorToast />`** mounts once near the root. Listens to `router.on('error')` (network failures), `router.on('exception')` (5xx responses), and `router.on('invalid')` (rejected requests). Pops a dismissable bottom-right toast. Auto-dismisses after 6 seconds. Validation errors are explicitly ignored (forms already render those inline).

3. **`<ErrorBoundary variant="section" label="...">`** — drop around risky widgets inside a page so a broken chart/table doesn't take down the whole dashboard. Renders a compact red card with a "Try again" button:

```tsx
import ErrorBoundary from '@/Components/ErrorBoundary';

<ErrorBoundary variant="section" label="earnings chart">
    <Chart data={trend} />
</ErrorBoundary>
```

Currently applied to: Admin Overview growth chart, Contractor Finance earnings chart. Extend to any other widget when needed — particularly charts and anything that crunches dynamic data shapes.

## Loading States

Three layers, in order of "always available" → "where you need it":

1. **Inertia progress bar** — top-of-page purple bar appears automatically during any navigation. Configured in `app.tsx`. Nothing to opt into.

2. **`useInertiaLoading()` hook** — returns `true` while a navigation/partial-reload is in flight. Wrap any container in `opacity-50 pointer-events-none transition-opacity` while loading is true. Used on filter-driven pages (Transactions, Users, Quotes, Invoices).

3. **`<Spinner />` component** (from `@/Components/Skeleton`) — small inline spinner for button-internal loading. Pair with a local `useState` for the action's in-flight flag. Used on Messages Send, Commission Approve, Run Payout.

For initial-render skeletons (rarely needed since Inertia ships data with the page), use `<Skeleton.KpiCard />`, `<Skeleton.ListItem />`, `<Skeleton.TableRows columns={5} rows={6} />`, etc.

```tsx
// Typical filter-page pattern
import { useInertiaLoading } from '@/Hooks/useInertiaLoading';

const loading = useInertiaLoading();
<div className={loading ? 'opacity-50 pointer-events-none transition-opacity' : ''}>
    <table>...</table>
</div>
```

```tsx
// Typical action-button pattern
import { Spinner } from '@/Components/Skeleton';

const [sending, setSending] = useState(false);

function send() {
    setSending(true);
    router.post(url, data, { onFinish: () => setSending(false) });
}

<button disabled={sending} className="... min-w-[88px] justify-center">
    {sending ? <><Spinner size={14} />Sending…</> : <>Send</>}
</button>
```

## Mobile Layout Pattern

All 7 dashboard layouts (`Admin/Agency/Agent/Contractor/Landlord/Tenant/Public`) use the same responsive pattern:

- **Sidebar** — `fixed lg:static` slide-in drawer below 1024px, controlled by `useState(navOpen)` + tap-backdrop dismiss
- **Header** — hamburger button (`lg:hidden`) toggles drawer
- **Search bar** — hidden below `md:` (768px)
- **Breadcrumb** — section label hides below `sm:` (640px), only crumb shows
- **Spacer div** — `flex-1 md:hidden` pushes notifications icon to the right when search is hidden

When adding a new dashboard layout, copy this pattern from `AdminLayout.tsx` (lines 123-203).

## Feature Test Suite

42 feature tests in `tests/Feature/` covering auth, inquiry allocation, commission calc. Uses SQLite `:memory:` so it's safe to run any time:

```bash
./vendor/bin/phpunit tests/Feature/             # all 42
./vendor/bin/phpunit tests/Feature/AuthTest.php # 19 auth tests
./vendor/bin/phpunit --testdox                  # human-readable list
```

`RolesAndPermissionsSeeder` is auto-run in each test's `setUp()` so Spatie role assignments work.

## Common Commands

```bash
# Start dev
npm run dev

# Build (check for TS errors)
npm run build

# Fresh seed (wipes DB)
php artisan migrate:fresh --seed

# Re-run a single seeder
php artisan db:seed --class=Phase4DemoSeeder

# Check routes
php artisan route:list --path=agent
php artisan route:list --path=agency

# Tinker
php artisan tinker
```

---

## Production Deployment

The full deployment runbook lives in `DEPLOYMENT.md` (root of repo). It covers three paths in increasing manual-ops order: **Laravel Forge**, **Ploi**, and **manual Ubuntu 24.04 VPS**. Includes Nginx config, Supervisor queue worker setup, Certbot SSL, backups, rollback, and a post-deploy verification checklist.

Production config template: `.env.production.example` — copy to `.env` on the server, fill in real values. Key prod differences from dev:
- `APP_ENV=production`, `APP_DEBUG=false`, force HTTPS
- `CACHE_STORE`, `SESSION_DRIVER`, `QUEUE_CONNECTION` all `redis`
- `FILESYSTEM_DISK=s3`
- `MAIL_MAILER=resend` (or `smtp`/`ses`/`mailgun`)
- `PAYSTACK_STUB=false` + real keys
- Hardened session cookies (`SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`)

Zero-downtime deploys: `deploy.sh` in the repo root. Pulls latest, installs deps, builds assets, migrates, re-caches, restarts queue + FPM. Use on manual-VPS hosts. Forge/Ploi users paste the inner commands into their host's deploy-script panel.

**Hostinger (current hosting)**: one git branch per site (`careline`, `manage` = staging, `prod` = propertybasket.co.za), each deployed by its own `deploy-hostinger*.sh` from a codeload zip of the branch. These scripts copy code, the committed `public/build` bundle and migrations, but **do not run composer**. When `composer.json` gains a package, first copy `composer.json` + `composer.lock` into the site's app directory on the server and run `composer install --no-interaction --optimize-autoloader` there, *then* deploy; otherwise the new code fatals on a missing class (this happened with Sanctum for the mobile API). Prod has prod-only commits, so promote by merging `manage` into `prod` and rebuilding `public/build`, never by resetting.

PDF-attaching notifications (`RentPaymentReceived`, `InspectionCompleted`) `implements ShouldQueue` so they don't block HTTP requests — requires a queue worker running in production. See DEPLOYMENT.md §4.7 for Supervisor config.

## FFC / EAAB Compliance Gating (two layers)

South African real-estate agents need a valid PPRA "Fidelity Fund Certificate" (FFC). The platform enforces it server-side with middleware aliases registered in `bootstrap/app.php`.

| Middleware | Alias | Blocks |
|---|---|---|
| `EnsureValidFfc` | `ffc` | All write routes under `/agent` when the logged-in agent's `agency_agents.ffc_certificate_path` is missing or `ffc_expires_at` has passed. |
| `EnsureValidAgencyFfc` | `agency_ffc` | Listing-create / publish / Invite-Tenant routes under `/agent` AND `/agency` when the agency's FFC is missing/expired. |

Both middlewares return a 422 redirect-back with a flash error when they trip, so direct POSTs are also rejected.

`HandleInertiaRequests` shares `ffc` and `agency_ffc` objects to every page (`{ valid, expires_at, days_remaining }`) so layouts can show a top-of-page warning banner. See `AgentLayout.tsx` + `AgencyLayout.tsx`.

`SendFfcReminders` console command (`php artisan ffc:remind`, scheduled daily 08:00) sends `FfcExpiring` + `AgencyFfcExpiring` 30 days before expiry. Idempotent via `*_reminder_sent_at` columns so it can run multiple times.

Files: `app/Http/Middleware/EnsureValidFfc.php`, `EnsureValidAgencyFfc.php`, `app/Http/Controllers/Agent/FfcController.php`, `Agency/EaabController.php`, `app/Console/Commands/SendFfcReminders.php`, `app/Notifications/FfcExpiring.php`, `AgencyFfcExpiring.php`.

---

## Contractor Quote-First Workflow

Contractors cannot schedule a job until the agency has approved their quote.

1. Contractor sees job on `/contractor/requests` (assigned or marketplace). Stage chip shows `marketplace` → `needs_quote` → `awaiting_approval` → `quote_accepted` (or `quote_rejected`).
2. **View & quote** → `<RequestDetailsModal>` opens with photo lightbox + embedded line-item quote form.
3. Quote POSTed → status flips to `awaiting_approval`.
4. Agency reviews on `/agency/maintenance/quotes`. Accept rejects competing quotes on the same job. Reject leaves the job re-quotable.
5. Once accepted, the contractor sees **View & schedule**. Server enforces this via 422 in `Contractor\RequestsController::accept` when no accepted quote exists.
6. After completing the job, contractor opens `<NewInvoiceModal>` from `/contractor/invoices`. Picking a quoted job **locks** the quoted lines and exposes a separate "+ Add deviation" section for adjustments.

Server normalisation: `Contractor\InvoicesController::normaliseQuoteLines()` translates older seed shape (`desc`/`unit`) → modern (`label`/`unit_price`) and scales line totals when raw math drifts from the recorded subtotal.

Key files:
- Controllers: `Contractor/QuotesController.php`, `Contractor/InvoicesController.php`, `Contractor/RequestsController.php`, `Agency/QuotesController.php`.
- Pages: `Contractor/Requests.tsx`, `Contractor/Quotes.tsx`, `Contractor/Invoices.tsx`, `Agency/MaintenanceQuotes.tsx`.
- Components: `RequestDetailsModal.tsx`, `NewQuoteModal.tsx`, `NewInvoiceModal.tsx`.

---

## DB-Driven Platform Plans

`platform_plans` table is the single source of truth for subscription pricing.

- Admin edits inline on `/admin/subscriptions` via `<PlanEditor>` → `Admin\SubscriptionsController::update($key)`.
- Agencies see the same numbers on `/agency/billing` (controller: `Agency\BillingController`).
- `App\Support\PlatformPlans` reads from DB with the hard-coded PHP constants as fallback if the table is empty.
- `App\Models\PlatformPlan` is a normal Eloquent model.

---

## Agency Websites (generated sites linked to the dashboards)

Every agency can publish a branded website from `/agency/website`, served on `{subdomain}.propertybasket.co.za` and optionally its own domain. **Listings are never copied**: the site reads the shared `listings` table through `Listing::publiclyVisible()` (status `available`), the same scope the main portal uses. So marking a listing **sold** (`markSold`) or **rented** (`markLeased` / `inviteTenant`) removes it from the portal *and* the agency site on the next page load; `reactivate` brings it back on both. Always use `publiclyVisible()` for any public listing query.

- **Routing**: `routes/sites.php` is `require`d at the top of `web.php` (must stay first). It is a `Route::domain('{site_host}')` group whose regex excludes `config('sites.main_hosts')`; `ResolveAgencySite` maps host → `AgencyWebsite` (subdomain, or `custom_domain` once `domain_status=live`), 404s unknown/unpublished hosts and suspended agencies, and shares the `site` prop. A catch-all 404s every other platform path (login, dashboards) on agency hosts. Drafts preview with `?preview={ResolveAgencySite::previewToken()}`.
- **Config**: `config/sites.php`, env `SITES_BASE_DOMAIN`, `SITES_MAIN_HOSTS`, `SITES_SCHEME`, `SITES_PORT`, `SITES_CNAME_TARGET`, `SITES_SERVER_IP`. Locally `http://sandton-realty.localhost:8002` works with no DNS (`*.localhost` resolves to 127.0.0.1); `php -S` 404s `/sitemap.xml` (dotted path); use `/index.php/sitemap.xml` locally.
- **Data**: `agency_websites` (one per agency; template `portal|showcase|minimal`, colours, hero, about, socials, SEO, GA id, `domain_status none|pending|verified|live`). `agency_agents.public_slug/bio/show_on_website` drive `/agents/{slug}`. `inquiries.agency_website_id` attributes site leads. The relation is `Agency::agencyWebsite()`, because `agencies.website` is an existing URL column.
- **Leads**: listing enquiries and tours go through `InquiryService` with `source='website'`; an enquiry from an agent's page goes to that agent (`preferred_agent_id`). `/contact` (general, sell or let valuation) calls `InquiryService::createAgencyEnquiry()` with no listing, round-robin.
- **Front end**: `Layouts/SiteLayout.tsx` re-points `--color-brand-*` to the agency colour and sets `data-site-template` (app.css scopes the per-template heading font, because the global `h1,h2,h3` rule is unlayered). The pages live in `Pages/Site/*` and the components in `Components/Site/*` (PropertyCard, AgentCard). Templates: **portal** (default), with its layout modelled on the Houzez demo01 theme: Roboto light headings, a solid header and footer in the agency's secondary colour, a photo hero with a tabbed (All / For sale / To rent) search bar of labelled selects, centred section titles, cards with the price over the photo, property-type and area image tiles, a "why us" band with an enquiry form, and agent cards. **showcase** has its layout modelled on Houzez demo47: bold Plus Jakarta headings with `*starred*` words highlighted in the brand colour, a white header with centred uppercase nav, a light photo hero with a tabbed search card, a feature strip, handpicked cards, an about split with a stat card, a navy stats bar, lifestyle (property-type) cards, a "why us" card, top locations and a rounded CTA band. Its footer lists types and areas with live counts, via the `site.directory` shared prop, which is only computed for showcase; the tile queries live on `AgencyWebsite::typeTiles()/areaTiles()`. The home page dispatches to `Components/Site/ShowcaseHome.tsx`. **minimal** is text-led, white and square. (The earlier editorial and modern templates were removed; unknown values render as portal.) There is deliberately **no "recently sold" section**, because sold listings must not appear.
- **Custom domains on Hostinger** are semi-manual. The agency saves a domain (`pending`), points a CNAME at `SITES_CNAME_TARGET`, and clicks Verify (`dns_get_record`), which sets `verified`. A super admin then adds the domain in hPanel as a parked domain on `public_html/prod`, issues SSL, and clicks **Mark live** on `/admin/websites`. The wildcard `*.propertybasket.co.za` subdomain and SSL must also point at `prod`.
- **Section images**: Website → Images lets the owner replace every site photo. The slots are `hero` (the `hero_image` column), `about` and `cta` (Showcase), `why` (Portal), and per-tile `type`/`area` overrides keyed by property type or suburb. They are stored in the `agency_websites.images` JSON (`{about, cta, why, types:{…}, areas:{…}}`) through `POST /agency/website/images` and `/images/remove`. An empty slot falls back to an automatic photo (the hero, or a listing photo). Helpers: `AgencyWebsite::customImage()`, `sectionImages()`; `typeTiles()/areaTiles()` return `image`, `auto_image` and `custom`. Replacing or resetting a slot deletes the old file.
- **Uploads (hero, logo) 404 locally?** `public/storage` is gitignored, so each fresh checkout needs `php artisan storage:link` once. The Hostinger deploy scripts recreate the link with `ln -s` on every deploy.
- Demo: `WebsiteDemoSeeder` publishes Sandton Realty (`sandton-realty`). Tests: `tests/Feature/AgencySiteTest.php` (15). It uses absolute `http://localhost/...` URLs for main-host requests, because the test URL generator otherwise reuses the previous request's host.

## Shared NotificationBell

`resources/js/Components/NotificationBell.tsx` is the single source. It is rendered by the shared header in `Components/Dashboard/Shell.tsx`, and all six dashboard layouts (`Admin`, `Agency`, `Agent`, `Contractor`, `Landlord`, `Tenant`) render `<Shell>`, so every signed-in role has the bell. Don't mount it again in a layout.

- Reads `notifications` shared prop (formatted via `HandleInertiaRequests::formatNotification()`, now public so web push can reuse it).
- Re-checks every 15 s (`usePoll`, partial reload of `notifications` only).
- Red dot only when `unread_count > 0`.
- Click → dropdown lists the 10 most recent. Each item POSTs to `NotificationsController::markRead`; "Mark all read" POSTs to `markAllRead`.
- Shared prop shape: `notifications: { recent: NotificationItem[], unread_count: N }`.
- The dropdown ends with `<PushToggle>` ("Alerts on this device" + Send test), so every role can switch web push on.

### Web push (alerts while the site is closed)

- Every notification stored with the `database` channel (i.e. everything that rings the bell) is also pushed to the user's devices: a `NotificationSent` listener in `AppServiceProvider` formats it with `formatNotification()` and calls `App\Services\WebPush\WebPush::toUser()` after the response.
- `WebPush` implements VAPID (RFC 8292) + aes128gcm encryption (RFC 8291) with plain openssl, no composer package. Keys come from `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`, else are generated once into `storage/app/webpush-vapid.json`. 404/410 from the push service deletes the subscription. On Windows PHP, key generation needs `openssl.cnf`; `WebPush::newKey()` finds it in `php/extras/ssl`.
- `push_subscriptions` table (one row per browser, unique `endpoint_hash`). `PushController`: `GET push/key`, `POST/DELETE push/subscriptions`, `POST push/test`, plus public `GET /manifest.webmanifest` and `GET /sw.js` (Blade view `pwa/sw.blade.php`, served with `Service-Worker-Allowed: /`). Icons in `public/images/pwa/`.
- Signing out deletes that device's subscription (`Logout` listener + `push_endpoint_hash` in the session); `resyncPush()` re-links it on the next sign-in if the user had alerts on there.
- Front end: `resources/js/lib/push.ts`, `Components/PushNotifications.tsx` (`PushPrompt` mounted in `app.tsx`, `PushToggle` in the bell). iPhone/iPad only support it from a Home Screen install. Tests: `tests/Feature/WebPushTest.php`.

---

## Listing Import (from another CRM)

Agency → Listings & Leads → **Import listings** (`/agency/listings/import`) brings stock over from Entegral, Prop Data, PropCtrl or any spreadsheet export, with no partnership needed.

- **Browser side** (`resources/js/lib/listingImport.ts`, page `Pages/Agency/ListingImport.tsx`): SheetJS (vendored, lazy-loaded) reads xlsx/xls/csv; `guessMapping()` finds the header row and guesses columns from header synonyms (editable); rows post in batches of 50. The optional photos ZIP is opened with SheetJS's `CFB` reader; photos match a listing when a folder or the file name equals its reference (`ENT-101/1.jpg`, `ENT-101_1.jpg`, `ENT-101 (2).jpg`), are resized to 1600 px and uploaded one per request. A CSV template downloads from the page.
- **Server** (`Agency\ListingImportController`, `App\Services\ListingImport\ListingImporter`): cleans values (`R 1 250 000`, To Let, Sectional title, KZN…), matches agents by email (else the chosen default agent, which must belong to the agency), and creates or updates by `listings.external_ref` (else address + type), so re-importing never duplicates. New on-market rows become `draft` (or `available` with "Publish straight away"); CRM sold/let/withdrawn rows keep `sold`/`leased`/`archived`. Imported drafts are listed on the page to publish or delete. Routes sit behind `agency_ffc`.
- **Photo links** in the export go to `listings.pending_photo_urls`; `listings:fetch-photos` (every minute, 30 per run) downloads them via `ListingPhotoStore`, which only accepts images ≤ 10 MB from public hosts and re-checks every redirect (no private/metadata addresses).
- Columns added: `external_ref`, `import_source`, `imported_at`, `pending_photo_urls`. Seller contact details are deliberately not imported (POPIA). Tests: `tests/Feature/ListingImportTest.php`.

---

## WhatsApp CRM (Meta Cloud API)

Each agent sends and receives WhatsApp from **their own WhatsApp Business number** through Meta's Cloud API (Agent → CRM → WhatsApp). Agencies see a per-agent summary in their CRM; archived numbers are excluded there.

- **Backend**: `app/Services/WhatsApp/` — `CloudApi` (Graph calls, incl. `exchangeCode()`, `requestSync()`), `WhatsAppService` (connect, refresh, campaigns, `archive()`), `WebhookHandler` (messages, statuses, STOP/START opt-outs, quality and template updates, coexistence `smb_message_echoes` + `history`), `TemplateParser`, `SendSchedule` (legal sending hours: weekdays 08:00–20:00, Saturday 09:00–13:00, no Sundays/public holidays, SAST). Models `WhatsAppAccount`, `WaMessage`, `WaTemplate`, `WaCampaign`, `WaCatalogue`. Controller `Agent\WhatsAppController`; config `config/whatsapp.php`.
- **Campaigns** go out from the queue-less `whatsapp:dispatch` command (scheduled every minute, also nudged on requests). Sending pauses automatically when the number's quality is RED/FLAGGED or the number is archived. One message per owner per `WHATSAPP_FREQUENCY_DAYS`.
- **24-hour rule**: free-form replies only within 24 h of the owner's last message; after that only an approved template (`POST crm/whatsapp/chat/template`, `Components/Crm/WaTemplateSend.tsx`, pre-filled from the last campaign's variable map). **Catalogues** (PDF/image brochures uploaded once, `wa_catalogues`) can be sent from any open chat.
- **UI** is WhatsApp Web-style: `Components/Crm/WaShell.tsx` (icon rail: Chats, Campaigns, Catalogues, Meta templates, Sending hours, Connection; `ChatList`), pages `Pages/Agent/Crm/WhatsApp.tsx` (`?section=`), `WhatsAppChat.tsx`, `WhatsAppCampaign*.tsx`.
- **Connecting a number**, two ways:
  - *Manual*: the agent pastes WABA id, phone number id, token and app secret; each account gets its own webhook URL `/webhooks/whatsapp/{webhook_key}`.
  - *Connect with Facebook* (Embedded Signup, `Components/Crm/WaEmbeddedSignup.tsx` → `POST crm/whatsapp/embedded`): "I use the WhatsApp Business app" (QR, coexistence: the phone app keeps working and recent chats sync) or "A new number". Shown only when `WHATSAPP_APP_ID`, `WHATSAPP_APP_SECRET` and `WHATSAPP_ES_CONFIG_ID` are set (manage has them; prod not yet). The page's domain must be in the Meta app's JS SDK allowed domains. Platform webhook `/webhooks/whatsapp/platform` (verify token `WHATSAPP_VERIFY_TOKEN`) routes entries by WABA, only to accounts signed with the platform app secret.
- **Several numbers per agent**: connecting a different number sets the old account to `status=archived`. Its chats stay in Chats (labelled, number filter, lock icon), open read-only, and late replies to it are still saved. `account()` always returns the live number; `?account=` picks a chat's number.
- **Meta status (Nov 2026)**: app "Property Basket CRM" (1736151707455174) is an Independent Tech Provider; App Review for advanced `whatsapp_business_messaging` / `whatsapp_business_management` was submitted 26 Nov 2026. Until it is approved, Embedded Signup shows "can't onboard customers"; use manual setup.
- Tests: `tests/Feature/WhatsAppTest.php` (uses `Http::fake()` for the Graph API).

---

## Trust Account, Banking, Debit Orders

- **Agency trust account** — `agencies` table has `trust_account_holder`, `trust_account_type`, `trust_account_auditor`, `trust_practice_number`, `trust_account_verified_at`. Set via `/agency/trust-account`. Required by Section 54 PPA.
- **Property Owners & mandates** — owners who gave the agency a mandate to market or manage their property: `managed_landlords` (no login; contact + banking). Distinct from self-service **Landlords** (`landlords` table, User accounts, own dashboard). Lease documents still say "Landlord" (legal term).
  - **Captured by the agent** in step 7 of `ListingForm` ("Property Owner & Mandate", shown when the page passes `owners`; agent + agency create/edit, not landlords): existing or new owner, sole (exclusive)/open, mandate type (defaults sale / rental_management from the listing type), start, expiry, signed mandate upload. `App\Services\Agency\OwnerMandateCapture` (rules: required on website create, optional on edit and for `/api/*`). Stored in `listing_mandates` (one per listing; `ListingMandate::status()` active|expiring ≤30d|expired). The document is on the **private** `local` disk, served only by `MandatesController@document` (`/mandates/{id}/document`) after `ListingMandate::visibleTo()` (agency owner / agency_admin, or the listing's agent / capturer). Never part of the public listing.
  - **Agency → Property Owners** (`/agency/landlords`, `Agency\LandlordsController`, page `Agency/Landlords.tsx`): owners with their mandates (`Components/OwnerMandates.tsx`, edit + upload via `POST /mandates/{id}`), expiry banner, rent splits and payout batch. **Only the agency sets the owner/agency/agent split**: a captured rental has a null split, shows SET SPLIT, and is excluded from totals and `runMonthlyPayout` until set (via `link-property`).
  - **Agent → Property Owners** (`/agent/owners`, `Agent\OwnersController`, page `Agent/Owners.tsx`): owners of the agent's listings and their mandates; no split.
- **Property Owner portal** (`/owner`, role `owner`, `owner_portal` middleware = role owner + a `managed_landlords.user_id` link). Access only by invitation: `POST /owners/{managedLandlord}/invite` (`InviteOwnerController`: the owner's agent — an agent with a mandate from them — or the agency admin); `InvitationController::accept` links the login to the owner record (an existing account keeps its main role and gains `owner`). `Owner\OwnerPortalController` + `Owner\MessagesController`, pages `Pages/Owner/*`, layout `Layouts/OwnerLayout.tsx`, helpers `Components/Owner/shared.tsx`.
  - **Income** (`App\Services\Owner\OwnerPortal::year()`): gross rent (payout runs) − agency commission (agency + agent share) − maintenance (paid invoices) − own expenses (`owner_expenses`, receipts on the private disk) = net; statements via `PdfService::ownerStatement()` (`/owner/statements/{YYYY-MM|YYYY}.pdf`).
  - **Maintenance approval** (`App\Services\Owner\OwnerApprovals`): when the property's owner has a portal login, the agency can't accept a quote until the owner approves it (agency clicks *Send to owner* → owner approves/declines with a reason). Exceptions: `urgency=emergency`, or total ≤ the owner's `approval_limit` (set by the owner); the owner is told afterwards. Columns on `maintenance_quotes`: `owner_status/owner_sent_at/owner_decided_at/owner_comment`.
  - **Banking protection**: an owner's bank change needs their password + a bank confirmation letter, sets `bank_changed_at` and clears `bank_verified_at`; the agency is alerted, sees the letter and clicks *Mark verified*; `runMonthlyPayout` holds payouts (status pending) while `bankAwaitingVerification()`. Changes the agency makes itself count as verified.
  - Notices: one class, `App\Notifications\OwnerPortalNotice` (title/body/href/tone; mail + bell). The owner can open their signed mandate (`ListingMandate::viewableBy`) but not edit it. Tests: `tests/Feature/OwnerPortalTest.php`.
- **Agency routes are admin-only**: `/agency/*` has the `agency_admin` middleware (`EnsureAgencyAdmin`: agency owner or `agency_admin` role, else 403). `ResolvesAgency` also matches an agency's agents, so without it agents could act on agency URLs.
- **Landlord banking** — `landlords` table extended with bank fields. `Landlord::hasBankingDetails()` gates downstream payout flows.
- **Tenant debit orders** — `debit_orders` table (mandate + status). `<DebitOrderModal>` posts to `Tenant\DebitOrderController`.
- **Agency private contractors** — `contractors.created_by_agency_id` lets an agency keep a private roster, filtered against the marketplace on `/agency/contractors`.

---

## Inertia Shared Props

Set in `app/Http/Middleware/HandleInertiaRequests.php` — available to every page:

| Prop | Shape | Use |
|---|---|---|
| `auth.user` | user record + roles | identity |
| `ffc` | `{ valid, expires_at, days_remaining }` or null | agent FFC banner |
| `agency_ffc` | same shape | agency FFC banner |
| `notifications` | `{ recent: NotificationItem[], unread_count: number }` | `<NotificationBell>` (every dashboard) |
| `unread_messages` | int | sidebar badge |
| `flash` | `{ success, error }` | toast/banner |

---

## Mobile API (/api/v1) + Agent App (mobile/)

Built on branch `android-agent-app`. The app is for the **agent** role (tenant screens from an earlier draft are still present but not maintained).

### API

- `routes/api.php` (registered as `api:` in `bootstrap/app.php`). **Laravel Sanctum** bearer tokens: `POST /api/v1/auth/login` returns `{token, user}`, `logout` revokes the current token, `GET /me`. Protected routes use `['auth:sanctum', 'active.api']` (`EnsureApiUserActive` rejects a suspended user even with a live token). Agent routes also use `EnsureRoleEnabled:agent` + `ffc`, and listing writes `agency_ffc`, exactly like the web. Both FFC middlewares answer API clients with **422 JSON** instead of a redirect.
- **One code path for web and app.** Controllers in `app/Http/Controllers/Api/V1/` are thin wrappers around the web controllers (`Concerns/RendersInertiaJson`):
  - `inertiaJson($request, $web->index($request))`: a GET returns the web page's Inertia props as `{component, data}`. Change a web controller's props and the app gets the same change.
  - `webWrite(fn () => $web->store($request))`: runs the web write (same validation and rules) and turns a `back()->with('error', …)` flash into **422 JSON** with the same wording. Validation errors are already 422 JSON because the request expects JSON.
  - A guard the web expresses with `back()->withErrors()` or by silently returning must be re-checked in the API controller (see `AgentController::updatePassword`, `updateLeadStatus`).
- Controllers: `AuthController`, `PushTokenController`, `AgentController` (dashboard, leads, messages, tenants, maintenance, commission, analytics, FFC, settings, help), `AgentCalendarController`, `AgentListingsController`, `AgentCrmController` (farming + WhatsApp inbox), `AgentInspectionsController`.
- **Uploads go one file per request** from the app: listing gallery photos re-post the listing fields with one photo each; inspection photos use the API-only `POST inspections/{inspection}/rooms/{room}/photos` (own inspection, within 6 hours, max 10 per room). This keeps every request under PHP's `upload_max_filesize` / `post_max_size`.
- **Phone push**: `push_tokens` table, `App\Notifications\Channels\ExpoPushChannel` (sends through `exp.host`, drops `DeviceNotRegistered` tokens, never throws). A notification opts in with `...ExpoPushChannel::for($notifiable)` in `via()` plus `toExpoPush()`. Wired on `ReminderDue` and `InquiryReceived`. This is separate from browser web push (`push_subscriptions`).
- Tests: `tests/Feature/ApiV1*.php` (auth, tabs, calendar, listings, CRM, inspections).

### App

- `mobile/` is an **Expo SDK 57** React Native app in TypeScript. Read `mobile/AGENTS.md` first: the SDK docs are versioned.
- `src/api.ts` (fetch client, token in AsyncStorage, `api.upload` for multipart, `assetUrl()` for site-relative images, `errorText()`), `src/auth.tsx`, `src/push.ts`, `src/photos.ts` (camera/gallery, resized to 1600 px), `src/usePage.ts` (load one API page), `src/navigation.tsx`.
- Navigation: bottom tabs **Dashboard, CRM, Calendar, Listings, More**. CRM and Listings are stacks; More is a stack listing the other ten tabs (`MORE_ITEMS` in `screens/agent/MoreScreen.tsx`, screens mapped in `BUILT` in `navigation.tsx`).
- Shared UI: `components/ui.tsx` (Card, Badge, KpiCard, LoadState, Fab, `useTopPadding`), `components/form.tsx` (Sheet, Field, Segmented, Chips, buttons), `ContactActions`, `ListingPicker`, `DateTimeField` (+ `.web.tsx`, because the native picker has no web build). Theme tokens in `src/theme.ts` mirror `resources/css/app.css`.
- **Deliberately website-only** for now: bank details, FFC certificate upload, WhatsApp account/templates/campaigns, farming import/export and region/suburb/scheme setup, multi-unit rent editing, inspection PDF download.
- API host: `EXPO_PUBLIC_API_URL`; defaults to `http://10.0.2.2:8090` on the Android emulator and `http://127.0.0.1:8090` elsewhere. `mobile/eas.json`: `preview` builds an APK pointed at `manage.propertybasket.co.za`, `production` at `propertybasket.co.za`.
- Local run: serve the API with `php -S 127.0.0.1:8090 -t public`, then `npx expo start --web --port 8083` in `mobile/` (browser preview) or `--android`. Uploaded images need `php artisan storage:link` once per checkout. Push notifications need a real device build (not Expo Go on Android) and an EAS project id (`eas init`).

---

## Demo Data Wrinkle

Some demo users land at `status=pending` after `migrate:fresh --seed` (Lerato the landlord, some tenants). They cannot log in until reactivated. Fix in tinker:

```php
\App\Models\User::where('email', 'lerato@example.test')->update([
    'status' => 'active',
    'password' => bcrypt('password'),
]);
```

TODO: fold this into `DemoDataSeeder` so a fresh seed lands every demo account at `active`.

---

## Mockup Reference

All UI mockups are in `_mockups/` at the project root:
- `property-basket-agent-dashboard.html` — Phase 4 reference
- Additional mockups for future phases will be added here

Always open the relevant mockup HTML file before building a new phase.
