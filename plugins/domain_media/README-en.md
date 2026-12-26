# DomainMedia (`v2.1.0`) 🖼️

> **Proactive Media Ingestion, WebP Variants (`thumb`, `gallery`, `original`), Disk Hygiene & Direct LiteSpeed Static Delivery** (`/assets/media/products/`) for **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

---

## ✨ Key Features (`v2.1.0`)

- **Direct Static Delivery (Zero PHP on Storefront):**
  - Permanently stores `thumb` (160×160 WebP), `gallery` (800×800 WebP), and `original` variants under `public/assets/media/products/` with a pure disk fast-path (**0 SQL queries per image**, ~2 ms via LiteSpeed).
- **Proactive Ingestion & Continuous Pipeline:**
  - Automatic enqueueing on product save (`media.ingest.enqueue`), background cron draining (`media.ingest.tick`), and 1-click **Auto-Drain Queue** with live progress bar in `/admin/media`.
  - Deduplicated by `source_hash` with an N:N pivot table (`domain_media_asset_links`).
- **Automatic Lock Hygiene & Orphan Garbage Collector (`v2.1.0`):**
  - Automatically prunes stale `.lock` files (>24h) at the end of every batch using non-blocking `LOCK_EX | LOCK_NB`.
  - Segregated `MediaGarbageCollectorInterface` + **🧹 Prune Orphan Media** button (`POST /admin/media/prune-orphans`) safely removing WebP files and DB records for deleted catalog products (with an empty-collector safety guard).
- **Anti-SSRF & Concurrency Hardening:**
  - Strict HTTPS CDN allowlist, fail-closed IPv4 + IPv6 DNS resolution, `CURLOPT_RESOLVE` DNS pinning, `finfo` magic-byte validation, 5 MB streaming cap, per-hash `flock`, and atomic temp+rename writes.
- **Zero-Downtime Fallback:**
  - Pausing or disabling the plugin immediately falls back to original HTTPS URLs without breaking storefront images.

---

## 📄 License

Distributed under the **MIT** license.
