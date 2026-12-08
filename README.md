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
| **DomainDrop** | [hadelrachid/domain_drop](https://github.com/hadelrachid/domain_drop) | ✅ Estável e Homologado | `v2.11.6` | Motor autônomo de dropshipping com API oficial do AliExpress (App ISV + despacho controlado Auto Pay), arquitetura SOLID (Linha de Montagem e Controladores SRP), rastreamento abstrato (`TrackingContainerInterface`), tabela `/meus-pedidos`, disputas em 2 Pernas com estorno 1-clique no Mercado Pago, variações elétricas/tamanhos/cores, abas Markdown/SEO e `MessageToast`. |
| **DomainCommerce** | [hadelrachid/commerce](https://github.com/hadelrachid/commerce) | ✅ Estável e Homologado | `v2.10.6` | Motor de comércio eletrônico, carrinho multi-item com trilha comportamental, checkout unificado (Mercado Pago Pix 10min + webhook absoluto + Refunds API 1-clique, InfinitePay, PayPal Orders v2, Stripe), alertas de vendas por e-mail com teste SMTP ao vivo e Outbox/Reconciler atômico. |
| **Dropship Sandbox** | [hadelrachid/dropship_sandbox](https://github.com/hadelrachid/dropship_sandbox) | ✅ Estável e Homologado | `v1.0.2` | Disjuntor paralelo de homologação para `DomainDrop` + `DomainCommerce`: substitui a API do AliExpress por contrato (`SandboxAliExpressApiClient`), simula despacho e etapas de rastreio até entrega e protege o checkout em fase de testes sem afetar pedidos reais. |
| **DomainMarketplace** | [hadelrachid/marketplace](https://github.com/hadelrachid/marketplace) | ✅ Estável e Homologado | `v1.0.1` | Loja oficial de **Plugins e Temas** integrada ao CockPit (`/admin/plugins/store` e `/admin/themes/store`) com instalação em 1 clique, verificação SHA-256 Zero-Trust, resolução automática de dependências e banners promocionais. |
| **SEO & Theme Engine** | [hadelrachid/seo](https://github.com/hadelrachid/seo) | ✅ Estável e Homologado | `v2.9.7` | Otimização para buscadores (SEO), auditoria Lighthouse 4 pilares com gráficos SVG animados e API Key PageSpeed (97% Mobile / 94% Desktop), `/sitemap.xml`, `/robots.txt`, feed Google Shopping, JSON-LD Schema.org, OpenGraph/WhatsApp Cards e redirecionamentos 301/302 anti-404. |
| **FlexTheme & Builder** | [hadelrachid/flextheme](https://github.com/hadelrachid/flextheme) | ✅ Estável e Homologado | `v2.8.11` | Motor visual com Full Site Editing (FSE), 14 blocos modulares dinâmicos, editor visual Drag & Drop e suporte completo a temas desacoplados. |
| **Academy LMS** | [hadelrachid/academy](https://github.com/hadelrachid/academy) | ✅ Estável e Homologado | `v2.8.6` | Plataforma EAD completa com gestão de cursos, módulos, player multimídia, leitor de PDF e certificação. |
| **RachidD Analytics** | [hadelrachid/analytics](https://github.com/hadelrachid/analytics) | ✅ Estável e Homologado | `v2.8.6` | Monitoramento analítico de acessos em tempo real, privado e nativo, sem dependência de scripts externos. |
| **Rádio Online** | [hadelrachid/radio_online](https://github.com/hadelrachid/radio_online) | ✅ Estável e Homologado | `v2.8.6` | Reprodutor e widget de streaming de áudio ao vivo integrado aos layouts e barras do sistema. |
| **Clock Widget** | [hadelrachid/clock_widget](https://github.com/hadelrachid/clock_widget) | ✅ Estável e Homologado | `v2.8.6` | Widget de relógio digital customizável para cabeçalhos e dashboards do CockPit. |
| **DomainMultiLang** | [hadelrachid/multilang](https://github.com/hadelrachid/multilang) | 🚧 Em Desenvolvimento | `Roadmap` | Internacionalização automática **Multi-Idioma (`PT / EN / ES`)** e **Multi-Moeda (`BRL / USD / EUR`)** com detecção de país/navegador, traduções em banco e SEO `hreflang`. |

---

## 🏆 Solução de E-Commerce & Dropshipping Homologada em Produção

Os dois motores principais que formam a **Solução de E-Commerce Dropshipping** atingiram maturidade plena após auditoria arquitetural SOLID, endurecimento de segurança SSL/CSRF e cobertura completa por testes automatizados:

* **[DomainDrop (`v2.11.6`)](https://github.com/hadelrachid/domain_drop):** Mineração de produtos via `ProductAssemblyLine`, conexão OAuth2 oficial com a API do AliExpress + despacho controlado com Auto Pay, esteira abstrata de rastreamento, disputas em 2 Pernas com estorno 1-clique no Mercado Pago e interface reativa com `MessageToast`.
* **[DomainCommerce (`v2.10.6`)](https://github.com/hadelrachid/commerce):** Checkout unificado de alta performance, carrinho multi-item, liquidação automática via Mercado Pago (Pix + Refunds API), InfinitePay, PayPal Orders v2 e Stripe, alertas por e-mail e Outbox/Reconciler idempotente.
* **[Dropship Sandbox (`v1.0.2`)](https://github.com/hadelrachid/dropship_sandbox):** Disjuntor paralelo de homologação para simular AliExpress, rastreio e testes seguros sem tocar em pedidos reais.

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
