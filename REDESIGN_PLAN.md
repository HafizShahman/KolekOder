# KolekOder Redesign Plan — Structure, UI & New Features

Created: 2026-11-20 · Covers **KolekOder** (Laravel 12 API) + **kolekoder-fe** (React 19 / Vite / Tailwind 4)
Supersedes nothing — `DEVELOPMENT_PLAN.md` items are folded in (marked *DP*).

---

## 1. Selected features (16)

| Area | Feature | Notes |
|---|---|---|
| Shop | **Barista display (KDS)** | Fullscreen tablet queue, tap to advance status, sound, Reverb live |
| Shop | **Sales analytics** | Revenue day/week/month, best sellers, peak hours, AOV, CSV export |
| Shop | **Sold-out & stock** | 1-tap sold-out per product/variant, optional stock qty + low-stock alert |
| Shop | **Staff accounts & roles** | owner / cashier / barista per shop, order handled-by |
| Loyalty | **Redemption upgrade** *DP* | QR in modal, "View code" recovery, live "code used", card visible at 0 stamps |
| Loyalty | **Promos & tiers** | Double-stamp days, birthday, first-order bonus, Bronze/Silver/Gold |
| Loyalty | **1-tap reorder & receipts** | Reorder favourite/past order, digital receipt page |
| Loyalty | **Push notifications** | PWA web-push: order ready, reward unlocked, promos |
| QR order | **Live order tracking** | Reverb on `orders.{id}` (already broadcast) — kill 30s polling |
| QR order | **Online payment** | FPX / DuitNow via **Billplz** (decided) + pay-at-counter |
| QR order | **Pickup time & table no.** | **Table mode is a per-shop setting** — shop enables tables or not. If on: shop defines tables (QR per table carries table no.), customer can pick/confirm table. If off: takeaway/pickup only |
| QR order | **Smart menu** | Open/closed from `operation_hours`, categories + sticky tabs, search, upsell |
| Admin | **SaaS plans & billing** | Plans w/ feature limits, expiry + grace, reminders, invoice history |
| Admin | **Shop onboarding wizard** | Logo → colours → hours → menu → table setup → printable QR poster |
| Admin | **Platform analytics** | GMV, active/inactive shops, signups, top shops, churn risk |
| Admin | **Audit log & impersonate** | Key actions logged; "view as shop" for support |

---

## 2. Structure redesign

### 2.1 Backend (KolekOder)
Current: fat controllers (`Shop/OrderController` 442 lines, `SettingController` 459), web + api methods mixed, no FormRequests/Resources, legacy Blade + laravel-mix unused by the React FE.

Target:
```
app/
  Domain/                 # business logic, no HTTP
    Orders/   (OrderService, OrderStatus enum, PlaceOrder, AdvanceStatus)
    Loyalty/  (StampService, RedemptionService, PromoEngine, TierService)
    Catalog/  (ProductService, StockService)
    Billing/  (PlanLimits, SubscriptionService, PaymentGateway interface + drivers)
    Analytics/(ShopReport, PlatformReport)
  Http/
    Controllers/Api/{Public,Auth,Shop,Customer,Admin}/   # thin, one resource each
    Requests/            # FormRequest per write endpoint
    Resources/           # JsonResource per model (stable API shape)
    Middleware/ (RoleMiddleware → ShopPermission, EnsureSubscriptionActive, Impersonation)
  Policies/              # Order, Product, Redemption, Staff
  Events/ Listeners/ Notifications/ (WebPush)
  Models/ + Concerns/BelongsToShop (global tenant scope)
routes/api.php → split into routes/api/{public,auth,shop,customer,admin}.php, versioned /api/v1
```
- Remove legacy Blade views, `webpack.mix.js`, `public/js|css`, web routes (keep `/up` + password-reset web link only). *Do after FE confirmed sole client.*
- `OrderStatus` PHP enum (`pending, preparing, ready, completed, cancelled`) — adds **ready** for KDS + "ready for pickup".
- Shop logo: move from LONGBLOB to `storage` disk (faster, cacheable).
- Tests: Feature tests per domain service (orders, loyalty, redemption, billing webhooks).

### 2.2 Data model changes
| Table | Change |
|---|---|
| `shop_staff` (new) | `shop_id, user_id, role(owner/cashier/barista), is_active` — replaces User→Shop 1:1 |
| `orders` | `+ handled_by, table_id null, fulfilment(dine_in/takeaway), pickup_at null, payment_status, payment_method, paid_at` ; status enum + `ready` |
| `shops` | `+ tables_enabled bool, pickup_scheduling_enabled bool, logo_path` |
| `shop_tables` (new) | `shop_id, label, qr_token, is_active` |
| `products` / `product_variants` | `+ is_sold_out, stock_qty null, low_stock_threshold null` ; `+ category_id` |
| `categories` (new) | `shop_id, name, sort_order` |
| `promos` (new) | `shop_id, type(double_stamp/birthday/first_order), rules json, starts_at, ends_at, is_active` |
| `loyalty_tiers` (new) | `shop_id, name, min_lifetime_stamps, perks json` ; customers `+ lifetime_stamps, tier_id` |
| `users` | `+ birthday null` |
| `payments` (new) | `order_id, gateway, ref, amount, status, payload json` |
| `plans` (new) / `shop_subscriptions` | plans w/ `limits json` (staff, products, analytics, payments); subs `+ plan_id, grace_until` |
| `invoices` (new) | `shop_id, subscription_id, amount, status, issued_at, paid_at` |
| `push_subscriptions` (new) | web-push endpoints per user |
| `audit_logs` (new) | `actor_id, impersonator_id null, shop_id, action, subject, before/after json` |

### 2.3 Frontend (kolekoder-fe)
Current: page-per-file, data fetched in `useEffect` (lint errors), one 746 kB bundle, layouts with inline components.

Target (feature-based):
```
src/
  app/        (router.jsx with lazy routes, providers, AuthContext)
  shared/     (ui/ primitives, lib/api, lib/echo, hooks/, styles/)
  features/
    orders/  kds/  menu/  analytics/  stock/  staff/  settings/
    loyalty/ redemption/ promos/ receipts/ notifications/
    public-order/ checkout/ payment/ tables/
    admin-tenants/ admin-billing/ admin-analytics/ onboarding/ audit/
      each: api.js · hooks (useXQuery) · components/ · pages/
```
- **TanStack Query** for server state (fixes `set-state-in-effect`, caching, Reverb → `invalidateQueries`).
- `React.lazy` per route + `manualChunks` (vendor / qr-scanner / charts) *DP*.
- Charts: lightweight (Recharts or uPlot) only in analytics chunk.
- Service worker: existing PWA + web-push handler.

---

## 3. UI redesign

**Decision 2026-11-20: fresh new design (V2 "Deck & Ticket" retired).** Three directions mocked up for selection: A Kopi Pop · B Clean Counter · C Night Roast — canvas: https://claude.ai/artifact/E483PLWQUtcx3dP3wy7Q6o

Previous base (for reference): the V2 **"Deck & Ticket"** direction (`docs/UI_REDESIGN_SPEC_V2.md`) and its guardrails (no edits to HomePage/Navbar/Footer; never redeclare `--primary`/`--primary-foreground`/`--ring`/`--brand-accent`).
- **Deck** (Admin, Shop, KDS): graphite, flat, tabular numerals, dense. *Fix: ShopLayout currently uses `mode-consumer` → `mode-ops`.*
- **Ticket** (Customer, Public QR, Auth): warm cream, soft radii, stamp/ticket motifs, vendor colour.

### Information architecture
**Shop (Dock, ≤5 items):** Orders (Active · KDS · History) · Menu (Products · Categories · Stock) · Customers (List · Redeem · Promos · Tiers) · Insights · Settings (Shop · Hours · Tables · Staff · Payments · Billing)
- KDS = `/shop/kds`, chrome-less fullscreen, 3 columns: New · Preparing · Ready; large cards, swipe/tap to advance, elapsed-time colour (green <5m, amber <10m, red).

**Customer (bottom pill, 4):** Home (stamp cards + promos) · Scan · Orders (reorder, receipts) · Profile (notifications, birthday)

**Public QR:** Menu (open/closed banner, category tabs, search, sold-out greyed) → Cart (upsell) → Checkout (dine-in w/ table *if shop.tables_enabled* / takeaway + pickup time, pay online / at counter) → Live status (stepper + ready alert)

**Admin (Dock):** Overview (platform analytics) · Tenants (detail, impersonate) · Plans & Billing · Audit log · Onboarding (new shop wizard)

### UX rules applied (ui-ux-pro-max)
Touch ≥44px (KDS ≥64px) · contrast 4.5:1 both modes · tabular numbers for prices/timers · skeletons >300ms · status never by colour alone (icon + label) · bottom nav ≤5 · reduced-motion respected · route-level code splitting.

---

## 4. Phases

| Phase | Scope | Depends on |
|---|---|---|
| **0 Foundation** | BE: domain folders, Resources/Requests, enum + `ready`, api route split. FE: feature folders, TanStack Query, lazy routes, ShopLayout → mode-ops, new IA/Dock | — |
| **1 Quick wins (DP)** | Redemption upgrade, live order tracking, smart menu, sold-out toggle | 0 |
| **2 Operations** | KDS, staff accounts & roles, stock qty, tables + pickup time | 0 |
| **3 Loyalty growth** | Promos & tiers, reorder & receipts, push notifications | 1 |
| **4 Money** | Online payment, SaaS plans & billing + limits, invoices | 2 |
| **5 Platform** | Sales analytics, platform analytics, onboarding wizard + QR poster, audit log & impersonate | 2, 4 |

Each phase: migrations → domain service + tests → API → FE feature → QA (lint, build, both modes, 375/768/1024/1440).
