<style>
@page { margin: 0.5in 0.6in 1.0in 0.6in; }
* { box-sizing: border-box; }
body { margin: 0; font-family: '{{ $v['font'] }}', sans-serif; font-size: 9.5pt; line-height: 1.4; color: #172b43; }
h1 { font-size: 24pt; line-height: 1.1; margin: 0 0 4pt 0; color: #102840; font-weight: bold; }
h2 { font-size: 13pt; margin: 0 0 3pt 0; color: #102840; font-weight: bold; }
h3 { font-size: 10pt; margin: 0 0 2pt 0; color: #102840; font-weight: bold; }
p { margin: 0 0 6pt 0; }
table { border-collapse: collapse; width: 100%; }
td, th { vertical-align: top; }
.muted { color: #65748a; }
.small { font-size: 8pt; }
.tiny { font-size: 7pt; }
.right { text-align: right; }
.center { text-align: center; }
.bold { font-weight: bold; }
.nowrap { white-space: nowrap; }
.mono { font-family: 'DejaVu Sans Mono', monospace; font-size: 7pt; }
.section { margin: 16pt 0 0 0; }
.section-head { border-bottom: 1.5pt solid #102840; padding-bottom: 3pt; margin-bottom: 7pt; }
.section-head .sub { font-size: 8.5pt; color: #65748a; margin: 0; }
.avoid { page-break-inside: avoid; }
.pagebreak { page-break-before: always; }

/* banner */
.banner { background: #102840; color: #ffffff; border-radius: 8pt; }
.banner td { padding: 10pt 14pt; vertical-align: middle; }
.logo-tile { width: 34pt; height: 34pt; background: #ffffff; border-radius: 8pt; padding: 3pt; }
.banner .brand { font-size: 15pt; font-weight: bold; color: #ffffff; }
.banner .tag { font-size: 8pt; color: #9fe8f6; letter-spacing: 1pt; }
.accent-bar { height: 3pt; background: #22c6e6; border-radius: 2pt; margin: 3pt 0 12pt 0; }

/* pills */
.pill { display: inline-block; padding: 2pt 7pt; border-radius: 9pt; font-size: 7.5pt; font-weight: bold; letter-spacing: 0.4pt; }
.pill-lg { padding: 4pt 12pt; font-size: 10pt; border-radius: 12pt; }
.green { background: #dcfce7; color: #166534; }
.amber { background: #fef3c7; color: #92400e; }
.red { background: #fee2e2; color: #991b1b; }
.blue { background: #e0f2fe; color: #075985; }
.grey { background: #e8edf3; color: #475569; }
.banner .pill-lg.amber { background: #fbbf24; color: #3b2a02; }
.banner .pill-lg.green { background: #4ade80; color: #052e16; }

/* info strip */
.strip { background: #f4f7fb; border: 0.75pt solid #e2e8f0; border-radius: 6pt; }
.strip td { padding: 7pt 10pt; border-right: 0.75pt solid #e2e8f0; }
.strip td.last { border-right: 0; }
.lbl { font-size: 7pt; color: #65748a; letter-spacing: 0.8pt; text-transform: uppercase; font-weight: bold; margin-bottom: 1pt; }
.val { font-size: 10pt; font-weight: bold; color: #102840; }

/* KPI cards */
.kpis { border-collapse: separate; border-spacing: 8pt 0; margin: 0 -8pt; width: 541.6pt; }
.kpi { border: 0.75pt solid #d9e2ec; border-radius: 8pt; padding: 10pt 9pt; background: #ffffff; }
.kpi .lbl { margin-bottom: 4pt; letter-spacing: 0.4pt; white-space: nowrap; }
.kpis .kpi { height: 66pt; }
.kpi .num { font-size: 19pt; font-weight: bold; color: #102840; line-height: 1.1; }
.kpi .note { font-size: 7.5pt; color: #65748a; margin-top: 3pt; }
.kpi.hero { background: #0e7c71; border-color: #0e7c71; }
.kpi.hero .lbl, .kpi.hero .note { color: #c9f3ee; }
.kpi.hero .num { color: #ffffff; font-size: 27pt; }
.kpi.hero.withheld { background: #64748b; border-color: #64748b; }
.kpis2 { border-collapse: separate; border-spacing: 8pt 0; margin: 8pt -8pt 0 -8pt; width: 541.6pt; }
.kpis2 .kpi { padding: 7pt 10pt; background: #f8fafc; }
.kpis2 .num { font-size: 12.5pt; }

/* callout */
.callout { background: #eefaff; border-left: 3.5pt solid #22c6e6; padding: 9pt 12pt; border-radius: 0 6pt 6pt 0; }
.callout .t { font-size: 8pt; font-weight: bold; color: #0e7490; letter-spacing: 0.8pt; text-transform: uppercase; margin-bottom: 3pt; }
.callout p { font-size: 10.5pt; line-height: 1.45; margin: 0; color: #172b43; }

/* checks */
.checks td { padding: 3.6pt 8pt; border-bottom: 0.75pt solid #e8edf3; font-size: 9pt; }
.checks tr:last-child td { border-bottom: 0; }
.dot { display: inline-block; width: 7pt; height: 7pt; border-radius: 4pt; margin-right: 6pt; }
.dot.green { background: #22a06b; } .dot.amber { background: #f59e0b; } .dot.red { background: #dc2626; } .dot.blue { background: #0ea5e9; } .dot.grey { background: #94a3b8; }

/* data tables */
.data th { background: #102840; color: #ffffff; font-size: 7.5pt; text-align: left; padding: 5pt 6pt; letter-spacing: 0.4pt; font-weight: bold; }
.data th.right, .data td.right { text-align: right; }
.data td { padding: 4.5pt 6pt; border-bottom: 0.75pt solid #e8edf3; font-size: 8.5pt; }
.data tr.alt td { background: #f8fafc; }
.data tr.total td { background: #e8f5f3; font-weight: bold; border-top: 1pt solid #0e7c71; border-bottom: 0; color: #0b5d54; }
.data thead { display: table-header-group; }
.data tr { page-break-inside: avoid; }
.excl { color: #b45309; }
.data.tight td { padding: 2.6pt 6pt; }

/* chart */
.chart { width: 100%; }
.chart td { text-align: center; vertical-align: bottom; padding: 0 2pt; }
.bar-label { font-size: 6.5pt; color: #475569; height: 9pt; }
.bar-e { background: #0e7c71; border-radius: 2pt 2pt 0 0; margin: 0 auto; width: 70%; }
.bar-x { background: #f4b740; margin: 0 auto; width: 70%; }
.bar-x.top { border-radius: 2pt 2pt 0 0; }
.bar-empty { border: 0.75pt dashed #b6c2d0; margin: 0 auto; width: 70%; height: 12pt; border-radius: 2pt; }
.axis td { border-top: 1.25pt solid #102840; padding: 3pt 1pt 0 1pt; font-size: 7pt; color: #475569; text-align: center; vertical-align: top; }
.legend span.sw { display: inline-block; width: 8pt; height: 8pt; margin: 0 3pt 0 10pt; border-radius: 2pt; }
.split td { height: 14pt; font-size: 7.5pt; color: #fff; font-weight: bold; text-align: center; vertical-align: middle; }

/* equation */
.eq td { vertical-align: middle; text-align: center; }
.eq .box { border: 0.75pt solid #d9e2ec; border-radius: 7pt; padding: 8pt 6pt; background: #f8fafc; }
.eq .box.res { background: #0e7c71; border-color: #0e7c71; color: #fff; }
.eq .box.res .lbl { color: #c9f3ee; }
.eq .box.res .val { color: #fff; }
.eq .op { font-size: 16pt; color: #65748a; width: 22pt; font-weight: bold; }

/* flags */
.flag { border: 0.75pt solid #d9e2ec; border-radius: 7pt; margin-bottom: 9pt; page-break-inside: avoid; }
.flag .head { padding: 7pt 10pt; border-bottom: 0.75pt solid #e8edf3; }
.flag .body { padding: 8pt 10pt; }
.flag.amber { border-left: 4pt solid #f59e0b; background: #ffffff; color: #172b43; }
.flag.blue { border-left: 4pt solid #0ea5e9; background: #ffffff; color: #172b43; }
.flag.red { border-left: 4pt solid #dc2626; background: #ffffff; color: #172b43; }
.flag.grey { border-left: 4pt solid #94a3b8; background: #ffffff; color: #172b43; }
.flag .k { font-size: 7pt; font-weight: bold; color: #65748a; letter-spacing: 0.6pt; text-transform: uppercase; margin: 5pt 0 1pt 0; }
.decision { background: #f4f7fb; border-radius: 5pt; padding: 6pt 9pt; margin-top: 7pt; }

/* misc */
.note-item { border-left: 3pt solid #f59e0b; background: #fffbeb; padding: 5pt 9pt; margin-bottom: 5pt; border-radius: 0 5pt 5pt 0; }
.gloss td { padding: 4pt 6pt; border-bottom: 0.75pt solid #e8edf3; font-size: 8.5pt; }
.gloss td.term { width: 27%; font-weight: bold; color: #102840; }
.steps td { padding: 0 0 6pt 0; }
.step-n { width: 16pt; height: 16pt; border-radius: 8pt; background: #0e7c71; color: #fff; font-weight: bold; font-size: 8pt; text-align: center; line-height: 16pt; }

/* footer (repeats on every page) */
.footer { position: fixed; left: 0; right: 0; bottom: -0.75in; height: 0.6in; border-top: 1.25pt solid #102840; padding-top: 4pt; font-size: 6.8pt; color: #65748a; }
.footer td { vertical-align: top; }
.footer .pn { text-align: right; font-size: 8pt; font-weight: bold; color: #102840; white-space: nowrap; }
</style>
