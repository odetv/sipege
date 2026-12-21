@php
    $pageMeta = \App\Support\PageMetadata::forRequest(request());
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title inertia>{{ $pageMeta['full_title'] }}</title>
    <meta name="description" content="{{ $pageMeta['description'] }}">

    <!-- Open Graph / Social Share Preview -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name', 'SIPEGE') }}">
    <meta property="og:url" content="{{ $pageMeta['url'] }}">
    <meta property="og:title" content="{{ $pageMeta['full_title'] }}">
    <meta property="og:description" content="{{ $pageMeta['description'] }}">
    <meta property="og:image" content="{{ $pageMeta['image'] }}">

    <!-- Twitter / Messaging App Card -->
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $pageMeta['full_title'] }}">
    <meta name="twitter:description" content="{{ $pageMeta['description'] }}">
    <meta name="twitter:image" content="{{ $pageMeta['image'] }}">

    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">

    <!-- Scripts -->
    @routes
    @vite(['resources/js/app.js'])
    @inertiaHead
</head>

<body class="font-sans antialiased">
    @inertia
</body>

</html>