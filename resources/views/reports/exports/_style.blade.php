{{-- One look for every report file: the Reports page exports, the records backup and the files Maanyag prepares. --}}
<style>
    @page { margin: 34px 40px 56px; }
    body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 10px; line-height: 1.35; color: #24151d; margin: 0; }
    table { border-collapse: separate; border-spacing: 0; width: 100%; }
    p, h1, h2 { margin: 0; }
    .num { text-align: right; }

    .header { position: relative; height: 96px; margin-bottom: 14px; }
    .header .back { position: absolute; top: 0; left: 0; width: 714px; height: 96px; }
    .header .title { position: absolute; top: 21px; left: 98px; width: 470px; color: #ffffff; }
    .header .title.long { top: 8px; }
    .header .store { font-size: 8px; font-weight: bold; letter-spacing: 1.2px; text-transform: uppercase; color: #ffd9e6; }
    .header h1 { font-family: 'Montserrat', 'DejaVu Sans', sans-serif; font-weight: bold; font-size: 19px; line-height: 1.1; margin: 2px 0 3px; }
    .header .long h1 { font-size: 14px; line-height: 1; margin: 0 0 1px; }
    .header .when { font-size: 10.5px; }
    .header .meta { position: absolute; top: 27px; right: 22px; width: 110px; font-size: 8.5px; line-height: 1.5; text-align: right; color: #ffe7ef; }

    h2, .section-title { font-family: 'Montserrat', 'DejaVu Sans', sans-serif; font-weight: bold; font-size: 12.5px; line-height: 1.25; color: #24151d; page-break-after: avoid; }
    .section { margin-top: 18px; }
    .section-title { margin: 18px 0 7px; }
    .together, .chart-block { page-break-inside: avoid; }
    .scope, .chart-note { margin: 2px 0 8px; color: #7b6674; font-size: 8.5px; line-height: 1.4; page-break-after: avoid; }
    .chart-note { margin-top: -4px; }
    .context-line { font-size: 9px; line-height: 1.5; color: #7b6674; margin-bottom: 10px; }
    .context-line b { color: #24151d; }

    .box { border: 1px solid #f6e2ea; border-radius: 13px; padding: 11px 14px; page-break-inside: avoid; }
    .pinkbox { border-color: #fccfdf; background-color: #fff6f9; }
    .box .heading { font-family: 'Montserrat', 'DejaVu Sans', sans-serif; font-weight: bold; font-size: 11.5px; color: #a81f52; margin-bottom: 5px; }
    .box td { padding: 2px 0; font-size: 9.5px; line-height: 1.4; vertical-align: top; }
    .box .dot { width: 11px; color: #cc2a64; font-weight: bold; }
    .box .by { margin-top: 5px; font-size: 7.5px; line-height: 1.4; color: #7b6674; }
    .box .bag { float: right; width: 48px; height: 45px; margin: -3px -3px 2px 8px; }
    .pair { page-break-inside: avoid; }
    .pair td.half { vertical-align: top; }

    .cards { margin: 0 -5px; width: 724px; page-break-inside: avoid; }
    .cards td { vertical-align: top; padding: 0 5px; }
    .cards .card { border: 1px solid #fccfdf; border-radius: 12px; background-color: #fff6f9; padding: 9px 12px 10px; }
    .cards .label { font-size: 8.5px; font-weight: bold; color: #7b6674; }
    .cards .value { font-family: 'Montserrat', 'DejaVu Sans', sans-serif; font-weight: bold; font-size: 15px; line-height: 1.2; margin-top: 2px; color: #a81f52; }
    .cards .note-line { font-size: 7.5px; color: #7b6674; margin-top: 1px; }
    .cards.even .card { height: 47px; }
    .cards .warn { background-color: #fffbeb; border-color: #fde68a; }
    .cards .warn .value { color: #92400e; }

    .chart-box { border: 1px solid #f6e2ea; border-radius: 13px; padding: 9px 11px 6px; margin-bottom: 8px; page-break-inside: avoid; }
    .chart { display: block; width: 690px; height: 190px; }
    .stock-chart { display: block; width: 690px; height: auto; }

    table.report { table-layout: fixed; }
    table.report th { background-color: #ffe7ef; color: #6b1a3a; font-size: 8.5px; text-align: left; padding: 6px 9px; vertical-align: bottom; }
    table.report th:first-child { border-top-left-radius: 8px; border-bottom-left-radius: 8px; }
    table.report th:last-child { border-top-right-radius: 8px; border-bottom-right-radius: 8px; }
    table.report td { padding: 6px 9px; font-size: 9px; border-bottom: 1px solid #f8eaf0; word-wrap: break-word; vertical-align: middle; }
    table.report th.num, table.report td.num { text-align: right; }
    table.report tr { page-break-inside: avoid; }
    table.report .total td { font-weight: bold; color: #a81f52; border-bottom: 0; background-color: #fff6f9; }
    table.report .total td:first-child { border-bottom-left-radius: 8px; }
    table.report .total td:last-child { border-bottom-right-radius: 8px; }
    .up { color: #047857; }
    .down { color: #b91c1c; }
    .track { height: 3px; margin-top: 3px; background-color: #ffe7ef; border-radius: 2px; }
    .track div { height: 3px; background-color: #cc2a64; border-radius: 2px; }
    .pill { display: inline-block; vertical-align: -4px; border-radius: 7px; padding: 1px 7px 2px; font-size: 7.5px; line-height: 1.3; font-weight: bold; white-space: nowrap; }
    .pill.out { background-color: #fee2e2; color: #b91c1c; }
    .pill.low { background-color: #fef3c7; color: #92400e; }
    .pill.ok { background-color: #d1fae5; color: #065f46; }
    .empty, .note { border: 1px solid #fccfdf; border-radius: 11px; background-color: #fff6f9; color: #7b6674; padding: 9px 13px; font-size: 9.5px; line-height: 1.5; }

    .foot { position: fixed; bottom: -32px; left: 0; right: 0; font-size: 8px; color: #7b6674; border-top: 1px solid #f6e2ea; padding-top: 6px; }
</style>
