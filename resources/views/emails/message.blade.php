{{-- Each email of the site (App\Support\Emails\EmailWording). The pieces are EmailTexts: read as Markdown in the HTML version, and written without its marks in the plain-text one. --}}
<x-mail::message :preheader="$preheader">
<x-mail::words :text="$heading" />


<x-mail::words :text="$above" />


@isset($actionText)
<x-mail::button :url="$actionUrl">
{{ $actionText }}
</x-mail::button>


@endisset
<x-mail::words :text="$below" />

@isset($actionText)
<x-slot:subcopy>
{{ __('emails.layout.button_help') }}<br><a href="{{ $actionUrl }}">{{ $actionUrl }}</a>
</x-slot:subcopy>
@endisset
</x-mail::message>
