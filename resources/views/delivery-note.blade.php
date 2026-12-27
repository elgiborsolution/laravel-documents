@extends('documents::layout')
@php($d = $v->doc)
@section('content')
    @include('documents::partials.letterhead', ['title' => $v->t('delivery-note'), 'meta' => [
        $v->t('number') => $d->number,
        $v->t('date') => $v->date($d->date),
        $v->t('order_reference') => $d->reference,
        $v->t('vehicle') => $d->vehicle,
        $v->t('driver') => $d->driver,
    ]])

    <table class="parties">
        <tr>
            <td class="box">@include('documents::partials.party', ['label' => $v->t('customer'), 'party' => $d->customer])</td>
            <td class="box">@include('documents::partials.party', ['label' => $v->t('ship_to'), 'party' => $d->ship_to ?? $d->customer])</td>
        </tr>
    </table>

    @include('documents::partials.items', ['priced' => false])

    <table class="summary">
        <tr>
            <td class="left">
                @if ($d->notes)<div class="block"><div class="label">{{ $v->t('notes') }}</div><div class="notes">{{ $d->notes }}</div></div>@endif
            </td>
            <td class="right muted small">{{ count($d->lines) }} {{ $v->t('items') }}</td>
        </tr>
    </table>

    <div class="small muted" style="margin-top: 4mm;">{{ $v->t('goods_received_note') }}</div>
    @include('documents::partials.signatures', ['defaults' => [
        new \ElgiborSolution\Documents\Data\Signature($v->t('received_by').','),
        new \ElgiborSolution\Documents\Data\Signature($v->t('driver').',', $d->driver),
        new \ElgiborSolution\Documents\Data\Signature($v->t('sender').',', null, $v->brand->name),
    ]])
@endsection
