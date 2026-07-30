<?php
/**
 * Shared CSS for admin directory pages (all_tenders, all_bids, etc.)
 */
?>
<style>
  body{background:#FAF9F5;color:#1a1414;font-family:'Inter',sans-serif;margin:0}
  .dir-wrap{padding:0 0 60px;max-width:none;margin:0}

  /* Topbar Count chip (used in right-side slot) */
  .dir-count{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;background:#fff;border:1px solid rgba(44,106,84,.25);color:#2c6a54;font-family:'Plus Jakarta Sans',sans-serif;font-size:.66rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;border-radius:4px}

  /* Inner padded content wrapper (topbar is full-width, body is constrained) */
  .dir-body{padding:20px 28px 0;max-width:1320px;margin:0 auto}
  @media(max-width:720px){.dir-body{padding:18px 16px 0}}

  /* Filter tabs — editorial underline (matches approve_tenders / my_bids) */
  .dir-tabs{display:flex;gap:0;margin-bottom:18px;flex-wrap:wrap;border-bottom:2px solid rgba(26,20,20,.1)}
  .dir-tab{display:inline-flex;align-items:center;gap:8px;padding:10px 18px 11px;border-radius:0;border:none;background:transparent;font-family:'Plus Jakarta Sans',sans-serif;font-size:.7rem;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;color:rgba(26,20,20,.55);text-decoration:none;transition:all .2s;position:relative;margin-bottom:-2px}
  .dir-tab i{color:#c0654a;transition:transform .15s}
  .dir-tab:hover{color:#1a1414;background:rgba(192,101,74,.04)}
  .dir-tab:hover i{transform:scale(1.08);color:#2c6a54}
  .dir-tab::after{content:'';position:absolute;left:18%;right:18%;bottom:-2px;height:3px;background:transparent;transition:all .2s}
  .dir-tab.active{color:#2c6a54;background:linear-gradient(180deg,rgba(192,101,74,.06) 0%,transparent 100%)}
  .dir-tab.active::after{background:linear-gradient(90deg,#2c6a54,#c0654a);left:0;right:0}
  .dir-tab svg{width:13px;height:13px}
  .dir-tab-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;padding:2px 7px;border-radius:4px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.58rem;font-weight:900;letter-spacing:0;border:1px solid rgba(26,20,20,.1);background:rgba(26,20,20,.06);color:rgba(26,20,20,.55)}
  .dir-tab.active .dir-tab-count{background:#2c6a54;color:#FAF9F5;border-color:#2c6a54}

  /* Legacy (kept for pages still using old markup) */
  .dir-head{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:16px}
  .dir-title-block{display:flex;align-items:center;gap:12px}
  .dir-title-ic{width:40px;height:40px;background:linear-gradient(180deg,#2c6a54,#1f5742);color:#FFD79E;display:flex;align-items:center;justify-content:center;border-radius:0;border-bottom:2px solid #c0654a;box-shadow:0 3px 8px rgba(44,106,84,.2)}
  .dir-title-ic svg{width:18px;height:18px}

  .dir-filters{display:flex;align-items:stretch;gap:6px;background:#fff;padding:6px;border:1px solid rgba(0,0,0,.08);border-left:3px solid #c0654a;box-shadow:0 6px 18px rgba(44,106,84,.06);margin-bottom:12px;flex-wrap:wrap}
  .dir-search{display:flex;align-items:center;gap:8px;padding:0 10px;background:#FAF9F5;border:1px solid transparent;height:40px;flex:1 1 220px;min-width:0}
  .dir-search input{flex:1;height:100%;border:none;background:transparent;outline:none;font-family:'Inter',sans-serif;font-size:.85rem;color:#1a1414;min-width:0}
  .dir-filters select{height:40px;padding:0 26px 0 10px;background:#FAF9F5 url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%230d5944' stroke-width='2.4'><polyline points='6 9 12 15 18 9'/></svg>") no-repeat right 8px center/10px;border:1px solid transparent;font-family:'Inter',sans-serif;font-size:.8rem;font-weight:500;color:#1a1414;appearance:none;cursor:pointer;outline:none;flex:0 1 150px;min-width:110px}
  .dir-filters select:hover,.dir-search:hover{background:#fff;border-color:rgba(44,106,84,.2)}
  .dir-filters select:focus,.dir-search:focus-within{background:#fff;border-color:#2c6a54;box-shadow:0 0 0 2px rgba(44,106,84,.12)}
  .dir-btn{height:40px;padding:0 16px;background:#2c6a54;color:#fff;border:none;cursor:pointer;display:inline-flex;align-items:center;gap:6px;justify-content:center;font-family:'Plus Jakarta Sans',sans-serif;font-size:.72rem;font-weight:800;letter-spacing:.8px;text-transform:uppercase;box-shadow:0 4px 10px rgba(44,106,84,.2);transition:all .18s;flex-shrink:0;text-decoration:none}
  .dir-btn:hover{background:#2c6a54;transform:translateY(-1px)}
  .dir-btn svg{width:13px;height:13px}
  .dir-btn.ghost{background:#fff;color:#2c6a54;border:1px solid rgba(44,106,84,.3);box-shadow:0 3px 8px rgba(44,106,84,.08)}
  .dir-btn.ghost:hover{background:rgba(44,106,84,.06)}
  .dir-btn.clear{background:#fff;color:#dc2626;border:1px solid rgba(220,38,38,.3)}
  .dir-btn.clear:hover{background:#dc2626;color:#fff;border-color:#dc2626}

  .dir-stat-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:16px}
  .dir-stat{background:#fff;border:1px solid rgba(44,106,84,.1);border-left:3px solid #2c6a54;padding:10px 14px}
  .dir-stat strong{display:block;font-family:'Plus Jakarta Sans',sans-serif;font-size:1.2rem;font-weight:900;color:#2c6a54;line-height:1}
  .dir-stat span{display:block;font-size:.66rem;font-weight:700;color:rgba(26,20,20,.55);text-transform:uppercase;letter-spacing:.8px;margin-top:4px}
  .dir-stat.coral{border-left-color:#c0654a}
  .dir-stat.coral strong{color:#c0654a}
  .dir-stat.ink{border-left-color:#1a1414}
  .dir-stat.ink strong{color:#1a1414}

  .dir-table{background:#fff;border:1px solid rgba(0,0,0,.08);overflow:hidden;box-shadow:0 6px 18px rgba(44,106,84,.04)}
  .dir-table-scroll{overflow-x:auto}
  table.dir-rows{width:100%;border-collapse:collapse;font-size:.82rem;min-width:920px}
  table.dir-rows td{vertical-align:top}
  table.dir-rows thead th{background:linear-gradient(180deg,#2c6a54,#2c6a54);color:#FAF9F5;font-family:'Plus Jakarta Sans',sans-serif;font-size:.62rem;font-weight:800;letter-spacing:.9px;text-transform:uppercase;padding:10px 12px;text-align:left;border-right:1px solid rgba(255,255,255,.1);white-space:nowrap}
  table.dir-rows thead th:last-child{border-right:none}
  table.dir-rows thead th a{color:inherit;text-decoration:none;display:inline-flex;align-items:center;gap:4px}
  table.dir-rows thead th a:hover{color:#c0654a}
  table.dir-rows tbody tr{cursor:pointer;transition:background .15s;border-bottom:1px solid rgba(0,0,0,.05)}
  table.dir-rows tbody tr:hover{background:rgba(192,101,74,.04)}
  table.dir-rows tbody tr.psara-expired{background:rgba(220,38,38,.04);box-shadow:inset 3px 0 0 #dc2626}
  table.dir-rows tbody tr.psara-expired:hover{background:rgba(220,38,38,.08)}
  table.dir-rows tbody tr.psara-expiring{background:rgba(217,119,6,.03);box-shadow:inset 3px 0 0 #d97706}
  table.dir-rows tbody tr.psara-expiring:hover{background:rgba(217,119,6,.06)}
  table.dir-rows td{padding:10px 12px;vertical-align:middle}
  table.dir-rows .pid{font-family:'Inter',monospace;font-size:.7rem;color:#c0654a;background:rgba(192,101,74,.08);padding:2px 6px;border:1px solid rgba(192,101,74,.25);display:inline-block;text-transform:uppercase}
  table.dir-rows .pill{display:inline-flex;align-items:center;gap:4px;padding:3px 9px;font-family:'Plus Jakarta Sans',sans-serif;font-size:.6rem;font-weight:900;letter-spacing:.7px;text-transform:uppercase;border-radius:4px;white-space:nowrap}
  table.dir-rows .pill.live{background:rgba(5,150,105,.12);color:#059669;border:1px solid rgba(5,150,105,.3)}
  table.dir-rows .pill.pending{background:rgba(192,101,74,.12);color:#c0654a;border:1px solid rgba(192,101,74,.3)}
  table.dir-rows .pill.closed,table.dir-rows .pill.withdrawn,table.dir-rows .pill.suspended{background:rgba(107,107,107,.12);color:#6b6b6b;border:1px solid rgba(107,107,107,.3)}
  table.dir-rows .pill.accepted,table.dir-rows .pill.active,table.dir-rows .pill.verified{background:rgba(44,106,84,.1);color:#2c6a54;border:1px solid rgba(44,106,84,.3)}
  table.dir-rows .pill.rejected,table.dir-rows .pill.banned{background:rgba(220,38,38,.1);color:#dc2626;border:1px solid rgba(220,38,38,.3)}
  table.dir-rows .pill.shortlisted,table.dir-rows .pill.submitted,table.dir-rows .pill.inactive{background:rgba(192,101,74,.2);color:#c0654a;border:1px solid rgba(192,101,74,.4)}
  table.dir-rows .pill.premium{background:rgba(192,101,74,.15);color:#c0654a;border:1px solid #c0654a}
  table.dir-rows .pill.normal{background:rgba(107,107,107,.08);color:#6b6b6b;border:1px solid rgba(107,107,107,.2)}
  table.dir-rows .pill.ht{background:rgba(192,101,74,.12);color:#c0654a;border:1px solid rgba(192,101,74,.35)}
  table.dir-rows .amt{font-family:'Plus Jakarta Sans',sans-serif;font-weight:800;color:#2c6a54}
  table.dir-rows .dim{color:rgba(26,20,20,.45);font-size:.74rem}
  table.dir-rows .row-name{font-weight:700;color:#1a1414;display:block;line-height:1.3;word-break:break-word}
  table.dir-rows .row-sub{font-size:.7rem;color:rgba(26,20,20,.55);margin-top:1px}
  table.dir-rows .actions{display:flex;gap:5px;flex-wrap:nowrap}
  table.dir-rows .action-btn{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;background:#fff;border:1px solid rgba(44,106,84,.2);color:#2c6a54;transition:all .15s;cursor:pointer;text-decoration:none;flex-shrink:0;padding:0;font-family:inherit;font-size:inherit;line-height:1;border-radius:0}
  table.dir-rows .action-btn:hover{background:#2c6a54;color:#fff;border-color:#2c6a54}
  table.dir-rows .action-btn.danger{border-color:rgba(220,38,38,.25);color:#dc2626}
  table.dir-rows .action-btn.danger:hover{background:#dc2626;color:#fff;border-color:#dc2626}
  table.dir-rows .action-btn svg{width:13px;height:13px}

  /* ── Grid look (opt-in via class="dir-rows grid") ───────────────────────────
     The canonical All-Tenders table styling, made column-agnostic so any admin
     directory table can use it: zebra rows, green hover + inset left bar,
     hairline cell grid, sticky compact header, tighter action buttons. */
  table.dir-rows.grid thead th{
    padding:7px 10px;font-size:.58rem;border-right:1px solid rgba(255,255,255,.16);
    position:sticky;top:0;z-index:2;
  }
  table.dir-rows.grid td{
    padding:6px 10px;
    border-right:1px solid rgba(44,106,84,.09);
    border-bottom:1px solid rgba(44,106,84,.13);
  }
  table.dir-rows.grid td:last-child{border-right:none}
  table.dir-rows.grid tbody tr{background:#fff;border-bottom:none}
  table.dir-rows.grid tbody tr:nth-child(even){background:#f6faf8}
  table.dir-rows.grid tbody tr:hover{background:#eef7f2}
  table.dir-rows.grid tbody tr:hover td{border-bottom-color:rgba(44,106,84,.25)}
  table.dir-rows.grid tbody tr:hover td:first-child{box-shadow:inset 3px 0 0 #2c6a54}
  table.dir-rows.grid .action-btn{width:24px;height:24px}
  table.dir-rows.grid .action-btn svg{width:12px;height:12px}
  /* Re-assert status-row highlights so zebra striping can't override them */
  table.dir-rows.grid tbody tr.psara-expired{background:rgba(220,38,38,.06)}
  table.dir-rows.grid tbody tr.psara-expired:hover{background:rgba(220,38,38,.1)}
  table.dir-rows.grid tbody tr.psara-expiring{background:rgba(217,119,6,.05)}
  table.dir-rows.grid tbody tr.psara-expiring:hover{background:rgba(217,119,6,.09)}
  /* Mobile keeps the card layout: drop zebra/grid borders/inset bar */
  @media(max-width:768px){
    table.dir-rows.grid tbody tr:nth-child(even){background:#fff}
    table.dir-rows.grid tbody tr:hover td:first-child{box-shadow:none}
    table.dir-rows.grid td{border-right:0;border-bottom:0}
  }

  .dir-empty{padding:50px 20px;text-align:center;color:rgba(26,20,20,.5)}
  .dir-empty i{display:inline-block;width:40px;height:40px;color:#c0654a;margin-bottom:10px}
  .dir-empty h3{font-family:'Plus Jakarta Sans',sans-serif;font-size:1rem;color:#2c6a54;margin:0 0 6px}

  /* ── Mobile (≤768px) — admin directory pages ─────────────── */
  @media(max-width:768px){
    /* Tabs scroll horizontally instead of wrapping */
    .dir-tabs{flex-wrap:nowrap;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;margin:0 -16px 16px;padding:0 16px}
    .dir-tabs::-webkit-scrollbar{display:none}
    .dir-tab{flex-shrink:0;padding:7px 12px;font-size:.74rem;gap:5px}
    .dir-tab svg{width:11px;height:11px}
    .dir-tab-count{font-size:.6rem;min-width:16px;height:16px;padding:0 4px}

    /* Stats: 2-up grid on mobile */
    .dir-stat-row{grid-template-columns:repeat(2,1fr) !important;gap:8px !important;margin-bottom:12px !important}
    .dir-stat{padding:10px 12px !important;min-width:0}
    .dir-stat strong{font-size:1.05rem !important;line-height:1.1}
    .dir-stat span{font-size:.55rem !important;letter-spacing:.6px !important;margin-top:3px !important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

    /* Filters: CSS grid, search on top, selects 2x2, button row at bottom */
    .dir-filters{
      display:grid !important;
      grid-template-columns:1fr 1fr;
      gap:6px !important;
      padding:6px !important;
      margin-bottom:14px;
    }
    .dir-search{
      grid-column:1 / -1 !important;
      flex:none !important;
      height:36px;
      padding:0 10px;
      display:flex;align-items:center;
    }
    .dir-search input{font-size:.84rem;height:100%}
    .dir-filters select{
      flex:none !important;
      width:100%;
      min-width:0 !important;
      height:36px;
      font-size:.76rem;
      padding:0 22px 0 10px;
    }
    .dir-btn[type="submit"]{
      grid-column:1 / -1 !important;
      flex:none !important;
      width:100%;
      height:36px !important;
      padding:0 14px !important;
      font-size:.7rem !important;
      letter-spacing:.6px !important;
    }
    .dir-btn.clear{
      grid-column:1 / -1 !important;
      flex:none !important;
      width:100%;
      height:36px !important;
    }

    /* Tables → card layout on mobile */
    .dir-table-scroll{overflow-x:visible}
    table.dir-rows{min-width:0;display:block;font-size:.85rem}
    table.dir-rows thead{display:none}
    table.dir-rows tbody{display:block}
    table.dir-rows tbody tr{
      display:block;
      padding:12px 14px;
      border:1px solid rgba(0,0,0,.08);
      border-left:3px solid #c0654a;
      margin-bottom:10px;
      background:#fff;
      box-shadow:0 2px 6px rgba(44,106,84,.04);
    }
    table.dir-rows tbody tr:last-child{margin-bottom:0}
    table.dir-rows td{display:block;padding:0 !important;border:0 !important;line-height:1.4}
    table.dir-rows td:first-child{font-size:.95rem;font-weight:700;color:#1a1414;margin-bottom:8px;padding-bottom:8px !important;border-bottom:1px dashed rgba(26,20,20,.1) !important}
    table.dir-rows td:not(:first-child){display:inline-flex;align-items:center;flex-wrap:wrap;margin:3px 10px 3px 0;font-size:.78rem}
    table.dir-rows td .row-sub,table.dir-rows td .dim{display:inline}
    /* Actions cell — go full width and right-align */
    table.dir-rows .actions{margin-top:8px;padding-top:8px;border-top:1px dashed rgba(26,20,20,.08);justify-content:flex-end;width:100%}
  }
</style>
<?php
/**
 * Render the unified topbar header (matches admin/approve_tenders.php).
 * $title     — h1 text
 * $subtitle  — small line under
 * $rightHtml — optional right-side HTML (badge / button / count pill)
 */
function dirTopbar(string $title, string $subtitle = '', string $rightHtml = ''): void {
    $brandPath = __DIR__ . '/../../includes/topbar-brand.php';
    echo '<header class="topbar">
      <div class="topbar-left">
        <button class="topbar-toggle" id="sidebarToggle" aria-label="Toggle menu">
          <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/></svg>
        </button>';
    if (file_exists($brandPath)) { include $brandPath; }
    echo '<div class="gd-topbar-head">
          <div class="topbar-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>';
    if ($subtitle !== '') {
        echo '<div class="topbar-sub">' . htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') . '</div>';
    }
    echo '</div></div>';
    echo '<div class="topbar-right hide-on-mobile">';
    if ($rightHtml !== '') echo $rightHtml;
    require __DIR__ . '/../../includes/topbar-user.php';
    echo '</div>';
    echo '</header>';
}

/**
 * Render a pill-tab filter bar.
 * $tabs  — array of ['key'=>..., 'label'=>..., 'icon'=>..., 'count'=>int]
 * $current — current active key
 * $baseUrl — URL stem (without the ?key=val) to which ?status=<key> is appended
 * $paramName — query param name (default 'status')
 */
function dirTabs(array $tabs, string $current, string $baseUrl, string $paramName = 'status'): void {
    echo '<div class="dir-tabs">';
    foreach ($tabs as $t) {
        $active = ($t['key'] === $current) ? ' active' : '';
        $qs = $_GET;
        $qs[$paramName] = $t['key'];
        unset($qs['sort']); // reset sort when switching tabs? keep it actually — but let page decide. safer: keep.
        $qs = $_GET;
        $qs[$paramName] = $t['key'];
        $url = $baseUrl . '?' . http_build_query($qs);
        $icon = $t['icon'] ?? 'circle';
        $label = htmlspecialchars($t['label'], ENT_QUOTES, 'UTF-8');
        $count = isset($t['count']) ? '<span class="dir-tab-count">' . (int)$t['count'] . '</span>' : '';
        echo "<a href=\"{$url}\" class=\"dir-tab{$active}\"><i data-lucide=\"{$icon}\"></i>{$label}{$count}</a>";
    }
    echo '</div>';
}

/** Helper: render a sort link for a column header */
function dirSortLink(string $label, string $field, string $currentSort): string
{
    $params = $_GET;
    $isAsc  = ($currentSort === $field . '_asc');
    $isDesc = ($currentSort === $field . '_desc');
    $next   = $isAsc ? $field . '_desc' : ($isDesc ? $field . '_asc' : $field . '_desc');
    $params['sort'] = $next;
    $arrow = $isAsc ? '↑' : ($isDesc ? '↓' : '↕');
    $opacity = ($isAsc || $isDesc) ? '1' : '.35';
    $url = '?' . http_build_query($params);
    return "<a href=\"" . htmlspecialchars($url, ENT_QUOTES) . "\">{$label} <span style=\"opacity:{$opacity}\">{$arrow}</span></a>";
}
