@props(['preheader' => ''])
<x-mail::layout>
<x-slot:preheader>{{ $preheader }}</x-slot:preheader>
<x-slot:header>
<x-mail::header :url="config('app.url')" />
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>{!! $subcopy !!}</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer />
</x-slot:footer>
</x-mail::layout>
