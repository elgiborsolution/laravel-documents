{{-- Payment instructions: bank transfer, virtual account and QRIS. --}}
@php($p = $v->doc->payment)
@php($banks = $p && $p->bank_accounts !== [] ? $p->bank_accounts : $v->brand->bank_accounts)
@if ($p || $banks !== [])
<div class="block">
    <div class="label">{{ $v->t('payment') }}</div>
    <table>
        <tr>
            <td>
                <table class="pay">
                    @if ($p?->method)<tr><td class="muted" style="width: 26mm;">{{ $v->t('payment_method') }}</td><td>{{ $p->method }}</td></tr>@endif
                    @if ($p?->terms)<tr><td class="muted" style="width: 26mm;">{{ $v->t('payment_terms') }}</td><td>{{ $p->terms }}</td></tr>@endif
                    @if ($p?->va_number)
                        <tr><td class="muted" style="width: 26mm;">{{ $v->t('virtual_account') }}</td>
                            <td><span class="strong">{{ $p->va_number }}</span>@if ($p->va_bank) ({{ $p->va_bank }})@endif</td></tr>
                    @endif
                    @foreach ($banks as $i => $bank)
                        <tr><td class="muted" style="width: 26mm;">{{ $i === 0 ? $v->t('transfer_to') : '' }}</td>
                            <td><span class="strong">{{ $bank->bank }} {{ $bank->account_number }}</span><br><span class="small">a.n. {{ $bank->account_name }}</span></td></tr>
                    @endforeach
                </table>
            </td>
            @if ($p?->qris)
                <td style="width: 32mm; text-align: center;">
                    <img class="qris" src="{{ $v->qr($p->qris) }}" alt="QRIS">
                    <div class="small muted">{{ $v->t('scan_qris') }}</div>
                </td>
            @endif
        </tr>
    </table>
</div>
@endif
