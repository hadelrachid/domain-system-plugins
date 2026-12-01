# DomainCommerce (`v2.8.8`)

> Official **Stable & Certified** extension for the **[Domain-System OS](https://github.com/hadelrachid/domain-system)** ecosystem.

Decoupled e-commerce engine, multi-gateway checkout, and financial settlement core built with **SOLID** architecture and zero external PHP dependencies.

---

## ✨ Key Features (`v2.8.8`)

- **Multi-Gateway Payment Settlement:**
  - **Mercado Pago:** Instant Pix (in-page QR Code & Copy-Paste), Credit Cards up to 12x, Boleto, and Checkout Pro, with live Sandbox/Production credential diagnostics.
  - **PayPal:** Official global checkout integration with enforced SSL peer/host verification (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`).
  - **Stripe:** Official international card & Apple Pay checkout with strict SSL enforcement.
  - **Affiliate Webhooks:** Idempotent webhook processing for Hotmart, Eduzz, Monetizze, and ClickBank.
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
