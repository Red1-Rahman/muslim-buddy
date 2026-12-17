<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Muslim Buddy') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Tailwind CSS -->
        <script src="https://cdn.tailwindcss.com"></script>
        
        <!-- Alpine.js -->
        <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    </head>
    <body class="font-sans antialiased text-gray-900">
        {{ $slot }}
        <footer class="border-t border-gray-200 bg-white px-4">
            <nav aria-label="Feedback and security" class="mx-auto flex max-w-7xl flex-wrap justify-center gap-x-4 gap-y-1 py-2 text-sm">
                <a href="https://github.com/Red1-Rahman/muslim-buddy/issues/new?template=bug_report.md" class="inline-flex min-h-[44px] items-center px-1 text-indigo-600 hover:text-indigo-800">
                    Report a bug
                </a>
                <a href="https://github.com/Red1-Rahman/muslim-buddy/issues/new?template=feature_request.md" class="inline-flex min-h-[44px] items-center px-1 text-indigo-600 hover:text-indigo-800">
                    Request a feature
                </a>
                <a href="https://github.com/Red1-Rahman/muslim-buddy/security/advisories/new" class="inline-flex min-h-[44px] items-center px-1 text-indigo-600 hover:text-indigo-800">
                    Report a security vulnerability
                </a>
            </nav>
        </footer>
    </body>
</html>
