<style>
    .ins-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;margin-bottom:16px}
    .ins-tabs{display:flex;gap:8px;flex-wrap:wrap}.ins-tabs a{border:1px solid #d5e0d9;border-radius:999px;padding:7px 16px;font-size:13px;font-weight:650;color:#3f5a4c;background:#fff}
    .ins-tabs a:hover{text-decoration:none;background:#f1f7f3}.ins-tabs a.active{border-color:#176b4a;color:#14251e;box-shadow:inset 0 0 0 1px #176b4a}
    .ins-date{display:flex;align-items:center;gap:8px}.ins-date form{margin:0;display:flex;align-items:center;gap:8px}
    .ins-date .arrow{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border:1px solid #d5e0d9;border-radius:50%;background:#fff;color:#245a41;font-size:16px}
    .ins-date .arrow:hover{text-decoration:none;background:#f1f7f3}.ins-date .arrow.off{opacity:.35;pointer-events:none}
    .ins-date input[type=date]{width:auto;padding:7px 10px;font-size:13px}.ins-date .label{font-size:13px;font-weight:650;color:#33473d;white-space:nowrap}
    .ins-h{font-size:20px;letter-spacing:-.02em;margin:22px 0 12px}.ins-h:first-of-type{margin-top:4px}
    .ins-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:14px}
    .ins-stat{background:#fff;border:1px solid #e2eae5;border-radius:14px;padding:14px 16px;min-width:0}
    .ins-stat .k{font-size:12px;color:#6d7c74}.ins-stat .v{font-size:26px;font-weight:650;letter-spacing:-.03em;margin-top:6px;font-variant-numeric:tabular-nums}
    .ins-stat .s{font-size:12px;color:#7b8982;margin-top:4px}
    .ins-panel{border:1px solid #e2eae5;border-radius:14px;padding:16px 18px;background:#fff}
    .ins-panel-head{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:10px}
    .ins-legend{display:flex;flex-wrap:wrap;gap:16px;font-size:12px;color:#4f6158}.ins-legend i{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;vertical-align:-1px}
    .ins-zoom{display:flex;gap:6px}.ins-zoom button{width:28px;height:28px;border:1px solid #d5e0d9;border-radius:7px;background:#fff;color:#245a41;font-size:16px;line-height:1;cursor:pointer}
    .ins-zoom button:disabled{opacity:.35;cursor:default}
    .ins-chart{display:grid;grid-template-columns:150px 1fr;gap:0 12px}
    .ins-labels{display:flex;flex-direction:column}.ins-labels div{height:40px;display:flex;flex-direction:column;justify-content:center;align-items:flex-end;text-align:right;font-size:12px;color:#4f6158;line-height:1.2;margin-bottom:6px}
    .ins-labels small{color:#8a968f;font-size:10.5px}.ins-labels .axis-gap{height:34px;margin:0}
    .ins-scroll{overflow-x:auto;overflow-y:hidden;scrollbar-width:thin}.ins-inner{min-width:100%;width:calc(100% * var(--zoom,1))}
    .ins-row{position:relative;height:40px;margin-bottom:6px;background:#fafcfb;border-radius:6px}
    .ins-row.door{background:#fff;border-bottom:1px solid #eef2ef;border-radius:0}
    .ins-seg{position:absolute;top:0;bottom:0;min-width:2px}.ins-seg:hover{filter:brightness(.92)}
    .ins-seg.still{background:#e3efe8}.ins-seg.motion{background:#2f8f63}.ins-seg.open{background:#e3a21a;top:6px;bottom:6px;border-radius:2px;min-width:3px}
    .ins-seg.awake{background:#dcefe6}.ins-seg.rest{background:#176b4a}.ins-seg.nodata{background:repeating-linear-gradient(135deg,transparent 0 4px,#dbe3de 4px 6px)}
    .ins-now{position:absolute;top:-4px;bottom:28px;width:0;border-left:2px dashed #9fb3a8;pointer-events:none}
    .ins-mid{position:absolute;top:-18px;bottom:28px;width:0;border-left:1px dashed #33473d;pointer-events:none}.ins-mid span{position:absolute;top:-2px;left:-22px;width:44px;text-align:center;font-size:10.5px;color:#33473d}
    .ins-axis{position:relative;height:28px;border-top:1px solid #dfe7e2;font-size:11px;color:#6d7c74}
    .ins-axis span{position:absolute;top:6px;transform:translateX(-50%);white-space:nowrap}.ins-axis span:first-child{transform:none}.ins-axis span.end{transform:translateX(-100%)}
    .ins-tip{position:fixed;z-index:50;pointer-events:none;background:#fff;border:1px solid #dfe7e2;border-radius:10px;box-shadow:0 8px 24px rgba(20,37,30,.14);min-width:180px;overflow:hidden;font-size:12px;display:none}
    .ins-tip .t{background:#5d6b64;color:#fff;text-align:center;padding:5px 10px;font-weight:650}.ins-tip .b{padding:8px 12px}.ins-tip .b b{display:block;font-size:13px;margin-bottom:2px}
    .ins-note{font-size:12px;color:#7b8982;margin:10px 0 0}
    .ins-bars{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:10px;align-items:end;height:180px;padding:8px 4px 0;border-bottom:1px solid #dfe7e2}
    .ins-bars .col{display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%;gap:6px}.ins-bars .bar{width:min(46px,70%);background:#2f8f63;border-radius:4px 4px 0 0;min-height:2px}
    .ins-bars .val{font-size:11px;color:#4f6158;white-space:nowrap}.ins-bars-x{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:10px;font-size:11px;color:#6d7c74;text-align:center;padding-top:6px}
    .ins-status{display:inline-block;font-size:11px;font-weight:700;border-radius:999px;padding:3px 8px;background:#eff1f0;color:#66736c}.ins-status.ok{background:#e6f5ec;color:#1f7a4a}
    @media(max-width:850px){.ins-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.ins-chart{grid-template-columns:96px 1fr}.ins-labels small{display:none}}
    @media(max-width:580px){.ins-head{flex-direction:column;align-items:stretch}.ins-date{flex-wrap:wrap}.ins-date .label{display:none}.ins-date form{flex:1}.ins-date input[type=date]{width:100%}
        .ins-stat .v{font-size:21px}.ins-axis span:not(:nth-child(3n+1)){display:none}.ins-bars-x,.ins-bars{gap:4px}.ins-bars .val{font-size:9.5px}}
</style>
