<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<body style="margin:0; padding:24px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Helvetica,Arial,sans-serif; font-size:16px; line-height:1.5; color:#1f2937;">
    <p>{{ $intro }}</p>
    <h1 style="font-size:20px;">{{ $heading }}</h1>
    <p style="white-space:pre-line;">{{ $body }}</p>
    <p><a href="{{ $pageUrl }}">{{ $see }}</a></p>
    <p style="font-size:14px; color:#4b5563;">{{ $closing }}</p>
    <p style="font-size:14px; color:#4b5563;"><a href="{{ $settingsUrl }}">{{ $settingsLabel }}</a></p>
    <p style="font-size:14px; color:#4b5563;">{{ $signOff }}</p>
</body>
</html>
