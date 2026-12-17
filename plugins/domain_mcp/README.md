# DomainMCP 🔌

> Servidor **MCP (Model Context Protocol — JSON-RPC 2.0 sobre Streamable HTTP)** oficial do **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

Conecte agentes de IA (**Antigravity, Claude Desktop, Cursor**) diretamente ao ecossistema DomainSystem via `POST /api/mcp`, 100% compatível com hospedagem PHP compartilhada (sem daemon Node/Python).

## ✨ Recursos Principais

- **Protocolo MCP `2025-03-26` (Streamable HTTP):** suporta `initialize`, `ping`, `tools/list`, `tools/call`, `resources/list`, `resources/templates/list`, `resources/read`, `prompts/list`, `prompts/get` e Batch JSON-RPC (até 20 chamadas).
- **Segurança Zero-Trust:** tokens `dsmcp_*` com hash SHA-256 (`flock` + `chmod 0600`), escopos de menor privilégio (`ecosystem:read`, `catalog:read`, `blog:read`, `blog:draft`, `blog:manage`, `orders:read`, `fulfillment:read`, `site:preview`), rate limit pré-auth por IP e por token, limite de 512 KB, auditoria JSONL e **Hard-Deny financeiro** (nunca aprova pagamentos, reembolsos ou Auto Pay).
- **Plugável via Hook:** qualquer plugin do ecossistema expõe tools, resources e prompts escutando `domain_mcp.register`.
- **Painel Dark Cockpit (`/admin/mcp`):** emissão/revogação de tokens, snippet pronto para clientes MCP, plugues conectados e auditoria recente.

## 📄 Licença

Distribuído sob a licença **MIT**.
