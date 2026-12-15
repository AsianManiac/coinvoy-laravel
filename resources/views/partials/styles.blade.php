{{--
    Styles for the checkout components and the pay page. Self-contained (no Tailwind needed).
    Restyle by overriding the variables in your own CSS, e.g.  .cv { --cv-accent: #0f766e; }
    or publish the views:  php artisan vendor:publish --tag=coinvoy-views
--}}
<style>
/* :where() keeps these at zero specificity, so any .cv { --cv-accent: … } in your CSS wins. */
:where(.cv){--cv-accent:#2550eb;--cv-accent-soft:#eef3ff;--cv-text:#0f172a;--cv-muted:#64748b;--cv-line:#e2e8f0;--cv-bg:#fff;--cv-soft:#f8fafc;--cv-ok:#047857;--cv-ok-soft:#ecfdf5;--cv-warn:#b45309;--cv-warn-soft:#fffbeb;--cv-bad:#b91c1c;--cv-bad-soft:#fef2f2;--cv-radius:12px;color:var(--cv-text);font-size:14px;line-height:1.45}
.cv [hidden]{display:none!important}
.cv *,.cv *::before,.cv *::after{box-sizing:border-box}
.cv-muted{color:var(--cv-muted)}.cv-mono{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;word-break:break-all}
.cv-small{font-size:12px}.cv-strong{font-weight:600}
.cv-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;border:1px solid var(--cv-line);background:var(--cv-bg);color:var(--cv-text);border-radius:8px;padding:8px 14px;font:inherit;font-weight:600;cursor:pointer;text-decoration:none;transition:background .15s,border-color .15s}
.cv-btn:hover{background:var(--cv-soft)}.cv-btn:disabled{opacity:.6;cursor:default}
.cv-btn-primary{background:var(--cv-accent);border-color:var(--cv-accent);color:#fff}.cv-btn-primary:hover{background:var(--cv-accent);filter:brightness(1.08)}
.cv-btn-sm{padding:4px 10px;font-size:12px;border-radius:6px}
.cv-badge{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:2px 10px;font-size:12px;font-weight:600;background:var(--cv-soft);color:var(--cv-muted);white-space:nowrap}
.cv-badge::before{content:"";width:6px;height:6px;border-radius:50%;background:currentColor}
.cv-badge-awaiting_payment{background:var(--cv-accent-soft);color:var(--cv-accent)}
.cv-badge-confirming{background:var(--cv-warn-soft);color:var(--cv-warn)}
.cv-badge-paid{background:var(--cv-ok-soft);color:var(--cv-ok)}
.cv-badge-partially_paid{background:var(--cv-warn-soft);color:var(--cv-warn)}
.cv-badge-expired{background:var(--cv-soft);color:var(--cv-muted)}
.cv-note{border-radius:10px;padding:10px 12px;font-size:13px;background:var(--cv-soft);border:1px solid var(--cv-line)}
.cv-note-warn{background:var(--cv-warn-soft);border-color:#fde68a;color:#78350f}
.cv-note-ok{background:var(--cv-ok-soft);border-color:#a7f3d0;color:#065f46}
.cv-note-bad{background:var(--cv-bad-soft);border-color:#fecaca;color:#7f1d1d}

/* coin picker */
.cv-picker{display:grid;gap:8px}
.cv-picker-search{width:100%;border:1px solid var(--cv-line);border-radius:8px;padding:8px 12px;font:inherit}
.cv-coins{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px}
.cv-coin{position:relative;display:flex;align-items:center;gap:10px;border:1px solid var(--cv-line);border-radius:10px;padding:10px 12px;background:var(--cv-bg);cursor:pointer;transition:border-color .15s,box-shadow .15s}
.cv-coin:hover{border-color:#cbd5e1}
.cv-coin input{position:absolute;opacity:0;pointer-events:none}
.cv-coin:has(input:checked){border-color:var(--cv-accent);box-shadow:0 0 0 3px var(--cv-accent-soft)}
.cv-coin:has(input:focus-visible){outline:2px solid var(--cv-accent);outline-offset:2px}
.cv-coin img{width:30px;height:30px;border-radius:50%;flex:none}
.cv-coin-body{min-width:0;flex:1}
.cv-coin-name{font-weight:600;display:flex;gap:6px;align-items:baseline}
.cv-coin-net{font-size:12px;color:var(--cv-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cv-coin-est{font-size:12px;color:var(--cv-muted);white-space:nowrap;text-align:right}
.cv-coin-check{width:18px;height:18px;border-radius:50%;border:2px solid var(--cv-line);flex:none}
.cv-coin:has(input:checked) .cv-coin-check{border:5px solid var(--cv-accent)}
.cv-error{color:var(--cv-bad);font-size:13px}

/* payment box */
.cv-pay{background:var(--cv-bg);border:1px solid var(--cv-line);border-radius:var(--cv-radius);overflow:hidden;max-width:560px}
.cv-pay-head{display:flex;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid var(--cv-line)}
.cv-pay-head img{width:40px;height:40px;border-radius:50%}
.cv-pay-body{padding:20px;display:grid;gap:16px}
.cv-steps{display:flex;gap:6px}
.cv-step{flex:1;height:4px;border-radius:4px;background:var(--cv-line)}
.cv-step.on{background:var(--cv-accent)}.cv-step.done{background:var(--cv-ok)}
.cv-amount{font-size:26px;font-weight:700;letter-spacing:-.01em;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.cv-grid{display:grid;grid-template-columns:200px 1fr;gap:20px;align-items:start}
@media (max-width:560px){.cv-grid{grid-template-columns:1fr}.cv-qr{margin:0 auto}}
.cv-qr{width:200px}
.cv-qr img{width:200px;height:200px;border:1px solid var(--cv-line);border-radius:10px;padding:8px;background:#fff;display:block}
.cv-tabs{display:flex;gap:4px;margin-bottom:8px;background:var(--cv-soft);border-radius:8px;padding:3px}
.cv-tab{flex:1;border:0;background:transparent;border-radius:6px;padding:4px 6px;font:inherit;font-size:12px;cursor:pointer;color:var(--cv-muted)}
.cv-tab[aria-selected=true]{background:var(--cv-bg);color:var(--cv-text);font-weight:600;box-shadow:0 1px 2px rgba(15,23,42,.08)}
.cv-field{display:grid;gap:4px}
.cv-field-label{font-size:12px;font-weight:600;color:var(--cv-muted);text-transform:uppercase;letter-spacing:.04em}
.cv-copy-row{display:flex;gap:8px;align-items:center;border:1px solid var(--cv-line);border-radius:8px;padding:8px 10px;background:var(--cv-soft)}
.cv-copy-row .cv-mono{flex:1;font-size:13px}
.cv-progress{height:8px;border-radius:8px;background:var(--cv-line);overflow:hidden}
.cv-progress span{display:block;height:100%;background:var(--cv-ok);transition:width .4s}
.cv-row{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}
.cv-tx{display:flex;justify-content:space-between;gap:12px;font-size:13px;padding:6px 0;border-top:1px solid var(--cv-line)}
.cv-done{text-align:center;padding:12px 0}
.cv-done-icon{width:56px;height:56px;border-radius:50%;background:var(--cv-ok-soft);color:var(--cv-ok);display:grid;place-items:center;margin:0 auto 10px}
</style>
