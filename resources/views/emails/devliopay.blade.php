<!DOCTYPE html>
<html lang="{{ $mailLocale }}" dir="{{ \App\Support\Locales::isRtl($mailLocale) ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;padding:0;background-color:#08090c;font-family:'IBM Plex Sans Arabic','Segoe UI',Tahoma,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#08090c;padding:32px 12px;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">
<!-- header -->
<tr><td style="background-color:#f5a524;border-radius:8px 8px 0 0;padding:18px 28px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
<td style="font-size:20px;font-weight:bold;color:#201304;">⬢ {{ $siteName }}</td>
<td align="{{ \App\Support\Locales::isRtl($mailLocale) ? 'left' : 'right' }}" style="font-family:monospace;font-size:12px;color:#201304;">{{ $tag }}</td>
</tr></table>
</td></tr>
<!-- body -->
<tr><td style="background-color:#12161d;border:1px solid #232b38;border-top:0;border-radius:0 0 8px 8px;padding:32px 28px;color:#e9ecf2;">
<h1 style="margin:0 0 8px;font-size:22px;color:#ffffff;">{{ $title }}</h1>
<p style="margin:0 0 16px;color:#98a1b1;font-size:14px;">{{ $greeting }}</p>
@foreach($lines as $line)
<p style="margin:0 0 12px;font-size:15px;line-height:1.7;">{!! $line !!}</p>
@endforeach
@if(count($rows))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;border:1px dashed #2e3746;border-radius:6px;">
@foreach($rows as $row)
<tr>
<td style="padding:10px 14px;color:#98a1b1;font-size:13px;border-bottom:1px dashed #2e3746;">{{ $row[0] }}</td>
<td align="{{ \App\Support\Locales::isRtl($mailLocale) ? 'left' : 'right' }}" style="padding:10px 14px;font-family:monospace;font-size:14px;color:#ffffff;border-bottom:1px dashed #2e3746;">{!! $row[1] !!}</td>
</tr>
@endforeach
</table>
@endif
@if($actionUrl)
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0;"><tr><td align="center" style="background-color:#f5a524;border-radius:6px;">
<a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 34px;color:#201304;font-weight:bold;font-size:15px;text-decoration:none;">{{ $actionLabel }}</a>
</td></tr></table>
@endif
@if($outro)
<p style="margin:16px 0 0;color:#6b7484;font-size:13px;">{{ $outro }}</p>
@endif
</td></tr>
<!-- footer -->
<tr><td align="center" style="padding:20px 0 0;color:#6b7484;font-size:12px;">
{{ $siteName }} © {{ date('Y') }} · {{ $footerNote }}
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
