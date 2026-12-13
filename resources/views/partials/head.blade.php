<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ $title ?? config('app.name', 'Workshop Order Management System') }}</title>

@include('partials.favicon')

@unless (request()->routeIs('login'))
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600&display=swap" rel="stylesheet" />
@endunless

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
