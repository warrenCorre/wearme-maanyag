{{-- One look for every report file: the Reports page exports and the files Maanyag prepares. --}}
<style>
    @page { margin: 36px 40px 58px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #24151d; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    p { margin: 0; }
    .num { text-align: right; }

    .header td { vertical-align: middle; padding: 0 0 12px; border-bottom: 2px solid #cc2a64; }
    .header .logo { width: 66px; }
    .header .logo img { width: 54px; height: 54px; }
    .store { font-size: 9px; font-weight: bold; color: #cc2a64; letter-spacing: 1px; text-transform: uppercase; }
    .header h1 { font-size: 16px; line-height: 1.25; margin: 2px 0 0; }
    .meta { width: 130px; font-size: 8.5px; line-height: 1.5; color: #7b6674; text-align: right; }

    .points { margin-top: 12px; background-color: #fff6f9; border-left: 4px solid #cc2a64; padding: 10px 14px; page-break-inside: avoid; }
    .points .heading { font-size: 10px; font-weight: bold; color: #a81f52; margin-bottom: 4px; }
    .points td { padding: 2px 0; font-size: 10px; line-height: 1.4; vertical-align: top; }
    .points .dot { width: 12px; color: #cc2a64; }

    .notes { margin-top: 10px; border: 1px solid #fccfdf; padding: 10px 14px; page-break-inside: avoid; }
    .notes .heading { font-size: 10px; font-weight: bold; color: #a81f52; margin-bottom: 4px; }
    .notes td { padding: 2px 0; font-size: 10px; line-height: 1.45; vertical-align: top; }
    .notes .dot { width: 18px; color: #cc2a64; font-weight: bold; }
    .notes .by { margin-top: 6px; font-size: 8px; color: #7b6674; }

    .section { margin-top: 20px; }
    .together { page-break-inside: avoid; }
    .section h2 { font-size: 12px; margin: 0; color: #a81f52; page-break-after: avoid; }
    .scope { margin: 2px 0 7px; color: #7b6674; font-size: 8.5px; line-height: 1.4; page-break-after: avoid; }
    .chart { display: block; width: 714px; height: 196px; margin-bottom: 8px; }

    .cards td { vertical-align: top; background-color: #fff6f9; border: 4px solid #ffffff; border-width: 0 4px; padding: 10px 11px; }
    .cards .label { font-size: 8.5px; color: #7b6674; }
    .cards .value { font-size: 14px; font-weight: bold; margin-top: 3px; }

    table.report { table-layout: fixed; }
    table.report th { background-color: #ffe7ef; color: #6b1a3a; font-size: 8.5px; text-align: left; padding: 6px 7px; vertical-align: bottom; }
    table.report td { padding: 6px 7px; font-size: 9px; border-bottom: 1px solid #f6e2ea; word-wrap: break-word; }
    table.report th.num, table.report td.num { text-align: right; }
    table.report tr { page-break-inside: avoid; }
    table.report .total td { font-weight: bold; border-top: 1.5px solid #cc2a64; border-bottom: 0; background-color: #fff6f9; }
    .up { color: #047857; }
    .down { color: #b91c1c; }
    .track { height: 3px; margin-top: 3px; background-color: #ffe7ef; }
    .track div { height: 3px; background-color: #cc2a64; }
    .empty { background-color: #fff6f9; color: #7b6674; padding: 10px 12px; font-size: 9.5px; }

    .context-line { margin-top: 10px; font-size: 9px; line-height: 1.5; color: #7b6674; }
    .context-line b { color: #24151d; }
    .section-title { font-size: 12px; font-weight: bold; color: #a81f52; margin: 20px 0 6px; page-break-after: avoid; }
    .chart-block { page-break-inside: avoid; }
    .chart-note { margin: -3px 0 7px; font-size: 8.5px; color: #7b6674; }
    .stock-chart { display: block; width: 714px; height: auto; }
    .cards .note-line { font-size: 8px; color: #7b6674; margin-top: 3px; }
    .cards .warn { background-color: #fffbeb; }
    .note { background-color: #fff6f9; color: #7b6674; padding: 10px 12px; font-size: 9.5px; line-height: 1.5; }

    .foot { position: fixed; bottom: -34px; left: 0; right: 0; font-size: 8px; color: #7b6674; border-top: 1px solid #f6e2ea; padding-top: 6px; }
    .foot .page:after { content: "Page " counter(page); }
</style>
