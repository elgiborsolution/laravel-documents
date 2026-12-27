{{-- Letterhead: logo + company on the left, title + meta rows on the right. $meta = [label => value]. --}}
<table class="letterhead">
    <tr>
        <td style="width: 58%;">
            <table>
                <tr>
                    @if ($v->brand->logo)
                        <td style="width: 1%; padding-right: 4mm;"><img class="logo" src="{{ $v->brand->logo }}" alt=""></td>
                    @endif
                    <td>
                        <div class="company">{{ $v->brand->name }}</div>
                        <div class="company-lines">
                            @if ($v->brand->address){{ $v->brand->address }}<br>@endif
                            @if ($v->brand->phone){{ $v->t('phone') }} {{ $v->brand->phone }}@endif
                            @if ($v->brand->phone && $v->brand->email) &nbsp;&middot;&nbsp; @endif
                            @if ($v->brand->email){{ $v->brand->email }}@endif
                            @if ($v->brand->npwp)<br>{{ $v->t('npwp') }} {{ $v->brand->npwp }}@endif
                        </div>
                    </td>
                </tr>
            </table>
        </td>
        <td style="width: 42%;">
            <div class="doc-title" @if (mb_strlen($title) > 12) style="font-size: 1.6em; letter-spacing: 1pt;" @endif>{{ $title }}</div>
            <table class="meta">
                @foreach ($meta as $label => $value)
                    @if ($value !== null && $value !== '')
                        <tr><td class="k">{{ $label }}</td><td class="v">{{ $value }}</td></tr>
                    @endif
                @endforeach
            </table>
        </td>
    </tr>
</table>
<div class="rule"></div>
