# DomainCommerce (`v2.8.18`)

> Official **Stable & Certified** extension for the **[Domain-System OS](https://github.com/hadelrachid/domain-system)** ecosystem.

Decoupled e-commerce engine, multi-gateway checkout, and financial settlement core built with **SOLID** architecture and zero external PHP dependencies.

---

## ✨ Key Features (`v2.8.18`)

- **Multi-Gateway Payment Settlement:**
  - **Mercado Pago:** Instant Pix (in-page QR Code & Copy-Paste), Credit Cards up to 12x, Boleto, and Checkout Pro, with HMAC Webhook Secret (`x-signature`), Production/Sandbox radio selector, and live credential diagnostics.
  - **PayPal:** Official Orders v2 global checkout integration with enforced SSL peer/host verification (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`) and live OAuth2 connection test.
  - **Stripe:** Official international card & Apple Pay checkout with restricted key (`rk_live_`) support and strict SSL enforcement.
  - **Affiliate Webhooks:** Idempotent webhook processing for Hotmart, Eduzz, Monetizze, and ClickBank.
- **📧 Real-Time Merchant Sales Email Alerts:**
  - Instant email alerts to any configured inbox (e.g. Gmail) on every **checkout attempt** (pending Pix/checkout or declined payment) and every **approved sale** (with direct admin order/dispatch links).
  - Built-in SMTP configuration (Hostinger SSL `465`, Gmail STARTTLS `587`, or `.env` fallback) plus a live **Test Send & Receive** button with unique confirmation codes (`TEST-XXXXXX`).
- **Financial Security & SOLID Design:**
  - **100% Server-Side Pricing:** Totals, quantities, and shipping are computed strictly on the backend — tamper-proof against client-side payload manipulation.
  - **Typed & Idempotent Webhooks:** `WebhookController` with typed `CommerceSettingsInterface` injection, amount mismatch protection, duplicate-event idempotency, and disabled-gateway guards.
  - **IDOR & CSRF Hardening:** Strict order-ownership checks (`canAccessOrder`) and constant-time CSRF validation (`hash_equals()`).
- **Event-Driven Ecosystem Bridge:**
  - Decoupled integration with **DomainDrop** (physical/dropshipping orders) and **Academy LMS** (automated student enrollment) via `payment.approved` and `payment.refunded` events.
- **High Performance:**
  - Ultra-lightweight package (~93 KB, pure native PHP 8.2), engineered to preserve **97% Mobile / 94% Desktop** Google PageSpeed scores.

---

## 📌 Requirements

- **Domain-System OS (CockPit)** version 2.9 or higher.
- **PHP 8.2+** with native `pdo`, `curl`, `json`, and `zip` extensions enabled.

---

## 🚀 Installation Guide for Domain-System (CockPit)

1. Download the `commerce.zip` distribution bundle from the [Releases](https://github.com/hadelrachid/domain-system-plugins/releases/latest) page.
2. Log in to your Domain-System administration dashboard (`/admin`).
3. From the main sidebar menu, select **Modules (Plugins)**.
4. Click the **Add New** button at the top of the screen.
5. Choose the downloaded `commerce.zip` file and click **Install Now**.
6. Configure your payment gateway keys under **E-commerce → Settings** (`/admin/commerce/settings`).

---

## ⚙️ Upgrades

When a new stable version is released, your Domain-System CockPit admin board highlights the upgrade and provides one-click atomic installation with SHA-256 verification.

---

## 📄 License

This software is released under the **MIT** License. See the [LICENSE](LICENSE) file for details.
