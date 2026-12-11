# DomainBlog (`domain_blog` `v1.2.0`)

Plugin Ring 3 de **Blog, Reviews e Landing Pages em Blocos** para o **DomainSystem** (ideal para marketing de conteúdo e subdomínios dedicados como `https://blog.rachidd.com/`).

## Recursos
- **Editor Visual por Blocos (OCP):** Parágrafo, Subtítulo (`H2–H4`), Imagem com legenda, **Card de Oferta de Produto com UTM automático**, Prós & Contras, **FAQ com Schema.org `FAQPage`**, e Banner CTA de Landing Page.
- **Rotas Públicas:** `/blog`, `/blog/categoria/{slug}`, `/blog/{slug}` e `/lp/{slug}`.
- **Extensibilidade OCP:** outros plugins podem registrar novos `ContentBlockRendererInterface` via evento `domain_blog.blocks.register`.
- **SEO & Sitemap Automático:** integra-se ao hook `seo.sitemap.collect` do `DomainSEO` e emite JSON-LD (`Article` / `WebPage` + `FAQPage`).
- **Zero HTML cru no banco:** blocos persistidos como JSON estruturado (`ContentBlockDto[]`) e escapados na renderização.
