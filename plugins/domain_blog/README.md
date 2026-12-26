# DomainBlog (`v2.10.1`)

> Portal Editorial, Reviews de Utilidade Pública e Landing Pages em Blocos (OCP) para o **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

---

## ✨ Principais Recursos (`v2.10.1`)

- **Editor Visual por Blocos (OCP — Zero HTML cru no banco):**
  - Suporte a Índice (`toc`), Parágrafo Markdown (com normalização automática de `\n`), Subtítulos (`H2–H4`), Carrossel de Imagens (`image_carousel`), Tabela técnica (`table`), Passo a Passo (`steps`), Alertas (`callout`), **Card de Oferta blindado com preço ao vivo + UTM (`product_offer`)**, Prós & Contras, Veredito com notas (`review_verdict`), **FAQ com Schema.org `FAQPage`**, Bloco de Afiliados e Banner CTA.
  - Extensível via hook `domain_blog.blocks.register`.
- **Medidor Nativo de Leituras Humanas, Cliques nas Ofertas & CTR (%):**
  - Beacon first-party (`POST /api/blog/{id}/event`) compatível com mobile (`URLSearchParams` + `fetch keepalive`), filtro automático de robôs/crawlers (`BlogTrafficBotFilter`), exclusão automática de visitas do administrador logado (`SessionManagerInterface`), cards KPI no `/admin/blog` e botão **🧹 Zerar Visitas**.
- **Ponte Automática com o DomainDrop (Auto-Pausa de Artigos):**
  - Ouve os eventos `domain_drop.product.unavailable` e `domain_drop.product.available`: se o produto vinculado (`linked_product_id` ou bloco `product_offer`) ficar fora do ar no fornecedor, o artigo publicado é pausado automaticamente (e reativado quando voltar, sem nunca tocar em rascunhos).
- **Age Gate (+18) Compartilhado com a Loja:**
  - `BlogAdultContentClassifier` detecta categorias/tags `+18` (*Lingeries & Sex Shop*), borra capas com selo `🔞 +18` na home `/blog` (Hero, grade e seções por categoria) e exige confirmação 18+ compartilhada (`age_verified_18`) com o `DomainDrop`.
- **Assistente IA Multi-Provedor + Plugues MCP (`DomainMCP`):**
  - Geração via Gemini, DeepSeek, ChatGPT, Claude ou Modo Zero-API (Prompt Kit + Importer) e ferramentas MCP (`blog_list_posts`, `blog_get_post`, `blog_create_draft` estritamente em rascunho, `blog_update_draft`, `blog_toggle_pause`).
- **UX Moderna & SEO Automático:**
  - Zero `confirm()`/`prompt()` nativos do navegador (`DomainBlogDialog` dark-glass), acessibilidade de leitura (Claro/Escuro/Alto Contraste + A-/A/A+), JSON-LD (`Article`, `BreadcrumbList`, `FAQPage`) e integração automática ao `/sitemap.xml`.

---

## 📄 Licença

Distribuído sob a licença **MIT**.
