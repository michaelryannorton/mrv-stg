@props(['preheader' => ''])
{!! trim(preg_replace("/\n{3,}/", "\n\n", $slot)) !!}

--
{{ config('app.url') }}
