<?php

declare(strict_types=1);

namespace DomainSystem\Plugins\domain_drop\Widgets;

use DomainSystem\Core\Contracts\DashboardWidgetProviderInterface;
use PDO;

/**
 * Widget de resumo e acesso rápido do DomainDrop no Dashboard Principal (/admin).
 */
final class DropshipWidgetProvider implements DashboardWidgetProviderInterface
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function getProviderName(): string
    {
        return 'DomainDrop (Dropshipping)';
    }

    public function getAvailableWidgets(): array
    {
        return [
            'domain_drop_overview' => [
                'title'       => '📦 DomainDrop — Acesso Rápido',
                'description' => 'Resumo de produtos ativos, fila de supervisão (draft) e pedidos dropshipping.',
            ],
        ];
    }

    public function renderWidget(string $widgetId): string
    {
        if ($widgetId !== 'domain_drop_overview') {
            return '';
        }

        $active = 0;
        $draft = 0;
        $pendingOrders = 0;

        try {
            $active = (int)$this->pdo->query("SELECT COUNT(*) FROM domain_drop_catalog WHERE status IN ('published','active')")->fetchColumn();
            $draft = (int)$this->pdo->query("SELECT COUNT(*) FROM domain_drop_catalog WHERE status = 'draft'")->fetchColumn();
        } catch (\Throwable $e) {
            // Tabela ainda não inicializada
        }

        try {
            $pendingOrders = (int)$this->pdo->query("SELECT COUNT(*) FROM domain_drop_orders WHERE status IN ('pending','paid','awaiting_dispatch','processing')")->fetchColumn();
        } catch (\Throwable $e) {
            // Tabela ainda não inicializada
        }

        $baseUrl = defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : '';
        $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<div style="display:flex; flex-direction:column; gap:14px;">
    <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:8px; text-align:center;">
        <div style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); border-radius:8px; padding:10px 6px;">
            <div style="font-size:22px; font-weight:800; color:#34d399;">{$active}</div>
            <div style="font-size:11px; color:var(--text-muted);">Ativos</div>
        </div>
        <div style="background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.25); border-radius:8px; padding:10px 6px;">
            <div style="font-size:22px; font-weight:800; color:#fbbf24;">{$draft}</div>
            <div style="font-size:11px; color:var(--text-muted);">Em Revisão</div>
        </div>
        <div style="background:rgba(56,189,248,0.08); border:1px solid rgba(56,189,248,0.25); border-radius:8px; padding:10px 6px;">
            <div style="font-size:22px; font-weight:800; color:#38bdf8;">{$pendingOrders}</div>
            <div style="font-size:11px; color:var(--text-muted);">Pedidos</div>
        </div>
    </div>
    <div style="display:flex; flex-wrap:wrap; gap:8px;">
        <a href="{$e($baseUrl . '/admin/dropship')}" class="btn" style="flex:1; font-size:11px !important; padding:6px 10px !important;">📦 Catálogo</a>
        <a href="{$e($baseUrl . '/admin/dropship/orders')}" class="btn" style="flex:1; font-size:11px !important; padding:6px 10px !important;">🚚 Pedidos</a>
        <a href="{$e($baseUrl . '/admin/dropship/miner')}" class="btn btn-activate" style="flex:1; font-size:11px !important; padding:6px 10px !important;">⛏️ Minerar</a>
    </div>
</div>
HTML;
    }
}
