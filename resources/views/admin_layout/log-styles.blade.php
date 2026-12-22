<style>
.scb-logs {
    --ink: #202945;
    --muted: #616e88;
    --edge: #e0e5ef;
    color: var(--ink);
    padding: 20px 0 32px;
    font-size: 14px;
    line-height: 1.5;
}
.scb-logs .logs-heading, .scb-logs .logs-day h2, .scb-logs .logs-actions, .scb-logs .logs-pager, .scb-logs .logs-button {
    display: flex; align-items: center; gap: 12px;
}
.scb-logs .logs-heading, .scb-logs .logs-pager { color: var(--muted); font-size: 13px; }
.scb-logs .logs-heading h1 { font-size: 24px; letter-spacing: -.5px; font-weight: 700; color: var(--ink); margin: 0 0 3px; }
.scb-logs .logs-symbol {
    display: grid; place-items: center; background: #30376f; color: white;
    width: 48px; height: 48px; border-radius: 13px;
}
.scb-logs .logs-actions { margin-left: auto; gap: 18px; }
.scb-logs .logs-button {
    color: #30376f; background: white; padding: 9px 14px; gap: 8px; border: 1px solid #d4daea;
    font-size: 13px; font-weight: 600; border-radius: 8px; text-decoration: none;
}
.scb-logs .logs-button:hover { background: #eff1ff; border-color: #aeb9e3; }
.scb-logs .logs-filters {
    --filter-height: 44px;
    display: grid; grid-template-columns: repeat(5,minmax(0,1fr)) auto;
    gap: 14px; align-items: end; margin: 20px 0; padding: 18px;
    background: white; border: 1px solid var(--edge); border-radius: 13px;
}
.scb-logs .logs-filters label { min-width: 0; margin: 0; color: #394567; font-size: 13px; font-weight: 600; }
.scb-logs .logs-select { min-width: 0; position: relative; }
.scb-logs .logs-date { min-width: 0; position: relative; }
.scb-logs .logs-date label { display: block; }
.scb-logs .logs-calendar-input::-webkit-calendar-picker-indicator { pointer-events: none; }
.scb-logs .logs-calendar { position: absolute; top: calc(100% + 5px); left: 0; z-index: 1050; }
.scb-logs .logs-select > .select2-container--open:not(.select2) {
    left: 0 !important; width: 100% !important; max-width: 100%; z-index: 1050;
}
.scb-logs .logs-select .select2-dropdown { width: 100% !important; min-width: 0 !important; }
.scb-logs .logs-select label { display: block; }
.scb-logs .logs-select select.select2-hidden-accessible { display: none !important; pointer-events: none; }
.scb-logs .logs-filters select + .select2 { display: block; margin-top: 6px; max-width: 100%; }
.scb-logs .logs-filters select + .select2 .select2-selection--single {
    height: var(--filter-height) !important; padding: 0; border-radius: 8px; border: 1px solid #d4daea;
}
.scb-logs .logs-filters select + .select2 .select2-selection__rendered {
    line-height: 38px; font-size: 14px; font-weight: 400; color: var(--ink); padding-left: 10px;
}
.scb-logs .logs-filters select + .select2 .select2-selection__arrow { height: 38px; }
.scb-logs .logs-filters input[type="date"], .scb-logs .logs-filters select:not(.select2-hidden-accessible) {
    display: block; box-sizing: border-box; width: 100%; min-width: 0; height: var(--filter-height); margin-top: 6px;
    padding: 0 14px; font-size: 14px; font-weight: 400; background: white; color: var(--ink);
    border: 1px solid #d4daea; border-radius: 8px;
}
.scb-logs .logs-filters :focus-visible { outline: 2px solid #5563bc; outline-offset: 2px; }
.scb-logs .logs-filter-actions { display: flex; gap: 8px; }
.scb-logs .logs-filter-actions .logs-button { height: var(--filter-height); justify-content: center; white-space: nowrap; }
.scb-logs .logs-apply { background: #30376f; border-color: #30376f; color: white; }
.scb-logs .logs-apply:hover { background: #232a5b; }
@media (max-width: 1150px) {
    .scb-logs .logs-filters { grid-template-columns: repeat(3,minmax(0,1fr)); }
}
@media (max-width: 740px) {
    .scb-logs .logs-filters { grid-template-columns: repeat(2,minmax(0,1fr)); padding: 12px; gap: 12px; }
    .scb-logs .logs-filter-actions, .scb-logs .logs-filters .logs-select:nth-child(3) { grid-column: 1 / -1; }
    .scb-logs .logs-filter-actions .logs-button { flex: 1; }
}
@media (max-width: 410px) {
    .scb-logs .logs-filters { grid-template-columns: minmax(0,1fr); }
}
.scb-logs .logs-day h2 { font-size: 15px; font-weight: 600; gap: 9px; color: #394567; margin: 26px 0 12px; }
.scb-logs .logs-table {
    background: white; border: 1px solid var(--edge); border-radius: 13px;
    box-shadow: 0 3px 10px #24335706; overflow: hidden;
}
.scb-logs .logs-grid {
    display: grid; grid-template-columns: 118px minmax(0,1fr) 175px 115px 18px;
    align-items: center; gap: 16px; padding: 17px 24px; list-style: none;
}
.scb-logs .logs-columns, .scb-logs dt {
    font-size: 11px; text-transform: uppercase; letter-spacing: .8px; color: var(--muted); font-weight: 700;
}
.scb-logs .logs-columns { background: #f5f7fc; padding-block: 12px; }
.scb-logs .logs-row { border-top: 1px solid var(--edge); overflow-wrap: anywhere; }
.scb-logs summary { cursor: pointer; }
.scb-logs summary:focus-visible { outline: 2px solid #5563bc; outline-offset: -3px; }
.scb-logs summary.logs-grid::-webkit-details-marker { display: none; }
.scb-logs summary.logs-grid:hover, .scb-logs .logs-row[open] > summary { background: #f7f9ff; }
.scb-logs .logs-row[open] { box-shadow: inset 3px 0 #5261b0; }
.scb-logs .logs-level {
    display: inline-flex; align-items: center; gap: 7px; justify-self: start;
    font-size: 11px; font-weight: 700; letter-spacing: .45px; padding: 5px 9px; border-radius: 6px;
}
.scb-logs .logs-level::before { content: ''; background: currentColor; width: 7px; height: 7px; border-radius: 50%; }
.scb-logs .logs-red { background: #ffeded; color: #ba2636; }
.scb-logs .logs-blue { background: #eaf4ff; color: #1b60ae; }
.scb-logs .logs-amber { background: #fff4d9; color: #915400; }
.scb-logs .logs-message { font-size: 15px; font-weight: 600; line-height: 1.45; color: var(--ink); }
.scb-logs .logs-message small { display: block; font-size: 13px; color: var(--muted); margin-top: 3px; font-weight: 400; }
.scb-logs .logs-source .badge { padding: 6px 11px; font-size: 12px; font-weight: 600; }
.scb-logs .logs-admin { color: #344991; background: #edf0ff; }
.scb-logs .logs-mobile { color: #08684c; background: #def8ef; }
.scb-logs .logs-time { font-size: 13px; color: #53627e; font-variant-numeric: tabular-nums; }
.scb-logs .logs-chevron {
    width: 9px; height: 9px; border: solid #697598; border-width: 0 2px 2px 0;
    transform: rotate(45deg); justify-self: center;
}
.scb-logs [open] > summary .logs-chevron { transform: rotate(225deg); }
.scb-logs .logs-body { padding: 20px 24px; }
.scb-logs .logs-body dl { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,230px),1fr)); gap: 18px 24px; margin: 0; }
.scb-logs dd { font-size: 14px; margin: 3px 0 0; }
.scb-logs .logs-trace { margin-top: 18px; border-top: 1px solid var(--edge); padding-top: 14px; }
.scb-logs .logs-trace summary { font-size: 13px; font-weight: 600; color: #384896; }
.scb-logs .logs-body pre {
    border-radius: 9px; background: #19223b; color: #e1e9ff; padding: 16px; margin: 12px 0 0;
    font: 13px/1.7 Consolas, monospace; white-space: pre-wrap; overflow-wrap: anywhere;
    max-height: 340px; overflow: auto;
}
.scb-logs .logs-pagination { margin-top: 14px; }
.scb-logs .logs-pagination form { margin: 0; }
.scb-logs .logs-pagination select {
    height: 36px; min-width: 68px; padding: 0 8px; color: var(--ink);
    background: white; border: 1px solid #d4daea; border-radius: 8px;
}
.scb-logs .logs-pagination .dataTables_info { margin: 0 !important; padding: 0 !important; }
.scb-logs .logs-pagination .dataTables_paginate { flex-wrap: wrap; justify-content: center; }
.scb-logs .logs-pagination .paginate_button { text-align: center; text-decoration: none; }
@media (max-width: 740px) {
    .scb-logs .logs-pagination .bottom { justify-content: center; gap: 8px; }
    .scb-logs .logs-pagination .dataTables_paginate { width: 100%; gap: 3px; }
}
@media (max-width: 820px) {
    .scb-logs .logs-columns, .scb-logs #logs-status { display: none; }
    .scb-logs .logs-columns + .logs-row { border-top: none; }
    .scb-logs .logs-grid:not(.logs-columns) {
        grid-template-columns: auto 1fr auto 14px; gap: 10px 7px; padding: 15px 12px;
    }
    .scb-logs .logs-message { grid-row: 2; grid-column: 1 / -1; }
    .scb-logs .logs-body { padding: 16px; }
    .scb-logs .logs-source .badge { padding: 5px 7px; font-size: 11px; }
}
@media (max-width: 460px) {
    .scb-logs .logs-symbol { display: none; }
    .scb-logs .logs-heading h1 { font-size: 21px; }
    .scb-logs .logs-button { padding: 8px; }
    .scb-logs .logs-grid:not(.logs-columns) { grid-template-columns: auto 1fr 14px; }
    .scb-logs .logs-time { grid-row: 3; grid-column: 1 / -1; font-size: 12px; }
}
</style>
