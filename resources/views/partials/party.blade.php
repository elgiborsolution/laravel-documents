{{-- One address block. --}}
<div class="label">{{ $label }}</div>
<div class="party-name">{{ $party->name }}</div>
@if ($party->attention)<div>{{ $v->t('attention') }} {{ $party->attention }}</div>@endif
@if ($party->address)<div class="muted" style="white-space: pre-line;">{{ $party->address }}</div>@endif
@if ($party->phone || $party->email)
    <div class="muted">{{ $party->phone }}@if ($party->phone && $party->email) &middot; @endif{{ $party->email }}</div>
@endif
@if ($party->npwp)<div class="muted">{{ $v->t('npwp') }} {{ $party->npwp }}</div>@endif
