<!DOCTYPE html>
<html lang="ar" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#0b3a33">

        <title>تسجيل الدخول · شركة الأقصى</title>
        @include('partials.favicon')

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Readex+Pro:wght@500;600;700&display=swap" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
        <link rel="stylesheet" href="{{ asset('style/master.css') }}?v={{ filemtime(public_path('style/master.css')) }}">
        <link rel="stylesheet" href="{{ asset('style/login.css') }}?v={{ filemtime(public_path('style/login.css')) }}">
    </head>
    <body>
        <main class="auth-page">
            <div class="auth-card">
                <div class="auth-brand">
                    <span class="sidebar-logo">
                        <img src="{{ asset('images/logo-emblem.png') }}" alt="شعار شركة الأقصى">
                    </span>
                    <span class="sidebar-brand-text">
                        <span class="auth-brand-name">شركة الأقصى</span>
                        <span class="auth-brand-sub">لنقل وتخليص البضائع ذ.م.م</span>
                    </span>
                </div>
                {{ $slot }}
            </div>
        </main>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    </body>
</html>
