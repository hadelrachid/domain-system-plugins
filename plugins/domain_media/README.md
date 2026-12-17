# DomainMedia 🖼️

> Container de **Cache de Imagens sob Demanda** (`/media/cache/{hash}.{ext}`) para o **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

O **DomainMedia** intercepta URLs de imagens hospedadas em CDNs externos confiáveis (AliExpress, CJDropshipping e CDNs extras configuráveis) através do hook desacoplado `media.resolve_url` e as entrega sob o **domínio próprio da sua loja**, melhorando performance, SEO de Imagens e estabilidade para o **Google Merchant Center**.

---

## ✨ Principais Recursos

- **URL Própria da Loja:** reescreve links externos para `https://seudominio.com/media/cache/{hash24}.{ext}` sem query strings.
- **Isolamento Total (Zero Downtime):** se você pausar no painel `/admin/media` ou desativar o plugin, o site e o Feed Google Shopping voltam **instantaneamente** às URLs HTTPS originais — nenhuma imagem sai do ar.
- **Proteção Anti-SSRF & Zero Open Proxy:**
  - Só resolve hashes previamente registrados pelo próprio servidor em `storage/cache/domain_media_map.json`.
  - Whitelist estrita de hosts HTTPS (AliExpress, CJDropshipping e domínios extras autorizados).
  - Validação DNS contra IPs privados, loopback e link-local (`127.0.0.0/8`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, `169.254.0.0/16`).
  - Desativa redirecionamentos HTTP inseguros e valida magic bytes reais via `finfo` (`image/jpeg`, `image/png`, `image/webp`, `image/gif`) com teto de **5 MB por imagem**.
- **Cache Rápido & GC Automático:**
  - Entrega com `Cache-Control: public, max-age=2592000, immutable`, `ETag` e suporte a `304 Not Modified`.
  - Garbage Collector automático por teto de disco (padrão **80 MB**, configurável entre 20 e 500 MB) para nunca lotar hospedagens compartilhadas.
- **Painel Dark Cockpit (`/admin/media`):** estatísticas em tempo real (imagens em cache, uso de disco, URLs mapeadas), configuração de limite/TTL/CDNs extras e botão **Limpar Cache em Disco**.

---

## 🔌 Arquitetura (Ring 3 / SOLID)

- `Contracts/MediaHostPolicyInterface.php` — política anti-SSRF e whitelist de CDNs.
- `Contracts/MediaUrlIndexInterface.php` — índice determinístico `hash24 → url` com `flock` exclusivo.
- `Contracts/MediaCacheServiceInterface.php` — download seguro sob demanda, cache atômico em `public/assets/cache/media/` e GC por teto de disco.
- `Controllers/MediaProxyController.php` — endpoint público `GET /media/cache/{file}`.
- `Controllers/MediaAdminController.php` — painel administrativo `/admin/media`.

### Hook Consumido
- **`media.resolve_url`**: filtro aberto fornecido pelo plugin `seo` (e consumível por qualquer plugin ou tema).

---

## 🚀 Instalação

1. No painel do **Domain-System (CockPit)**, acesse **Plugins → Loja (Marketplace)**.
2. Instale e ative o **DomainMedia**.
3. Acesse `/admin/media` para acompanhar o uso de disco ou ajustar o limite de cache e CDNs extras.

---

## 📄 Licença

Distribuído sob a licença **MIT**.
