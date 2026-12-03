<style>
    .badge.good{background:#e6f5ec;color:#1f7a4a}.badge.bad{background:#fdecea;color:#a3302a}
    .zone-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px}
    .zone-card{border:1px solid #e2eae5;border-radius:14px;padding:16px 18px;background:#fff;min-width:0}
    .zone-card h3{font-size:16px;margin:0 0 10px}.zone-card .badges{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
    .kv{display:grid;grid-template-columns:96px 1fr;gap:7px 10px;font-size:13px}.kv>span{color:#718078}.kv>b{font-weight:650;min-width:0;overflow-wrap:anywhere}
    .meter{display:flex;gap:3px;margin-top:5px}.meter i{width:11px;height:7px;border-radius:2px;background:#e8eeea}.meter i.on{background:#2f8f63}
    .rooms{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}.room{border:1px solid #e2eae5;border-radius:8px;padding:4px 8px;font-size:12px}.room small{color:#8a968f;margin-left:3px}
    .tl{display:grid;grid-template-columns:minmax(170px,250px) 1fr;gap:10px 16px;align-items:center}
    .tl-zone{grid-column:1/-1;font-size:11px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#6b7a72;border-top:1px solid #edf1ee;padding-top:12px;margin-top:4px}
    .tl-zone:first-child{border-top:0;padding-top:0;margin-top:0}
    .tl-label b{display:block;font-size:13px}.tl-label small{display:block;color:#7a8780;font-size:11px;margin:1px 0 3px}.tl-label .sum{font-size:12px}
    .tl-flag{display:inline-block;margin-top:3px;font-size:11px;font-weight:800;color:#9a6408}.tl-flag.offline{color:#a3302a}
    .tl-bar{position:relative;height:26px;border-radius:7px;background:#eef2ef;overflow:hidden}
    .tl-bar .seg{position:absolute;top:0;bottom:0;min-width:2px;border-radius:2px}
    .seg.motion{background:#2f8f63}.seg.open{background:#c98a12}.seg.offline{background:#c0392b;top:auto;height:7px}
    .seg.nodata{background:repeating-linear-gradient(135deg,transparent 0 4px,#dbe3de 4px 6px);border-radius:0}
    .seg[class*="health-"]{top:auto;height:4px;background:#c98a12}.seg.health-unhealthy{background:#c0392b}
    .tl-axis{position:relative;height:18px;font-size:11px;color:#7a8780}.tl-axis span{position:absolute;transform:translateX(-50%);white-space:nowrap}
    .tl-axis span.start{transform:none}.tl-axis span.end{transform:none;right:0;left:auto!important}
    .legend{display:flex;flex-wrap:wrap;gap:14px;font-size:12px;color:#5f6e66;margin-top:14px}.legend i{display:inline-block;width:14px;height:10px;border-radius:2px;margin-right:5px;vertical-align:-1px}
    .range-switch{display:inline-flex;border:1px solid #d5e0d9;border-radius:9px;overflow:hidden}.range-switch a{padding:6px 11px;font-size:12px;font-weight:700;color:#3f5a4c}
    .range-switch a.active{background:#176b4a;color:#fff}.range-switch a:hover{text-decoration:none;background:#eef5f0}.range-switch a.active:hover{background:#176b4a}
    @media(max-width:700px){.tl{grid-template-columns:1fr;gap:4px}.tl-bar{margin-bottom:10px}.tl-axis-spacer{display:none}
        .tl-axis span.start{display:none}.tl-axis span.tick:nth-of-type(odd){display:none}}
</style>
