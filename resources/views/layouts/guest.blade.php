<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'AEROHR v2 — Platform HRIS & Ruang Kerja Adaptif')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        (function () {
            const saved = localStorage.getItem('aerohr_v2_theme');
            const prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (saved === 'dark' || (!saved && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();
        function toggleAeroV2Theme() {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('aerohr_v2_theme', isDark ? 'dark' : 'light');
        }
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen antialiased bg-[#F0F5FF] dark:bg-[#070B18] text-[#0B132B] dark:text-slate-100">
    @yield('content')
</body>
</html>
