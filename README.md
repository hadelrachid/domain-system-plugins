# Domain-System Plugins Hub 🚀

> Catálogo central, diretório oficial e canal de curadoria de extensões para o **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

Este repositório atua como o **Portal Central e Canal Oficial de Estabilidade** do ecossistema:

1. **Desenvolvimento Ágil e Independente:** Cada plugin possui seu próprio repositório dedicado no GitHub para evolução rápida, testes e controle de ciclo de vida granular.
2. **Canal Oficial de Curadoria:** As releases publicadas neste repositório agregador representam os pacotes **estáveis, homologados e certificados** para produção junto às versões correspondentes do Core OS (`1.200+` testes automatizados).

Todos os módulos são distribuídos sob a licença **MIT** e exigem o **Domain-System OS** para funcionar.

---

## 📊 Matriz de Plugins e Status Atual (Dezembro/2026)

| Plugin / Módulo | Repositório Dedicado | Status Atual | Versão Estável | Foco Principal |
| :--- | :--- | :---: | :---: | :--- |
| **DomainDrop** | [hadelrachid/domain_drop](https://github.com/hadelrachid/domain_drop) | ✅ Estável e Homologado | `v2.24.1` | Motor híbrido **Dropshipping AliExpress (OAuth2 + Auto Pay + Rastreio 6h) + Estoque Próprio (`OWN_*`)**: precificação por variação (checkbox inteligente), Sentinela de Saúde com pausa automática no Blog, limite de 3 unid., 4 e-mails transacionais com cronograma/contagem regressiva, `/minha-conta` responsivo mobile, **Age Gate (+18)** e plugues MCP. |
| **DomainBlog** | [hadelrachid/domain_blog](https://github.com/hadelrachid/domain_blog) | ✅ Estável e Homologado | `v2.10.1` | Portal Editorial, **Reviews de Utilidade Pública e Landing Pages** em blocos (OCP): **medidor nativo de Leituras Humanas + Cliques + CTR (%)** com filtro de bots e exclusão do admin, pausa automática ao esgotar produto no `DomainDrop`, **Age Gate (+18)** compartilhado com a loja, IA multi-provedor, plugues MCP e zero `confirm()`/`prompt()` nativos. |
| **DomainMedia** | [hadelrachid/domain_media](https://github.com/hadelrachid/domain_media) | ✅ Estável e Homologado | `v2.1.0` | **Ingestão Antecipada, Variantes WebP (`thumb`/`gallery`/`original`) e Entrega Estática LiteSpeed** (~2 ms, zero PHP): anti-SSRF IPv4/IPv6 + DNS pinning, lock por hash, **limpeza automática de `.lock` antigos (>24h)** e **Garbage Collector de mídias órfãs** (`/admin/media`) com guarda de segurança. |
| **DomainCommerce** | [hadelrachid/commerce](https://github.com/hadelrachid/commerce) | ✅ Estável e Homologado | `v2.11.7` | Motor de e-commerce, carrinho multi-item, checkout unificado (Mercado Pago Pix/Cartão + Refunds API 1-clique, InfinitePay, PayPal Orders v2, Stripe), limite server-side de 3 unid. dropship, guarda de estoque *fail-closed*, alertas por e-mail, Outbox/Reconciler e plugue MCP `commerce_get_order_status`. |
| **DomainMCP** | [hadelrachid/domain_mcp](https://github.com/hadelrachid/domain_mcp) | ✅ Estável e Homologado | `v1.1.3` | Servidor **MCP (JSON-RPC 2.0 sobre Streamable HTTP `POST /api/mcp`)** nativo para PHP compartilhado: conecta **Antigravity, Claude Desktop e Cursor** via hook `domain_mcp.register`, tokens SHA-256 escopados, rate limit, auditoria JSONL e Hard-Deny financeiro. |
| **SEO & Theme Engine** | [hadelrachid/seo](https://github.com/hadelrachid/seo) | ✅ Estável e Homologado | `v2.9.28` | Otimização SEO, auditoria Lighthouse 4 pilares via PageSpeed API v5, OpenGraph `1200×630`, `/sitemap.xml`, `/robots.txt`, `/llms.txt`, `/feed/google-shopping.xml`, plugue `media.resolve_url` e redirecionamentos 301/302. |
| **DomainMultiLang** | [hadelrachid/multilang](https://github.com/hadelrachid/multilang) | ✅ Estável e Homologado | `v1.1.1` | Internacionalização **Multi-Idioma (`PT-BR / ES-ES / EN-US`)** e **Multi-Moeda (`BRL / EUR / USD / GBP`)** com presets 1-clique, detecção automática e cache de traduções em banco (`core.i18n`). |
| **Store Customizer** | [hadelrachid/store_customizer](https://github.com/hadelrachid/store_customizer) | ✅ Estável e Homologado | `v1.0.2` | Painel **White-Label de Identidade Visual** para lojas `FlexTheme` + `DomainDrop` (`/admin/store-customizer`). |
| **Dropship Sandbox** | [hadelrachid/dropship_sandbox](https://github.com/hadelrachid/dropship_sandbox) | ✅ Estável e Homologado | `v1.1.2` | Disjuntor paralelo de homologação (`SANDBOX_FULL` e `LIVE_PAYMENT_TEST` com teto R$ 5,00), trava `flock` e simulador completo de rastreio. |
| **DomainMarketplace** | [hadelrachid/marketplace](https://github.com/hadelrachid/marketplace) | ✅ Estável e Homologado | `v1.0.2` | Loja oficial de **Plugins e Temas** integrada ao CockPit com instalação em 1 clique e verificação SHA-256 Zero-Trust. |
| **FlexTheme & Builder** | [hadelrachid/flextheme](https://github.com/hadelrachid/flextheme) | ✅ Estável e Homologado | `v2.8.15` | Motor visual Full Site Editing (FSE), blocos modulares dinâmicos e suporte a temas desacoplados (`rachidd_store`, `dropstore_theme`). |
| **RachidD Analytics** | [hadelrachid/analytics](https://github.com/hadelrachid/analytics) | ✅ Estável e Homologado | `v2.8.7` | Monitoramento analítico de acessos em tempo real, privado e nativo, sem scripts de terceiros. |
| **Academy LMS** | [hadelrachid/academy](https://github.com/hadelrachid/academy) | ✅ Estável e Homologado | `v2.8.6` | Plataforma EAD completa com gestão de cursos, módulos, player multimídia, leitor de PDF e certificação. |
| **Rádio Online** | [hadelrachid/radio_online](https://github.com/hadelrachid/radio_online) | ✅ Estável e Homologado | `v2.8.6` | Reprodutor e widget de streaming de áudio ao vivo integrado aos layouts do sistema. |
| **Clock Widget** | [hadelrachid/clock_widget](https://github.com/hadelrachid/clock_widget) | ✅ Estável e Homologado | `v2.8.6` | Widget de relógio digital customizável para cabeçalhos e dashboards do CockPit. |

---

## 🚀 Como Instalar no Domain-System (CockPit)

1. No painel `/admin`, acesse **Plugins → Loja (Marketplace)** e instale em 1 clique, **ou** baixe o `.zip` na aba de **[Releases](https://github.com/hadelrachid/domain-system-plugins/releases)** e envie em **Plugins → Adicionar Novo**.
2. Todas as atualizações possuem verificação criptográfica **SHA-256** e atualização atômica em 1 clique.

---

## 📄 Licença

Todos os módulos são distribuídos sob a licença livre **MIT**. Consulte o arquivo [LICENSE](LICENSE).
