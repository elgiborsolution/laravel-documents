@extends('documents::layout')
@php($d = $v->doc)
@section('content')
    @include('documents::partials.letterhead', ['title' => $v->t('quotation'), 'meta' => [
        $v->t('number') => $d->number,
        $v->t('date') => $v->date($d->date),
        $v->t('valid_until') => $v->date($d->valid_until),
        $v->t('reference') => $d->reference,
    ]])

    <table class="parties">
        <tr>
            <td class="box">@include('documents::partials.party', ['label' => $v->t('customer'), 'party' => $d->customer])</td>
            <td class="box"></td>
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
