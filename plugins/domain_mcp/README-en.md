# DomainMCP 🔌

> Official **MCP (Model Context Protocol — JSON-RPC 2.0 over Streamable HTTP)** server for **[Domain-System OS (CockPit)](https://github.com/hadelrachid/domain-system)**.

Connect AI agents (**Antigravity, Claude Desktop, Cursor**) directly to the DomainSystem ecosystem via `POST /api/mcp`, 100% compatible with shared PHP 8.2 hosting (no external daemon required).

## ✨ Key Features

- **MCP `2025-03-26` (Streamable HTTP):** supports `initialize`, `ping`, `tools/list`, `tools/call`, `resources/list`, `resources/templates/list`, `resources/read`, `prompts/list`, `prompts/get`, and JSON-RPC Batch (max 20).
- **Zero-Trust Security:** SHA-256 hashed `dsmcp_*` tokens (`flock` + `chmod 0600`), least-privilege scopes (`ecosystem:read`, `catalog:read`, `blog:read`, `blog:draft`, `blog:manage`, `orders:read`, `fulfillment:read`, `site:preview`), pre-auth IP and per-token rate limiting, 512 KB payload cap, JSONL audit log, and **Financial Hard-Deny** (no Auto Pay, no refunds, drafts only).
- **Hook-Based Extensibility:** any ecosystem plugin registers tools, resources, and prompts via `domain_mcp.register`.
- **Dark Cockpit Admin Panel (`/admin/mcp`):** token creation/revocation, ready-to-paste client snippet, connected plugs, and recent audit log.

## 📄 License

Distributed under the **MIT** license.
