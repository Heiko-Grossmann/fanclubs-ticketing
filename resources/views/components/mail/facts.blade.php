@props(['rows'])
{{-- Label/value table; $rows = ['Label' => 'value', ...], null values are skipped. --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:16px 0">
    @foreach ($rows as $label => $value)
        @continue($value === null)
        <tr>
            <td style="padding:4px 12px 4px 0;color:#52525b;vertical-align:top;white-space:nowrap">{{ $label }}</td>
            <td style="padding:4px 0"><b>{{ $value }}</b></td>
        </tr>
    @endforeach
</table>
