{{-- The frame of each email, in the look of the public site. Tables and inline styles, because mail programs need them. --}}
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('mail.site_name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 620px) {
.inner { width: 100% !important; }
.gutter { padding-left: 12px !important; padding-right: 12px !important; }
.content-cell { padding: 24px 20px !important; }
.button { display: block !important; text-align: center !important; }
.button-table { width: 100% !important; }
}
</style>
</head>
<body>
{{-- What a list of messages shows after the subject. --}}
<div class="preheader">{{ $preheader ?? '' }}</div>
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="gutter" align="center">
<table class="inner" width="600" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}
<tr>
<td class="card content-cell">
{{-- A code that stands alone in bold is drawn large, so that it can be read from a phone. --}}
{!! preg_replace('/<p><strong>(\d[\d ]{3,9})<\/strong><\/p>/', '<p class="code">$1</p>', Illuminate\Mail\Markdown::parse($slot)) !!}
{!! $subcopy ?? '' !!}
</td>
</tr>
{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
