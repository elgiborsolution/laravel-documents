<div class="footer">
    <table>
        <tr>
            <td>{{ $v->brand->footer ?? $v->brand->name }}</td>
            <td class="right nowrap">{{ $v->doc->number }} &middot; {{ $v->t('page') }} <span class="pagenum"></span></td>
        </tr>
    </table>
</div>
