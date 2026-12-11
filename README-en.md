# Domain-System Plugins Hub 🚀

> Central directory, official catalog, and curated distribution channel for **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)** extensions.

This repository serves as the **Central Hub and Official Stability Channel** of the ecosystem:

1. **Agile & Independent Development:** Every plugin maintains its own dedicated GitHub repository for rapid iteration, testing, and granular lifecycle control.
2. **Curated Official Channel:** Releases published on this aggregator repository represent **stable, validated, and certified** packages tested alongside corresponding Core OS releases.

All plugins are distributed under the **MIT** license and require **Domain-System OS** to run.

---

## 📊 Plugin Matrix & Development Status

| Plugin / Module | Dedicated Repository | Current Status | Stable Version | Core Focus |
| :--- | :--- | :---: | :---: | :--- |
| **DomainDrop** | [hadelrachid/domain_drop](https://github.com/hadelrachid/domain_drop) | ✅ Stable & Certified | `v2.12.3` | Hybrid **Dropshipping (Official AliExpress API) + Own Physical Inventory (`OWN_*`)** engine with automatic stock decrement, 1-click official-API price sync (zero scraping), controllable "Was / Now" promotional discounts, configurable storefront departments, Demand Intelligence with Human vs SEO Bot separation, 2-leg disputes + RMA, and 1-click Mercado Pago refunds. |
| **Store Customizer** | [hadelrachid/store_customizer](https://github.com/hadelrachid/store_customizer) | ✅ Stable & Certified | `v1.0.2` | **White-Label Brand Identity** panel for `FlexTheme` + `DomainDrop` stores: configure store name, tagline, logo, favicon, OpenGraph card, colors, Light/Dark mode, top bar, Hero, custom header links, WhatsApp, social links, Google Tag (`GTM-*`/`G-*`), and footer at `/admin/store-customizer` with zero code. |
| **DomainBlog** | [hadelrachid/domain_blog](https://github.com/hadelrachid/domain_blog) | ✅ Stable & Certified | `v1.1.1` | **Editorial Magazine Portal, Reviews & Block-Based Landing Pages** (OCP + `domain_blog.blocks.register` hook): visual block editor with dedicated Categories (`/blog/categoria/{slug}`), **Product Offer Card with `#fragment`-safe UTM**, **FAQ with Schema.org `FAQPage`**, XSS/HY093 hardening, pagination, related posts, and automatic `/sitemap.xml` integration. |
| **DomainCommerce** | [hadelrachid/commerce](https://github.com/hadelrachid/commerce) | ✅ Stable & Certified | `v2.10.7` | E-commerce and multi-gateway checkout engine (Mercado Pago Pix/Card + absolute webhooks + 1-click Refunds API + transactional `commerce_refunds` ledger, InfinitePay, PayPal Orders v2, Stripe `rk_live_`), real-time merchant email alerts with live SMTP test, and atomic Outbox/Reconciler. |
| **Dropship Sandbox** | [hadelrachid/dropship_sandbox](https://github.com/hadelrachid/dropship_sandbox) | ✅ Stable & Certified | `v1.1.1` | Isolated staging & Circuit Breaker plugin for `DomainDrop` + `DomainCommerce`: explicit `SANDBOX_FULL` (zero real charges) and `LIVE_PAYMENT_TEST` (R$ 5.00 cap) modes, atomic `flock` persistence, `SANDBOX_*` catalog isolation, and end-to-end tracking simulator. |
| **DomainMarketplace** | [hadelrachid/marketplace](https://github.com/hadelrachid/marketplace) | ✅ Stable & Certified | `v1.0.2` | Official **Plugins & Themes Store** inside CockPit (`/admin/plugins/store` & `/admin/themes/store`) with 1-click install, Zero-Trust SHA-256 verification, bidirectional Themes Panel sync, automatic dependency resolution, and promotional banners. |
| **SEO & Theme Engine** | [hadelrachid/seo](https://github.com/hadelrachid/seo) | ✅ Stable & Certified | `v2.9.16` | Search engine optimization (SEO), 4-pillar Lighthouse audits via PageSpeed API v5 (100/100/100/100 Mobile / 100 Desktop), full `1200×630` OpenGraph cards, `/sitemap.xml`, `/robots.txt`, Google Shopping feed, and 301/302 redirects. |
| **FlexTheme & Builder** | [hadelrachid/flextheme](https://github.com/hadelrachid/flextheme) | ✅ Stable & Certified | `v2.8.14` | Frontend CMS engine with Full Site Editing (FSE), 14 modular blocks, visual Drag & Drop editor, and decoupled theme support. |
| **Academy LMS** | [hadelrachid/academy](https://github.com/hadelrachid/academy) | ✅ Stable & Certified | `v2.8.6` | Full e-learning platform with courses, modules, multimedia player, PDF viewer, and student certificates. |
| **RachidD Analytics** | [hadelrachid/analytics](https://github.com/hadelrachid/analytics) | ✅ Stable & Certified | `v2.8.6` | Privacy-first real-time traffic monitoring and native dashboard metrics without third-party tracking scripts. |
| **Online Radio** | [hadelrachid/radio_online](https://github.com/hadelrachid/radio_online) | ✅ Stable & Certified | `v2.8.6` | Live streaming audio player widget integrated into layout bars and dashboard themes. |
| **Clock Widget** | [hadelrachid/clock_widget](https://github.com/hadelrachid/clock_widget) | ✅ Stable & Certified | `v2.8.6` | Customizable digital clock widget for CockPit header bars and admin dashboards. |
| **DomainMultiLang** | [hadelrachid/multilang](https://github.com/hadelrachid/multilang) | 🚧 In Development | `Roadmap` | Automatic **Multi-Language (`PT / EN / ES`)** & **Multi-Currency (`BRL / USD / EUR`)** internationalization with country/browser detection, cached catalog translations, and `hreflang` SEO. |

---

## 🏆 Production-Certified E-Commerce & Dropshipping Solution

The two flagship engines powering the **Online Dropshipping Store** have achieved full production stability following a comprehensive SOLID architectural audit, strict SSL/CSRF hardening, and 100% automated test coverage:

* **[DomainDrop (`v2.12.3`)](https://github.com/hadelrachid/domain_drop):** Hybrid **Dropshipping + Own Physical Inventory (`OWN_*`)** engine, automated curation via `ProductAssemblyLine`, official-API price sync (zero scraping), controllable "Was / Now" discounts, configurable departments, Human vs SEO Bot Demand Intelligence, 2-leg disputes + RMA, and 1-click Mercado Pago refunds.
* **[Store Customizer (`v1.0.2`)](https://github.com/hadelrachid/store_customizer):** Zero-code White-Label Brand Identity panel for `dropstore_theme` (logo, colors, light/dark mode, menus, hero, WhatsApp, and social links).
* **[DomainBlog (`v1.1.1`)](https://github.com/hadelrachid/domain_blog):** Editorial Magazine Portal, Reviews & Block-Based Landing Pages (OCP) with Categories (`/blog/categoria/{slug}`), Schema.org (`Article` + `FAQPage`), automatic sitemap, and `#fragment`-safe UTM product offer cards.
* **[DomainCommerce (`v2.10.7`)](https://github.com/hadelrachid/commerce):** High-performance storefront checkout (100/100/100/100 Mobile & 100 Desktop on Google PageSpeed), instant settlement via Mercado Pago (Pix + Refunds API + transactional `commerce_refunds` ledger), InfinitePay, PayPal Orders v2, and Stripe (`rk_live_`), real-time merchant email alerts, and atomic Outbox/Reconciler.
* **[Dropship Sandbox (`v1.1.1`)](https://github.com/hadelrachid/dropship_sandbox):** Isolated staging Circuit Breaker with explicit `SANDBOX_FULL` and `LIVE_PAYMENT_TEST` modes, atomic `flock` persistence, and tracking simulator.

---

## 🏛️ Consolidated & Stable Releases

Whenever a Core OS milestone is achieved, this repository compiles and attaches to the **[Releases](https://github.com/hadelrachid/domain-system-plugins/releases)** tab a curated bundle of `.zip` packages that have passed full integration test suites, guaranteeing stability for production environments.

---

## 🔬 Code Exploration & Architecture (Ring 3)

All modules adhere to Domain-System's **Ring 3 (User/Module Space)** architecture:

* **Kernel Decoupling:** Plugins communicate exclusively through interfaces (`Contracts/`) and the secure runtime (`OsRuntimeInterface`).
* **Circuit Breaker Protection:** If a plugin encounters an unhandled exception, the OS Circuit Breaker disarms the faulted component to protect host availability.
* **Self-Contained Migrations:** Schema changes are automated and kept within each plugin's `migrations/` directory.

To clone and study the code:
```bash
# Example: clone the dropshipping engine
git clone https://github.com/hadelrachid/domain_drop.git

# Example: clone the e-commerce engine
git clone https://github.com/hadelrachid/commerce.git
```

---

## 🚀 How to Import and Install in Domain-System (CockPit)

1. Download the stable `.zip` bundle from the **Releases** section of this repository or from the individual plugin repository.
2. Log in to your **Domain-System** administration panel at `/admin`.
3. In the sidebar menu, select **Modules (Plugins)**.
4. Click the **Add New** button at the top of the page.
5. Select the downloaded `.zip` file and click **Install Now**.
6. The system unpacks the files into `src/Plugins/{slug}`, executes migrations, and registers extension hooks.
7. Click **Activate** to finalize.

---

## 📄 License

All plugins are released under the **MIT** license. See the [LICENSE](LICENSE) file for more details.
