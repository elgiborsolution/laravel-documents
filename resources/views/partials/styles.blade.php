{{-- Shared A4/A5 styles. dompdf: tables only (no flex/grid), core font Helvetica (no embedding cost). --}}
<style>
    @page { margin: {{ $v->paper->value === 'a5' ? '10mm 11mm 14mm 11mm' : '14mm 15mm 18mm 15mm' }}; }
    * { box-sizing: border-box; }
    body { font-family: Helvetica, Arial, sans-serif; font-size: {{ $v->paper->value === 'a5' ? '8.5pt' : '9.5pt' }}; color: #1F2933; line-height: 1.35; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; padding: 0; }
    .muted { color: #6B7280; }
    .small { font-size: 0.85em; }
    .right { text-align: right; }
    .center { text-align: center; }
    .nowrap { white-space: nowrap; }
    .strong { font-weight: bold; }
    .accent { color: {{ $v->color() }}; }

    .letterhead td { vertical-align: middle; }
    .logo { max-height: 18mm; max-width: 45mm; }
    .company { font-size: 1.45em; font-weight: bold; color: {{ $v->color() }}; letter-spacing: 0.2pt; }
    .company-lines { font-size: 0.86em; color: #4B5563; margin-top: 1.5mm; }
    .doc-title { font-size: 2.1em; font-weight: bold; color: {{ $v->color() }}; letter-spacing: 1.5pt; text-transform: uppercase; text-align: right; }
    .meta { width: auto; margin-left: auto; margin-top: 2mm; }
    .meta td { padding: 0.6mm 0 0.6mm 4mm; font-size: 0.92em; }
    .meta td.k { color: #6B7280; text-align: right; }
    .meta td.v { font-weight: bold; text-align: right; }
    .rule { height: 0; border-top: 2.2pt solid {{ $v->color() }}; margin: 4mm 0 4mm 0; }

    .parties td.box { width: 50%; padding-right: 6mm; }
    .label { font-size: 0.78em; font-weight: bold; text-transform: uppercase; letter-spacing: 0.8pt; color: {{ $v->color() }}; margin-bottom: 1mm; }
    .party-name { font-weight: bold; font-size: 1.08em; }

    table.items { margin-top: 5mm; }
    table.items thead { display: table-header-group; }
    table.items th { background: {{ $v->color() }}; color: #FFFFFF; font-size: 0.8em; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3pt; padding: 1.8mm 1.6mm; text-align: left; }
    table.items td { padding: 1.7mm 1.6mm; border-bottom: 0.6pt solid #E5E7EB; }
    table.items tr.alt td { background: #F7F8FA; }
    table.items th.num, table.items td.num { text-align: right; white-space: nowrap; }
    table.items td.no { color: #6B7280; width: 7mm; }
    .line-note { font-size: 0.85em; color: #6B7280; }
    tr { page-break-inside: avoid; }

    .summary { margin-top: 4mm; }
    .summary td.left { width: 56%; padding-right: 8mm; }
    table.totals td { padding: 1.3mm 2mm; }
    table.totals td.k { color: #4B5563; }
    table.totals td.v { text-align: right; white-space: nowrap; }
    table.totals tr.grand td { background: {{ $v->tint(0.88) }}; color: {{ $v->color() }}; font-weight: bold; font-size: 1.15em; padding: 2.2mm 2mm; border-top: 1pt solid {{ $v->color() }}; }
    table.totals tr.due td { font-weight: bold; }

    .words { border-left: 2.5pt solid {{ $v->color() }}; background: #F7F8FA; padding: 2mm 3mm; font-style: italic; margin-bottom: 4mm; }
    .block { margin-bottom: 4mm; }
    .pay td { padding: 0.5mm 0; }
    .qris { width: 30mm; height: 30mm; }
    .notes { white-space: pre-line; color: #374151; }

    table.signs { margin-top: 6mm; page-break-inside: avoid; }
    table.signs td { text-align: center; padding: 0 3mm; }
    .sign-space { height: 17mm; }
    .sign-line { border-top: 0.8pt solid #374151; margin: 0 6mm; padding-top: 1mm; font-weight: bold; }

    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; height: 8mm; font-size: 0.78em; color: #6B7280; border-top: 0.6pt solid #E5E7EB; padding-top: 1.5mm; }
    .pagenum:after { content: counter(page); }
</style>
