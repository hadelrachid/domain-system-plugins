# Domain-System Plugins Hub 🚀

> Catálogo central, diretório oficial e canal de curadoria de extensões para o **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

Este repositório atua como o **Portal Central e Canal Oficial de Estabilidade** do ecossistema:

1. **Desenvolvimento Ágil e Independente:** Cada plugin possui seu próprio repositório dedicado no GitHub para evolução rápida, testes e controle de ciclo de vida granular.
2. **Canal Oficial de Curadoria:** As releases publicadas neste repositório agregador representam os pacotes **estáveis, homologados e certificados** para produção junto às versões correspondentes do Core OS.

Todos os módulos são distribuídos sob a licença **MIT** e exigem o **Domain-System OS** para funcionar.

---

## 📊 Matriz de Plugins e Status de Desenvolvimento

| Plugin / Módulo | Repositório Dedicado | Status Atual | Versão Estável | Foco Principal |
| :--- | :--- | :---: | :---: | :--- |
| **DomainMedia** | [hadelrachid/domain_media](https://github.com/hadelrachid/domain_media) | ✅ Estável e Homologado | `v1.0.0` | Container de **Cache de Imagens sob Demanda** (`/media/cache/{hash}.{ext}`) via plugue desacoplado `media.resolve_url`: serve imagens de CDNs externas sob o domínio próprio da loja com proteção anti-SSRF, whitelist de hosts, validação de magic bytes (`finfo`), `ETag`/`304`, GC automático por teto de disco (MB) e painel Dark Cockpit em `/admin/media` (desativável sem quebrar imagens). |
| **DomainMCP** | [hadelrachid/domain_mcp](https://github.com/hadelrachid/domain_mcp) | ✅ Estável e Homologado | `v1.1.0` | Servidor **MCP (Model Context Protocol — JSON-RPC 2.0 sobre Streamable HTTP `POST /api/mcp`)** nativo para PHP compartilhado (sem daemon externo): conecta **Antigravity, Claude Desktop e Cursor** ao ecossistema via hook aberto `domain_mcp.register`, com tokens SHA-256 escopados (`orders:read`, `fulfillment:read`, `catalog:read`, `blog:*`), rate limit pré-auth por IP e por token, auditoria JSONL em `/admin/mcp`, suporte a Batch/`resources/templates/list` e Hard-Deny financeiro. |
| **DomainDrop** | [hadelrachid/domain_drop](https://github.com/hadelrachid/domain_drop) | ✅ Estável e Homologado | `v2.19.3` | Motor híbrido de **Dropshipping (API Oficial AliExpress) + Estoque Próprio Nacional (`OWN_*`)** com baixa automática de estoque (`flock` + idempotência), fila Outbox assíncrona de despacho, avaliações 100% factuais, feed Google Shopping sanitizado (`MerchantFeedItemBuilder`), disputas em 2 Pernas + RMA, estorno 1-clique e **plugues MCP read-only** (`catalog_*`, `domain_drop_get_tracking`, `domain_drop_get_dispatch_status`). |
| **Store Customizer** | [hadelrachid/store_customizer](https://github.com/hadelrachid/store_customizer) | ✅ Estável e Homologado | `v1.0.2` | Painel **White-Label de Identidade Visual** para lojas `FlexTheme` + `DomainDrop`: configure nome, slogan, logo, favicon, cartão OpenGraph, cores, Modo Claro/Escuro, barra superior, Hero, menus extras, WhatsApp, redes sociais, Google Tag (`GTM-*`/`G-*`) e rodapé em `/admin/store-customizer` sem editar código. |
| **DomainBlog** | [hadelrachid/domain_blog](https://github.com/hadelrachid/domain_blog) | ✅ Estável e Homologado | `v2.7.0` | Portal Editorial Magazine, **Reviews e Landing Pages** em 11 blocos (OCP + hook `domain_blog.blocks.register`): Assistente IA multi-provedor (Gemini, DeepSeek, ChatGPT, Claude) + **Modo Zero-API (Prompt Kit + Importer)**, **plugues MCP** (`blog_list_posts`, `blog_create_draft` estritamente em rascunho, `blog_toggle_pause`), Card de Oferta com UTM automático, FAQ Schema.org `FAQPage` e `/sitemap.xml`. |
| **DomainCommerce** | [hadelrachid/commerce](https://github.com/hadelrachid/commerce) | ✅ Estável e Homologado | `v2.11.0` | Motor de comércio eletrônico, carrinho multi-item, checkout unificado (Mercado Pago Pix 10min + webhook absoluto + Refunds API 1-clique + ledger `commerce_refunds`, InfinitePay, PayPal Orders v2, Stripe), alertas por e-mail, Outbox/Reconciler atômico e **plugue MCP read-only** (`commerce_get_order_status` zero PII). |
| **Dropship Sandbox** | [hadelrachid/dropship_sandbox](https://github.com/hadelrachid/dropship_sandbox) | ✅ Estável e Homologado | `v1.1.1` | Disjuntor paralelo de homologação para `DomainDrop` + `DomainCommerce`: modos explícitos `SANDBOX_FULL` (zero cobrança real) e `LIVE_PAYMENT_TEST` (teto R$ 5,00), trava `flock`, exclusão de itens `SANDBOX_*` do catálogo público e simulador completo de rastreio. |
| **DomainMarketplace** | [hadelrachid/marketplace](https://github.com/hadelrachid/marketplace) | ✅ Estável e Homologado | `v1.0.2` | Loja oficial de **Plugins e Temas** integrada ao CockPit (`/admin/plugins/store` e `/admin/themes/store`) com instalação em 1 clique, verificação SHA-256 Zero-Trust, sincronização bidirecional com o Painel de Temas, resolução automática de dependências e banners promocionais. |
| **SEO & Theme Engine** | [hadelrachid/seo](https://github.com/hadelrachid/seo) | ✅ Estável e Homologado | `v2.9.22` | Otimização SEO, auditoria Lighthouse 4 pilares via PageSpeed API v5 (100/100/100/100 Mobile / 100 Desktop), cartões OpenGraph `1200×630` completos, `/sitemap.xml`, `/robots.txt`, feed Google Shopping blindado (`identifier_exists`, galeria, frete factual), plugue `media.resolve_url` e redirecionamentos 301/302. |
| **FlexTheme & Builder** | [hadelrachid/flextheme](https://github.com/hadelrachid/flextheme) | ✅ Estável e Homologado | `v2.8.14` | Motor visual com Full Site Editing (FSE), 14 blocos modulares dinâmicos, editor visual Drag & Drop e suporte completo a temas desacoplados. |
| **Academy LMS** | [hadelrachid/academy](https://github.com/hadelrachid/academy) | ✅ Estável e Homologado | `v2.8.6` | Plataforma EAD completa com gestão de cursos, módulos, player multimídia, leitor de PDF e certificação. |
| **RachidD Analytics** | [hadelrachid/analytics](https://github.com/hadelrachid/analytics) | ✅ Estável e Homologado | `v2.8.6` | Monitoramento analítico de acessos em tempo real, privado e nativo, sem dependência de scripts externos. |
| **Rádio Online** | [hadelrachid/radio_online](https://github.com/hadelrachid/radio_online) | ✅ Estável e Homologado | `v2.8.6` | Reprodutor e widget de streaming de áudio ao vivo integrado aos layouts e barras do sistema. |
| **Clock Widget** | [hadelrachid/clock_widget](https://github.com/hadelrachid/clock_widget) | ✅ Estável e Homologado | `v2.8.6` | Widget de relógio digital customizável para cabeçalhos e dashboards do CockPit. |
| **DomainMultiLang** | [hadelrachid/multilang](https://github.com/hadelrachid/multilang) | 🚧 Em Desenvolvimento | `Roadmap` | Internacionalização automática **Multi-Idioma (`PT / EN / ES`)** e **Multi-Moeda (`BRL / USD / EUR`)** com detecção de país/navegador, traduções em banco e SEO `hreflang`. |

---

## 🏆 Solução de E-Commerce & Dropshipping Homologada em Produção

Os dois motores principais que formam a **Solução de E-Commerce Dropshipping** atingiram maturidade plena após auditoria arquitetural SOLID, endurecimento de segurança SSL/CSRF e cobertura completa por testes automatizados:

* **[DomainMedia (`v1.0.0`)](https://github.com/hadelrachid/domain_media):** Container de cache de imagens sob demanda (`/media/cache/{hash}.{ext}`) com proteção anti-SSRF, whitelist de CDNs, GC automático por limite de disco e fallback instantâneo quando desativado.
* **[DomainMCP (`v1.1.0`)](https://github.com/hadelrachid/domain_mcp):** Servidor MCP oficial (JSON-RPC 2.0 sobre Streamable HTTP `POST /api/mcp`) para conectar agentes de IA (Antigravity, Claude Desktop, Cursor) ao ecossistema com tokens SHA-256 escopados, rate limit, auditoria JSONL e Hard-Deny financeiro.
* **[DomainDrop (`v2.18.0`)](https://github.com/hadelrachid/domain_drop):** Loja híbrida **Dropshipping + Estoque Próprio (`OWN_*`)**, mineração via `ProductAssemblyLine`, sincronização oficial de preços/estoque/prazo preservando markup por produto, descontos "De / Por", categorias configuráveis, Inteligência de Demanda, disputas em 2 Pernas + RMA e plugues MCP públicos de catálogo.
* **[Store Customizer (`v1.0.2`)](https://github.com/hadelrachid/store_customizer):** Identidade Visual White-Label 100% configurável no CockPit para o tema genérico `dropstore_theme` (logo, cores, modo claro/escuro, menus, hero, WhatsApp e redes sociais).
* **[DomainBlog (`v2.7.0`)](https://github.com/hadelrachid/domain_blog):** Portal Editorial Magazine, Reviews e Landing Pages em 11 blocos (OCP) com Assistente IA + Modo Zero-API, plugues MCP (`blog_create_draft` sempre em rascunho), Categorias (`/blog/categoria/{slug}`), Schema.org (`Article` + `FAQPage`), sitemap automático e cards de oferta com rastreamento UTM.
* **[DomainCommerce (`v2.10.7`)](https://github.com/hadelrachid/commerce):** Checkout unificado de alta performance, carrinho multi-item, liquidação automática via Mercado Pago (Pix + Refunds API + ledger transacional `commerce_refunds`), InfinitePay, PayPal Orders v2 e Stripe, alertas por e-mail e Outbox/Reconciler idempotente.
* **[Dropship Sandbox (`v1.1.1`)](https://github.com/hadelrachid/dropship_sandbox):** Disjuntor paralelo de homologação com modos `SANDBOX_FULL` e `LIVE_PAYMENT_TEST` (teto R$ 5,00), trava `flock` e simulador de rastreio.

---

## 🏛️ Releases Consolidadas e Estáveis

Quando uma versão do sistema operacional é lançada, este repositório compila e anexa na aba **[Releases](https://github.com/hadelrachid/domain-system-plugins/releases)** o conjunto de pacotes `.zip` que foram exaustivamente validados pela suíte de testes de integração, garantindo risco zero para ambientes em produção.

---

## 🔬 Para Estudo e Análise de Código (Arquitetura Ring 3)

Todos os módulos operam sob a arquitetura **Ring 3 (Espaço de Usuário/Módulos)** do Domain-System:

* **Isolamento Total:** Plugins comunicam-se via contratos estritos (`Contracts/`) e o runtime seguro (`OsRuntimeInterface`), sem acesso direto e inseguro a drivers de banco.
* **Resiliência por Disjuntor:** Em caso de exceção crítica não tratada, o Circuit Breaker isola a falha, mantendo o site e o checkout no ar.
* **Migrações Autônomas:** Cada plugin executa e mantém seu próprio esquema de tabelas em `migrations/`.

Para clonar e estudar qualquer extensão:
```bash
# Exemplo: clonar o motor de dropshipping
git clone https://github.com/hadelrachid/domain_drop.git

# Exemplo: clonar o motor de e-commerce
git clone https://github.com/hadelrachid/commerce.git
```

---

## 🚀 Como Importar e Instalar no Domain-System (CockPit)

1. Baixe o pacote compactado (`.zip`) da versão estável na aba de **Releases** deste repositório ou no repositório individual do plugin.
2. Acesse o painel administrativo do seu site **Domain-System (CockPit)** em `/admin`.
3. No menu lateral, acesse **Módulos (Plugins)**.
4. No canto superior da página, clique no botão **Adicionar Novo**.
5. Selecione o arquivo `.zip` e clique em **Instalar Agora**.
6. O sistema descompactará o pacote na pasta canônica (`src/Plugins/{slug}`), executará as migrações e ligará o módulo.
7. Clique em **Ativar** para finalizar.

---

## 📄 Licença

Todos os módulos são distribuídos sob a licença livre **MIT**. Consulte o arquivo [LICENSE](LICENSE) para detalhes.
