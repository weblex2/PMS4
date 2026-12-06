<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('pms.meta.title', ['page' => __('pms.errors.'.$code.'.heading')]) }}</title>
    @vite('resources/css/filament/admin/theme.css')
</head>
<body class="flex min-h-screen items-center justify-center bg-[#F8FAFC] p-4 font-sans text-gray-950 antialiased">
    <main class="w-full max-w-md rounded-xl bg-white p-8 shadow-sm ring-1 ring-gray-200">
        <h1 class="text-2xl font-semibold">{{ __('pms.errors.'.$code.'.heading') }}</h1>
        <p class="mt-3 text-sm text-gray-600">{{ __('pms.errors.'.$code.'.body') }}</p>
        <div class="mt-6">
            @yield('action')
        </div>
    </main>
</body>
</html>
