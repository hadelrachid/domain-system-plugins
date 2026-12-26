# DomainCommerce (`v2.11.7`)

> Official **Stable & Certified** extension for the **[Domain-System OS](https://github.com/hadelrachid/domain-system)** ecosystem.

Decoupled e-commerce engine, multi-item cart, unified checkout, and multi-gateway payment settlement built with **SOLID** architecture and zero external dependencies.

---

## ✨ Key Features (`v2.11.7`)

- **Multi-Gateway Payment Settlement:**
  - **Mercado Pago:** Instant Pix (QR Code + Copy-and-Paste), Credit Card, Boleto, Checkout Pro, **1-click Refunds API** with transactional `commerce_refunds` ledger, and HMAC webhook signature validation.
  - **InfinitePay, PayPal & Stripe:** Official PayPal Orders v2, Stripe, and InfinitePay integrations with strict SSL verification.
  - **Affiliate Webhooks:** Idempotent Hotmart, Eduzz, Monetizze, and ClickBank webhooks.
- **Multi-Item Cart & Server-Side Enforcement:**
  - 100% server-side pricing, variant, shipping, and **3-unit max dropship order limit** validation (HTTP 422) plus fail-closed live stock guard before checkout.
- **Merchant Alerts, Fulfillment Reconciler & MCP Tool:**
  - Instant merchant email alerts, atomic fulfillment Outbox/Reconciler, and read-only MCP tool (`commerce_get_order_status`, zero PII).
- **Event-Driven Integration:**
  - Decoupled integration with **DomainDrop** and **Academy LMS** via `payment.approved` and `payment.refunded` events.

---

## 📌 Requirements

- **Domain-System OS (CockPit)** v2.9+ and **PHP 8.2+** (`pdo`, `curl`, `json`, `zip`).

---

## 📄 License

Distributed under the **MIT** license. See [LICENSE](LICENSE).
