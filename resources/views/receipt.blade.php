@extends('documents::layout')
@php($d = $v->doc)
@section('content')
    <style>
        .kw-rows td { vertical-align: middle; padding: 2.2mm 0; border-bottom: 0.6pt dotted #9CA3AF; }
        .kw-rows td.k { width: 36mm; color: #4B5563; }
        .kw-rows td.sep { width: 4mm; color: #4B5563; }
        .kw-words { background: {{ $v->tint(0.9) }}; padding: 2mm 3mm; font-style: italic; font-weight: bold; color: {{ $v->color() }}; font-size: 1.1em; }
        .kw-amount { border: 1.4pt solid {{ $v->color() }}; background: {{ $v->tint(0.92) }}; color: {{ $v->color() }}; font-size: 1.7em; font-weight: bold; padding: 2.5mm 5mm; display: inline-block; }
    </style>
    @include('documents::partials.letterhead', ['title' => $v->t('receipt'), 'meta' => [
        $v->t('number') => $d->number,
        $v->t('date') => $v->date($d->date),
        $v->t('reference') => $d->reference,
    ]])

    <table class="kw-rows">
        <tr><td class="k">{{ $v->t('received_from') }}</td><td class="sep">:</td><td class="strong">{{ $d->received_from->name }}</td></tr>
        <tr><td class="k">{{ $v->t('amount_received') }}</td><td class="sep">:</td><td><div class="kw-words">{{ $v->words($d->amount) }}</div></td></tr>
        @if ($d->purpose)<tr><td class="k">{{ $v->t('purpose') }}</td><td class="sep">:</td><td>{{ $d->purpose }}</td></tr>@endif
        @if ($d->payment?->method)
            <tr><td class="k">{{ $v->t('payment_method') }}</td><td class="sep">:</td>
                <td>{{ $d->payment->method }}@if ($d->payment->reference) &middot; <span class="muted">{{ $d->payment->reference }}</span>@endif</td></tr>
        @endif
    </table>

    @if ($d->lines !== [])
        @include('documents::partials.items')
        <table class="summary"><tr><td class="left"></td><td>@include('documents::partials.totals')</td></tr></table>
    @endif

    <table style="margin-top: 6mm;">
        <tr>
            <td style="width: 55%; vertical-align: middle;"><span class="kw-amount">{{ $v->money($d->amount) }}</span></td>
            <td>
                @include('documents::partials.signatures', ['inline' => true, 'defaults' => [new \ElgiborSolution\Documents\Data\Signature($v->t('regards').',', null, $v->brand->name)]])
            </td>
        </tr>
    </table>
@endsection
