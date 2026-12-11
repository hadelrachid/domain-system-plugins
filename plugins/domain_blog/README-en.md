# DomainBlog (`domain_blog` `v1.4.0`)

Ring 3 **Block-Based Blog, Product Reviews & Landing Pages** engine for **DomainSystem** (ideal for content marketing and dedicated subdomains such as `https://blog.rachidd.com/`).

## Features
- **Visual Block Editor (OCP):** Paragraph, Heading (`H2–H4`), Image with caption, **Product Offer Card with automatic UTM tracking** (`?utm_source=blog&utm_medium=article|landing_page&utm_campaign={slug}`), Pros & Cons, **FAQ with native Schema.org `FAQPage` JSON-LD**, and high-conversion CTA Banner.
- **Public Routes:** `/blog`, `/blog/categoria/{slug}`, `/blog/{slug}`, and `/lp/{slug}`.
- **OCP Extensibility:** external plugins can register custom `ContentBlockRendererInterface` renderers via the `domain_blog.blocks.register` hook.
- **Native SEO & Sitemap:** hooks into `seo.sitemap.collect` from `DomainSEO` and outputs `Article` / `WebPage` + `FAQPage` structured data.
- **Zero Unsafe Raw HTML:** blocks are persisted as structured JSON (`ContentBlockDto[]`) and escaped on render.
