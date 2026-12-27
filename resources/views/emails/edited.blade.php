{{-- An email whose words were changed on the Emails screen, in the same layout as the others. Each piece is an EmailText. --}}
<x-mail::message>
<x-mail::words :text="$opening" />


<x-mail::words :text="$above" />


@isset($actionText)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>


<x-mail::words :text="$below" />


@endisset
<x-mail::words :text="$closing" />

@isset($actionText)
<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => $actionText,
    ]
) <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
