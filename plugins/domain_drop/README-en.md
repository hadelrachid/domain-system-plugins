# DomainDrop (`v2.12.3`)

> Official **Stable & Certified** extension for the **[Domain-System OS](https://github.com/hadelrachid/domain-system)** ecosystem.

Hybrid **International Dropshipping (Official AliExpress API) + Own Physical Inventory (`OWN_*`)** engine built on **SOLID** architecture, featuring dynamic pricing, configurable storefront departments, Human vs SEO Bot Demand Intelligence, and Google Merchant Listings compliance.

---

## ✨ Key Features (`v2.12.3`)

- **Hybrid Mode: Dropshipping + Own Physical Inventory (`OWN_*`):**
  - Create own-inventory physical products directly in the admin panel, automatic stock decrement on `payment.approved` with auto-pause at zero, AliExpress API dispatch isolation for `OWN_*`, and visual own-stock badges.
- **Configurable Storefront Departments:**
  - Enable or disable specific categories in settings to immediately update storefront menus and filters.
- **Google Merchant Listings & SEO (`seo v2.9.16`):**
  - Schema.org `Product` with BR CDC 7-day return policy (`FreeReturn`), `OfferShippingDetails`, brand/GTIN/MPN, and strictly real customer reviews.

- **SOLID Architecture & Assembly Line (`ProductAssemblyLine`):**
  - Modular catalog mining and normalization pipeline (`CandidateNormalizationStation`, `CatalogPackagingStation`, `LinkProductScraperService`).
  - Admin controllers decomposed by Single Responsibility Principle (SRP): `DropshipOAuthAdminController`, `DropshipMediaAdminController`, and `DropshipOrderAdminController`, coordinated via a backwards-compatible Façade in `DropshipAdminController`.
- **Official AliExpress Integration (OAuth2 + ISV App):**
  - HMAC-signed OAuth2 state validation, token lifecycle management, live stock/SKU lookup, and strict SSL peer verification (`CURLOPT_SSL_VERIFYPEER => true`).
- **Rich Product Variants & Storefront Experience:**
  - Full support for **Electrical Voltage** variants (`127V`, `220V`, `Bivolt`, etc.), alongside Sizes and Colors.
  - **SEO-Editable Title & Subtitle** optimized for Google Ads & organic search without impacting supplier SKU binding at checkout.
  - **Pre-Checkout Purchase Notices** (e.g., max units per buyer limits).
  - **Markdown Specifications & AliExpress-Style Interactive Tabs:** Support for technical spec tables, included items, and tabbed storefront navigation (*Reviews*, *Details*, *Overview*, *Store*, and *You may also like*).
- **Modern UX & Performance:**
  - Unified **`MessageToast`** notification system with non-blocking glassmorphism confirmation modals (`MessageToast.confirm()`), eliminating 100% of native browser `alert()` and `confirm()` dialogs.
  - Instant pricing & margin persistence via **AJAX (`JsonResponse`)** without page reloads.

---

## 📌 Requirements

- **Domain-System OS (CockPit)** version 2.9 or higher.
- **PHP 8.2+** with native `pdo`, `curl`, `json`, and `zip` extensions enabled (zero external dependencies).
- **DomainCommerce (`v2.10.7+`)** for multi-gateway checkout settlement (Pix, Cards, PayPal, Stripe).

---

## 🚀 Installation Guide for Domain-System (CockPit)

1. Download the `domain_drop.zip` distribution bundle from the [Releases](https://github.com/hadelrachid/domain-system-plugins/releases/latest) page.
2. Log in to your Domain-System administration dashboard (`/admin`).
3. From the main sidebar menu, select **Modules (Plugins)**.
4. Click the **Add New** button at the top of the screen.
5. Choose the downloaded `domain_drop.zip` file and click **Install Now**.
6. Domain-System OS will verify the SHA-256 signature, unpack the files into `src/Plugins/domain_drop`, run migrations, and register the plugin hooks immediately.

---

## ⚙️ Upgrades

When a new stable version is released, your Domain-System CockPit admin board highlights the upgrade and provides one-click atomic installation with SHA-256 verification.

---

## 📄 License

This software is released under the **MIT** License. See the [LICENSE](LICENSE) file for details.
