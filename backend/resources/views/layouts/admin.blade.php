<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Console') — UCO Trace</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F5F5F3] text-[#141513] min-h-screen antialiased text-[13px]">
    <div class="flex min-h-screen overflow-x-hidden">
        <!-- Mobile Sidebar Backdrop -->
        <div id="admin-sidebar-backdrop"
             onclick="toggleAdminSidebar(false)"
             class="fixed inset-0 bg-[#141513]/40 z-30 hidden lg:hidden"></div>

        <!-- Compact Brand Left Sidebar -->
        <aside id="admin-sidebar"
               class="fixed inset-y-0 left-0 z-40 w-56 max-w-[85vw] bg-white border-r border-[#E6E7E3] flex flex-col justify-between p-3 shrink-0 overflow-y-auto -translate-x-full lg:translate-x-0 lg:static transition-transform duration-200">
            <div>
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 px-2 py-1.5 mb-4 group">
                    <div class="w-8 h-8 rounded-lg bg-[#1A1C19] flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 text-[#B6F500]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>
                            <path d="M12 18a4 4 0 0 1-4-4"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="font-display font-extrabold text-sm leading-tight text-[#141513]">UCO Trace</div>
                        <div class="text-[10px] text-[#7A7D78] font-medium">Admin Console</div>
                    </div>
                </a>

                <div class="px-2.5 mb-1.5 text-[10px] font-bold uppercase tracking-wider text-[#7A7D78]">Operations</div>

                <nav class="space-y-0.5 text-xs font-medium">
                    @php
                        $navItems = [
                            [
                                'route' => 'admin.dashboard',
                                'match' => 'admin.dashboard',
                                'label' => 'Overview',
                                'icon' => '<path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>',
                                'fill' => true,
                            ],
                            [
                                'route' => 'admin.vendors.index',
                                'match' => 'admin.vendors.*',
                                'label' => 'Vendors',
                                'icon' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.containers.index',
                                'match' => 'admin.containers.*',
                                'label' => 'Containers & QR',
                                'icon' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zm4 4h3v3h-3zm-4 3h3m1-7h3v3"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.events.index',
                                'match' => 'admin.events.*',
                                'label' => 'Collection Events',
                                'icon' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.trips.index',
                                'match' => 'admin.trips.*',
                                'label' => 'Daily Trips',
                                'icon' => '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.batches.index',
                                'match' => 'admin.batches.*',
                                'label' => 'Batches',
                                'icon' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.storage-locations.index',
                                'match' => 'admin.storage-locations.*',
                                'label' => 'Storage Locations',
                                'icon' => '<path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/><path d="M9 9v.01"/><path d="M9 12v.01"/><path d="M9 15v.01"/><path d="M9 18v.01"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.lab-results.index',
                                'match' => 'admin.lab-results.*',
                                'label' => 'Lab Results',
                                'icon' => '<path d="M9 3h6"/><path d="M10 3v6l-5 9a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-9V3"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.stock-ledger.index',
                                'match' => 'admin.stock-ledger.*',
                                'label' => 'Stock Ledger',
                                'icon' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.collectors.index',
                                'match' => 'admin.collectors.*',
                                'label' => 'Collectors',
                                'icon' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.audit-logs.index',
                                'match' => 'admin.audit-logs.*',
                                'label' => 'Audit Logs',
                                'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
                                'fill' => false,
                            ],
                            [
                                'route' => 'admin.settings.index',
                                'match' => 'admin.settings.*',
                                'label' => 'Settings',
                                'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
                                'fill' => false,
                            ],
                        ];
                    @endphp

                    <a href="{{ route('admin.dashboard') }}"
                       class="flex items-center justify-between px-2.5 py-2 rounded-lg transition-colors {{ request()->routeIs('admin.dashboard') ? 'bg-[#1A1C19] text-[#B6F500] font-bold' : 'text-[#5D5F5B] hover:bg-[#F5F5F3] hover:text-[#141513]' }}">
                        <span>Overview</span>
                    </a>

                    @php
                        $navGroups = [
                            [
                                'id' => 'master',
                                'label' => 'Master Data',
                                'open' => request()->routeIs('admin.vendors.*', 'admin.containers.*', 'admin.collectors.*', 'admin.storage-locations.*'),
                                'items' => [
                                    ['route' => 'admin.vendors.index', 'match' => 'admin.vendors.*', 'label' => 'Vendors'],
                                    ['route' => 'admin.containers.index', 'match' => 'admin.containers.*', 'label' => 'Containers & QR'],
                                    ['route' => 'admin.collectors.index', 'match' => 'admin.collectors.*', 'label' => 'Collectors'],
                                    ['route' => 'admin.storage-locations.index', 'match' => 'admin.storage-locations.*', 'label' => 'Storage Locations'],
                                ],
                            ],
                            [
                                'id' => 'field',
                                'label' => 'Field Operations',
                                'open' => request()->routeIs('admin.events.*', 'admin.trips.*'),
                                'items' => [
                                    ['route' => 'admin.events.index', 'match' => 'admin.events.*', 'label' => 'Collection Events'],
                                    ['route' => 'admin.trips.index', 'match' => 'admin.trips.*', 'label' => 'Daily Trips'],
                                ],
                            ],
                            [
                                'id' => 'batching',
                                'label' => 'Batching & Quality',
                                'open' => request()->routeIs('admin.batches.*', 'admin.lab-results.*', 'admin.stock-ledger.*'),
                                'items' => [
                                    ['route' => 'admin.batches.index', 'match' => 'admin.batches.*', 'label' => 'Batches'],
                                    ['route' => 'admin.lab-results.index', 'match' => 'admin.lab-results.*', 'label' => 'Lab Results'],
                                    ['route' => 'admin.stock-ledger.index', 'match' => 'admin.stock-ledger.*', 'label' => 'Stock Ledger'],
                                ],
                            ],
                            [
                                'id' => 'system',
                                'label' => 'System & Audit',
                                'open' => request()->routeIs('admin.audit-logs.*', 'admin.settings.*'),
                                'items' => [
                                    ['route' => 'admin.audit-logs.index', 'match' => 'admin.audit-logs.*', 'label' => 'Audit Logs'],
                                    ['route' => 'admin.settings.index', 'match' => 'admin.settings.*', 'label' => 'Settings'],
                                ],
                            ],
                        ];
                    @endphp

                    @foreach($navGroups as $grp)
                        <div class="pt-1">
                            <button type="button"
                                    onclick="document.getElementById('nav-grp-{{ $grp['id'] }}').classList.toggle('hidden')"
                                    class="w-full flex items-center justify-between px-2.5 py-1.5 rounded-lg text-[11px] font-bold uppercase tracking-wider {{ $grp['open'] ? 'text-[#141513] bg-[#F5F5F3]' : 'text-[#7A7D78] hover:bg-[#F5F5F3] hover:text-[#141513]' }} transition-colors">
                                <span>{{ $grp['label'] }}</span>
                                <span class="text-[10px]">&#9662;</span>
                            </button>
                            <div id="nav-grp-{{ $grp['id'] }}" class="{{ $grp['open'] ? '' : 'hidden' }} mt-0.5 pl-2.5 space-y-0.5 border-l border-[#E6E7E3] ml-2.5">
                                @foreach($grp['items'] as $item)
                                    @php $isActive = request()->routeIs($item['match']); @endphp
                                    <a href="{{ route($item['route']) }}"
                                       class="block px-2.5 py-1.5 rounded-md transition-colors {{ $isActive ? 'bg-[#1A1C19] text-[#B6F500] font-bold' : 'text-[#5D5F5B] hover:bg-[#F5F5F3] hover:text-[#141513]' }}">
                                        {{ $item['label'] }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </nav>
            </div>

            <div class="space-y-3">
                <div class="p-3.5 rounded-2xl bg-[#B6F500]/15 border border-[#B6F500]/50">
                    <div class="flex items-center gap-2 text-xs font-bold text-[#141513]">
                        <span class="w-6 h-6 rounded-lg bg-[#1A1C19] text-[#B6F500] flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                <path d="m9 12 2 2 4-4"/>
                            </svg>
                        </span>
                        <span>ISCC Compliance</span>
                    </div>
                    <div class="text-[11px] text-[#5D5F5B] mt-1">Traceability &amp; audit active</div>
                </div>

                <div class="pt-3 border-t border-[#E6E7E3]">
                    <div class="flex items-center gap-2.5 px-1.5 mb-3">
                        <div class="w-9 h-9 rounded-full bg-[#1A1C19] text-[#B6F500] flex items-center justify-center font-display font-bold text-xs shrink-0">
                            {{ strtoupper(substr(auth()->user()->name ?? 'AD', 0, 2)) }}
                        </div>
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-[#141513] truncate">{{ auth()->user()->name }}</div>
                            <div class="text-[11px] text-[#7A7D78] truncate">{{ auth()->user()->email }}</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="w-full flex items-center justify-center gap-2 px-4 py-2 rounded-full bg-[#F5F5F3] text-xs font-semibold text-[#5D5F5B] hover:bg-[#1A1C19] hover:text-white transition-colors">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
                            </svg>
                            <span>Sign Out</span>
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <!-- Main Area -->
        <div class="flex-1 flex flex-col min-w-0">
            <header class="px-4 sm:px-5 lg:px-7 py-3.5 sm:py-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#E6E7E3] bg-white/85 backdrop-blur-sm">
                <div class="flex items-center gap-3 min-w-0 flex-1">
                    <button type="button"
                            onclick="toggleAdminSidebar()"
                            aria-label="Open menu"
                            class="lg:hidden w-10 h-10 rounded-xl bg-[#F5F5F3] text-[#141513] flex items-center justify-center border border-[#E6E7E3] hover:bg-[#B6F500] transition shrink-0">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>
                    <h1 class="font-display font-extrabold text-lg sm:text-xl text-[#141513] truncate">@yield('heading', 'Overview')</h1>
                </div>
                <div class="flex flex-wrap items-center gap-2 sm:gap-3 max-w-full">
                    <button type="button" onclick="openCmdPalette()"
                            class="hidden sm:inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-[#F5F5F3] border border-[#E6E7E3] text-xs text-[#7A7D78] hover:border-[#1A1C19] transition">
                        <span>Quick Jump...</span>
                        <kbd class="px-1.5 py-0.5 rounded bg-white border border-[#E6E7E3] text-[10px] font-mono text-[#141513]">Ctrl+K</kbd>
                    </button>
                    @yield('header_actions')
                </div>
            </header>

            <main class="p-3.5 sm:p-5 lg:p-7 flex-1 min-w-0">
                @if(session('success') || session('status'))
                    <div class="mb-6 px-5 py-3.5 rounded-2xl bg-[#1A1C19] text-white text-sm flex items-center gap-3 shadow-sm">
                        <span class="w-7 h-7 rounded-xl bg-[#B6F500] text-[#141513] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </span>
                        <span class="font-medium">{{ session('success') ?? session('status') }}</span>
                    </div>
                @endif

                @if(session('warning'))
                    <div class="mb-6 px-5 py-3.5 rounded-2xl bg-amber-50 border border-amber-300 text-amber-900 text-sm flex items-center gap-3 shadow-sm">
                        <span class="w-7 h-7 rounded-xl bg-amber-400 text-[#141513] flex items-center justify-center shrink-0 font-bold">!</span>
                        <span class="font-medium">{{ session('warning') }}</span>
                    </div>
                @endif

                @if($errors->any())
                    <div class="mb-6 px-5 py-3.5 rounded-2xl bg-red-50 border border-red-200 text-red-800 text-sm">
                        <div class="font-bold mb-1 flex items-center gap-2">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <span>Please review the highlighted fields:</span>
                        </div>
                        <ul class="list-disc list-inside space-y-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    <script>
        function toggleAdminSidebar(forceOpen) {
            const sidebar = document.getElementById('admin-sidebar');
            const backdrop = document.getElementById('admin-sidebar-backdrop');
            if (!sidebar || !backdrop) return;
            const isCurrentlyClosed = sidebar.classList.contains('-translate-x-full');
            const shouldOpen = typeof forceOpen === 'boolean' ? forceOpen : isCurrentlyClosed;
            sidebar.classList.toggle('-translate-x-full', !shouldOpen);
            backdrop.classList.toggle('hidden', !shouldOpen);
            document.body.classList.toggle('overflow-hidden', shouldOpen);
            document.body.classList.toggle('lg:overflow-auto', shouldOpen);
        }

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                toggleAdminSidebar(false);
            }
        });
    </script>
    <!-- Global Command Palette (Ctrl + K) -->
    <div id="cmd-palette" class="fixed inset-0 z-50 hidden bg-[#141513]/40 backdrop-blur-xs flex items-start justify-center pt-20 px-4" onclick="if(event.target===this) closeCmdPalette()">
        <div class="w-full max-w-md bg-white rounded-xl border border-[#E6E7E3] shadow-xl overflow-hidden">
            <div class="p-3 border-b border-[#E6E7E3] flex items-center gap-2">
                <input id="cmd-search" type="text" placeholder="Jump to page (e.g. Batches, New Batch, Stock Ledger, Vendors)..."
                       oninput="filterCmdItems(this.value)"
                       class="w-full text-xs bg-transparent focus:outline-none text-[#141513]">
                <button type="button" onclick="closeCmdPalette()" class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-[#F5F5F3] text-[#7A7D78]">ESC</button>
            </div>
            <div id="cmd-list" class="max-h-64 overflow-y-auto p-1.5 space-y-0.5 text-xs">
                @foreach([
                    ['Overview Dashboard', route('admin.dashboard')],
                    ['Vendors Directory', route('admin.vendors.index')],
                    ['Register New Vendor', route('admin.vendors.create')],
                    ['Containers & QR', route('admin.containers.index')],
                    ['Collectors', route('admin.collectors.index')],
                    ['Storage Locations', route('admin.storage-locations.index')],
                    ['Collection Events', route('admin.events.index')],
                    ['Daily Trips', route('admin.trips.index')],
                    ['Batches List', route('admin.batches.index')],
                    ['Create New Batch', route('admin.batches.create')],
                    ['Lab Results', route('admin.lab-results.index')],
                    ['Stock Ledger', route('admin.stock-ledger.index')],
                    ['Audit Logs', route('admin.audit-logs.index')],
                    ['Settings', route('admin.settings.index')],
                ] as $cmd)
                    <a href="{{ $cmd[1] }}" data-cmd-item="{{ strtolower($cmd[0]) }}"
                       class="block px-3 py-2 rounded-lg text-[#141513] font-medium hover:!bg-[#1A1C19] hover:!text-[#B6F500] transition">
                        {{ $cmd[0] }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>
    <script>
        let cmdIdx = -1;
        function visibleCmdItems() {
            return Array.from(document.querySelectorAll('[data-cmd-item]')).filter(a => !a.classList.contains('hidden'));
        }
        function highlightCmdItem(idx) {
            const items = visibleCmdItems();
            items.forEach((a, i) => {
                const active = i === idx;
                a.classList.toggle('bg-[#1A1C19]', active);
                a.classList.toggle('text-[#B6F500]', active);
                a.classList.toggle('text-[#141513]', !active);
            });
            if (items[idx]) items[idx].scrollIntoView({ block: 'nearest' });
        }
        function openCmdPalette() {
            const el = document.getElementById('cmd-palette');
            el.classList.remove('hidden');
            const inp = document.getElementById('cmd-search');
            inp.value = '';
            filterCmdItems('');
            setTimeout(() => inp.focus(), 20);
        }
        function closeCmdPalette() { document.getElementById('cmd-palette').classList.add('hidden'); }
        function filterCmdItems(q) {
            const term = q.trim().toLowerCase();
            document.querySelectorAll('[data-cmd-item]').forEach(a => {
                a.classList.toggle('hidden', term !== '' && !a.getAttribute('data-cmd-item').includes(term));
            });
            const items = visibleCmdItems();
            cmdIdx = items.length > 0 ? 0 : -1;
            highlightCmdItem(cmdIdx);
        }
        document.addEventListener('keydown', e => {
            const palette = document.getElementById('cmd-palette');
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openCmdPalette(); return; }
            if (palette.classList.contains('hidden')) return;
            if (e.key === 'Escape') { closeCmdPalette(); return; }
            const items = visibleCmdItems();
            if (!items.length) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); cmdIdx = (cmdIdx + 1) % items.length; highlightCmdItem(cmdIdx); }
            if (e.key === 'ArrowUp') { e.preventDefault(); cmdIdx = (cmdIdx - 1 + items.length) % items.length; highlightCmdItem(cmdIdx); }
            if (e.key === 'Enter' && items[cmdIdx]) { e.preventDefault(); window.location.href = items[cmdIdx].href; }
        });
    </script>
</body>
</html>
