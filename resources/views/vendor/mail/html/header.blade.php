@props(['url'])
@php($name = config('mail.site_name'))
<tr>
<td class="header">
<a href="{{ $url }}">{{ Str::beforeLast($name, ' ') }} <span class="accent">{{ Str::afterLast($name, ' ') }}</span></a>
</td>
</tr>
