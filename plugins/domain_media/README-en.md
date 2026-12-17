# DomainMedia 🖼️

> On-Demand **Image Cache Container** (`/media/cache/{hash}.{ext}`) for **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

**DomainMedia** intercepts external trusted CDN image URLs (AliExpress, CJDropshipping, and custom allowed CDNs) via the decoupled `media.resolve_url` hook and serves them under **your store's own domain**, improving performance, image SEO, and Google Merchant Center reliability.

## ✨ Key Features

- **Own-Domain URLs:** rewrites external CDN links to `https://yourdomain.com/media/cache/{hash24}.{ext}` with no query strings.
- **Zero-Downtime Isolation:** pausing in `/admin/media` or disabling the plugin instantly falls back to original HTTPS URLs with zero broken images.
- **Anti-SSRF & Zero Open Proxy:** only serves hashes registered by the server in `storage/cache/domain_media_map.json`, enforces a strict HTTPS CDN host whitelist, blocks private/loopback/link-local IPs via DNS validation, disables unsafe redirects, validates real magic bytes via `finfo` (JPEG/PNG/WebP/GIF), and caps images at 5 MB.
- **Fast Caching & Automatic GC:** serves with `Cache-Control: public, max-age=2592000, immutable`, `ETag`, and `304 Not Modified`, plus automatic disk-cap garbage collection (default 80 MB).
- **Dark Cockpit Admin Panel (`/admin/media`):** live cache stats, disk limit/TTL/extra hosts configuration, and one-click cache purge.

## 📄 License

Distributed under the **MIT** license.
