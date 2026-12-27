# DomainDrop (`v2.24.3`)

> Extensão oficial **Estável e Homologada** para o ecossistema **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

Motor híbrido de **Dropshipping Internacional (API Oficial AliExpress + Auto Pay) + Estoque Próprio Físico (`OWN_*`)** com arquitetura **SOLID**, precificação individual por variação, Sentinela de Saúde do Fornecedor, Age Gate (+18), Inteligência de Demanda e esteira completa de pós-venda.

---

## ✨ Principais Recursos (`v2.24.3`)

- **Modo Híbrido: Dropshipping AliExpress + Estoque Próprio (`OWN_*`):**
  - Cadastro de produtos próprios direto pelo painel (`📦 + Produto Próprio`), baixa automática de estoque (`flock` + idempotência), fluxo manual de 5 etapas (`Pago → Processando → Enviado → Em Trânsito → Entregue`) e bloqueio automático de despacho AliExpress para itens `OWN_*`.
- **Integração Oficial AliExpress (OAuth2 + Auto Pay + Rastreamento):**
  - Autenticação OAuth2 com trava `flock`, cooldown de 5 min e normalização de `expire_time`; criação de pedido + **Auto Pay** (`aliexpress.ds.order.create`) com normalização ASCII de endereços/CPF/DDD; guarda de estoque ao vivo (*fail-closed*) e limite máximo de **3 unidades por pedido dropship**.
  - **Contrato formal de rastreamento (`AliExpressOrderTrackingReaderInterface`):** consulta primária obrigatória via **`aliexpress.ds.order.tracking.get`** (`ae_order_id` + `language` → `mail_no` + `detail_node_list`), fallback oficial via `aliexpress.trade.ds.order.get` e fallback legado `aliexpress.ds.order.get`.
  - **Cron canônico unificado (6h)** (`bin/sync_tracking.php`) que sincroniza rastreios AliExpress/Cainiao e drena a outbox de notificações com claim atômico e `lease_until` (120s).
- **Esteira de E-mails Transacionais & Experiência Mobile do Cliente:**
  - 4 e-mails independentes e idempotentes (*Pagamento Aprovado*, *Confirmado/Em Separação*, *Enviado com Rastreio* e *Entregue*) com barra visual de 4 etapas e quadro **Cronograma & Previsão do Pedido** (prazo de postagem + contagem regressiva estimada).
  - `/minha-conta` 100% responsivo no celular com cards empilhados e gaveta vertical de acompanhamento em 5 etapas.
- **Precificação Inteligente por Variação & Sentinela de Saúde:**
  - Modal de preço com checkbox **Precificar cada variação separadamente** (preço único limpo para roupas ou tabela individual de Custo / Markup % / Venda para pen drives, SSDs e HDs) + botão `ID #... 📋` em 1 clique nos cards.
  - **Sentinela de Saúde do Fornecedor** com barra de progresso em lote e eventos desacoplados (`domain_drop.product.unavailable` / `domain_drop.product.available`) que pausam/reativam automaticamente artigos vinculados no **DomainBlog**.
- **Age Gate (+18) para Lingeries & Sex Shop:**
  - Classificador `AdultContentClassifier` + modal `+18` compartilhado com o **DomainBlog**, desfoque de proteção em cards adultos (`/loja`), `/sexshop`, `/moda-intima?sub=intima` e páginas individuais `/produto/{slug}` com `<meta name="rating" content="adult">`.
- **Zero Diálogos Nativos do Navegador & Plugues MCP:**
  - 100% de confirmações e avisos via **`MessageToast`** / modais do sistema (zero `alert()`/`confirm()`).
  - Plugues MCP oficiais (`catalog_*`, `domain_drop_get_tracking`, `domain_drop_get_dispatch_status`).

---

## 📌 Requisitos

- **Domain-System OS (CockPit)** versão 2.9 ou superior.
- **PHP 8.2+** com extensões nativas `pdo`, `curl`, `json` e `zip` habilitadas.
- **DomainCommerce (`v2.11.7+`)** para liquidação financeira via Pix, Cartão, PayPal e Stripe.

---

## 🚀 Como Instalar no Domain-System (CockPit)

1. Instale em 1 clique pelo **Marketplace de Plugins** (`/admin/plugins/store`) ou baixe `domain_drop.zip` nas [Releases](https://github.com/hadelrachid/domain-system-plugins/releases/latest).
2. O sistema valida a integridade criptográfica (SHA-256), extrai em `src/Plugins/domain_drop`, executa as migrações e ativa o módulo.

---

## 📄 Licença

Distribuído sob a licença **MIT**. Consulte [LICENSE](LICENSE).
