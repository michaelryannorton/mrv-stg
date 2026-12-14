<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @php($share = \App\Support\ShareTags::for($page, url()->current()))
        <title inertia>{{ $share['title'] ?? config('app.name', 'Laravel') }}</title>
        @if ($share)
            {{-- inertia="description": a page that sets its own description in the browser (head-key) replaces this one instead of adding a second. --}}
            <meta inertia="description" name="description" content="{{ $share['description'] }}">
            <link rel="canonical" href="{{ $share['url'] }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="{{ $share['site_name'] }}">
            <meta property="og:title" content="{{ $share['title'] }}">
            <meta property="og:description" content="{{ $share['description'] }}">
            <meta property="og:url" content="{{ $share['url'] }}">
            <meta name="twitter:card" content="{{ $share['image'] ? 'summary_large_image' : 'summary' }}">
            <meta name="twitter:title" content="{{ $share['title'] }}">
            <meta name="twitter:description" content="{{ $share['description'] }}">
            @if ($share['image'])
                <meta property="og:image" content="{{ $share['image']['url'] }}">
                @isset($share['image']['width'])
                    <meta property="og:image:width" content="{{ $share['image']['width'] }}">
                    <meta property="og:image:height" content="{{ $share['image']['height'] }}">
                @endisset
                <meta property="og:image:alt" content="{{ $share['image']['alt'] }}">
                <meta name="twitter:image" content="{{ $share['image']['url'] }}">
            @endif
            @if ($share['structured'])
                {{-- The flags keep any text in it from ending the script element. --}}
                <script type="application/ld+json">{!! json_encode($share['structured'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
            @endif
        @endif

        {{-- A signed-in user gets every route; a signed-out visitor only the sign-in routes, plus the public pages when the invite-only gate is off (config/ziggy.php). --}}
        @auth
            @routes
        @else
            @routes(config('app.invite_only') ? 'sign_in' : ['sign_in', 'public'])
        @endauth
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
