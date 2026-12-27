{{-- Signature boxes; $defaults are used when the document has none. Equal-width columns. --}}
@php($signs = $v->doc->signatures !== [] ? $v->doc->signatures : $defaults)
@php($inline = $inline ?? false)
@if ($signs !== [])
<table class="signs">
    <tr>
        @if (count($signs) === 1 && ! $inline)<td style="width: 60%;"></td>@endif
        @foreach ($signs as $s)
            <td style="width: {{ count($signs) === 1 ? ($inline ? 100 : 40) : intdiv(100, count($signs)) }}%;">
                <div>{{ $s->label }}</div>
                <div class="sign-space"></div>
                <div class="sign-line">{{ $s->name ?: '' }}&nbsp;</div>
                <div class="small muted">{{ $s->title }}&nbsp;</div>
            </td>
        @endforeach
    </tr>
</table>
@endif
