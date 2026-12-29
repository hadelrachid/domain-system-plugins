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

        $linkStyle = 'display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:8px 10px; border-radius:7px; text-decoration:none; font-size:12px; font-weight:600; color:#e2e8f0; background:rgba(56,189,248,0.1); border:1px solid rgba(56,189,248,0.32); white-space:nowrap; box-sizing:border-box; transition:all .15s;';
        $ctaStyle = 'display:flex; align-items:center; justify-content:center; gap:6px; width:100%; padding:9px 12px; border-radius:7px; text-decoration:none; font-size:12.5px; font-weight:700; color:#ecfdf5; background:linear-gradient(135deg, rgba(16,185,129,0.22), rgba(5,150,105,0.38)); border:1px solid rgba(16,185,129,0.55); white-space:nowrap; box-sizing:border-box; transition:all .15s;';

        return <<<HTML
<div style="display:flex; flex-direction:column; gap:12px;">
    <div style="display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:8px; text-align:center;">
        <div style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.25); border-radius:8px; padding:10px 4px;">
            <div style="font-size:21px; font-weight:800; color:#34d399; line-height:1.1;">{$active}</div>
            <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Ativos</div>
        </div>
        <div style="background:rgba(245,158,11,0.08); border:1px solid rgba(245,158,11,0.25); border-radius:8px; padding:10px 4px;">
            <div style="font-size:21px; font-weight:800; color:#fbbf24; line-height:1.1;">{$draft}</div>
            <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Revisão</div>
        </div>
        <div style="background:rgba(56,189,248,0.08); border:1px solid rgba(56,189,248,0.25); border-radius:8px; padding:10px 4px;">
            <div style="font-size:21px; font-weight:800; color:#38bdf8; line-height:1.1;">{$pendingOrders}</div>
            <div style="font-size:11px; color:var(--text-muted); margin-top:4px;">Pedidos</div>
        </div>
    </div>
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
        <a href="{$e($baseUrl . '/admin/dropship')}" style="{$linkStyle}">📦 Catálogo</a>
        <a href="{$e($baseUrl . '/admin/dropship/orders')}" style="{$linkStyle}">🚚 Pedidos</a>
    </div>
    <a href="{$e($baseUrl . '/admin/dropship/miner')}" style="{$ctaStyle}">⛏️ Minerar Produtos</a>
</div>
HTML;
    }
}
