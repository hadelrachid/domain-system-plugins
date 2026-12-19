<?php

declare(strict_types=1);

/**
 * Folha de estilos compartilhada entre o artigo publicado (`views/front/post.php`)
 * e o Visualizador na Web Ao Vivo (`views/admin/editor.php`), garantindo paridade 1:1
 * e os 3 modos de acessibilidade visual (Claro, Escuro e Alto Contraste + escala de fonte).
 */
return <<<'CSS'
    .dblog-post-page { background: transparent; padding: 1px 0; transition: background-color 0.22s ease; }
    .dblog-post-page[data-dblog-theme="dark"] { background: #0b0f17; }
    .dblog-post-page[data-dblog-theme="contrast"] { background: #000000; }

    .dblog-post-wrap { max-width: 880px; margin: 24px auto 56px; padding: 0 14px; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
    .dblog-article { background: #ffffff; color: #0f172a; border: 1px solid rgba(15,23,42,0.12); border-radius: 18px; padding: clamp(20px, 4vw, 42px); box-shadow: 0 16px 40px rgba(2,6,23,0.16); line-height: 1.75; --dblog-scale: 1; transition: background-color 0.22s ease, color 0.22s ease, border-color 0.22s ease; }
    .dblog-post-page[data-dblog-font="sm"] .dblog-article { --dblog-scale: 0.92; }
    .dblog-post-page[data-dblog-font="md"] .dblog-article { --dblog-scale: 1; }
    .dblog-post-page[data-dblog-font="lg"] .dblog-article { --dblog-scale: 1.14; }

    .dblog-a11y-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 14px; margin-bottom: 18px; border-radius: 12px; background: #f8fafc; border: 1px solid rgba(15,23,42,0.12); font-size: 12.5px; }
    .dblog-a11y-group { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
    .dblog-a11y-label { font-weight: 700; color: #475569; margin-right: 4px; font-size: 12px; }
    .dblog-a11y-btn { appearance: none; background: #ffffff; color: #0f172a; border: 1px solid rgba(15,23,42,0.2); border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 700; cursor: pointer; line-height: 1.2; transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease; }
    .dblog-a11y-btn:hover { border-color: #D4AF37; }
    .dblog-a11y-btn.active { background: #0f172a; color: #F0D060; border-color: #D4AF37; }

    .dblog-crumb { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 13px; color: #475569; margin-bottom: 14px; }
    .dblog-crumb a { color: #0f172a; font-weight: 700; text-decoration: none; }
    .dblog-crumb a:hover { color: #b45309; }
    .dblog-meta-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; font-size: 12.5px; color: #475569; margin-bottom: 10px; }
    .dblog-cat-chip { background: #fef3c7; color: #92400e; padding: 4px 11px; border-radius: 99px; font-weight: 800; text-transform: uppercase; text-decoration: none; font-size: 11px; letter-spacing: 0.4px; }
    .dblog-h1 { margin: 6px 0 14px; font-size: calc(clamp(24px, 4vw, 36px) * var(--dblog-scale)); line-height: 1.22; font-weight: 800; color: #0f172a; }
    .dblog-lead { margin: 0 0 20px; font-size: calc(16.5px * var(--dblog-scale)); color: #334155; line-height: 1.6; }
    .dblog-cover { width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 14px; margin: 14px 0 26px; display: block; background: #0f172a; }

    .dblog-paragraph { font-size: calc(16.5px * var(--dblog-scale)); margin: 0 0 18px; color: #1e293b; }
    .dblog-heading { margin: 30px 0 12px; color: #0f172a; font-weight: 800; line-height: 1.3; }
    .dblog-heading[id] { scroll-margin-top: 84px; }
    .dblog-inline-link { color: #059669; font-weight: 700; text-decoration: underline; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-inline-link { color: #34d399; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-inline-link { color: #fde047; }
    .dblog-affiliate-disclosure { margin: 10px 0 0; font-size: 11.5px; opacity: 0.78; line-height: 1.45; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-affiliate-disclosure { opacity: 1; color: #ffffff; }
    .dblog-h2 { font-size: calc(clamp(20px, 2.8vw, 25px) * var(--dblog-scale)); }
    .dblog-h3 { font-size: calc(clamp(18px, 2.4vw, 21px) * var(--dblog-scale)); }
    .dblog-h4 { font-size: calc(17px * var(--dblog-scale)); }
    .dblog-figure { margin: 24px 0; }
    .dblog-img { width: 100%; height: auto; border-radius: 12px; display: block; }
    .dblog-video-wrap { position: relative; width: 100%; aspect-ratio: 16 / 9; border-radius: 14px; overflow: hidden; background: #0f172a; box-shadow: 0 10px 26px rgba(2,6,23,0.16); }
    .dblog-video-wrap iframe, .dblog-video-wrap video { width: 100%; height: 100%; border: 0; display: block; }
    .dblog-caption { font-size: 13px; color: #475569; text-align: center; margin-top: 8px; }

    .dblog-table-block { margin: 26px 0; }
    .dblog-table-caption { font-size: 14.5px; font-weight: 800; color: #0f172a; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
    .dblog-table-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; border-radius: 12px; border: 1.5px solid rgba(212,175,55,0.45); box-shadow: 0 8px 22px rgba(2,6,23,0.08); background: #ffffff; }
    .dblog-table { width: 100%; border-collapse: collapse; min-width: 440px; font-size: calc(14.5px * var(--dblog-scale)); color: #1e293b; }
    .dblog-table thead th { background: #0f172a; color: #F0D060; font-weight: 800; text-align: left; padding: 13px 16px; border-bottom: 2px solid #D4AF37; white-space: nowrap; font-size: 13px; text-transform: uppercase; letter-spacing: 0.4px; }
    .dblog-table tbody td { padding: 12px 16px; border-bottom: 1px solid rgba(15,23,42,0.08); line-height: 1.45; }
    .dblog-table tbody tr.dblog-table-alt td { background: #f8fafc; }
    .dblog-table tbody tr:last-child td { border-bottom: none; }
    .dblog-table tbody tr:hover td { background: #fefce8; }
    .dblog-table td.dblog-table-key { font-weight: 800; color: #0f172a; white-space: nowrap; }

    .dblog-quote { margin: 22px 0; padding: 16px 20px; background: #fffbeb; border-left: 4px solid #D4AF37; border-radius: 0 12px 12px 0; color: #1e293b; font-size: calc(15.5px * var(--dblog-scale)); line-height: 1.65; }
    .dblog-list { margin: 0 0 18px; padding-left: 24px; color: #1e293b; font-size: calc(16px * var(--dblog-scale)); line-height: 1.75; }
    .dblog-list li { margin-bottom: 6px; }

    .dblog-pros-cons { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px; margin: 24px 0; }
    .dblog-pros { background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; padding: 16px 18px; color: #064e3b; }
    .dblog-cons { background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 16px 18px; color: #78350f; }
    .dblog-pros ul, .dblog-cons ul { margin: 10px 0 0; padding-left: 18px; }
    .dblog-pros li, .dblog-cons li { margin-bottom: 6px; font-size: calc(14.5px * var(--dblog-scale)); }

    .dblog-offer-card { display: flex; flex-wrap: wrap; gap: 18px; align-items: center; box-sizing: border-box; max-width: 100%; overflow: hidden; background: linear-gradient(135deg, #f8fafc, #ecfdf5); border: 2px solid #059669; border-radius: 16px; padding: 20px; margin: 28px 0; box-shadow: 0 12px 26px rgba(5,150,105,0.12); }
    .dblog-offer-media { flex: 0 0 auto; max-width: 100%; }
    .dblog-offer-media img { width: 150px; height: 150px; object-fit: cover; border-radius: 12px; display: block; }
    .dblog-offer-body { flex: 1 1 240px; min-width: 0; max-width: 100%; }
    .dblog-offer-badge { display: inline-block; max-width: 100%; box-sizing: border-box; background: #059669; color: #ffffff; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 4px 10px; border-radius: 99px; margin-bottom: 8px; line-height: 1.35; }
    .dblog-offer-title { margin: 0 0 8px; font-size: 19px; font-weight: 800; color: #0f172a; line-height: 1.3; overflow-wrap: break-word; }
    .dblog-offer-prices { display: flex; align-items: baseline; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
    .dblog-offer-was { text-decoration: line-through; color: #64748b; font-size: 14px; }
    .dblog-offer-disc { background: #fef3c7; color: #92400e; font-size: 12px; font-weight: 800; padding: 3px 8px; border-radius: 6px; }
    .dblog-offer-now { font-size: 26px; font-weight: 900; color: #047857; }
    .dblog-offer-cta { display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; max-width: 100%; min-height: 46px; background: #059669; color: #ffffff; text-decoration: none; padding: 11px 20px; border-radius: 10px; font-weight: 800; font-size: 15px; line-height: 1.3; text-align: center; white-space: normal; overflow-wrap: break-word; box-shadow: 0 6px 16px rgba(5,150,105,0.28); }
    .dblog-offer-cta:hover { background: #047857; }

    .dblog-cta-banner { box-sizing: border-box; max-width: 100%; overflow: hidden; background: linear-gradient(135deg, #0f172a, #1e293b); color: #ffffff; border: 2px solid rgba(245,158,11,0.5); border-radius: 16px; padding: 28px 22px; text-align: center; margin: 30px 0; }
    .dblog-cta-banner h3 { margin: 0 0 8px; font-size: 22px; color: inherit; }
    .dblog-cta-banner p { margin: 0 0 14px; font-size: 15px; color: inherit; opacity: 0.88; }
    .dblog-cta-btn { display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; max-width: 100%; min-height: 46px; background: #f59e0b; color: #0f172a; text-decoration: none; padding: 12px 22px; border-radius: 999px; font-weight: 900; font-size: 15px; line-height: 1.3; text-align: center; white-space: normal; overflow-wrap: break-word; }
    .dblog-cta-btn:hover { background: #fbbf24; }

    .dblog-faq { margin: 30px 0; }
    .dblog-faq h2, .dblog-faq h3 { color: #0f172a; margin-bottom: 12px; }
    .dblog-faq-item { background: #f8fafc; border: 1px solid rgba(15,23,42,0.12); border-radius: 10px; padding: 14px 16px; margin-bottom: 10px; }
    .dblog-faq-item summary { font-weight: 800; color: #0f172a; cursor: pointer; font-size: calc(15.5px * var(--dblog-scale)); }
    .dblog-faq-item p { margin: 10px 0 0; color: #334155; font-size: calc(14.5px * var(--dblog-scale)); }

    .dblog-tags-wrap { margin-top: 28px; display: flex; flex-wrap: wrap; gap: 6px; }
    .dblog-tag-pill { background: #f1f5f9; color: #334155; border: 1px solid rgba(15,23,42,0.1); padding: 4px 11px; border-radius: 99px; font-size: 12px; font-weight: 700; }

    .dblog-related { margin-top: 38px; padding-top: 24px; border-top: 2px solid rgba(15,23,42,0.08); }
    .dblog-related h2 { margin: 0 0 16px; font-size: 20px; font-weight: 800; color: #0f172a; }
    .dblog-related-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 14px; }
    .dblog-related-card { display: block; background: #f8fafc; border: 1px solid rgba(15,23,42,0.12); border-radius: 12px; padding: 14px 16px; text-decoration: none; color: #0f172a; transition: border-color 0.2s ease, transform 0.2s ease; }
    .dblog-related-card:hover { border-color: #D4AF37; transform: translateY(-2px); }

    /* ==================== MODO ESCURO (Conforto Visual Dark-Gold) ==================== */
    .dblog-post-page[data-dblog-theme="dark"] .dblog-article { background: #141a24; color: #e2e8f0; border-color: rgba(212,175,55,0.28); box-shadow: 0 18px 44px rgba(0,0,0,0.45); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-a11y-bar { background: #0f1520; border-color: rgba(212,175,55,0.28); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-a11y-label { color: #cbd5e1; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-a11y-btn { background: #1e293b; color: #f8fafc; border-color: rgba(255,255,255,0.18); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-a11y-btn.active { background: #D4AF37; color: #0b0f17; border-color: #F0D060; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-crumb,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-meta-bar,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-caption { color: #94a3b8; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-crumb a { color: #F0D060; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-cat-chip { background: rgba(245,158,11,0.18); color: #fcd34d; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-h1,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-heading,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table-caption,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-faq h2,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-faq h3,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-related h2 { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-lead,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-paragraph,
    .dblog-post-page[data-dblog-theme="dark"] .dblog-list { color: #e2e8f0; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table-scroll { background: #111827; border-color: rgba(212,175,55,0.45); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table { color: #e2e8f0; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table tbody td { border-bottom-color: rgba(255,255,255,0.08); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table tbody tr.dblog-table-alt td { background: #182132; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table tbody tr:hover td { background: rgba(212,175,55,0.12); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-table td.dblog-table-key { color: #F0D060; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-quote { background: #1c2433; color: #f8fafc; border-left-color: #D4AF37; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-pros { background: rgba(16,185,129,0.14); border-color: rgba(16,185,129,0.4); color: #d1fae5; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-cons { background: rgba(245,158,11,0.14); border-color: rgba(245,158,11,0.4); color: #fef3c7; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-offer-card { background: linear-gradient(135deg, #111827, #064e3b); border-color: #10b981; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-offer-title { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-offer-was { color: #94a3b8; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-offer-now { color: #34d399; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-faq-item { background: #1c2433; border-color: rgba(255,255,255,0.12); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-faq-item summary { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-faq-item p { color: #cbd5e1; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-tag-pill { background: #1e293b; color: #cbd5e1; border-color: rgba(255,255,255,0.12); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-related { border-top-color: rgba(212,175,55,0.22); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-related-card { background: #1c2433; border-color: rgba(255,255,255,0.12); color: #f8fafc; }

    /* ==================== MODO ALTO CONTRASTE (WCAG AAA) ==================== */
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-article { background: #000000; color: #ffffff; border: 2px solid #fde047; box-shadow: none; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-a11y-bar { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-a11y-label { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-a11y-btn { background: #000000; color: #ffffff; border: 2px solid #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-a11y-btn.active { background: #fde047; color: #000000; border-color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-crumb,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-meta-bar,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-caption,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-lead,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-paragraph,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-list,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-faq-item p { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-crumb a,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-h1,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-heading,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table-caption,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-faq h2,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-faq h3,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-faq-item summary,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-related h2,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-article a { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-cat-chip { background: #fde047; color: #000000; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table-scroll { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table thead th { background: #fde047; color: #000000; border-bottom: 2px solid #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table tbody td { border-bottom: 1px solid #ffffff; background: #000000; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table tbody tr.dblog-table-alt td { background: #111111; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-table td.dblog-table-key { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-quote,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-pros,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-cons,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-faq-item,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-related-card,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-card { background: #000000; color: #ffffff; border: 2px solid #fde047; }
    .dblog-offer-unavail-msg { margin: 0; font-size: 13.5px; color: #64748b; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-offer-unavail-msg { color: #cbd5e1; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-title,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-now { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-badge { background: #fde047; color: #000000; border: 1px solid #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-was,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-unavail-msg { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-article a.dblog-offer-cta,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-article a.dblog-cta-btn,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-offer-cta,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-cta-btn { background: #fde047; color: #000000 !important; border: 2px solid #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-tag-pill { background: #000000; color: #fde047; border: 1px solid #fde047; }

    .dblog-divider { border: 0; margin: 28px auto; }
    .dblog-divider-gold { height: 2px; width: 100%; background: linear-gradient(90deg, transparent, #D4AF37 25%, #F0D060 50%, #D4AF37 75%, transparent); opacity: 0.9; }
    .dblog-divider-subtle { height: 1px; width: 100%; background: rgba(15,23,42,0.16); }
    .dblog-divider-dots { display: flex; justify-content: center; align-items: center; gap: 12px; padding: 6px 0; }
    .dblog-divider-dots span { width: 7px; height: 7px; border-radius: 50%; background: #D4AF37; display: inline-block; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-divider-subtle { background: rgba(255,255,255,0.16); }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-divider-gold,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-divider-subtle { background: #fde047; height: 2px; opacity: 1; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-divider-dots span { background: #fde047; }

    .dblog-carousel { margin: 26px 0; border-radius: 14px; padding: 14px; background: rgba(15,23,42,0.04); border: 1px solid rgba(15,23,42,0.1); }
    .dblog-carousel-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
    .dblog-carousel-title { margin: 0; font-size: 16px; font-weight: 800; color: inherit; }
    .dblog-carousel-hint { font-size: 12px; color: #64748b; font-weight: 600; }
    .dblog-carousel-counter { font-size: 12px; font-weight: 700; padding: 3px 9px; border-radius: 99px; background: rgba(212,175,55,0.18); color: #92400e; white-space: nowrap; }
    .dblog-carousel-viewport { position: relative; border-radius: 12px; overflow: hidden; background: #0c1117; }
    .dblog-carousel-track { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; scroll-behavior: smooth; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
    .dblog-carousel-track::-webkit-scrollbar { display: none; }
    .dblog-carousel-slide { flex: 0 0 100%; width: 100%; margin: 0; scroll-snap-align: center; scroll-snap-stop: always; display: flex; flex-direction: column; }
    .dblog-carousel-media { width: 100%; aspect-ratio: 4 / 3; max-height: 480px; display: flex; align-items: center; justify-content: center; background: #0c1117; overflow: hidden; }
    .dblog-carousel-img { width: 100%; height: 100%; object-fit: contain; display: block; user-select: none; -webkit-user-drag: none; }
    .dblog-carousel-caption { padding: 10px 14px; font-size: 13.5px; line-height: 1.45; text-align: center; color: #e2e8f0; background: #111827; border-top: 1px solid rgba(255,255,255,0.08); }
    .dblog-car-nav { position: absolute; top: 50%; transform: translateY(-50%); z-index: 4; width: 38px; height: 38px; border-radius: 50%; border: 1px solid rgba(255,255,255,0.22); background: rgba(11,15,23,0.78); color: #fff; font-size: 24px; line-height: 1; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: background 0.15s ease, transform 0.15s ease; }
    .dblog-car-nav:hover { background: rgba(212,175,55,0.92); color: #0b0f17; }
    .dblog-car-prev { left: 10px; }
    .dblog-car-next { right: 10px; }
    .dblog-carousel-dots { display: flex; justify-content: center; align-items: center; gap: 7px; margin-top: 12px; flex-wrap: wrap; }
    .dblog-car-dot { width: 9px; height: 9px; padding: 0; border-radius: 99px; border: none; background: rgba(100,116,139,0.45); cursor: pointer; transition: width 0.2s ease, background 0.2s ease; }
    .dblog-car-dot.is-active { width: 22px; background: #d4af37; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-carousel { background: rgba(255,255,255,0.03); border-color: rgba(255,255,255,0.1); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-carousel-counter { background: rgba(212,175,55,0.2); color: #fde68a; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-carousel { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-carousel-counter { background: #fde047; color: #000000; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-car-dot.is-active { background: #fde047; }

    /* Callout (Dica / Atenção / Resumo / Cuidado) */
    .dblog-callout { margin: 24px 0; padding: 16px 20px; border-radius: 14px; border-left: 4px solid #3b82f6; background: #eff6ff; color: #1e3a8a; }
    .dblog-callout--warning { border-left-color: #f59e0b; background: #fffbeb; color: #78350f; }
    .dblog-callout--summary { border-left-color: #10b981; background: #ecfdf5; color: #064e3b; }
    .dblog-callout--danger { border-left-color: #ef4444; background: #fef2f2; color: #7f1d1d; }
    .dblog-callout-head { display: flex; align-items: center; gap: 8px; margin-bottom: 6px; font-size: calc(15.5px * var(--dblog-scale)); }
    .dblog-callout-title { font-weight: 800; color: inherit; }
    .dblog-callout-body p:last-child,
    .dblog-callout-body ul:last-child,
    .dblog-callout-body ol:last-child { margin-bottom: 0; }
    .dblog-callout-body .dblog-paragraph,
    .dblog-callout-body .dblog-list,
    .dblog-callout-body .dblog-heading { color: inherit; }
    .dblog-callout-body .dblog-paragraph { font-size: calc(15px * var(--dblog-scale)); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-callout { background: rgba(59,130,246,0.14); color: #dbeafe; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-callout--warning { background: rgba(245,158,11,0.14); color: #fef3c7; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-callout--summary { background: rgba(16,185,129,0.14); color: #d1fae5; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-callout--danger { background: rgba(239,68,68,0.15); color: #fee2e2; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-callout { background: #000000; color: #ffffff; border: 2px solid #fde047; border-left-width: 6px; }

    /* Review Verdict & Score */
    .dblog-verdict { margin: 28px 0; padding: 22px; border-radius: 16px; background: linear-gradient(135deg, #0f172a, #1e293b); color: #f8fafc; border: 2px solid rgba(212,175,55,0.55); box-shadow: 0 12px 28px rgba(2,6,23,0.18); }
    .dblog-verdict-top { display: flex; flex-wrap: wrap; gap: 18px; align-items: center; }
    .dblog-verdict-score { flex: 0 0 auto; width: 92px; height: 92px; border-radius: 18px; background: linear-gradient(135deg, #D4AF37, #F0D060); color: #0f172a; display: flex; flex-direction: column; align-items: center; justify-content: center; box-shadow: 0 6px 18px rgba(212,175,55,0.35); }
    .dblog-verdict-num { font-size: 32px; font-weight: 900; line-height: 1; }
    .dblog-verdict-max { font-size: 12px; font-weight: 800; opacity: 0.8; margin-top: 2px; }
    .dblog-verdict-meta { flex: 1 1 220px; min-width: 0; }
    .dblog-verdict-badge { display: inline-block; background: rgba(240,208,96,0.18); color: #F0D060; border: 1px solid rgba(240,208,96,0.4); font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 3px 10px; border-radius: 99px; margin-bottom: 6px; }
    .dblog-verdict-title { margin: 0 0 6px; font-size: 20px; font-weight: 800; color: #ffffff; }
    .dblog-verdict-summary { margin: 0; font-size: calc(14.5px * var(--dblog-scale)); color: #cbd5e1; line-height: 1.55; }
    .dblog-verdict-criteria { margin-top: 18px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.12); display: grid; grid-template-columns: repeat(auto-fit, minmax(min(210px, 100%), 1fr)); gap: 12px 18px; }
    .dblog-verdict-crit-head { display: flex; justify-content: space-between; font-size: 13px; color: #e2e8f0; margin-bottom: 5px; }
    .dblog-verdict-crit-head strong { color: #F0D060; }
    .dblog-verdict-bar { height: 8px; border-radius: 99px; background: rgba(255,255,255,0.14); overflow: hidden; }
    .dblog-verdict-bar span { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #10b981, #F0D060); }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-verdict { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-verdict-score { background: #fde047; color: #000000; }

    /* Comparison Grid (Comparativo Lado a Lado) */
    .dblog-compare-wrap { margin: 28px 0; }
    .dblog-compare-title { margin: 0 0 14px; font-size: calc(20px * var(--dblog-scale)); font-weight: 800; color: inherit; }
    .dblog-compare-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(220px, 100%), 1fr)); gap: 14px; }
    .dblog-compare-card { display: flex; flex-direction: column; background: #f8fafc; border: 1.5px solid rgba(15,23,42,0.14); border-radius: 14px; padding: 16px; box-shadow: 0 6px 16px rgba(2,6,23,0.06); }
    .dblog-compare-badge { align-self: flex-start; background: #0f172a; color: #F0D060; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 3px 9px; border-radius: 99px; margin-bottom: 10px; }
    .dblog-compare-media { width: 100%; aspect-ratio: 4 / 3; border-radius: 10px; overflow: hidden; background: #ffffff; margin-bottom: 10px; display: flex; align-items: center; justify-content: center; }
    .dblog-compare-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .dblog-compare-name { margin: 0 0 6px; font-size: 16.5px; font-weight: 800; color: #0f172a; line-height: 1.3; }
    .dblog-compare-price { font-size: 20px; font-weight: 900; color: #047857; margin-bottom: 10px; }
    .dblog-compare-list { list-style: none; padding: 0; margin: 0 0 14px; font-size: calc(13.5px * var(--dblog-scale)); color: #334155; flex: 1 1 auto; }
    .dblog-compare-list li { margin-bottom: 5px; line-height: 1.45; }
    .dblog-compare-cta { display: inline-flex; align-items: center; justify-content: center; min-height: 42px; background: #059669; color: #ffffff !important; text-decoration: none; font-weight: 800; font-size: 14px; border-radius: 10px; padding: 9px 14px; margin-top: auto; }
    .dblog-compare-cta:hover { background: #047857; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-compare-card { background: #1e293b; border-color: rgba(255,255,255,0.14); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-compare-name { color: #f8fafc; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-compare-price { color: #34d399; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-compare-list { color: #cbd5e1; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-compare-card { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-compare-badge { background: #fde047; color: #000000; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-compare-name,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-compare-price { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-compare-list { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-compare-cta { background: #fde047; color: #000000 !important; border: 2px solid #ffffff; }

    /* Coupon Box */
    .dblog-coupon-box { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 16px; margin: 26px 0; padding: 18px 20px; border-radius: 14px; border: 2px dashed #d97706; background: #fffbeb; color: #0f172a; }
    .dblog-coupon-info { flex: 1 1 240px; min-width: 0; }
    .dblog-coupon-tag { display: inline-block; background: #f59e0b; color: #0f172a; font-size: 11px; font-weight: 900; text-transform: uppercase; letter-spacing: 0.4px; padding: 3px 9px; border-radius: 99px; margin-bottom: 6px; }
    .dblog-coupon-title { margin: 0 0 4px; font-size: 18px; font-weight: 800; color: inherit; }
    .dblog-coupon-desc { margin: 0 0 4px; font-size: calc(14px * var(--dblog-scale)); color: #475569; }
    .dblog-coupon-exp { font-size: 12px; font-weight: 700; color: #b45309; }
    .dblog-coupon-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; max-width: 100%; }
    .dblog-coupon-code-wrap { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; max-width: 100%; box-sizing: border-box; background: #ffffff; border: 1.5px solid rgba(180,83,9,0.45); border-radius: 10px; padding: 5px 6px 5px 12px; }
    .dblog-coupon-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 16px; font-weight: 900; letter-spacing: 1px; color: #92400e; overflow-wrap: anywhere; word-break: break-word; }
    .dblog-coupon-copy { appearance: none; border: none; background: #0f172a; color: #F0D060; font-weight: 800; font-size: 12.5px; padding: 7px 11px; border-radius: 7px; cursor: pointer; }
    .dblog-coupon-copy:hover { background: #1e293b; }
    .dblog-coupon-cta { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; background: #059669; color: #ffffff !important; text-decoration: none; font-weight: 800; font-size: 14px; padding: 9px 16px; border-radius: 10px; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-coupon-box { background: rgba(245,158,11,0.1); color: #f8fafc; border-color: #f59e0b; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-coupon-desc { color: #cbd5e1; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-coupon-exp { color: #fde68a; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-coupon-code-wrap { background: #0f172a; border-color: rgba(245,158,11,0.5); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-coupon-code { color: #F0D060; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-box { background: #000000; color: #ffffff; border: 2px dashed #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-desc { color: #ffffff; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-exp { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-code-wrap { background: #000000; border-color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-code { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-copy,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-coupon-cta { background: #fde047; color: #000000 !important; border: 1px solid #ffffff; }

    /* Steps (Passo a Passo) */
    .dblog-steps { margin: 26px 0; }
    .dblog-steps-heading { margin: 0 0 14px; font-size: calc(19px * var(--dblog-scale)); font-weight: 800; color: inherit; }
    .dblog-steps-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 12px; }
    .dblog-step-item { display: flex; gap: 14px; align-items: flex-start; background: #f8fafc; border: 1px solid rgba(15,23,42,0.1); border-radius: 12px; padding: 14px 16px; }
    .dblog-step-num { flex: 0 0 auto; width: 32px; height: 32px; border-radius: 50%; background: #0f172a; color: #F0D060; font-weight: 900; font-size: 14px; display: inline-flex; align-items: center; justify-content: center; }
    .dblog-step-body { flex: 1 1 auto; min-width: 0; }
    .dblog-step-title { display: block; font-size: calc(15.5px * var(--dblog-scale)); font-weight: 800; color: #0f172a; margin-bottom: 4px; }
    .dblog-step-desc { margin: 0; font-size: calc(14.5px * var(--dblog-scale)); color: #334155; line-height: 1.55; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-step-item { background: #1e293b; border-color: rgba(255,255,255,0.12); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-step-title { color: #f8fafc; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-step-desc { color: #cbd5e1; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-step-item { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-step-num { background: #fde047; color: #000000; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-step-title { color: #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-step-desc { color: #ffffff; }

    /* Table of Contents (Sumário Automático) */
    .dblog-toc { margin: 22px 0 26px; padding: 16px 20px; border-radius: 14px; background: #f8fafc; border: 1px solid rgba(15,23,42,0.12); }
    .dblog-toc-title { font-weight: 800; font-size: 14px; text-transform: uppercase; letter-spacing: 0.4px; color: #0f172a; margin-bottom: 10px; }
    .dblog-toc-list { margin: 0; padding-left: 20px; display: grid; gap: 6px; font-size: calc(14.5px * var(--dblog-scale)); }
    .dblog-toc-list a { color: #1d4ed8; text-decoration: none; font-weight: 600; }
    .dblog-toc-list a:hover { text-decoration: underline; }
    .dblog-toc-lvl-3 { margin-left: 16px; font-size: 0.94em; }
    .dblog-toc-lvl-4 { margin-left: 32px; font-size: 0.9em; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-toc { background: #1e293b; border-color: rgba(255,255,255,0.12); }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-toc-title { color: #F0D060; }
    .dblog-post-page[data-dblog-theme="dark"] .dblog-toc-list a { color: #7dd3fc; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-toc { background: #000000; border: 2px solid #fde047; }
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-toc-title,
    .dblog-post-page[data-dblog-theme="contrast"] .dblog-toc-list a { color: #fde047; }

    @media (max-width: 768px) {
        .dblog-offer-card { padding: 16px; }
        .dblog-offer-media { width: 100%; }
        .dblog-offer-media img { width: 100%; height: auto; aspect-ratio: 1 / 1; max-width: 220px; margin: 0 auto; }
        .dblog-offer-cta, .dblog-cta-btn { width: 100%; font-size: 14px; padding: 11px 14px; }
        .dblog-coupon-actions { width: 100%; }
        .dblog-coupon-cta { width: 100%; box-sizing: border-box; }
        .dblog-carousel { padding: 10px; }
        .dblog-carousel-media { aspect-ratio: 1 / 1; max-height: 380px; }
        .dblog-car-nav { width: 32px; height: 32px; font-size: 20px; }
    }
CSS;
