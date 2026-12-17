# Dropship Sandbox (`v1.1.1`) — Domain-System OS Plugin

> Official isolated staging & Circuit Breaker plugin for **[Domain-System OS](https://github.com/hadelrachid/domain-system)** (`DomainDrop` + `DomainCommerce`).

## ✨ Key Capabilities (`v1.1.1`)
- **Two Explicit Operation Modes:**
  - **`SANDBOX_FULL`:** end-to-end simulation with zero real charges using `SandboxPaymentGateway` via the `commerce.resolve_gateway` hook.
  - **`LIVE_PAYMENT_TEST`:** validates live production payment flows under a strict safety cap (**R$ 5.00**) via `commerce.checkout.before_process`.
- **ON/OFF AliExpress API Circuit Breaker:** intercepts live supplier calls via `domain_drop.resolve_api_client` (`SandboxAliExpressApiClient`) backed by atomic `flock` + temp-file rename persistence (`SandboxGateStorage`).
- **Test Product Lifecycle (`SANDBOX_*`):** strict exclusion from public storefront catalogs and price-sync queues so staging items are never exposed to real shoppers.
- **End-to-End Tracking Simulator:** advances test shipments through every logistics step (`created` → `posted` → `in_transit` → `out_for_delivery` → `delivered`) and triggers real `domain_drop.tracking.updated` events.

## 📄 License
MIT
