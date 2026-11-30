<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $school->name }}</title>
    <meta name="theme-color" content="{{ $colour }}">
    <link rel="manifest" href="/parent/manifest.webmanifest">
    <link rel="icon" type="image/png" href="/parent/icon-192.png">
    <link rel="apple-touch-icon" href="/parent/icon-192.png">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    {{-- Atkinson Hyperlegible: built for legibility on small screens. Bunny Fonts (no tracking);
         offline the system font is used. --}}
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=atkinson-hyperlegible:400,700&display=swap">
    @vite(['resources/js/parent/main.js'])
</head>
<body class="bg-paper text-ink antialiased" style="--school: {{ $colour }}; --school-text: {{ $textColour }};">
    {{-- Vue (resources/js/parent) mounts here. Only the school's public details are passed in. --}}
    <div id="app"
         data-school-name="{{ $school->name }}"
         data-push-key="{{ config('webpush.vapid.public_key') }}"
         data-school-logo="{{ $school->logo_path ? route('school.logo') : '' }}"></div>
    <noscript>
        <p style="padding: 1rem">{{ __('The :school parent app needs JavaScript turned on.', ['school' => $school->name]) }}</p>
    </noscript>
</body>
</html>
