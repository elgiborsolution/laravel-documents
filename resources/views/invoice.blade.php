@extends('documents::layout')
@php($d = $v->doc)
@section('content')
    @include('documents::partials.letterhead', ['title' => $v->t('invoice'), 'meta' => [
        $v->t('number') => $d->number,
        $v->t('date') => $v->date($d->date),
        $v->t('due_date') => $v->date($d->due_date),
        $v->t('reference') => $d->reference,
    ]])

    <table class="parties">
        <tr>
            <td class="box">@include('documents::partials.party', ['label' => $v->t('bill_to'), 'party' => $d->customer])</td>
            <td class="box">@if ($d->ship_to)@include('documents::partials.party', ['label' => $v->t('ship_to'), 'party' => $d->ship_to])@endif</td>
        </tr>
    </table>

    @include('documents::partials.items')

    <table class="summary">
        <tr>
            <td class="left">
                <div class="words"><span class="small muted" style="font-style: normal;">{{ $v->t('in_words') }}:</span><br>{{ $v->words($d->totals->total ?? '0') }}</div>
                @include('documents::partials.payment')
                @if ($d->notes)<div class="block"><div class="label">{{ $v->t('notes') }}</div><div class="notes">{{ $d->notes }}</div></div>@endif
                @if ($d->terms)<div class="block"><div class="label">{{ $v->t('terms') }}</div><div class="notes small">{{ $d->terms }}</div></div>@endif
            </td>
            <td>
                @include('documents::partials.totals')
                @include('documents::partials.signatures', ['inline' => true, 'defaults' => [new \ElgiborSolution\Documents\Data\Signature($v->t('regards').',', null, $v->brand->name)]])
            </td>
        </tr>
    </table>
@endsection
