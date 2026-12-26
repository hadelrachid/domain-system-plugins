# DomainBlog (`v2.10.1`)

> Block-based Editorial Portal, Public-Utility Product Reviews & Landing Pages (OCP) for **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

---

## ✨ Key Features (`v2.10.1`)

- **Structured Block Editor (OCP — Zero Raw HTML in DB):**
  - Supports TOC, Markdown Paragraphs (with automatic `\n` normalization), Headings, Image Carousels, Spec Tables, Step-by-Step Guides, Callouts, **Live-Priced UTM Product Offer Cards (`product_offer`)**, Pros & Cons, Scored Review Verdicts, **Schema.org `FAQPage`**, Affiliate Offers, and CTA Banners.
  - Extensible via `domain_blog.blocks.register`.
- **Native Human Views, Offer Clicks & Blog-to-Store CTR (%):**
  - Mobile-safe first-party beacon (`POST /api/blog/{id}/event` via `URLSearchParams` + `fetch keepalive`), automatic bot/crawler filtering (`BlogTrafficBotFilter`), automatic exclusion of logged-in admin visits (`SessionManagerInterface`), KPI summary cards in `/admin/blog`, and 1-click **Reset Views**.
- **Automatic DomainDrop Out-of-Stock Bridge:**
  - Listens to `domain_drop.product.unavailable` / `domain_drop.product.available` events to auto-pause published reviews when a linked product goes offline and auto-resume when back (never touching drafts).
- **Unified +18 Age Gate:**
  - `BlogAdultContentClassifier` protects adult/lingerie/sex-shop categories and reviews with blurred thumbnails + `🔞 +18` badges across hero, grid, and category sections, sharing `age_verified_18` confirmation seamlessly with `DomainDrop`.
- **Multi-Provider AI Assistant & MCP Tools:**
  - Supports Gemini, DeepSeek, ChatGPT, Claude, Zero-API Prompt Kit, and official MCP tools (`blog_list_posts`, `blog_get_post`, `blog_create_draft` strictly as draft, `blog_update_draft`, `blog_toggle_pause`).
- **Modern UX & Automatic SEO:**
  - Zero native browser `confirm()`/`prompt()` dialogs (`DomainBlogDialog` dark-glass modal), reader accessibility bar (Light/Dark/High Contrast + font sizing), JSON-LD (`Article`, `BreadcrumbList`, `FAQPage`), and `/sitemap.xml` integration.

---

## 📄 License

Distributed under the **MIT** license.
