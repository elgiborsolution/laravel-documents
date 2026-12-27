@extends('documents::layout')
@php($d = $v->doc)
@section('content')
    @include('documents::partials.letterhead', ['title' => $v->t('purchase-order'), 'meta' => [
        $v->t('number') => $d->number,
        $v->t('date') => $v->date($d->date),
        $v->t('delivery_date') => $v->date($d->delivery_date),
        $v->t('reference') => $d->reference,
    ]])

    <table class="parties">
        <tr>
            <td class="box">@include('documents::partials.party', ['label' => $v->t('supplier'), 'party' => $d->supplier])</td>
            <td class="box">@if ($d->ship_to)@include('documents::partials.party', ['label' => $v->t('deliver_to'), 'party' => $d->ship_to])@endif</td>
        </tr>
    </table>

    @include('documents::partials.items')

    <table class="summary">
        <tr>
            <td class="left">
                <div class="words"><span class="small muted" style="font-style: normal;">{{ $v->t('in_words') }}:</span><br>{{ $v->words($d->totals->total ?? '0') }}</div>
                @if ($d->payment?->terms)<div class="block"><div class="label">{{ $v->t('payment_terms') }}</div><div>{{ $d->payment->terms }}</div></div>@endif
                @if ($d->notes)<div class="block"><div class="label">{{ $v->t('notes') }}</div><div class="notes">{{ $d->notes }}</div></div>@endif
                @if ($d->terms)<div class="block"><div class="label">{{ $v->t('terms') }}</div><div class="notes small">{{ $d->terms }}</div></div>@endif
            </td>
            <td>@include('documents::partials.totals')</td>
        </tr>
    </table>

    @include('documents::partials.signatures', ['defaults' => [
        new \ElgiborSolution\Documents\Data\Signature($v->t('regards').','),
        new \ElgiborSolution\Documents\Data\Signature($v->t('approved_by').','),
    ]])
@endsection
