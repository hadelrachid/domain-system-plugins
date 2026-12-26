# Domain-System Plugins Hub 🚀

> Central catalog, official directory, and curated stability channel for **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)** extensions.

1. **Independent Lifecycle:** Each plugin has its own dedicated GitHub repository for rapid evolution, testing, and granular versioning.
2. **Certified Production Releases:** Releases published in this hub represent **stable, tested, production-ready** packages validated by our full `1,200+` test suite.

All modules are distributed under the **MIT** license and require **Domain-System OS**.

---

## 📊 Plugin Matrix & Current Versions (December 2026)

| Plugin / Module | Dedicated Repository | Status | Stable Version | Core Focus |
| :--- | :--- | :---: | :---: | :--- |
| **DomainDrop** | [hadelrachid/domain_drop](https://github.com/hadelrachid/domain_drop) | ✅ Stable & Certified | `v2.24.1` | Hybrid **AliExpress Dropshipping (OAuth2 + Auto Pay + 6h Tracking Cron) + Own Inventory (`OWN_*`)**: per-variant pricing toggle, Supplier Health Sentinel + Blog auto-pause bridge, 3-unit order cap, 4 transactional emails with delivery countdown, mobile-responsive `/minha-conta`, **unified +18 Age Gate**, and MCP tools. |
| **DomainBlog** | [hadelrachid/domain_blog](https://github.com/hadelrachid/domain_blog) | ✅ Stable & Certified | `v2.10.1` | Editorial Portal, **Public-Utility Reviews & Block Landing Pages** (OCP): **native Human Views + Offer Clicks + CTR (%)** with bot filtering & admin exclusion, auto-pause bridge with `DomainDrop`, **shared +18 Age Gate**, multi-provider AI, MCP tools, and zero native `confirm()`/`prompt()` dialogs. |
| **DomainMedia** | [hadelrachid/domain_media](https://github.com/hadelrachid/domain_media) | ✅ Stable & Certified | `v2.1.0` | **Proactive Ingestion, WebP Variants (`thumb`/`gallery`/`original`) & Direct LiteSpeed Static Delivery** (~2 ms, zero PHP): IPv4/IPv6 anti-SSRF + DNS pinning, per-hash locks, **automatic stale `.lock` hygiene (>24h)**, and **Orphan Media Garbage Collector** (`/admin/media`). |
| **DomainCommerce** | [hadelrachid/commerce](https://github.com/hadelrachid/commerce) | ✅ Stable & Certified | `v2.11.7` | Multi-item cart, unified checkout (Mercado Pago Pix/Card + 1-click Refunds API, InfinitePay, PayPal Orders v2, Stripe), server-side 3-unit dropship limit, fail-closed stock guard, merchant alerts, Outbox/Reconciler, and `commerce_get_order_status` MCP tool. |
| **DomainMCP** | [hadelrachid/domain_mcp](https://github.com/hadelrachid/domain_mcp) | ✅ Stable & Certified | `v1.1.3` | Native **MCP Server (JSON-RPC 2.0 over Streamable HTTP `POST /api/mcp`)** for shared PHP hosting: connects **Antigravity, Claude Desktop, and Cursor** with SHA-256 scoped tokens, rate limiting, JSONL audit trail, and financial Hard-Deny. |
| **SEO & Theme Engine** | [hadelrachid/seo](https://github.com/hadelrachid/seo) | ✅ Stable & Certified | `v2.9.28` | Technical SEO, Lighthouse PageSpeed API v5 audits, OpenGraph `1200×630`, `/sitemap.xml`, `/robots.txt`, `/llms.txt`, `/feed/google-shopping.xml`, `media.resolve_url` hook, and 301/302 redirects. |
| **DomainMultiLang** | [hadelrachid/multilang](https://github.com/hadelrachid/multilang) | ✅ Stable & Certified | `v1.1.1` | **Multi-Language (`PT-BR / ES-ES / EN-US`)** and **Multi-Currency (`BRL / EUR / USD / GBP`)** with 1-click presets, auto-detection, and DB translation cache (`core.i18n`). |
| **Store Customizer** | [hadelrachid/store_customizer](https://github.com/hadelrachid/store_customizer) | ✅ Stable & Certified | `v1.0.2` | **White-Label Branding Panel** for `FlexTheme` + `DomainDrop` storefronts (`/admin/store-customizer`). |
| **Dropship Sandbox** | [hadelrachid/dropship_sandbox](https://github.com/hadelrachid/dropship_sandbox) | ✅ Stable & Certified | `v1.1.2` | Isolated staging Circuit Breaker (`SANDBOX_FULL` & `LIVE_PAYMENT_TEST` with R$ 5.00 cap), `flock` persistence, and E2E tracking simulator. |
| **DomainMarketplace** | [hadelrachid/marketplace](https://github.com/hadelrachid/marketplace) | ✅ Stable & Certified | `v1.0.2` | Built-in **Plugin & Theme Marketplace** with 1-click SHA-256 Zero-Trust installation. |
| **FlexTheme & Builder** | [hadelrachid/flextheme](https://github.com/hadelrachid/flextheme) | ✅ Stable & Certified | `v2.8.15` | Full Site Editing (FSE) visual engine with decoupled theme support (`rachidd_store`, `dropstore_theme`). |
| **RachidD Analytics** | [hadelrachid/analytics](https://github.com/hadelrachid/analytics) | ✅ Stable & Certified | `v2.8.7` | Native, privacy-first real-time analytics without third-party scripts. |
| **Academy LMS** | [hadelrachid/academy](https://github.com/hadelrachid/academy) | ✅ Stable & Certified | `v2.8.6` | Full LMS platform with courses, modules, multimedia player, PDF reader, and certification. |
| **Rádio Online** | [hadelrachid/radio_online](https://github.com/hadelrachid/radio_online) | ✅ Stable & Certified | `v2.8.6` | Live audio streaming player & widget integrated into layouts. |
| **Clock Widget** | [hadelrachid/clock_widget](https://github.com/hadelrachid/clock_widget) | ✅ Stable & Certified | `v2.8.6` | Customizable digital clock widget for CockPit headers and dashboards. |

---

## 🚀 Installation

Install in 1 click from **Admin → Plugins → Marketplace** or upload any `.zip` from **[Releases](https://github.com/hadelrachid/domain-system-plugins/releases)** with automatic SHA-256 integrity verification.

---

## 📄 License

All modules are distributed under the **MIT** license. See [LICENSE](LICENSE).
