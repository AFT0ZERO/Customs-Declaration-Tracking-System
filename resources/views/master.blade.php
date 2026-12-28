<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b3a33">
    <title>@yield('title') · شركة الأقصى</title>

    @include('partials.favicon')

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Readex+Pro:wght@500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap CSS (RTL) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Al-Aqsa theme -->
    <link rel="stylesheet" href="{{ asset('style/master.css') }}?v={{ filemtime(public_path('style/master.css')) }}">
</head>

<body>
    <div class="app-shell">
        <!-- Sidebar -->
        <aside class="sidebar" id="sidebar" aria-label="القائمة الرئيسية">
            <button type="button" class="sidebar-close" id="closeSidebar" aria-label="إغلاق القائمة">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>

            <a href="{{ route('dashboard') }}" class="sidebar-brand">
                <span class="sidebar-logo">
                    <img src="{{ asset('images/logo-emblem.png') }}" alt="شعار شركة الأقصى">
                </span>
                <span class="sidebar-brand-text">
                    <span class="sidebar-brand-name">شركة الأقصى</span>
                    <span class="sidebar-brand-sub">لنقل وتخليص البضائع</span>
                </span>
            </a>

            <nav class="sidebar-nav">
                <a href="{{ route('dashboard') }}" class="nav-item-link {{ request()->routeIs('dashboard') || request()->routeIs('declaration.showHistory') ? 'active' : '' }}"
                    @if(request()->routeIs('dashboard')) aria-current="page" @endif>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
                    الرئيسية
                </a>
                @auth
                    @if(Auth::user()->is_admin)
                        <a href="{{ route('users.index') }}" class="nav-item-link {{ request()->routeIs('users.*') ? 'active' : '' }}"
                            @if(request()->routeIs('users.*')) aria-current="page" @endif>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.3-6 6.5-6s5.9 2.4 6.5 6"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14.4c1.9.8 3.2 2.8 3.5 5.6"/></svg>
                            المستخدمون
                        </a>
                        <a href="{{ route('reports.index') }}" class="nav-item-link {{ request()->routeIs('reports.*') ? 'active' : '' }}"
                            @if(request()->routeIs('reports.*')) aria-current="page" @endif>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h9l5 5v15H6z"/><path d="M15 2v5h5"/><path d="M9 13h8M9 17h5"/></svg>
                            التقارير
                        </a>
                    @endif
                @endauth
                <a href="{{ route('stamper.index') }}" class="nav-item-link {{ request()->routeIs('stamper.*') ? 'active' : '' }}"
                    @if(request()->routeIs('stamper.*')) aria-current="page" @endif>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9.5 13.5c0-2-1.5-3-1.5-5.5a4 4 0 018 0c0 2.5-1.5 3.5-1.5 5.5"/><path d="M4 18v-2.5a2 2 0 012-2h12a2 2 0 012 2V18z"/><path d="M4 21.5h16"/></svg>
                    ختم الفواتير
                </a>
                <a href="{{ route('declaration.showRestore') }}" class="nav-item-link {{ request()->routeIs('declaration.showRestore') ? 'active' : '' }}"
                    @if(request()->routeIs('declaration.showRestore')) aria-current="page" @endif>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="5" rx="1.5"/><path d="M5 9v10a1 1 0 001 1h12a1 1 0 001-1V9"/><path d="M10 13h4"/></svg>
                    الأرشيف
                </a>
                <a href="{{ route('analytics') }}" class="nav-item-link {{ request()->routeIs('analytics') ? 'active' : '' }}"
                    @if(request()->routeIs('analytics')) aria-current="page" @endif>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/></svg>
                    الإحصائيات
                </a>
            </nav>

            @auth
                <div class="sidebar-account">
                    <span class="sidebar-account-label">المستخدم الحالي</span>
                    <span class="sidebar-account-name">{{ Auth::user()->name }}</span>
                    <form id="logout-form" action="{{ route('logout') }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="nav-item-link">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 4h3a2 2 0 012 2v12a2 2 0 01-2 2h-3"/><path d="M10 16l-4-4 4-4M6 12h10"/></svg>
                            تسجيل الخروج
                        </button>
                    </form>
                </div>
            @endauth
        </aside>
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <!-- Main Content -->
        <main class="content">
            <!-- Mobile top bar -->
            <div class="mobile-topbar">
                <span class="sidebar-logo">
                    <img src="{{ asset('images/logo-emblem.png') }}" alt="">
                </span>
                <span class="mobile-topbar-title">@yield('title')</span>
                <button type="button" id="sidebarToggle" aria-label="فتح القائمة" aria-controls="sidebar">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
            </div>
            @yield('content')
        </main>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            const sidebar = document.getElementById('sidebar');
            const open = () => sidebar.classList.add('active');
            const close = () => sidebar.classList.remove('active');
            document.getElementById('sidebarToggle').addEventListener('click', open);
            document.getElementById('closeSidebar').addEventListener('click', close);
            document.getElementById('sidebarBackdrop').addEventListener('click', close);
            document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });

            // back button (only on pages that have one)
            const back = document.getElementById('goBack');
            if (back) back.addEventListener('click', () => window.history.back());
        })();
    </script>
</body>

</html>
