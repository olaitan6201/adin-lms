@php
    $palette = $emailBrand['palette'];
    $href = ($raw ?? false) ? $url : e($url);
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" class="email-button-wrap" style="margin:0 0 24px;border-collapse:collapse;">
    <tr>
        <td align="left" class="email-button-cell" bgcolor="{{ $palette['primary'] }}" style="border-radius:6px;background-color:{{ $palette['primary'] }};">
            <a class="email-button" href="{!! $href !!}" style="display:inline-block;min-height:48px;box-sizing:border-box;padding:14px 24px;border-radius:6px;background-color:{{ $palette['primary'] }};font-family:Arial, Helvetica, sans-serif;font-size:15px;line-height:22px;font-weight:bold;color:#FFFFFF;text-decoration:none;">{{ $label }}</a>
        </td>
    </tr>
</table>
