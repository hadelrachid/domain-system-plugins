# DomainDrop (`v2.24.1`)

> Official **Stable & Certified** extension for the **[Domain-System OS](https://github.com/hadelrachid/domain-system)** ecosystem.

Hybrid **International Dropshipping (Official AliExpress API + Auto Pay) + Own Physical Inventory (`OWN_*`)** engine built with **SOLID** architecture, per-variant pricing, Supplier Health Sentinel, unified +18 Age Gate, Demand Intelligence, and full post-sale fulfillment pipeline.

---

## ✨ Key Features (`v2.24.1`)

- **Hybrid Mode: AliExpress Dropshipping + Own Inventory (`OWN_*`):**
  - Native own-stock product registration (`📦 + Produto Próprio`), atomic stock deduction (`flock` + idempotency), 5-stage manual fulfillment flow (`Paid → Processing → Shipped → In Transit → Delivered`), and automatic AliExpress dispatch blocking for `OWN_*` items.
- **Official AliExpress Integration (OAuth2 + Auto Pay + Tracking):**
  - Hardened OAuth2 refresh (`flock` + 5-min cooldown + `expire_time` normalization), `aliexpress.ds.order.create` + **Auto Pay** with ASCII address/CPF/phone normalization, fail-closed live stock guard, and strict **3-unit max limit** per dropship order.
  - **Unified 6-hour Canonical Cron (`bin/sync_tracking.php`)** syncing AliExpress/Cainiao tracking and draining the transactional notification outbox with atomic claim + `120s` lease recovery.
- **Transactional Email Conveyor & Mobile Customer Account:**
  - 4 independent idempotent emails (*Payment Approved*, *Confirmed / Preparing*, *Shipped with Tracking*, *Delivered*) featuring a Gmail/Outlook-compatible 4-step progress bar and **Dispatch Window & Delivery Countdown** card.
  - Fully responsive `/minha-conta` with stacked mobile cards and expandable 5-stage vertical tracking drawer.
- **Per-Variant Pricing & Supplier Health Sentinel:**
  - Clean price modal with **Per-Variant Pricing** toggle (uniform pricing for apparel, individual Cost / Markup % / Sale table for multi-capacity tech) + 1-click `ID #... 📋` copy badge.
  - Chunked **Supplier Health Sentinel** with live progress bar and decoupled events (`domain_drop.product.unavailable` / `domain_drop.product.available`) that auto-pause/resume linked **DomainBlog** reviews.
- **Unified +18 Age Gate (Lingerie & Sex Shop):**
  - `AdultContentClassifier` with shared +18 modal verification across storefront AJAX switches, `/sexshop`, `/moda-intima?sub=intima`, blurred `+18` catalog cards, and `/produto/{slug}` pages (`<meta name="rating" content="adult">`).
- **Zero Native Browser Dialogs & MCP Tools:**
  - 100% modern system modals / `MessageToast` (zero native `alert()`/`confirm()`).
  - Official read-only/editorial MCP tools (`catalog_*`, `domain_drop_get_tracking`, `domain_drop_get_dispatch_status`).

---

## 📌 Requirements

- **Domain-System OS (CockPit)** v2.9+.
- **PHP 8.2+** (`pdo`, `curl`, `json`, `zip`).
- **DomainCommerce (`v2.11.7+`)** for Pix, Card, PayPal, and Stripe checkout.

---

## 📄 License

Distributed under the **MIT** license. See [LICENSE](LICENSE).
