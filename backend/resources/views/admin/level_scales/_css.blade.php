<style>
.ls-row{display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:1rem 0;border-top:.1rem solid rgba(0,0,0,.08)}
.ls-row:first-of-type{border-top:0}
.ls-row-main{flex:1 1 24rem;min-width:0;text-align:left}
.ls-tag{font-size:1.2rem;padding:.1rem .8rem;border-radius:99rem;background:rgba(42,98,201,.12);margin-left:.4rem}
.ls-note{opacity:.7}
.ls-pills{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.6rem}
.ls-pill{font-size:1.2rem;padding:.2rem .8rem;border-radius:99rem;font-weight:600}
.ls-band{position:relative;height:4.6rem;display:flex;margin:3.6rem 0 1.4rem;touch-action:none;user-select:none}
.ls-seg{height:100%;display:flex;align-items:center;justify-content:center;font-size:1.2rem;font-weight:700;overflow:hidden;white-space:nowrap}
.ls-seg:first-child{border-radius:1rem 0 0 1rem}.ls-seg:last-child{border-radius:0 1rem 1rem 0}
.ls-hd{position:absolute;top:-2.4rem;transform:translateX(-50%);font-size:1.2rem;background:#1c2540;color:#fff;border-radius:.6rem;padding:0 .6rem}
.ls-grip{position:absolute;top:50%;width:2.2rem;height:2.2rem;border-radius:50%;background:#fff;border:.3rem solid #1c2540;transform:translate(-50%,-50%);cursor:ew-resize;z-index:2}
.ls-table{width:100%;border-collapse:collapse}
.ls-table td,.ls-table th{padding:.5rem .3rem;text-align:left;font-size:1.3rem;border-top:.1rem solid rgba(0,0,0,.08);vertical-align:middle}
.ls-table th{font-size:1.1rem;text-transform:uppercase;opacity:.6;border-top:0}
.ls-table input[type=text],.ls-table input[type=number]{width:100%;min-width:7rem;padding:.5rem .6rem}
.ls-table input[type=color]{width:4.4rem!important;min-width:4.4rem!important;height:3.6rem;padding:.2rem;border:.1rem solid rgba(0,0,0,.25);border-radius:.6rem;background:transparent;cursor:pointer}
.ls-scroll{overflow-x:auto}
.ls-journal>div{display:flex;gap:1rem;justify-content:space-between;align-items:center;padding:.6rem 0;border-top:.1rem solid rgba(0,0,0,.08);font-size:1.3rem;flex-wrap:wrap}
.ls-warn{color:#b26a00}
body.dark .ls-tag{background:rgba(120,160,255,.2)}
body.dark .ls-table td,body.dark .ls-table th,body.dark .ls-row,body.dark .ls-journal>div{border-color:rgba(255,255,255,.14)}
body.dark .ls-warn{color:#ffb74d}
body.dark .ls-grip{background:#222;border-color:#e5e7eb}
body.dark .ls-hd{background:#e5e7eb;color:#111}
</style>
