# Store Customizer (`store_customizer` `v1.0.2`)

Ring 3 **White-Label Brand Identity** plugin for **DomainSystem + FlexTheme + DomainDrop**.

## Features
- **Zero Code / Zero Hardcoding:** configure Store Name, Tagline, Logo, Favicon, OpenGraph Card (`og:image`), Primary & Accent Colors, Light/Dark Mode, Top Bar, Hero Banner, Custom Header Links, Support Email, WhatsApp, Social Links, Google Tag (`GTM-*` / `G-*`), and Footer directly from CockPit (`/admin/store-customizer`).
- **SOLID Architecture:**
  - `StoreBrandConfigDto` (immutable DTO with hex color, URL, and GTM sanitization).
  - `StoreBrandRepositoryInterface` + `AtomicJsonStoreBrandRepository` (atomic writes to `config/plugins/store_customizer.json`).
  - `StoreBrandContextProviderInterface` + `StoreBrandContextProvider` (automatic injection via `theme.layout.data` and `theme.home.data` hooks).
- **1-Click Marketplace Ready:** compatible with `dropstore_theme` and any FlexTheme template reading `$layoutData['brand']` / `$homeData['brand']`.
