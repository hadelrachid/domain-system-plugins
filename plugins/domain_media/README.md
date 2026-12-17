# DomainMedia v2.0 🖼️

> Motor de **Ingestão Antecipada, Variantes WebP (`thumb`, `gallery`, `original`) e Entrega Estática pelo LiteSpeed** (`/assets/media/products/`) para o **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

O **DomainMedia** recebe solicitações de ingestão de imagens externas (AliExpress, CJDropshipping e CDNs extras autorizadas) durante a mineração do `DomainDrop`, baixa com validação rigorosa anti-SSRF, gera variantes WebP leves via GD e grava arquivos permanentes entregues diretamente pelo servidor web (**~2 ms, zero PHP por imagem**).

---

## ✨ Principais Recursos (v2.0)

- **Entrega Estática Direta (Zero PHP na Vitrine):**
  - Gera e armazena permanentemente em `public/assets/media/products/{hash}_{variant}.webp`:
    - `thumb` (160×160 WebP, ~1,8 KB) para miniaturas do carrossel;
    - `gallery` (800×800 WebP, ~22 KB) para cards da vitrine e imagem principal;
    - `original` (binário original validado) para zoom e Feed Google Shopping.
  - `resolveReadyStaticUrl()` usa fast-path puro em disco com cache em memória (**0 queries SQL por imagem**).
- **Ingestão Antecipada & Fluxo Contínuo:**
  - Enfileiramento automático no salvamento de produtos minerados (`media.ingest.enqueue`), coletando imagem principal, galeria e variantes (`image` e `image_url`).
  - Drenagem automática em segundo plano via `media.ingest.tick` (`cronTick` do `DomainDrop`) e botão **🚀 Processar Toda a Fila Automaticamente** em `/admin/media`.
  - Deduplicação por `source_hash` com tabela pivot N:N (`domain_media_asset_links`) preservando associações quando vários produtos compartilham a mesma imagem.
- **Isolamento Total (Zero Downtime):**
  - Se você pausar no painel `/admin/media` ou desativar o plugin, o site volta **instantaneamente** às URLs HTTPS originais — nenhuma imagem sai do ar.
  - Arquivos permanentes (`public/assets/media/products/`) são totalmente isolados do cache temporário (`public/assets/cache/media/`); limpar o cache temporário nunca apaga imagens do catálogo.
- **Proteção Anti-SSRF & Concorrência:**
  - Whitelist estrita de hosts HTTPS, resolução IPv4 + IPv6 com bloqueio de IPs privados/loopback/link-local e DNS pinning (`CURLOPT_RESOLVE`).
  - Redirecionamentos HTTP desativados (`CURLOPT_FOLLOWLOCATION => false`), limite de **5 MB** em streaming e validação de *magic bytes* via `finfo`.
  - Lock exclusivo por hash (`flock`) + gravação atômica (`.tmp.` + `rename()`) + recuperação automática de jobs travados (`recoverStaleProcessing`).

---

## 🔌 Arquitetura (Ring 3 / SOLID)

- `Contracts/MediaAssetRepositoryInterface.php` & `Repositories/PdoMediaAssetRepository.php` — persistência MySQL/SQLite (`domain_media_assets` + `domain_media_asset_links`).
- `Contracts/MediaVariantGeneratorInterface.php` & `Services/GdMediaVariantGenerator.php` — geração WebP (`thumb`, `gallery`, `original`) preservando proporção, transparência e GIFs animados.
- `Contracts/MediaIngestionServiceInterface.php` & `Services/MediaIngestionService.php` — fila de ingestão, lock por hash, SSRF + DNS pinning e entrega estática.
- `Contracts/MediaCacheServiceInterface.php` & `Controllers/MediaProxyController.php` — proxy `/api/media/{file}` usado apenas como fallback sob domínio próprio para o Feed Google Shopping enquanto a imagem ainda está `pending`.
- `Controllers/MediaAdminController.php` — painel Dark Cockpit `/admin/media` com suporte a drenagem em lote via AJAX (`format=json`).

### Hooks
- **Consumidos:** `media.resolve_url`, `media.ingest.enqueue`, `media.ingest.tick`.
- **Fornecidos:** `domain_media.collect_catalog_urls`.

---

## 🚀 Instalação

1. No painel do **Domain-System (CockPit)**, acesse **Plugins → Loja (Marketplace)**.
2. Instale e ative o **DomainMedia**.
3. Acesse `/admin/media` para enfileirar o catálogo existente ou clicar em **🚀 Processar Toda a Fila Automaticamente**. Novos produtos minerados no `DomainDrop` entram e drenam automaticamente.

---

## 📄 Licença

Distribuído sob a licença **MIT**.
