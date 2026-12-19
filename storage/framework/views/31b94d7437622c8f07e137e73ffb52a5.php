<style>
    :root{color-scheme:light;--op-screen:#edf1f6;--op-panel:#fff;--op-ui-ink:#172338;--op-ui-muted:#58677b;--op-ui-border:#d8e0eb;--op-button:#172338;--op-button-ink:#fff}
    :root[data-theme="dark"]{color-scheme:dark;--op-screen:#101827;--op-panel:#1b2739;--op-ui-ink:#eff4fb;--op-ui-muted:#b5c1d2;--op-ui-border:#3b4b63;--op-button:#e7edf7;--op-button-ink:#172338}
    *{box-sizing:border-box}
    body{margin:0;font-family:Inter,"Noto Sans Bengali","Nirmala UI",Arial,sans-serif;font-size:14px;line-height:1.55;background:var(--op-screen);color:var(--op-ui-ink)}
    a,button{-webkit-tap-highlight-color:transparent}
    a:focus-visible,button:focus-visible{outline:3px solid #2879d9;outline-offset:3px}
    .op-toolbar{max-width:920px;margin:20px auto 24px;padding:16px 20px 12px;background:var(--op-panel);border:1px solid var(--op-ui-border);border-radius:14px}
    .op-toolbar-top,.op-toolbar-bottom{display:flex;align-items:center;justify-content:space-between;gap:12px;min-width:0}
    .op-toolbar-bottom{margin-top:16px;flex-wrap:wrap}
    .op-button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:9px 13px;background:var(--op-panel);border:1px solid var(--op-ui-border);border-radius:8px;font:inherit;font-size:13px;font-weight:600;line-height:1.35;color:var(--op-ui-ink);text-decoration:none;cursor:pointer}
    .op-button svg{width:18px;height:18px;flex:none}
    .op-print-button{background:var(--op-button);border-color:var(--op-button);color:var(--op-button-ink)}
    .op-preview-reference{font-size:12px;color:var(--op-ui-muted);overflow-wrap:anywhere;text-align:center;min-width:0}
    .op-document-tabs{display:flex;gap:4px;flex-wrap:wrap}
    .op-document-tabs a{display:inline-flex;align-items:center;gap:6px;min-height:38px;padding:7px 11px;border:1px solid transparent;border-radius:7px;font-size:13px;font-weight:600;color:var(--op-ui-muted);text-decoration:none}
    .op-document-tabs a[aria-current="page"]{border-color:var(--op-ui-border);color:var(--op-ui-ink);background:var(--op-screen)}
    .op-document-tabs span{font-size:10px;font-weight:500;opacity:.8}
    .op-paper-options{display:flex;align-items:center;gap:5px;color:var(--op-ui-muted);font-size:12px}
    .op-paper-options>span{margin-right:5px}
    .op-paper-options a{display:inline-flex;align-items:center;justify-content:center;min-height:34px;padding:5px 9px;border:1px solid var(--op-ui-border);border-radius:6px;color:var(--op-ui-muted);text-decoration:none}
    .op-paper-options a[aria-current="true"]{background:var(--op-button);border-color:var(--op-button);color:var(--op-button-ink)}
    .op-print-hint{margin:12px 0 0;color:var(--op-ui-muted);font-size:11px;line-height:1.6}
    .op-preview{padding:0 24px 40px}
    .op-document{color-scheme:light;color:#182133;background:#fff;margin:0 auto;box-shadow:0 8px 32px #17233812;border:1px solid #dce2eb;overflow-wrap:anywhere}
    .op-a4{width:210mm;max-width:100%;min-height:275mm;padding:15mm 14mm 12mm;font-size:13px}
    .op-letterhead{display:flex;justify-content:space-between;align-items:flex-start;gap:24px;padding-bottom:20px;border-bottom:2px solid #1e2c42}
    .op-brand{max-width:62%;min-width:0}
    .op-brand-logo{display:block;max-width:145px;max-height:54px;object-fit:contain;object-position:left center;margin-bottom:12px}
    .op-business-name{font-size:22px;line-height:1.35;margin:0 0 6px;font-weight:750;color:#142038;letter-spacing:-.3px}
    .op-brand p{margin:3px 0;font-size:11px;line-height:1.6;color:#46546a}
    .op-document-heading{text-align:right;min-width:0;max-width:45%}
    .op-document-heading h1{font-size:30px;font-weight:750;line-height:1.2;letter-spacing:-.6px;margin:0 0 9px;color:#142038}
    .op-reference{font-size:14px;font-weight:650;line-height:1.5;margin:0 0 10px}
    .op-document-heading p{margin:4px 0;font-size:11px}
    .op-label{font-size:10px;color:#536175;text-transform:uppercase;letter-spacing:.6px;font-weight:600}
    .op-pre{white-space:pre-line}
    .op-muted{color:#536175}
    .op-status{display:flex;align-items:flex-start;gap:12px;margin:16px 0 20px;padding:10px 12px;background:#f3f6fa;border:1px solid #dce3ed;border-radius:7px;font-size:11px;line-height:1.6;break-inside:avoid}
    .op-status strong{flex-shrink:0;font-size:11px;letter-spacing:.2px}
    .op-status span{min-width:0;color:#46546a}
    .op-status-warning{border-color:#a98b58;background:#fffbf2}
    .op-status-cancelled{border-color:#a76b6b;background:#fff7f7}
    .op-meta-grid{display:grid;grid-template-columns:1.15fr 1fr;gap:24px;margin:20px 0 24px;break-inside:avoid}
    .op-section-title{font-size:10px;font-weight:650;letter-spacing:1px;text-transform:uppercase;color:#536175;margin:0 0 9px}
    .op-recipient p{margin:4px 0;line-height:1.6;font-size:12px}
    .op-recipient .op-customer-name{font-size:15px;font-weight:650;margin-bottom:6px;color:#142038}
    .op-meta{margin:0;display:grid;gap:8px}
    .op-meta>div{display:grid;grid-template-columns:minmax(90px,.8fr) minmax(0,1fr);gap:12px;font-size:11px}
    .op-meta dt{color:#536175}
    .op-meta dd{margin:0;font-weight:550;text-align:right;min-width:0;overflow-wrap:anywhere}
    .op-items{width:100%;border-collapse:collapse;table-layout:fixed;margin:0 0 16px;font-size:12px}
    .op-items th{font-size:10px;font-weight:650;line-height:1.6;color:#46546a;background:#f2f5f9;text-align:left;border-top:1px solid #d6dfea;border-bottom:1px solid #c9d4e2;padding:10px 8px}
    .op-items td{padding:13px 8px;border-bottom:1px solid #e0e6ee;vertical-align:top;line-height:1.55;overflow-wrap:anywhere}
    .op-items .op-number-col{width:7%;color:#536175}
    .op-items .op-quantity-col{width:14%;text-align:right}
    .op-items .op-price-col{width:17%;text-align:right}
    .op-items .op-amount-col{width:20%;text-align:right}
    .op-items .op-challan-quantity{width:25%;text-align:right}
    .op-item-name{font-weight:600;line-height:1.55}
    .op-item-detail{margin-top:4px;color:#536175;font-size:10px;line-height:1.6}
    .op-item-detail p{margin:2px 0}
    .op-returned{display:block;margin-top:5px;font-size:10px;font-weight:500;line-height:1.5;color:#536175}
    .op-items tfoot td{padding:10px 8px;border-bottom:1px solid #c9d4e2;font-size:11px;font-weight:600}
    .op-items .op-empty{text-align:center;padding:24px;color:#536175}
    .op-table-reference{display:none}
    .op-mobile-price{display:none}
    .op-summary-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(250px,1fr);gap:28px;align-items:start;margin-top:22px}
    .op-summary-note{font-size:11px;line-height:1.7;color:#536175;margin:0 0 14px}
    .op-totals{margin:0;display:grid;gap:8px;font-size:12px;break-inside:avoid}
    .op-total-row{display:flex;justify-content:space-between;align-items:baseline;gap:18px;line-height:1.6}
    .op-total-row dt{min-width:0;color:#46546a}
    .op-total-row dd{margin:0;text-align:right;font-variant-numeric:tabular-nums;min-width:0;max-width:55%;font-weight:550;overflow-wrap:anywhere}
    .op-tax-note{display:block;font-size:9px;font-weight:400;margin-top:1px}
    .op-total-grand{padding-top:10px;margin-top:4px;border-top:1px solid #bcc8d8;font-size:16px}
    .op-total-grand dt,.op-total-grand dd,.op-total-due dt,.op-total-due dd{font-weight:750;color:#142038}
    .op-total-due{padding:10px 0;margin-top:3px;border-top:1px solid #dce3ed;border-bottom:2px solid #1e2c42;font-size:14px}
    .op-totals-note{font-size:9px;color:#536175;margin:9px 0 0;line-height:1.6}
    .op-delivery-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;padding:14px 0;margin:18px 0 20px;border-top:1px solid #dce3ed;border-bottom:1px solid #dce3ed;break-inside:avoid}
    .op-delivery-grid p{margin:4px 0;font-size:12px;line-height:1.65}
    .op-instructions{padding:12px 14px;background:#f6f8fb;border-left:3px solid #b6c3d5;margin:18px 0;font-size:12px;line-height:1.65;break-inside:avoid}
    .op-instructions h2{font-size:11px;margin:0 0 5px}
    .op-instructions p{margin:0}
    .op-signatures{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:25px;margin-top:48px;break-inside:avoid}
    .op-signatures-two{grid-template-columns:repeat(2,minmax(0,1fr));gap:60px}
    .op-signature{border-top:1px solid #aebccd;padding-top:8px;font-size:10px;text-align:center;line-height:1.65}
    .op-signature small{display:block;color:#536175;font-size:9px}
    .op-document-footer{margin-top:28px;padding-top:12px;border-top:1px solid #dce3ed;color:#536175;font-size:10px;line-height:1.6;break-inside:avoid}
    .op-document-footer p{margin:4px 0}
    .op-bill{width:var(--op-paper-width);max-width:100%;padding:3mm;font-size:12px;border-radius:3px}
    .op-bill .op-letterhead{display:block;border-bottom:1px dashed #777;padding-bottom:12px;text-align:center}
    .op-bill .op-brand{max-width:none}
    .op-bill .op-brand-logo{max-width:110px;max-height:45px;margin:0 auto 9px;object-position:center}
    .op-bill .op-business-name{font-size:19px;line-height:1.4;letter-spacing:0}
    .op-bill .op-brand p{font-size:10px;line-height:1.5;color:#333}
    .op-bill-title{text-align:center;font-size:14px;line-height:1.5;letter-spacing:.4px;margin:12px 0 6px;font-weight:750}
    .op-bill-reference{text-align:center;font-size:11px;margin:0 0 10px}
    .op-bill .op-status{display:block;text-align:center;padding:7px;margin:10px 0;font-size:10px;border-radius:0;line-height:1.5}
    .op-bill .op-status strong{display:block;margin-bottom:3px;font-size:11px}
    .op-bill .op-status span{font-size:10px}
    .op-bill .op-meta{gap:5px;margin:10px 0 12px}
    .op-bill .op-meta>div{font-size:10px;grid-template-columns:minmax(0,.7fr) minmax(0,1.3fr);gap:8px;line-height:1.5}
    .op-bill .op-meta dd{font-weight:500}
    .op-bill-customer{padding:8px 0;border-top:1px dashed #999;font-size:11px;line-height:1.55}
    .op-bill-customer p{margin:3px 0}
    .op-bill .op-items{font-size:11px;margin:8px 0 12px}
    .op-bill .op-items th{padding:6px 2px;font-size:10px;border-top:1px dashed #777;border-bottom:1px dashed #777;background:#fff;color:#111}
    .op-bill .op-items td{padding:8px 2px;border-bottom:1px dashed #bbb}
    .op-bill .op-items .op-quantity-col{width:15%;text-align:right}
    .op-bill .op-items .op-amount-col{width:30%;text-align:right}
    .op-bill .op-item-detail,.op-bill .op-returned{font-size:9px;color:#333}
    .op-bill .op-totals{font-size:11px;gap:5px}
    .op-bill .op-total-row{gap:12px}
    .op-bill .op-total-row dt{color:#333}
    .op-bill .op-total-grand{font-size:14px;border-top:1px dashed #777;padding-top:8px}
    .op-bill .op-total-due{font-size:13px;padding:7px 0;border-top:1px dashed #999;border-bottom:2px solid #222}
    .op-bill .op-tax-note,.op-bill .op-totals-note{font-size:8px;color:#333}
    .op-bill .op-document-footer{font-size:10px;text-align:center;margin-top:16px;padding-top:10px;border-top:1px dashed #888;color:#333}
    .op-bill .op-instructions{font-size:10px;margin:12px 0;padding:8px;border-left-width:2px}
    body[data-paper-width="58"] .op-bill{font-size:11px}
    body[data-paper-width="58"] .op-bill .op-business-name{font-size:16px}
    body[data-paper-width="58"] .op-bill .op-items,body[data-paper-width="58"] .op-bill .op-totals{font-size:10px}
    body[data-paper-width="58"] .op-bill .op-items .op-quantity-col{width:14%}
    body[data-paper-width="58"] .op-bill .op-items .op-amount-col{width:33%}
    body[data-paper-width="58"] .op-bill .op-total-grand,body[data-paper-width="58"] .op-bill .op-total-due{font-size:12px}
    @media screen and (max-width:980px){.op-toolbar{margin-left:20px;margin-right:20px}}
    @media screen and (max-width:620px){
        .op-toolbar{margin:10px 10px 18px;padding:12px;border-radius:10px}.op-toolbar-top{gap:8px;flex-wrap:wrap}.op-preview-reference{order:3;width:100%;text-align:left;margin-top:2px}.op-button{font-size:12px;padding:9px 10px}.op-toolbar-bottom{margin-top:10px;gap:10px}.op-document-tabs{width:100%;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3px}.op-document-tabs a{padding:7px 5px;justify-content:center;font-size:12px;gap:4px}.op-document-tabs span{font-size:9px}.op-paper-options{width:100%;justify-content:flex-end}.op-preview{padding:0 10px 24px}.op-a4{min-height:0;padding:22px 18px;font-size:12px}.op-letterhead{gap:16px;padding-bottom:16px}.op-business-name{font-size:18px}.op-brand{max-width:58%}.op-document-heading{max-width:44%}.op-document-heading h1{font-size:22px}.op-reference{font-size:12px}.op-brand-logo{max-width:100px;max-height:40px}.op-brand p,.op-document-heading p{font-size:10px}.op-status{display:block;margin:12px 0 16px;padding:8px 10px}.op-status strong{display:block;margin-bottom:2px}.op-meta-grid{grid-template-columns:minmax(0,1fr);gap:18px;margin:18px 0}.op-meta>div{grid-template-columns:minmax(0,1fr) minmax(0,1.3fr);gap:12px}.op-items{font-size:11px}.op-items th,.op-items td{padding:9px 5px}.op-a4 .op-items .op-number-col,.op-a4 .op-items .op-price-col{display:none}.op-a4 .op-items .op-quantity-col{width:20%}.op-a4 .op-items .op-amount-col{width:29%}.op-a4 .op-items .op-challan-quantity{width:28%}.op-mobile-price{display:block}.op-summary-grid{grid-template-columns:minmax(0,1fr);gap:16px;margin-top:18px}.op-summary-grid>div:first-child{order:2}.op-total-row{gap:16px}.op-total-row dd{max-width:52%}.op-delivery-grid{gap:16px;grid-template-columns:minmax(0,1fr)}.op-signatures{gap:14px;margin-top:36px}.op-signatures-two{gap:35px}.op-document-footer{margin-top:24px}.op-bill{max-width:100%}
    }
    @media screen and (max-width:620px){
        body[data-order-document="challan"] .op-a4 .op-items .op-number-col{display:table-cell;width:10%}
    }
    @media print{
        :root{color-scheme:light!important}html,body{background:#fff!important;color:#000!important;margin:0!important;padding:0!important;min-height:0!important}.op-toolbar{display:none!important}.op-preview{margin:0;padding:0}.op-document{margin:0;border:0;border-radius:0;box-shadow:none;color:#000;background:#fff;max-width:none}.op-a4{width:100%;min-height:0;padding:0;font-size:10pt}.op-document h1,.op-document h2,.op-document p,.op-document dt,.op-document dd,.op-document th,.op-document td,.op-document strong,.op-document span,.op-document small{color:#000!important}.op-letterhead{border-bottom-color:#000;break-inside:avoid}.op-status,.op-instructions,.op-items th{background:#fff!important}.op-status{border-color:#666}.op-items{font-size:9pt}.op-items th{font-size:8pt;border-color:#777}.op-items td{border-color:#aaa}.op-items thead{display:table-header-group}.op-items tfoot{display:table-row-group}.op-items tr{break-inside:avoid;page-break-inside:avoid}.op-table-reference{display:table-row}.op-table-reference th{font-size:7pt;font-weight:400;text-align:left;padding:5px 8px;border:0;border-bottom:1px solid #aaa}.op-total-grand,.op-total-due{border-color:#000}.op-bill{width:var(--op-bill-content);max-width:var(--op-bill-content);padding:0;font-size:9pt}.op-bill .op-items{font-size:8pt}.op-bill .op-items th{font-size:7.5pt}.op-bill .op-table-reference{display:none}.op-bill .op-meta>div,.op-bill .op-totals{font-size:8pt}.op-bill .op-total-grand{font-size:10pt}.op-bill .op-total-due{font-size:9pt}.op-bill .op-brand p{font-size:7.5pt}.op-bill .op-returned,.op-bill .op-item-detail{font-size:7pt}.op-bill .op-totals-note,.op-bill .op-tax-note{font-size:6.5pt}.op-bill .op-document-footer{font-size:7.5pt}body[data-paper-width="58"] .op-bill .op-items,body[data-paper-width="58"] .op-bill .op-totals{font-size:7.5pt}body[data-paper-width="58"] .op-bill .op-total-grand,body[data-paper-width="58"] .op-bill .op-total-due{font-size:9pt}a[href]::after{content:none!important}
    }
    /* Let the actual column headings size A4 columns below the spanning repeat reference. */
    @media print{.op-a4 .op-items{table-layout:auto}.op-a4 .op-items td{padding:7px 8px;line-height:1.4}.op-a4 .op-item-name{line-height:1.4}.op-a4 .op-item-detail{margin-top:2px;line-height:1.4}}
    <?php if($document === 'bill'): ?>
        @page{size:auto;margin:3mm}
    <?php else: ?>
        @page{size:A4 portrait;margin:14mm}
    <?php endif; ?>
</style>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\sales\orders\print\styles.blade.php ENDPATH**/ ?>