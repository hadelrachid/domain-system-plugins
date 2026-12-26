# DomainMedia (`v2.1.0`) 🖼️

> Motor de **Ingestão Antecipada, Variantes WebP (`thumb`, `gallery`, `original`), Higiene Automática de Disco e Entrega Estática pelo LiteSpeed** (`/assets/media/products/`) para o **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

---

## ✨ Principais Recursos (`v2.1.0`)

- **Entrega Estática Direta (Zero PHP na Vitrine):**
  - Materializa permanentemente em `public/assets/media/products/{hash}_{variant}.webp` (`thumb` 160×160, `gallery` 800×800 e `original`) com fast-path puro em disco (**0 queries SQL por imagem**, ~2 ms no LiteSpeed).
- **Ingestão Antecipada & Fluxo Contínuo:**
  - Enfileiramento automático no salvamento de produtos (`media.ingest.enqueue`), drenagem via `media.ingest.tick` e botão **🚀 Processar Toda a Fila Automaticamente** com barra de progresso em `/admin/media`.
  - Deduplicação por `source_hash` com tabela pivot N:N (`domain_media_asset_links`).
- **Higiene Automática & Garbage Collector de Mídias Órfãs (`v2.1.0`):**
  - Limpeza automática de arquivos `.lock` ociosos (>24h) ao final de cada lote (`pruneStaleLocks()` com trava não-bloqueante `LOCK_EX | LOCK_NB`).
  - Contrato segregado `MediaGarbageCollectorInterface` + botão **🧹 Limpar Mídias Órfãs** (`POST /admin/media/prune-orphans`) removendo variantes WebP e registros de produtos excluídos do catálogo, com guarda de segurança que aborta caso o coletor retorne vazio.
- **Proteção Anti-SSRF & Concorrência:**
  - Whitelist estrita HTTPS, resolução DNS **IPv4 + IPv6** *fail-closed*, DNS pinning (`CURLOPT_RESOLVE`), validação de *magic bytes* (`finfo`), teto de **5 MB**, lock exclusivo por hash (`flock`) e gravação atômica.
- **Isolamento Total (Zero Downtime):**
  - Desativar ou pausar em `/admin/media` retorna instantaneamente às URLs HTTPS originais sem quebrar imagens.

---

## 📄 Licença

Distribuído sob a licença **MIT**.
