@props(['url'])
{{-- Bulletproof button (table cell with background) plus the plain address below for copying. --}}
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:20px 0 6px">
    <tr>
        <td style="background:#9e0b26;border-radius:8px">
            <a href="{{ $url }}" style="display:inline-block;padding:12px 22px;color:#ffffff;font-weight:bold;text-decoration:none">{{ $slot }}</a>
        </td>
    </tr>
</table>
<p style="margin:0 0 16px;font-size:12px;color:#71717a;word-break:break-all">{{ $url }}</p>
