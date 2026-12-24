<?php

declare(strict_types=1);
?>
<div id="dblogDialogBackdrop" style="display:none; position:fixed; inset:0; background:rgba(2,6,23,0.78); backdrop-filter:blur(4px); z-index:10050; align-items:center; justify-content:center; padding:16px;">
    <div role="dialog" aria-modal="true" aria-labelledby="dblogDialogTitle" style="width:100%; max-width:440px; background:#111827; border:1px solid rgba(255,255,255,0.14); border-radius:14px; box-shadow:0 24px 60px rgba(0,0,0,0.65); overflow:hidden; color:#f8fafc; font-family:system-ui,-apple-system,sans-serif;">
        <div style="padding:16px 20px; border-bottom:1px solid rgba(255,255,255,0.08); display:flex; align-items:center; justify-content:space-between; gap:10px;">
            <strong id="dblogDialogTitle" style="font-size:15px; font-weight:800; color:#f8fafc;">Confirmação</strong>
            <button type="button" id="dblogDialogClose" aria-label="Fechar" style="background:transparent; border:none; color:#94a3b8; font-size:20px; line-height:1; cursor:pointer; padding:2px 6px;">&times;</button>
        </div>
        <div style="padding:18px 20px;">
            <p id="dblogDialogMessage" style="margin:0; font-size:13.5px; line-height:1.55; color:#cbd5e1; white-space:pre-line;"></p>
            <div id="dblogDialogInputWrap" style="display:none; margin-top:12px;">
                <input type="text" id="dblogDialogInput" style="width:100%; box-sizing:border-box; background:#090d14; border:1px solid rgba(56,189,248,0.45); color:#fff; padding:9px 12px; border-radius:8px; font-size:13.5px; outline:none;">
            </div>
        </div>
        <div style="padding:12px 20px 16px; display:flex; justify-content:flex-end; gap:10px; background:rgba(0,0,0,0.22);">
            <button type="button" id="dblogDialogCancel" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.16); color:#e2e8f0; padding:8px 14px; border-radius:8px; font-size:13px; font-weight:700; cursor:pointer;">Cancelar</button>
            <button type="button" id="dblogDialogOk" style="background:#ef4444; border:none; color:#fff; padding:8px 16px; border-radius:8px; font-size:13px; font-weight:800; cursor:pointer;">Confirmar</button>
        </div>
    </div>
</div>
<script>
(function () {
    if (window.DomainBlogDialog) return;
    var backdrop = document.getElementById('dblogDialogBackdrop');
    var titleEl = document.getElementById('dblogDialogTitle');
    var msgEl = document.getElementById('dblogDialogMessage');
    var inputWrap = document.getElementById('dblogDialogInputWrap');
    var inputEl = document.getElementById('dblogDialogInput');
    var okBtn = document.getElementById('dblogDialogOk');
    var cancelBtn = document.getElementById('dblogDialogCancel');
    var closeBtn = document.getElementById('dblogDialogClose');
    var resolver = null;
    var isPromptMode = false;

    function finish(val) {
        if (backdrop) backdrop.style.display = 'none';
        var fn = resolver;
        resolver = null;
        if (fn) fn(val);
    }

    if (okBtn) okBtn.addEventListener('click', function () {
        finish(isPromptMode ? (inputEl ? inputEl.value : '') : true);
    });
    if (cancelBtn) cancelBtn.addEventListener('click', function () {
        finish(isPromptMode ? null : false);
    });
    if (closeBtn) closeBtn.addEventListener('click', function () {
        finish(isPromptMode ? null : false);
    });
    if (backdrop) backdrop.addEventListener('click', function (ev) {
        if (ev.target === backdrop) finish(isPromptMode ? null : false);
    });
    document.addEventListener('keydown', function (ev) {
        if (!resolver) return;
        if (ev.key === 'Escape') finish(isPromptMode ? null : false);
        if (ev.key === 'Enter' && isPromptMode) {
            ev.preventDefault();
            finish(inputEl ? inputEl.value : '');
        }
    });

    function openDialog(mode, message, opts) {
        opts = opts || {};
        isPromptMode = (mode === 'prompt');
        if (titleEl) titleEl.textContent = opts.title || (isPromptMode ? 'Inserir Informação' : 'Confirmar Ação');
        if (msgEl) msgEl.textContent = String(message || '');
        if (okBtn) {
            okBtn.textContent = opts.confirmText || 'Confirmar';
            okBtn.style.background = opts.danger ? '#ef4444' : '#2563eb';
        }
        if (cancelBtn) cancelBtn.textContent = opts.cancelText || 'Cancelar';
        if (inputWrap) inputWrap.style.display = isPromptMode ? 'block' : 'none';
        if (inputEl && isPromptMode) {
            inputEl.value = opts.defaultValue || '';
            inputEl.placeholder = opts.placeholder || '';
        }
        if (backdrop) backdrop.style.display = 'flex';
        setTimeout(function () {
            if (isPromptMode && inputEl) { inputEl.focus(); inputEl.select(); }
            else if (okBtn) okBtn.focus();
        }, 15);
        return new Promise(function (resolve) { resolver = resolve; });
    }

    window.DomainBlogDialog = {
        confirm: function (message, opts) { return openDialog('confirm', message, opts); },
        prompt: function (message, defaultValue, opts) {
            opts = opts || {};
            opts.defaultValue = defaultValue || '';
            return openDialog('prompt', message, opts);
        },
        confirmForm: function (ev, form, message, opts) {
            if (ev) ev.preventDefault();
            openDialog('confirm', message, opts).then(function (ok) {
                if (ok && form) form.submit();
            });
            return false;
        }
    };
})();
</script>
