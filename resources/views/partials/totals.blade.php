{{-- Totals column. Every number comes from the verified Totals; nothing is computed here. --}}
@php($t = $v->doc->totals)
@if ($t)
<table class="totals">
    <tr><td class="k">{{ $v->t('subtotal') }}</td><td class="v">{{ $v->money($t->subtotal) }}</td></tr>
    @unless ($v->isZero($t->discount))
        <tr><td class="k">{{ $v->t('discount') }}</td><td class="v">-{{ $v->money($t->discount) }}</td></tr>
    @endunless
    @unless ($v->isZero($t->shipping))
        <tr><td class="k">{{ $v->t('shipping') }}</td><td class="v">{{ $v->money($t->shipping) }}</td></tr>
    @endunless
    @foreach ($v->doc->taxes as $tax)
        <tr>
            <td class="k">{{ $tax->name }}@if ($tax->rate !== null) {{ $v->num($tax->rate) }}%@endif
                <div class="small muted">DPP {{ $v->money($tax->base) }}</div></td>
            <td class="v">{{ $v->money($tax->amount) }}</td>
        </tr>
    @endforeach
    @unless ($v->isZero($t->rounding))
        <tr><td class="k">{{ $v->t('rounding') }}</td><td class="v">{{ $v->money($t->rounding) }}</td></tr>
    @endunless
    <tr class="grand"><td>{{ $v->t('total') }}</td><td class="v">{{ $v->money($t->total) }}</td></tr>
    @if ($t->paid !== null)
        <tr><td class="k">{{ $v->t('paid') }}</td><td class="v">{{ $v->money($t->paid) }}</td></tr>
    @endif
    @if ($t->balance_due !== null)
        <tr class="due"><td>{{ $v->t('balance_due') }}</td><td class="v">{{ $v->money($t->balance_due) }}</td></tr>
    @endif
</table>
@if ($t->tax_inclusive)<div class="small muted right" style="margin-top: 1mm;">{{ $v->t('tax_included') }}</div>@endif
@endif
