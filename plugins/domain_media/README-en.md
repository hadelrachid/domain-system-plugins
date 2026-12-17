# DomainMedia v2.0 🖼️

> **Proactive Image Ingestion, WebP Variants (`thumb`, `gallery`, `original`) and Static LiteSpeed Delivery** (`/assets/media/products/`) for **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

**DomainMedia** receives image ingestion requests from `DomainDrop` during product mining, downloads assets safely with strict anti-SSRF controls, generates lightweight WebP variants via PHP GD, and stores permanent files served directly by the web server (**~2 ms, zero PHP per image**).

---

## ✨ Key Features (v2.0)

- **Direct Static Delivery (Zero PHP on Storefront):**
  - Generates and stores permanent files in `public/assets/media/products/{hash}_{variant}.webp`:
    - `thumb` (160×160 WebP, ~1.8 KB) for carousel thumbnails;
    - `gallery` (800×800 WebP, ~22 KB) for storefront cards and main product photos;
    - `original` (validated source binary) for zoom and Google Shopping Feed.
  - `resolveReadyStaticUrl()` uses a pure filesystem fast-path with in-memory memoization (**0 SQL queries per image**).
- **Proactive Ingestion & Continuous Queue Drain:**
  - Automatic enqueueing when mined products are saved (`media.ingest.enqueue`), covering main image, gallery, and variant images (`image` and `image_url`).
  - Automatic background batch draining via `media.ingest.tick` (`DomainDrop` `cronTick`) plus a one-click **🚀 Process Full Queue Automatically** progress bar in `/admin/media`.
  - Deduplication by `source_hash` with an N:N link table (`domain_media_asset_links`) preserving all product associations when multiple products share the same image URL.
- **Full Isolation (Zero Downtime):**
  - Pausing in `/admin/media` or disabling the plugin immediately restores the original HTTPS CDN URLs — zero broken images.
  - Permanent catalog files (`public/assets/media/products/`) are strictly isolated from temporary cache (`public/assets/cache/media/`); purging cache never deletes permanent assets.
- **Anti-SSRF & Concurrency Safety:**
  - Strict HTTPS host allowlist, IPv4 + IPv6 private/loopback/link-local blocking, and DNS pinning (`CURLOPT_RESOLVE`).
  - HTTP redirects disabled (`CURLOPT_FOLLOWLOCATION => false`), streaming **5 MB** cap, and real *magic bytes* verification via `finfo`.
  - Per-hash exclusive lock (`flock`), atomic writes (`.tmp.` + `rename()`), and stale job recovery (`recoverStaleProcessing`).

---

## 🔌 Architecture (Ring 3 / SOLID)

- `Contracts/MediaAssetRepositoryInterface.php` & `Repositories/PdoMediaAssetRepository.php` — MySQL/SQLite persistence (`domain_media_assets` + `domain_media_asset_links`).
- `Contracts/MediaVariantGeneratorInterface.php` & `Services/GdMediaVariantGenerator.php` — WebP variant generation preserving aspect ratio, alpha transparency, and animated GIFs.
- `Contracts/MediaIngestionServiceInterface.php` & `Services/MediaIngestionService.php` — ingestion worker, per-hash locks, SSRF + DNS pinning, and static URL resolution.
- `Contracts/MediaCacheServiceInterface.php` & `Controllers/MediaProxyController.php` — `/api/media/{file}` fallback strictly for Google Shopping Feed items while `pending`.
- `Controllers/MediaAdminController.php` — Dark Cockpit `/admin/media` panel with AJAX batch draining (`format=json`).

### Hooks
- **Listened:** `media.resolve_url`, `media.ingest.enqueue`, `media.ingest.tick`.
- **Provided:** `domain_media.collect_catalog_urls`.

---

## 🚀 Installation

1. In the **Domain-System (CockPit)** admin panel, go to **Plugins → Marketplace**.
2. Install and activate **DomainMedia**.
3. Open `/admin/media` to enqueue existing catalog products or click **🚀 Process Full Queue Automatically**. Newly mined `DomainDrop` products enqueue and drain automatically.

---

## 📄 License

Distributed under the **MIT** license.
