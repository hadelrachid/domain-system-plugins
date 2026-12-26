# DomainCommerce (`v2.11.7`)

> Extensão oficial **Estável e Homologada** para o ecossistema **[Domain-System OS](https://github.com/hadelrachid/domain-system)**.

Motor de comércio eletrônico, carrinho multi-item, checkout unificado e liquidação financeira multigateway com arquitetura **SOLID** e zero dependências externas.

---

## ✨ Principais Recursos (`v2.11.7`)

- **Liquidação Financeira Multigateway:**
  - **Mercado Pago:** Pix Instantâneo (QR Code e Copia-e-Cola direto na tela), Cartão de Crédito até 12x, Boleto, Checkout Pro e **Refunds API 1-clique** com ledger transacional `commerce_refunds` (`FOR UPDATE` e idempotência), Webhook Secret (`x-signature` HMAC) e validação de credenciais.
  - **InfinitePay, PayPal & Stripe:** Integração oficial PayPal Orders v2, Stripe e InfinitePay com validação estrita de certificados SSL (`CURLOPT_SSL_VERIFYPEER => true`).
  - **Webhooks de Afiliados:** Suporte idempotente a Hotmart, Eduzz, Monetizze e ClickBank.
- **Carrinho Multi-Item & Regras de Segurança no Servidor:**
  - Cálculo 100% server-side de preços, variações, fretes e **limite máximo de 3 unidades por produto/pedido dropship** validado no carrinho e no checkout (HTTP 422 contra manipulação no front).
  - Guarda de estoque ao vivo (*fail-closed*) antes de aprovar o checkout.
- **Alertas de Vendas & Outbox Resiliente:**
  - Alertas instantâneos por e-mail para o lojista em tentativas de compra e vendas aprovadas, Outbox/Reconciler atômico de fulfillment e **plugue MCP read-only** (`commerce_get_order_status`, zero PII).
- **Integração Nativa via Eventos:**
  - Desacoplado via barramento de eventos (`payment.approved`, `payment.refunded`) com **DomainDrop** e **Academy LMS**.

---

## 📌 Requisitos

- **Domain-System OS (CockPit)** v2.9+ e **PHP 8.2+** (`pdo`, `curl`, `json`, `zip`).

---

## 📄 Licença

Distribuído sob a licença **MIT**. Consulte [LICENSE](LICENSE).
