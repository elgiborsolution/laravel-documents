{{-- 58/80 mm roll. The page height is fitted to the content by the PDF renderer. --}}
@php($d = $v->doc)
@php($t = $d->totals)
@php($narrow = $v->paper->value === 'thermal-58')
<!DOCTYPE html>
<html lang="{{ $v->locale }}">
<head>
    <meta charset="utf-8">
    <title>{{ $v->t('receipt-thermal') }} {{ $d->number }}</title>
    <style>
        @page { margin: 0; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: {{ $narrow ? '6.8pt' : '7.6pt' }}; color: #000; line-height: 1.3; margin: 0; padding: 3.5mm {{ $narrow ? '2.5mm' : '3.5mm' }} 2mm; }
        table { border-collapse: collapse; width: 100%; }
        td { padding: 0.35mm 0; vertical-align: top; }
        .c { text-align: center; }
        .r { text-align: right; white-space: nowrap; }
        .b { font-weight: bold; }
        .name { font-size: 1.3em; font-weight: bold; letter-spacing: 0.2pt; }
        .sub { font-size: 0.9em; }
        .cut { border-top: 0.7pt dashed #000; margin: 2mm 0; height: 0; }
        .title { font-weight: bold; letter-spacing: 1.2pt; text-transform: uppercase; }
        .item td { padding: 0; }
        .item-desc { padding-top: 0.9mm !important; }
        .qty { padding-left: 2.5mm !important; color: #333; }
        .grand td { font-size: 1.35em; font-weight: bold; padding-top: 1mm; }
        .logo { max-height: 11mm; max-width: 30mm; margin-bottom: 1mm; }
        .qris { width: {{ $narrow ? '30mm' : '34mm' }}; height: {{ $narrow ? '30mm' : '34mm' }}; }
    </style>
</head>
<body>
    <div class="c">
        @if ($v->brand->logo)<img class="logo" src="{{ $v->brand->logo }}" alt=""><br>@endif
        <div class="name">{{ $v->brand->name }}</div>
        @if ($v->brand->address)<div class="sub">{{ $v->brand->address }}</div>@endif
        @if ($v->brand->phone)<div class="sub">{{ $v->t('phone') }} {{ $v->brand->phone }}</div>@endif
        @if ($v->brand->npwp)<div class="sub">{{ $v->t('npwp') }} {{ $v->brand->npwp }}</div>@endif
    </div>
    <div class="cut"></div>
    <div class="c title">{{ $v->t('receipt-thermal') }}</div>
    <table style="margin-top: 1mm;">
        <tr><td>{{ $v->t('number') }}</td><td class="r">{{ $d->number }}</td></tr>
        <tr><td>{{ $v->t('date') }}</td><td class="r">{{ \ElgiborSolution\Documents\Support\Dates::format($d->date, $v->locale, 'd/m/Y H:i') }}</td></tr>
        <tr><td>{{ $v->t('customer_sign') }}</td><td class="r">{{ $d->received_from->name }}</td></tr>
    </table>
    <div class="cut"></div>

    @if ($d->lines !== [])
        <table>
            @foreach ($d->lines as $line)
                <tr class="item"><td colspan="2" class="item-desc">{{ $line->description }}</td></tr>
                <tr class="item">
                    <td class="qty">{{ $v->num($line->quantity) }}{{ $line->unit ? ' '.$line->unit : '' }} x {{ $v->amt($line->unit_price) }}</td>
                    <td class="r">{{ $v->amt($line->amount) }}</td>
                </tr>
                @unless ($v->isZero($line->discount))
                    <tr class="item"><td class="qty">{{ $v->t('discount') }}</td><td class="r">-{{ $v->amt($line->discount) }}</td></tr>
                @endunless
            @endforeach
        </table>
        <div class="cut"></div>
    @elseif ($d->purpose)
        <div>{{ $d->purpose }}</div>
        <div class="cut"></div>
    @endif

    <table>
        @if ($t)
            <tr><td>{{ $v->t('subtotal') }}</td><td class="r">{{ $v->amt($t->subtotal) }}</td></tr>
            @unless ($v->isZero($t->discount))<tr><td>{{ $v->t('discount') }}</td><td class="r">-{{ $v->amt($t->discount) }}</td></tr>@endunless
            @unless ($v->isZero($t->shipping))<tr><td>{{ $v->t('shipping') }}</td><td class="r">{{ $v->amt($t->shipping) }}</td></tr>@endunless
            @foreach ($d->taxes as $tax)
                <tr><td>{{ $tax->name }}@if ($tax->rate !== null) {{ $v->num($tax->rate) }}%@endif @if ($t->tax_inclusive)<span class="sub">(incl.)</span>@endif</td><td class="r">{{ $v->amt($tax->amount) }}</td></tr>
            @endforeach
            @unless ($v->isZero($t->rounding))<tr><td>{{ $v->t('rounding') }}</td><td class="r">{{ $v->amt($t->rounding) }}</td></tr>@endunless
        @endif
        <tr class="grand"><td>{{ mb_strtoupper($v->t('total')) }}</td><td class="r">{{ $v->money($d->amount) }}</td></tr>
        @if ($d->tendered !== null)
            <tr><td>{{ $v->t('tendered') }}@if ($d->payment?->method && $d->payment->method !== $v->t('tendered')) ({{ $d->payment->method }})@endif</td><td class="r">{{ $v->amt($d->tendered) }}</td></tr>
            <tr><td class="b">{{ $v->t('change') }}</td><td class="r b">{{ $v->amt($d->change ?? '0') }}</td></tr>
        @elseif ($d->payment?->method)
            <tr><td>{{ $v->t('payment_method') }}</td><td class="r">{{ $d->payment->method }}</td></tr>
        @endif
    </table>

    @if ($d->payment?->qris)
        <div class="c" style="margin-top: 2mm;"><img class="qris" src="{{ $v->qr($d->payment->qris) }}" alt="QRIS"><div class="sub">{{ $v->t('scan_qris') }}</div></div>
    @endif

    <div class="cut"></div>
    <div class="c">
        <div class="b">{{ $v->t('thank_you') }}</div>
        @if ($v->brand->footer)<div class="sub">{{ $v->brand->footer }}</div>@endif
        <div class="sub" style="margin-top: 1mm;">{{ count($d->lines) }} {{ $v->t('items') }} &middot; {{ $d->number }}</div>
    </div>
</body>
</html>
