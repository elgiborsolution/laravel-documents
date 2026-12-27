{{-- Item lines. Priced documents show unit price, discount (only when any line has one) and amount. --}}
@php($priced = $priced ?? true)
@php($discounts = $priced && $v->hasDiscounts())
@php($skus = collect($v->doc->lines)->contains(fn ($l) => $l->sku !== null))
<table class="items">
    <thead>
        <tr>
            <th class="no">{{ $v->t('no') }}</th>
            @if ($skus)<th style="width: 16mm;">{{ $v->t('sku') }}</th>@endif
            <th>{{ $v->t('description') }}</th>
            <th class="num" style="width: 10mm;">{{ $v->t('qty') }}</th>
            <th style="width: 13mm;">{{ $v->t('unit') }}</th>
            @if ($priced)
                <th class="num" style="width: 23mm;">{{ $v->t('unit_price') }}</th>
                @if ($discounts)<th class="num" style="width: 17mm;">{{ $v->t('discount') }}</th>@endif
                <th class="num" style="width: 25mm;">{{ $v->t('amount') }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($v->doc->lines as $i => $line)
            <tr class="{{ $i % 2 === 1 ? 'alt' : '' }}">
                <td class="no">{{ $i + 1 }}</td>
                @if ($skus)<td class="small">{{ $line->sku }}</td>@endif
                <td>{{ $line->description }}@if ($line->note)<div class="line-note">{{ $line->note }}</div>@endif</td>
                <td class="num">{{ $v->num($line->quantity) }}</td>
                <td>{{ $line->unit }}</td>
                @if ($priced)
                    <td class="num">{{ $v->amt($line->unit_price) }}</td>
                    @if ($discounts)<td class="num">{{ $v->isZero($line->discount) ? '' : $v->amt($line->discount) }}</td>@endif
                    <td class="num">{{ $v->amt($line->amount) }}</td>
                @endif
            </tr>
        @endforeach
    </tbody>
</table>
