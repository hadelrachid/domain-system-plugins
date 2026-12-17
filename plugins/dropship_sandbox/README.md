# Dropship Sandbox (`v1.1.1`) — Plugin Domain-System OS

> Extensão oficial de homologação isolada e Disjuntor (Circuit Breaker) para **[Domain-System OS](https://github.com/hadelrachid/domain-system)** (`DomainDrop` + `DomainCommerce`).

## ✨ Principais Recursos (`v1.1.1`)
- **Dois Modos Explícitos de Operação:**
  - **`SANDBOX_FULL`:** simula o fluxo completo sem cobrança real utilizando `SandboxPaymentGateway` via hook `commerce.resolve_gateway`.
  - **`LIVE_PAYMENT_TEST`:** permite validar pagamentos reais em produção com trava rígida de teto (**R$ 5,00**) via `commerce.checkout.before_process`.
- **Disjuntor ON/OFF da API AliExpress:** intercepta chamadas reais via `domain_drop.resolve_api_client` (`SandboxAliExpressApiClient`) com persistência atômica (`flock` + gravação temporária/rename em `SandboxGateStorage`).
- **Ciclo de Vida de Produtos de Teste (`SANDBOX_*`):** isolamento automático do catálogo público e da fila de sincronização de preços para que itens de homologação nunca vazem para clientes reais.
- **Simulador de Rastreamento Ponta a Ponta:** avança pedidos de teste em todas as etapas (`created` → `posted` → `in_transit` → `out_for_delivery` → `delivered`) disparando eventos reais `domain_drop.tracking.updated`.

## 📄 Licença
MIT
