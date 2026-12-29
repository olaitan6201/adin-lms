@php
    $palette = $emailBrand['palette'];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;margin:24px 0;border-collapse:collapse;">
    <tr>
        <td style="padding:16px 20px;background-color:{{ $palette['tint'] }};border-left:3px solid {{ $palette['accent'] }};border-radius:0 4px 4px 0;font-family:Arial, Helvetica, sans-serif;font-size:13px;line-height:20px;color:{{ $palette['muted'] }};">
            @foreach ($lines as $line)
                <p style="margin:{{ $loop->first ? '0' : '8px 0 0' }};">{{ $line }}</p>
            @endforeach
        </td>
    </tr>
</table>
