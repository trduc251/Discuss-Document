<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Documents · ERP.Core</title>
<style>
:root{
  --accent:#087468;--accent-hover:#065f55;--soft:#e1f5ee;--soft-2:#eef8f5;
  --line:#dce3ed;--line-soft:#edf1f6;--bg:#eef2f7;--card:#ffffff;--card-2:#f8fafc;
  --ink:#131c2e;--muted:#51607a;--danger:#b91c1c;--danger-soft:#fef2f2;--danger-border:#fecaca;
  --warn:#a16207;--warn-soft:#fffbeb;--info:#1d4ed8;--info-soft:#eff6ff;
  --star:#d97706;--radius:14px;--shadow:0 4px 16px rgba(15,23,42,.06);
  --input-bg:#ffffff;--input-border:#cbd5e1;--topbar-bg:#ffffff;
}
#doc-theme-toggle:checked ~ .doc-app{
  --accent:#14b8a6;--accent-hover:#2dd4bf;--soft:rgba(20,184,166,.18);--soft-2:rgba(20,184,166,.11);
  --line:#2a3954;--line-soft:#1e293d;--bg:#0c1220;--card:#131b2c;--card-2:#192338;
  --ink:#edf2fa;--muted:#a8b7cf;--danger:#fca5a5;--danger-soft:rgba(239,68,68,.16);--danger-border:rgba(248,113,113,.35);
  --warn:#fcd34d;--warn-soft:rgba(245,158,11,.18);--info:#93c5fd;--info-soft:rgba(59,130,246,.18);
  --star:#fbbf24;--shadow:0 10px 28px rgba(0,0,0,.38);
  --input-bg:#0f172a;--input-border:#334155;--topbar-bg:#131b2c;
}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;background:var(--bg);color:var(--ink);font:14px/1.52 "Segoe UI",system-ui,-apple-system,sans-serif}
.doc-sr-toggle{position:fixed;opacity:0;pointer-events:none;width:1px;height:1px}
.doc-app{min-height:100vh;background:var(--bg);color:var(--ink);transition:background .18s,color .18s}
a{color:var(--accent);text-decoration:none}
a:hover{text-decoration:underline}
a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,textarea:focus-visible,summary:focus-visible,.doc-toggle-lbl:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
h1,h2,h3,h4,p{margin:0;overflow-wrap:anywhere}
h1{font-size:21px;letter-spacing:-.3px;font-weight:740}
h2{font-size:15px;font-weight:700}
h3{font-size:11.5px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700}
small,.hint,time{color:var(--muted);font-size:12.5px}
hr{border:0;border-top:1px solid var(--line-soft);margin:14px 0}
form{margin:0}

/* Topbar (inner container aligned to max-width 1620px on 1920x1080) */
.topbar{background:var(--topbar-bg);border-bottom:1px solid var(--line);position:sticky;top:0;z-index:25;box-shadow:0 1px 4px rgba(15,23,42,.04)}
.topbar-inner{max-width:1620px;margin:0 auto;padding:10px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px}
.brand-group{display:flex;align-items:center;gap:8px;flex-shrink:0}
.brand{display:flex;align-items:center;gap:10px;font-weight:760;font-size:17px;color:var(--ink);letter-spacing:-.3px}
.brand:hover{text-decoration:none}
.mark{width:32px;height:32px;border-radius:10px;background:linear-gradient(135deg,#087468,#0d9488);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:15px;flex-shrink:0}
.doc-toggle-lbl{display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:6px 10px;border-radius:8px;border:1px solid var(--line);background:var(--card-2);color:var(--ink);font-size:12.5px;font-weight:600;cursor:pointer;user-select:none;white-space:nowrap}
.doc-toggle-lbl:hover{background:var(--soft-2);color:var(--accent)}
#doc-theme-toggle:checked ~ .doc-app .doc-theme-lbl::after{content:"☀ Sáng";letter-spacing:.01em}
.doc-theme-lbl::after{content:"☾  Tối";letter-spacing:.01em}
.nav{display:flex;align-items:center;gap:5px;font-size:13px;color:var(--muted);overflow-x:auto;scrollbar-width:none}
.nav::-webkit-scrollbar{display:none}
.nav-link{padding:6px 10px;border-radius:8px;color:var(--muted);font-weight:600;white-space:nowrap;transition:background .15s,color .15s}
.nav-link:hover{background:var(--soft-2);color:var(--accent);text-decoration:none}
.nav-link.current{background:var(--soft);color:var(--accent)}
.nav-user{padding:4px 10px;border-left:1px solid var(--line);color:var(--muted);font-size:12.5px;white-space:nowrap}

/* Layout + pure-CSS collapsible sidebar */
.layout{max-width:1620px;margin:16px auto;padding:0 16px 28px;display:grid;grid-template-columns:268px minmax(0,1fr);gap:16px;align-items:stretch;transition:grid-template-columns .18s ease}
.layout.has-doc{grid-template-columns:248px minmax(0,1fr) 368px}
#doc-sidebar-toggle:checked ~ .doc-app .layout{grid-template-columns:minmax(0,1fr)}
#doc-sidebar-toggle:checked ~ .doc-app .layout.has-doc{grid-template-columns:minmax(0,1fr) 368px}
#doc-sidebar-toggle:checked ~ .doc-app .sidebar{display:none}

.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);min-width:0}
.sidebar{padding:14px;position:sticky;top:68px;max-height:calc(100vh - 84px);overflow-y:auto}
.workspace{overflow:visible;padding:20px 22px;min-height:calc(100vh - 102px)}
.inspector{padding:14px;position:sticky;top:68px;max-height:calc(100vh - 84px);overflow-y:auto}

/* Controls */
.row{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.spread{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}
.stack{display:grid;gap:8px;margin:8px 0}
.grow{flex:1;min-width:120px}
input,button,textarea,select,.btn{font:inherit;font-size:13px;border:1px solid var(--input-border);background:var(--input-bg);border-radius:9px;padding:7px 11px;color:var(--ink);max-width:100%;min-width:0;transition:border-color .15s,background .15s,color .15s}
input:focus,textarea:focus,select:focus{border-color:var(--accent)}
button,.btn{cursor:pointer;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:5px;white-space:nowrap}
button:hover,.btn:hover{background:var(--soft-2);color:var(--accent);text-decoration:none}
button:disabled{opacity:.55;cursor:not-allowed}
.btn-primary{background:var(--accent);color:#fff;border-color:var(--accent)}
#doc-theme-toggle:checked ~ .doc-app .btn-primary{color:#052e2b;font-weight:700}
.btn-primary:hover{background:var(--accent-hover);color:#fff}
#doc-theme-toggle:checked ~ .doc-app .btn-primary:hover{color:#042f2e}
.btn-filter{background:var(--soft);color:var(--accent);border-color:color-mix(in srgb,var(--accent) 30%,var(--line))}
.btn-filter:hover{background:var(--accent);color:#fff}
.btn-danger{color:var(--danger);border-color:var(--danger-border);background:var(--danger-soft)}
.btn-danger:hover{filter:brightness(.96)}
.btn-quiet{border:0;background:transparent;color:var(--muted);padding:5px 7px;font-size:12.5px}
.btn-quiet:hover{background:var(--soft-2);color:var(--accent)}
.btn-quiet.is-starred,.btn-starred{color:var(--star)!important;border-color:color-mix(in srgb,var(--star) 45%,var(--line))}
.btn-sm{padding:5px 9px;font-size:12px;border-radius:7px}
summary{cursor:pointer;font-size:13px;font-weight:650;color:var(--accent);padding:5px 0;list-style:none}
summary::-webkit-details-marker{display:none}
summary::before{content:"▸ ";font-size:11px;opacity:.75}
details[open]>summary::before{content:"▾ "}

/* Filter bar & layout switcher */
.doc-filter-form{display:flex;align-items:center;gap:8px;flex-wrap:wrap;width:100%}
.doc-search-input{flex:1 1 220px;min-width:190px}
.doc-layout-switch{display:inline-flex;gap:3px;padding:3px;background:var(--card-2);border:1px solid var(--line);border-radius:9px}
.doc-layout-switch .btn{border:0}

/* Navigation items & tags */
.nav-item{display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:9px;color:var(--ink);font-size:13.5px;margin:2px 0;overflow-wrap:anywhere;transition:background .12s}
.nav-item:hover,.nav-item.on{background:var(--soft);color:var(--accent);text-decoration:none}
.nav-item.on{font-weight:680}
.nav-glyph{width:18px;text-align:center;font-size:13px;color:var(--muted);flex-shrink:0}
.nav-item.on .nav-glyph{color:var(--accent)}
.count{margin-left:auto;font-size:11px;font-weight:700;padding:1px 7px;border-radius:99px;background:var(--card-2);color:var(--muted)}
.nav-item.on .count{background:var(--accent);color:#fff}
#doc-theme-toggle:checked ~ .doc-app .nav-item.on .count{color:#052e2b}
.tag{display:inline-flex;align-items:center;gap:4px;font-size:11.5px;font-weight:650;padding:2px 8px;border-radius:7px;background:var(--soft);color:var(--accent)}
.tag-warn{background:var(--warn-soft);color:var(--warn)}
.tag-danger{background:var(--danger-soft);color:var(--danger)}
.tag-info{background:var(--info-soft);color:var(--info)}
.tag-muted{background:var(--card-2);color:var(--muted)}
.tag-role.role-owner{background:var(--soft);color:var(--accent)}
.tag-role.role-shared{background:var(--info-soft);color:var(--info)}

/* Banners */
.notice{padding:10px 20px;font-size:13px;border-bottom:1px solid var(--line)}
.notice-error{background:var(--danger-soft);color:var(--danger);font-weight:600}
.notice-ok{background:var(--soft);color:var(--accent);font-weight:600}
.notice-warn{background:var(--warn-soft);color:var(--warn);border:1px solid color-mix(in srgb,var(--warn) 35%,transparent);border-radius:10px;margin:10px 0}
.notice-link{background:var(--info-soft);color:var(--info);border:1px solid color-mix(in srgb,var(--info) 30%,transparent);border-radius:10px;margin:10px 0;word-break:break-all}

/* Panels, Dropzone, List & Grid */
.panel{border:1px solid var(--line);border-radius:12px;padding:13px 15px;margin:10px 0;background:var(--card)}
.panel-soft{background:var(--card-2)}
.doc-upload-panel{border-style:dashed}
.doc-dropzone{position:relative;display:grid;place-items:center;gap:4px;text-align:center;padding:20px 14px;border:2px dashed color-mix(in srgb,var(--accent) 45%,var(--line));border-radius:11px;background:var(--card);cursor:pointer;transition:background .15s,border-color .15s}
.doc-dropzone:hover,.doc-dropzone:focus-within{background:var(--soft-2);border-color:var(--accent)}
.doc-drop-title{font-weight:680;color:var(--ink)}
.doc-dropzone input[type="file"]{position:absolute;inset:0;opacity:0;width:100%;height:100%;cursor:pointer}

.doc-list{display:grid;gap:2px}
.doc-row{display:flex;align-items:center;gap:12px;padding:12px 10px;border-bottom:1px solid var(--line-soft);border-radius:9px;transition:background .12s;position:relative}
.doc-row:hover{background:var(--card-2)}
.doc-row:last-child{border-bottom:0}
.doc-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;margin-top:8px}
.doc-card{display:flex;flex-direction:column;gap:10px;padding:14px;border:1px solid var(--line);border-radius:12px;background:var(--card);transition:border-color .15s,transform .15s,box-shadow .15s;position:relative}
.doc-card .doc-icon{align-self:flex-start;height:30px;padding:0 10px}
.doc-card p.hint{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.doc-card:hover{border-color:var(--accent);transform:translateY(-2px);box-shadow:var(--shadow)}
.doc-card .doc-item-actions{margin-top:auto;justify-content:space-between;border-top:1px solid var(--line-soft);padding-top:8px}
.doc-title-link{color:var(--ink)}
.doc-title-link:hover{color:var(--accent);text-decoration:none}
.doc-item-actions{display:flex;align-items:center;gap:5px;flex-wrap:wrap}

/* Context menu (<details> pure HTML) */
.doc-ctx{position:relative}
.doc-ctx>summary::before{content:""}
.doc-ctx-menu{position:absolute;right:0;top:100%;margin-top:4px;min-width:176px;background:var(--card);border:1px solid var(--line);border-radius:10px;box-shadow:var(--shadow);padding:5px;display:grid;gap:2px;z-index:30}
.doc-ctx-menu a,.doc-ctx-menu button{width:100%;justify-content:flex-start;border:0;background:transparent;padding:7px 9px;border-radius:7px;color:var(--ink);font-size:12.5px;font-weight:600;text-align:left}
.doc-ctx-menu a:hover,.doc-ctx-menu button:hover{background:var(--soft-2);color:var(--accent);text-decoration:none}

/* File type badge pills */
.doc-icon{min-width:42px;height:38px;padding:0 6px;border-radius:10px;background:var(--soft);color:var(--accent);display:inline-flex;align-items:center;justify-content:center;font-weight:800;font-size:10.5px;letter-spacing:.04em;flex-shrink:0}
.doc-ext-pdf{background:#fee2e2;color:#b91c1c}
.doc-ext-docx{background:#dbeafe;color:#1d4ed8}
.doc-ext-md{background:#e0e7ff;color:#4338ca}
.doc-ext-txt{background:#f1f5f9;color:#475569}
.doc-ext-csv,.doc-ext-json{background:#fef3c7;color:#b45309}
#doc-theme-toggle:checked ~ .doc-app .doc-ext-pdf{background:rgba(239,68,68,.2);color:#fca5a5}
#doc-theme-toggle:checked ~ .doc-app .doc-ext-docx{background:rgba(59,130,246,.2);color:#93c5fd}
#doc-theme-toggle:checked ~ .doc-app .doc-ext-md{background:rgba(99,102,241,.22);color:#c7d2fe}
#doc-theme-toggle:checked ~ .doc-app .doc-ext-txt{background:rgba(148,163,184,.2);color:#cbd5e1}

.breadcrumb{display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:12.5px;color:var(--muted);margin-bottom:8px}
.empty{text-align:center;padding:56px 18px;color:var(--muted)}
.empty .mark{width:50px;height:50px;font-size:22px;margin:0 auto 12px}

/* Markdown & source viewer */
.viewer-tabs{display:flex;gap:6px;border-bottom:1px solid var(--line);margin:12px 0 10px;padding-bottom:8px;flex-wrap:wrap}
.md-body,.md-preview{padding:16px 18px;background:var(--card-2);border:1px solid var(--line-soft);border-radius:10px;overflow:auto;max-height:620px;line-height:1.65;overflow-wrap:anywhere}
.md-body h1,.md-body h2,.md-body h3,.md-preview h1,.md-preview h2,.md-preview h3{margin:12px 0 6px;text-transform:none;letter-spacing:0;color:var(--ink)}
.md-body p,.md-preview p{margin:6px 0}
.md-body blockquote,.md-preview blockquote{margin:8px 0;padding:6px 12px;border-left:3px solid var(--accent);background:var(--soft-2);color:var(--muted)}
.md-preview pre,.md-code{background:#18212f;color:#e5edf7;padding:12px;border-radius:8px;overflow:auto;font:12.5px/1.55 Consolas,monospace}
.md-preview code{background:var(--line-soft);padding:1px 5px;border-radius:5px;font:12.5px Consolas,monospace}
.md-preview pre code{background:transparent;padding:0;color:inherit}
.md-preview table,.md-table{border-collapse:collapse;width:100%;font-size:12.5px;margin:8px 0}
.md-preview th,.md-preview td,.md-table th,.md-table td{border:1px solid var(--line);padding:6px 8px;text-align:left}
.md-preview th,.md-table th{background:var(--card-2)}
.src-view{background:var(--card-2);border:1px solid var(--line-soft);border-radius:10px;max-height:620px;overflow:auto;font:12.5px/1.6 Consolas,monospace}
.src-line{display:grid;grid-template-columns:46px minmax(0,1fr);padding:1px 8px;scroll-margin-top:90px}
.src-line:target{background:#fef3c7;color:#1f2937}
.src-no{color:var(--muted);text-align:right;padding-right:10px;user-select:none}
.src-txt{white-space:pre-wrap;overflow-wrap:anywhere}
.diff-table{width:100%;border-collapse:collapse;font:12px/1.5 Consolas,monospace}
.diff-table td{padding:2px 8px;border-bottom:1px solid var(--line-soft);vertical-align:top;white-space:pre-wrap;overflow-wrap:anywhere}
.diff-added{background:rgba(16,185,129,.14);color:var(--ink)}
.diff-removed{background:rgba(239,68,68,.14);color:var(--ink)}
.split{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px}
.workspace > pre{background:var(--card-2);border:1px solid var(--line-soft);padding:12px;border-radius:9px;max-height:420px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font:12.5px/1.55 Consolas,monospace;margin:6px 0}

/* Inspector tabs */
.tab-bar{display:grid;grid-template-columns:repeat(3,1fr);gap:4px;margin-bottom:10px}
.tab-radio{position:absolute;opacity:0;pointer-events:none}
.tab-btn{padding:6px 4px;font-size:11.5px;border-radius:8px;border:1px solid var(--line);background:var(--card-2);color:var(--muted);cursor:pointer;text-align:center;font-weight:650;user-select:none}
.tab-btn:hover{background:var(--soft-2);color:var(--accent)}
.tab-pane{display:none}
#t-classify:checked ~ .tab-bar label[for="t-classify"],
#t-metadata:checked ~ .tab-bar label[for="t-metadata"],
#t-share:checked ~ .tab-bar label[for="t-share"],
#t-versions:checked ~ .tab-bar label[for="t-versions"],
#t-manage:checked ~ .tab-bar label[for="t-manage"],
#t-audit:checked ~ .tab-bar label[for="t-audit"]{background:var(--accent);color:#fff;border-color:var(--accent)}
#doc-theme-toggle:checked ~ .doc-app #t-classify:checked ~ .tab-bar label[for="t-classify"],
#doc-theme-toggle:checked ~ .doc-app #t-metadata:checked ~ .tab-bar label[for="t-metadata"],
#doc-theme-toggle:checked ~ .doc-app #t-share:checked ~ .tab-bar label[for="t-share"],
#doc-theme-toggle:checked ~ .doc-app #t-versions:checked ~ .tab-bar label[for="t-versions"],
#doc-theme-toggle:checked ~ .doc-app #t-manage:checked ~ .tab-bar label[for="t-manage"],
#doc-theme-toggle:checked ~ .doc-app #t-audit:checked ~ .tab-bar label[for="t-audit"]{color:#052e2b}
#t-classify:checked ~ #tab-classify,
#t-metadata:checked ~ #tab-metadata,
#t-share:checked ~ #tab-share,
#t-versions:checked ~ #tab-versions,
#t-manage:checked ~ #tab-manage,
#t-audit:checked ~ #tab-audit{display:block}
.meta-row{display:grid;gap:4px;padding:8px 0;border-bottom:1px solid var(--line-soft)}
.meta-row:last-child{border-bottom:0}

/* Stage 4: Storage quota, advanced filters, tag pills & bulk toolbar */
.quota-box{margin-top:12px;padding:10px 11px;border-radius:10px;background:var(--card-2);border:1px solid var(--line)}
.quota-bar{height:7px;border-radius:99px;background:var(--line);overflow:hidden;margin:6px 0 4px}
.quota-fill{height:100%;background:var(--accent);border-radius:99px;transition:width .2s}
.quota-fill.warn{background:#d97706}
.quota-fill.danger{background:var(--danger)}
.doc-adv-filters{width:100%;margin-top:2px;padding:4px 10px;border:1px dashed var(--line);border-radius:9px;background:var(--card-2)}
.doc-adv-filters>summary{font-size:12px;color:var(--muted);padding:3px 0}
.doc-adv-grid{display:flex;flex-wrap:wrap;gap:6px;align-items:center;padding:6px 0 4px}
.doc-bulk-bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px;padding:8px 10px;margin:8px 0;border:1px solid var(--line);border-radius:10px;background:var(--card-2)}
.doc-check{width:16px;height:16px;padding:0;accent-color:var(--accent);cursor:pointer;flex-shrink:0}
.doc-card .doc-check{position:absolute;top:10px;right:10px}
.doc-tag-pill{display:inline-flex;align-items:center;gap:3px;font-size:11px;font-weight:600;padding:1px 7px;border-radius:99px;background:var(--soft-2);color:var(--accent);border:1px solid color-mix(in srgb,var(--accent) 25%,var(--line))}
.doc-tag-row{display:flex;flex-wrap:wrap;gap:4px;margin-top:4px}

@media(max-width:1180px){
  .layout,.layout.has-doc{grid-template-columns:236px minmax(0,1fr)}
  .sidebar{position:static;max-height:none}
  .inspector{grid-column:1 / -1;position:static;max-height:none}
}
@media(max-width:820px){
  .topbar-inner{padding:8px 12px;flex-wrap:wrap;gap:8px}
  .nav{width:100%;flex-wrap:wrap;overflow-x:visible;gap:4px 8px;padding-bottom:2px}
  .nav-link{padding:5px 8px;font-size:12.5px}
  .nav-user{border-left:0;padding-left:2px;font-size:12px}
  .layout,.layout.has-doc{grid-template-columns:1fr;padding:0 10px 20px;margin:10px auto}
  /* Collapse sidebar by default on tablet/mobile so documents appear above the fold; [◧] toggles it open */
  .sidebar{display:none}
  #doc-sidebar-toggle:checked ~ .doc-app .sidebar{display:block}
  .workspace{padding:14px;min-height:auto}
  .doc-search-input{flex:1 1 100%;min-width:0}
  .doc-grid{grid-template-columns:1fr}
  input,select,textarea{font-size:15px}
}
@media(max-width:520px){
  .doc-row{flex-wrap:wrap;align-items:flex-start;gap:8px;padding:10px 8px}
  .doc-row > .grow{flex:1 1 calc(100% - 82px);min-width:140px}
  .doc-item-actions{flex:1 1 100%;width:100%;padding-top:6px;border-top:1px dashed var(--line-soft);justify-content:flex-start}
  .doc-ctx-menu{right:auto;left:0}
  .doc-bulk-bar{gap:5px}
}
</style>
</head>
<body>
<input type="checkbox" id="doc-sidebar-toggle" class="doc-sr-toggle" aria-label="Thu gọn thanh bên">
<input type="checkbox" id="doc-theme-toggle" class="doc-sr-toggle" aria-label="Chuyển giao diện Sáng / Tối">
<div class="doc-app">
<header class="topbar">
  <div class="topbar-inner">
    <div class="brand-group">
      <label for="doc-sidebar-toggle" class="doc-toggle-lbl" title="Thu gọn / mở rộng thanh bên">◧</label>
      <a class="brand" href="/modules/documents">
        <span class="mark" aria-hidden="true">D</span>
        <span>Documents</span>
      </a>
    </div>
    <nav class="nav" aria-label="Điều hướng ERP">
      <a class="nav-link" href="/">Ứng dụng</a>
      <a class="nav-link" href="/modules/discuss">Discuss</a>
      <a class="nav-link current" href="/modules/documents">Documents</a>
      <a class="nav-link" href="/modules/documents/ai/demo">AI Demo</a>
      <a class="nav-link" href="/modules/documents/examples">Bài mẫu</a>
      <label for="doc-theme-toggle" class="doc-toggle-lbl doc-theme-lbl" title="Đổi giao diện Sáng / Tối"></label>
      <span class="nav-user">{{ auth()->user()->email }}</span>
      <form method="post" action="/logout">@csrf<button class="btn-quiet">Đăng xuất</button></form>
    </nav>
  </div>
</header>

@if ($errors->any())
  <div role="alert" class="notice notice-error">{{ $errors->first() }}</div>
@endif
@if (session('status'))
  <div role="status" class="notice notice-ok">{{ session('status') }}</div>
@endif
@php $freshShareUrl = session('new_share_link') ?? session('share_link_url'); @endphp
@if ($freshShareUrl)
  <div class="layout" style="margin-bottom:0">
    <div class="notice notice-link spread" style="grid-column:1/-1;padding:12px 16px">
      <div class="grow">
        <strong>Liên kết chia sẻ mới (chỉ hiển thị một lần):</strong>
        <input type="text" readonly value="{{ $freshShareUrl }}" aria-label="Liên kết chia sẻ mới" style="width:100%;margin-top:6px;background:#fff;color:var(--ink)">
      </div>
    </div>
  </div>
@endif

<main class="layout {{ $document ? 'has-doc' : '' }}">
  @include('documents::partials.sidebar')

  <section class="card workspace">
    @if ($document)
      <div class="breadcrumb">
        <a href="/modules/documents">← Thư viện</a>
        @foreach ($breadcrumb as $bc)
          <span>›</span>
          <a href="?folder={{ $bc->id }}">{{ $bc->name }}</a>
        @endforeach
      </div>

      <div class="spread" style="margin-bottom:10px">
        <div>
          <h1>{{ $document->title }}</h1>
          <p class="hint">
            Mã: <code>{{ substr($document->code, 0, 12) }}</code>
            · {{ $owner ? ($folders->get($document->folder_id)?->name ?? '—') : 'Quyền đọc và tải các phiên bản' }}
            · Bản ghi #v{{ $document->row_version }}
          </p>
        </div>
        <div class="row">
          @if ($document->doc_type_code)<span class="tag tag-info">{{ $document->doc_type_code }}</span>@endif
          @if ($document->retention_hold)<span class="tag tag-warn">Retention Hold</span>@endif
          <span class="tag">{{ $owner ? 'Của tôi' : 'Được chia sẻ' }}</span>
        </div>
      </div>

      <div class="panel panel-soft">
        <div class="spread">
          <div>
            <h2>
              Phiên bản {{ $selected->version_no }}
              @if ($document->current_version_id == $selected->id)
                <span class="tag">Hiện hành</span>
              @else
                <span class="tag tag-muted">Lịch sử</span>
              @endif
            </h2>
            <p class="hint">
              {{ $selected->original_filename }}
              · {{ number_format($selected->size_bytes / 1024, 1) }} KB
              · {{ $selected->created_at?->format('H:i d/m/Y') }}
              @if ($selected->change_note) · {{ $selected->change_note }} @endif
            </p>
          </div>
          <div class="row">
            @if (! $trashed)
              @php $isFav = in_array((int) $document->id, $favoriteIds ?? [], true); @endphp
              <form method="post" action="/modules/documents/favorite">@csrf
                <input type="hidden" name="document" value="{{ $document->id }}">
                <button class="btn btn-sm {{ $isFav ? 'btn-starred' : '' }}" title="{{ $isFav ? 'Bỏ yêu thích' : 'Thêm yêu thích' }}">{{ $isFav ? '★ Đã thích' : '☆ Yêu thích' }}</button>
              </form>
            @endif
            <a class="btn btn-primary btn-sm" href="/modules/documents/versions/{{ $selected->id }}">↓ Tải bản gốc</a>
          </div>
        </div>

        <details style="margin-top:6px">
          <summary>Thông tin toàn vẹn tệp & Parser</summary>
          <p class="hint">SHA-256: <code>{{ $selected->sha256 }}</code></p>
          <p class="hint">MIME: {{ $selected->mime_type }} · Storage: {{ $selected->storage_status->value }} · Render: {{ $selected->render_status->value }} · Parser: {{ $selected->parser_version ?? '—' }}</p>
        </details>
      </div>

      @if (! empty($selected->warning_flags_json))
        <div class="notice notice-warn" style="padding:10px 14px">
          <strong>Cảnh báo xử lý nội dung:</strong>
          @foreach ($selected->warning_flags_json as $flag)
            <span class="tag tag-warn">
              @switch($flag)
                @case('sanitized_html') Đã vô hiệu HTML/script nguy hiểm @break
                @case('needs_ocr') Cần OCR / đối chiếu file gốc @break
                @case('short_text') Văn bản rất ngắn @break
                @case('encoding_symbols') Phát hiện ký tự lỗi bảng mã @break
                @default {{ $flag }}
              @endswitch
            </span>
          @endforeach
        </div>
      @endif

      @if ($preview !== null)
        <div class="viewer-tabs">
          <a class="btn btn-sm {{ $viewMode === 'preview' ? 'btn-primary' : '' }}" href="?document={{ $document->id }}&version={{ $selected->id }}&view=preview">Bản xem an toàn</a>
          <a class="btn btn-sm {{ $viewMode === 'source' ? 'btn-primary' : '' }}" href="?document={{ $document->id }}&version={{ $selected->id }}&view=source">Văn bản đánh số dòng</a>
          @if ($compare !== null)
            <a class="btn btn-sm {{ $viewMode === 'diff' ? 'btn-primary' : '' }}" href="?document={{ $document->id }}&version={{ $selected->id }}&view=diff">So sánh Diff (V{{ $selected->version_no }} ↔ Hiện hành)</a>
          @endif
        </div>

        @if ($viewMode === 'source')
          <div class="src-view">
            @foreach ($numberedLines as $row)
              <div class="src-line" id="src-line-{{ $row['line'] }}">
                <span class="src-no">{{ $row['line'] }}</span>
                <span class="src-txt">{{ $row['text'] }}</span>
              </div>
            @endforeach
          </div>
        @elseif ($viewMode === 'diff' && $compare !== null)
          <div class="panel" style="padding:0;overflow:auto;max-height:580px">
            <table class="diff-table">
              @foreach ($diffRows as $dr)
                <tr class="{{ $dr['type'] === 'added' ? 'diff-added' : ($dr['type'] === 'removed' ? 'diff-removed' : '') }}">
                  <td style="width:42px;color:#8a96a8">{{ $dr['old_line'] ?? '' }}</td>
                  <td style="width:42px;color:#8a96a8">{{ $dr['new_line'] ?? '' }}</td>
                  <td style="width:18px">{{ $dr['type'] === 'added' ? '+' : ($dr['type'] === 'removed' ? '−' : ' ') }}</td>
                  <td>{{ $dr['content'] }}</td>
                </tr>
              @endforeach
            </table>
          </div>
        @else
          @if ($renderedPreview !== null)
            <div class="md-preview">{!! $renderedPreview !!}</div>
          @else
            <pre>{{ $preview }}</pre>
          @endif
          <small class="hint" style="display:block;margin-top:6px">
            {{ $renderedPreview !== null ? 'Markdown GFM đã lọc XSS và chặn ảnh ngoài.' : 'Bản xem văn bản thuần an toàn.' }} Tối đa 16.000 ký tự.
          </small>
        @endif

        @if ($compare !== null && $viewMode !== 'diff')
          <hr>
          <h3 style="margin-bottom:6px">So sánh nhanh với phiên bản hiện hành</h3>
          @if ($renderedCompare !== null)
            <div class="md-preview">{!! $renderedCompare !!}</div>
          @else
            <pre>{{ $compare }}</pre>
          @endif
        @endif
      @else
        <div class="panel panel-soft">
          <p class="hint">{{ $selected->render_error ?: 'Tệp đang chờ xử lý nền hoặc không hỗ trợ xem trước trực tiếp. Bạn vẫn có thể tải bản gốc ở trên.' }}</p>
        </div>
      @endif
    @else
      <div class="breadcrumb">
        <a href="/modules/documents">Thư viện</a>
        @foreach ($breadcrumb as $bc)
          <span>›</span>
          <a href="?folder={{ $bc->id }}">{{ $bc->name }}</a>
        @endforeach
      </div>

      <div class="spread" style="margin-bottom:12px">
        <div class="row">
          <h1>
            @if ($folder)
              {{ $folder->name }}
            @elseif ($trashed)
              Thùng rác
            @elseif ($archived)
              Đã lưu trữ
            @elseif ($scope === 'starred')
              Tài liệu yêu thích
            @elseif ($scope === 'recent')
              Tài liệu gần đây
            @elseif ($scope === 'shared')
              Được chia sẻ với tôi
            @else
              Tất cả tài liệu
            @endif
          </h1>
          @if ($folder)
            <span class="tag {{ $folder->visibility->value === 'public' ? 'tag-info' : 'tag-muted' }}">
              {{ $folder->visibility->value === 'public' ? 'Công khai' : 'Giới hạn' }}
            </span>
            @if ($folder->inherit_acl)
              <span class="tag">Kế thừa ACL</span>
            @endif
          @endif
        </div>

        <form method="get" class="row doc-filter-form">
          @if ($folder)<input type="hidden" name="folder" value="{{ $folder->id }}">@endif
          @if ($scope)<input type="hidden" name="scope" value="{{ $scope }}">@endif
          @if (($layout ?? 'list') === 'grid')<input type="hidden" name="layout" value="grid">@endif
          <input class="doc-search-input" type="search" name="q" placeholder="Tìm tên, mã, tệp..." value="{{ request('q') }}">
          <select name="doc_type" aria-label="Loại tài liệu">
            <option value="">Mọi loại</option>
            @foreach (['invoice' => 'Hóa đơn', 'purchase_order' => 'Đơn mua', 'contract' => 'Hợp đồng', 'meeting_minutes' => 'Biên bản', 'hr_policy' => 'Nhân sự', 'technical_spec' => 'Kỹ thuật'] as $k => $lbl)
              <option value="{{ $k }}" @selected(request('doc_type') === $k)>{{ $lbl }}</option>
            @endforeach
          </select>
          <button class="btn-filter">Lọc</button>
          <div class="doc-layout-switch" role="group" aria-label="Chế độ hiển thị">
            <a class="btn btn-sm {{ ($layout ?? 'list') === 'list' ? 'btn-primary' : '' }}" href="{{ request()->fullUrlWithQuery(['layout' => 'list']) }}" title="Danh sách">☰</a>
            <a class="btn btn-sm {{ ($layout ?? 'list') === 'grid' ? 'btn-primary' : '' }}" href="{{ request()->fullUrlWithQuery(['layout' => 'grid']) }}" title="Lưới">⊞</a>
          </div>
          @php
            $hasAdvFilter = request()->filled('ext') || request()->filled('tag') || request()->filled('date_from') || request()->filled('date_to') || request()->filled('creator') || (request('sort') && request('sort') !== 'updated_desc') || request()->boolean('in_content');
          @endphp
          <details class="doc-adv-filters" @if ($hasAdvFilter) open @endif>
            <summary>Bộ lọc nâng cao</summary>
            <div class="doc-adv-grid">
              <select name="ext" aria-label="Định dạng tệp">
                <option value="">Mọi định dạng</option>
                @foreach (['pdf' => 'PDF', 'docx' => 'DOCX', 'md' => 'Markdown', 'txt' => 'TXT', 'csv' => 'CSV', 'json' => 'JSON', 'img' => 'Ảnh (PNG/JPG)'] as $ek => $el)
                  <option value="{{ $ek }}" @selected(request('ext') === $ek)>{{ $el }}</option>
                @endforeach
              </select>
              @if (! empty($tagsAvailable) && isset($availableTags) && $availableTags->count())
                <select name="tag" aria-label="Lọc theo thẻ">
                  <option value="">Mọi thẻ (tag)</option>
                  @foreach ($availableTags as $at)
                    <option value="{{ $at->slug }}" @selected(request('tag') === $at->slug)>#{{ $at->name }}</option>
                  @endforeach
                </select>
              @endif
              <input type="date" name="date_from" value="{{ request('date_from') }}" aria-label="Từ ngày" title="Từ ngày">
              <input type="date" name="date_to" value="{{ request('date_to') }}" aria-label="Đến ngày" title="Đến ngày">
              <input type="text" name="creator" value="{{ request('creator') }}" placeholder="Người tạo (email/tên)" aria-label="Người tạo" style="max-width:170px">
              <select name="sort" aria-label="Sắp xếp">
                <option value="updated_desc" @selected(request('sort', 'updated_desc') === 'updated_desc')>Mới cập nhật</option>
                <option value="updated_asc" @selected(request('sort') === 'updated_asc')>Cũ nhất</option>
                <option value="title_asc" @selected(request('sort') === 'title_asc')>Tên A → Z</option>
                <option value="title_desc" @selected(request('sort') === 'title_desc')>Tên Z → A</option>
              </select>
              <label class="row" style="font-size:12px;gap:4px"><input type="checkbox" name="in_content" value="1" @checked(request()->boolean('in_content'))> Tìm trong nội dung</label>
              <button class="btn-sm btn-primary" type="submit">Áp dụng</button>
              @if ($hasAdvFilter || request()->filled('q') || request()->filled('doc_type'))
                <a class="btn btn-sm" href="/modules/documents{{ $scope ? '?scope='.$scope : ($folder ? '?folder='.$folder->id : '') }}">Xóa lọc</a>
              @endif
            </div>
          </details>
        </form>
      </div>

      @php
        $tree = $folders->groupBy(fn ($f) => (string) ($f->parent_id ?? ''));
        $folderOptions = collect();
        $walkOpts = function ($id) use (&$walkOpts, $tree, $folderOptions) {
            foreach ($tree->get((string) $id, []) as $node) {
                $folderOptions->push($node);
                $walkOpts($node->id);
            }
        };
        $walkOpts('');
      @endphp

      @if (count($ownedFolders) && ! $scope && (! $folder || $folderOwner))
        <details class="panel panel-soft doc-upload-panel" @if (! $documents->count() && ! request('q')) open @endif>
          <summary>Tải lên tài liệu (1 hoặc nhiều tệp)</summary>
          <form method="post" class="stack" enctype="multipart/form-data" action="/modules/documents/upload">@csrf
            <input type="hidden" name="request_id" value="{{ Str::uuid() }}">
            <div class="row">
              <input class="grow" name="title" placeholder="Tiêu đề (để trống nếu tải nhiều tệp)" maxlength="255">
              <select class="grow" name="folder" aria-label="Thư mục" required>
                @foreach ($folderOptions->where('owner_id', auth()->id()) as $f)
                  <option value="{{ $f->id }}" @selected($folder?->id == $f->id)>{{ str_repeat('· ', $f->depth).$f->name }}</option>
                @endforeach
              </select>
              <select name="visibility" aria-label="Phạm vi quyền">
                <option value="inherit">Theo thư mục</option>
                <option value="restricted">Riêng tư</option>
                <option value="public">Công khai</option>
              </select>
            </div>
            <label class="doc-dropzone">
              <span class="doc-drop-title">Kéo thả tệp vào đây hoặc nhấn để chọn (tối đa 10 tệp)</span>
              <span class="hint">TXT, MD, CSV, JSON, DOCX, PDF, PNG, JPG · tối đa 10 MB/tệp</span>
              <input type="file" aria-label="Tệp" name="files[]" multiple accept=".md,.txt,.csv,.json,.docx,.pdf,.png,.jpg,.jpeg" required>
            </label>
            <div class="spread">
              <small>Xử lý trích xuất văn bản & AI chạy nền an toàn.</small>
              <button class="btn-primary">Tải lên</button>
            </div>
          </form>
        </details>
      @endif

      @if ($trashed && $trashedFolders->count())
        <div class="panel panel-soft">
          <h3>Thư mục trong thùng rác</h3>
          @foreach ($trashedFolders as $tf)
            <div class="doc-row">
              <div class="doc-icon">▱</div>
              <div class="grow">
                <b>{{ $tf->name }}</b>
                <p class="hint">Đã đưa vào thùng rác {{ $tf->trashed_at?->format('d/m/Y H:i') }}</p>
              </div>
              <form method="post" action="/modules/documents/folders/{{ $tf->id }}/restore">@csrf
                <button class="btn-sm">Khôi phục</button>
              </form>
            </div>
          @endforeach
        </div>
      @endif

      @if (! $archived && $documents->count())
        <form id="doc-bulk-form" method="post" action="/modules/documents/bulk" class="doc-bulk-bar">@csrf
          <small><b>Thao tác hàng loạt</b> (tick chọn tài liệu bên dưới):</small>
          @if ($trashed)
            <button class="btn-sm btn-primary" type="submit" name="action" value="restore">Khôi phục đã chọn</button>
          @else
            <button class="btn-sm" type="submit" name="action" value="favorite">★ Đảo yêu thích</button>
            @if ($folderOptions->where('owner_id', auth()->id())->count())
              <select name="target_folder" aria-label="Thư mục đích hàng loạt">
                <option value="">Chọn thư mục đích...</option>
                @foreach ($folderOptions->where('owner_id', auth()->id()) as $bf)
                  <option value="{{ $bf->id }}">{{ str_repeat('· ', $bf->depth).$bf->name }}</option>
                @endforeach
              </select>
              <label class="row" style="font-size:11.5px;gap:4px"><input type="checkbox" name="confirm_acl" value="1"> Cho phép mở rộng ACL</label>
              <button class="btn-sm" type="submit" name="action" value="move">Di chuyển</button>
            @endif
            <button class="btn-sm btn-danger" type="submit" name="action" value="trash">Chuyển thùng rác</button>
          @endif
        </form>
      @endif

      <div class="{{ ($layout ?? 'list') === 'grid' && ! $trashed ? 'doc-grid' : 'doc-list' }}">
      @forelse ($documents as $doc)
        @php
          $extBadge = strtoupper((string) pathinfo((string) ($doc->currentVersion?->original_filename ?? ''), PATHINFO_EXTENSION)) ?: 'FILE';
          $isStarred = in_array((int) $doc->id, $favoriteIds ?? [], true);
        @endphp
        <div class="{{ ($layout ?? 'list') === 'grid' && ! $trashed ? 'doc-card' : 'doc-row' }}">
          @if (! $archived)
            <input class="doc-check" type="checkbox" name="document_ids[]" value="{{ $doc->id }}" form="doc-bulk-form" aria-label="Chọn {{ $doc->title }}">
          @endif
          <div class="doc-icon doc-ext-{{ strtolower($extBadge) }}" aria-hidden="true">{{ mb_substr($extBadge, 0, 4) }}</div>
          <div class="grow" style="min-width:0">
            @if ($archived || $trashed)
              <b>{{ $doc->title }}</b>
            @else
              <a class="doc-title-link" href="?document={{ $doc->id }}"><b>{{ $doc->title }}</b></a>
            @endif
            <p class="hint">
              {{ $doc->currentVersion?->original_filename }}
              · {{ $doc->folder?->name ?? '—' }}
              · {{ $doc->updated_at->format('d/m/Y H:i') }}
              @if ($doc->trash_reason) · Lý do: {{ $doc->trash_reason }} @endif
            </p>
            @if (! empty($tagsAvailable) && $doc->relationLoaded('tags') && $doc->tags->count())
              <div class="doc-tag-row">
                @foreach ($doc->tags->take(5) as $dt)
                  <a class="doc-tag-pill" href="?tag={{ $dt->slug }}">#{{ $dt->name }}</a>
                @endforeach
              </div>
            @endif
          </div>
          <div class="row doc-item-actions">
            @if ($doc->doc_type_code)<span class="tag tag-info">{{ $doc->doc_type_code }}</span>@endif
            @if ($doc->retention_hold)<span class="tag tag-warn">Retention Hold</span>@endif
            @if ($doc->status->value === 'pending_purge')<span class="tag tag-danger">Chờ xóa</span>@endif
            <span class="tag">V{{ $doc->currentVersion?->version_no }}</span>
            @if ($archived)
              <form method="post" action="/modules/documents/archive">@csrf
                <input type="hidden" name="document" value="{{ $doc->id }}">
                <button class="btn-sm" name="archived" value="0">Khôi phục</button>
              </form>
            @elseif ($trashed && $doc->status->value === 'trashed')
              <form method="post" action="/modules/documents/restore">@csrf
                <input type="hidden" name="document" value="{{ $doc->id }}">
                <button class="btn-sm">Khôi phục</button>
              </form>
              <details style="display:inline">
                <summary class="btn btn-sm btn-danger" style="padding:4px 8px">Xóa vĩnh viễn</summary>
                <form method="post" action="/modules/documents/purge" class="row" style="margin-top:6px">@csrf
                  <input type="hidden" name="document" value="{{ $doc->id }}">
                  <input type="hidden" name="reason" value="Xóa vĩnh viễn từ thùng rác">
                  <button class="btn-sm btn-danger" @disabled($doc->retention_hold)>Xác nhận xóa</button>
                </form>
              </details>
            @elseif (! $trashed)
              <form method="post" action="/modules/documents/favorite">@csrf
                <input type="hidden" name="document" value="{{ $doc->id }}">
                <button class="btn-quiet btn-sm {{ $isStarred ? 'is-starred' : '' }}" title="{{ $isStarred ? 'Bỏ yêu thích' : 'Yêu thích' }}">{{ $isStarred ? '★' : '☆' }}</button>
              </form>
              <details class="doc-ctx">
                <summary class="btn btn-quiet btn-sm" aria-label="Thao tác">⋯</summary>
                <div class="doc-ctx-menu">
                  <a href="?document={{ $doc->id }}">Mở xem trước</a>
                  @if ($doc->currentVersion)
                    <a href="/modules/documents/versions/{{ $doc->currentVersion->id }}">Tải bản gốc</a>
                  @endif
                  <form method="post" action="/modules/documents/copy">@csrf
                    <input type="hidden" name="document" value="{{ $doc->id }}">
                    <button type="submit">Sao chép bản riêng</button>
                  </form>
                  @if ($doc->owner_id == auth()->id())
                    <form method="post" action="/modules/documents/trash">@csrf
                      <input type="hidden" name="document" value="{{ $doc->id }}">
                      <input type="hidden" name="reason" value="Đưa vào thùng rác từ danh sách">
                      <button type="submit" style="color:var(--danger)">Chuyển thùng rác</button>
                    </form>
                  @endif
                </div>
              </details>
              <span class="tag tag-role {{ $doc->owner_id == auth()->id() ? 'role-owner' : 'role-shared' }}">{{ $doc->owner_id == auth()->id() ? 'Chủ sở hữu' : 'Được chia sẻ' }}</span>
            @endif
          </div>
        </div>
      @empty
        <div class="empty">
          <div class="mark">▤</div>
          <h2>{{ request('q') ? 'Không tìm thấy tài liệu phù hợp' : 'Chưa có tài liệu' }}</h2>
          @if (! $scope && ! request('q'))
            <p>{{ count($folders) ? 'Tải tệp đầu tiên để bắt đầu quản lý phiên bản và AI.' : 'Tạo một thư mục ở cột bên trái để bắt đầu.' }}</p>
          @endif
        </div>
      @endforelse
      </div>

      <div class="spread" style="margin-top:12px">
        @if ($documents->previousPageUrl())<a href="{{ $documents->previousPageUrl() }}">← Trước</a>@else<span></span>@endif
        @if ($documents->hasMorePages())<a href="{{ $documents->nextPageUrl() }}">Sau →</a>@endif
      </div>
    @endif
  </section>

  @if ($document)
    @include('documents::partials.inspector_panel')
  @endif
</main>
</div>
</body>
</html>
