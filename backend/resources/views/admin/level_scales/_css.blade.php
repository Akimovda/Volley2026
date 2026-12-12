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
.ls-sw{position:relative;display:block;width:4.4rem;height:3.6rem;border-radius:.6rem;border:.1rem solid rgba(0,0,0,.35);overflow:hidden;cursor:pointer;box-shadow:inset 0 0 0 .2rem rgba(255,255,255,.35)}
.ls-sw input[type=color]{position:absolute;inset:0;width:100%!important;min-width:0!important;height:100%;opacity:0;cursor:pointer;border:0;padding:0}
body.dark .ls-sw{border-color:rgba(255,255,255,.55)}
.ls-seg2{display:inline-flex;border:.1rem solid rgba(0,0,0,.3);border-radius:.8rem;overflow:hidden}
.ls-seg2 button{border:0;background:transparent;color:inherit;padding:.6rem 1rem;font-size:1.3rem;cursor:pointer;white-space:nowrap}
.ls-seg2 button.on{background:#2a62c9;color:#fff}
.ls-seg2 button:disabled{cursor:default;opacity:.7}
.ls-c-view .ls-pill{display:inline-block;min-width:4rem;text-align:center}
.ls-cw{display:block;font-size:1.1rem;color:#b26a00;margin-top:.2rem}
.ls-cw[hidden]{display:none}
body.dark .ls-seg2{border-color:rgba(255,255,255,.4)}
body.dark .ls-seg2 button.on{background:#E7612F;color:#fff}
body.dark .ls-cw{color:#ffb74d}
.ls-ctrl button:disabled,#ls-add:disabled,#ls-del:disabled{opacity:.4;cursor:not-allowed}
@media (max-width:576px){
  .ls-table thead{display:none}
  .ls-table,.ls-table tbody{display:block}
  .ls-table tr{display:flex;flex-wrap:wrap;gap:.8rem 1rem;align-items:flex-end;padding:1.2rem;margin-bottom:1rem;border:.1rem solid rgba(0,0,0,.14);border-radius:1.2rem}
  .ls-table td{display:block;flex:1 1 100%;border-top:0;padding:0;min-width:0}
  .ls-table td::before{content:attr(data-label);display:block;font-size:1.1rem;text-transform:uppercase;opacity:.6;margin-bottom:.3rem}
  .ls-table td.ls-c-n{flex:0 0 auto;font-weight:700;font-size:1.6rem;align-self:center}
  .ls-table td.ls-c-n::before{display:none}
  .ls-table td.ls-c-n::after{content:' ·'}
  .ls-table td.ls-c-from{flex:1 1 0}
  .ls-table td.ls-c-color,.ls-table td.ls-c-text{flex:0 0 auto;display:flex;align-items:center;gap:.4rem}
  .ls-table td.ls-c-color::before,.ls-table td.ls-c-text::before{margin:0;font-size:1rem}
  .ls-table td.ls-c-view{flex:0 0 auto;display:block}
  .ls-table td.ls-c-view::before{display:none}
  .ls-table td.ls-c-text{flex:0 0 auto}
  .ls-table tr{align-items:center}
  .ls-sw{width:3.4rem}
  .ls-seg2 button{padding:.45rem .55rem;font-size:1.1rem}
  .ls-c-view .ls-pill{min-width:3.2rem;font-size:1.1rem}
  .ls-table input[type=text],.ls-table input[type=number]{width:100%}
  .ls-scroll{overflow-x:visible}
  body.dark .ls-table tr{border-color:rgba(255,255,255,.18)}
}
.ls-scroll{overflow-x:auto}
.ls-journal>div{display:flex;gap:1rem;justify-content:space-between;align-items:center;padding:.6rem 0;border-top:.1rem solid rgba(0,0,0,.08);font-size:1.3rem;flex-wrap:wrap}
.ls-warn{color:#b26a00}
body.dark .ls-tag{background:rgba(120,160,255,.2)}
body.dark .ls-table td,body.dark .ls-table th,body.dark .ls-row,body.dark .ls-journal>div{border-color:rgba(255,255,255,.14)}
body.dark .ls-warn{color:#ffb74d}
body.dark .ls-grip{background:#222;border-color:#e5e7eb}
body.dark .ls-hd{background:#e5e7eb;color:#111}
</style>
