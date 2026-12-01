<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Sign In — UCO Trace</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F9F9F7] text-[#141513] min-h-screen flex flex-col justify-between antialiased selection:bg-[#B6F500] selection:text-[#141513]">
    <!-- Minimal Top Header -->
    <header class="w-full max-w-[1280px] mx-auto px-4 sm:px-10 pt-4 sm:pt-6 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
            <div class="w-9 h-9 rounded-xl bg-[#1A1C19] flex items-center justify-center shadow-sm shrink-0">
                <span class="w-2.5 h-2.5 rounded-full bg-[#B6F500] shadow-[0_0_8px_#B6F500]"></span>
            </div>
            <div class="min-w-0">
                <div class="font-display font-extrabold text-sm tracking-tight text-[#141513] uppercase truncate">UCO Trace</div>
                <div class="text-[11px] font-semibold text-[#7A7D78] -mt-0.5 truncate">Traceability &amp; Operations</div>
            </div>
        </div>
        <div class="inline-flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-3.5 py-1.5 rounded-full bg-white border border-[#E6E7E3] text-[11px] sm:text-xs font-semibold text-[#5D5F5B] shadow-[0_1px_8px_rgba(0,0,0,0.02)] shrink-0">
            <span class="w-2 h-2 rounded-full bg-[#B6F500]"></span>
            <span>ISCC Secured</span>
        </div>
    </header>

    <!-- Main Split Authentication Card (Stitch Design) -->
    <main class="w-full max-w-[1280px] mx-auto px-4 sm:px-10 py-5 sm:py-8 flex-1 flex items-center justify-center">
        <div class="w-full max-w-[1060px] lg:min-h-[600px] bg-white rounded-[22px] sm:rounded-[28px] shadow-[0_24px_60px_-15px_rgba(26,28,25,0.14)] border border-[#E6E7E3] grid grid-cols-12 overflow-hidden relative">
            <!-- Left Matte Obsidian Panel (below form on mobile so Sign In appears immediately) -->
            <div class="order-2 lg:order-1 col-span-12 lg:col-span-5 bg-[#1A1C19] text-white p-6 sm:p-10 flex flex-col justify-between relative overflow-hidden">
                <!-- Subtle Route Network & Contour Background Graphic -->
                <div class="absolute inset-0 pointer-events-none opacity-35">
                    <svg class="w-full h-full object-cover" fill="none" viewBox="0 0 500 700" xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <radialGradient id="voltGlow" cx="50%" cy="50%" r="50%">
                                <stop offset="0%" stop-color="#B6F500" stop-opacity="0.24"/>
                                <stop offset="100%" stop-color="#B6F500" stop-opacity="0"/>
                            </radialGradient>
                            <linearGradient id="limeGlowLine" x1="160" y1="220" x2="320" y2="520" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#B6F500"/>
                                <stop offset="1" stop-color="#4B6700"/>
                            </linearGradient>
                        </defs>
                        <circle cx="320" cy="480" r="220" fill="url(#voltGlow)"/>
                        <circle cx="140" cy="140" r="160" fill="url(#voltGlow)" opacity="0.5"/>
                        <path d="M 130 90 C 210 65 320 95 365 160 C 395 215 360 285 395 360 C 425 425 405 510 365 570 C 310 620 225 630 165 585 C 110 540 120 445 100 355 C 85 265 95 145 130 90 Z" stroke="#3F423C" stroke-dasharray="4 4" stroke-width="1.5"/>
                        <path d="M 175 160 C 235 150 300 185 325 245 C 345 305 320 375 335 440 C 345 495 310 545 255 555 C 205 555 170 505 165 445 C 160 365 145 245 175 160 Z" stroke="#2E312C" stroke-width="1"/>
                        <path d="M 245 165 L 210 345 L 175 515 L 305 495" stroke="#5D6257" stroke-linecap="round" stroke-width="2"/>
                        <path d="M 210 345 L 305 495" stroke="url(#limeGlowLine)" stroke-linecap="round" stroke-width="2.5"/>
                        <circle cx="245" cy="165" r="4.5" fill="#A0D800"/>
                        <circle cx="245" cy="165" r="11" stroke="#B6F500" stroke-width="1" opacity="0.45"/>
                        <circle cx="210" cy="345" r="5.5" fill="#B6F500"/>
                        <circle cx="210" cy="345" r="15" stroke="#B6F500" stroke-width="1.2" opacity="0.4"/>
                        <circle cx="175" cy="515" r="4.5" fill="#A0D800"/>
                        <circle cx="175" cy="515" r="10" stroke="#B6F500" stroke-width="1" opacity="0.4"/>
                        <circle cx="305" cy="495" r="6" fill="#B6F500"/>
                        <circle cx="305" cy="495" r="14" stroke="#B6F500" stroke-width="1.2" opacity="0.5"/>
                    </svg>
                </div>

                <!-- Top Branding -->
                <div class="relative z-10 flex flex-col items-start">
                    <div class="w-12 h-12 rounded-2xl bg-[#272A25] border border-white/10 flex items-center justify-center mb-5 shadow-inner">
                        <svg class="w-6 h-6 text-[#B6F500]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>
                            <path d="M12 18a4 4 0 0 1-4-4"/>
                        </svg>
                    </div>
                    <span class="text-[11px] font-bold uppercase tracking-widest text-[#B6F500]">Feedstock Registry</span>
                    <h1 class="font-display font-extrabold text-2xl tracking-tight text-white mt-1.5">
                        UCO Traceability Platform
                    </h1>
                    <p class="text-sm text-[#B8BBB4] mt-2 leading-relaxed max-w-sm">
                        Used Cooking Oil Field-to-Export Chain of Custody &amp; Operations Console.
                    </p>
                </div>

                <!-- Feature Integrity Highlights -->
                <div class="relative z-10 flex flex-col gap-5 my-8">
                    <div class="flex items-start gap-3.5">
                        <div class="w-9 h-9 rounded-xl bg-[#272A25] border border-white/10 text-[#B6F500] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>
                            </svg>
                        </div>
                        <div>
                            <div class="text-sm font-bold text-white">Append-Only Pickup &amp; GPS Records</div>
                            <div class="text-xs text-[#9EA19B] mt-0.5 leading-normal">Verified collection events with geofence distance checks.</div>
                        </div>
                    </div>

                    <div class="flex items-start gap-3.5">
                        <div class="w-9 h-9 rounded-xl bg-[#272A25] border border-white/10 text-[#B6F500] flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                                <rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zm4 4h3v3h-3z"/>
                            </svg>
                        </div>
                        <div>
                            <div class="text-sm font-bold text-white">QR Container &amp; Evidence Tracking</div>
                            <div class="text-xs text-[#9EA19B] mt-0.5 leading-normal">Unique container QR tags, permits, and SHA-256 photo evidence.</div>
                        </div>
                    </div>
                </div>

                <div class="relative z-10 pt-4 border-t border-white/10 flex items-center gap-2 text-xs text-[#9EA19B]">
                    <span class="w-2 h-2 rounded-full bg-[#B6F500]"></span>
                    <span>ISCC Compliance &amp; Audit Tracking</span>
                </div>
            </div>

            <!-- Right Login Form Panel -->
            <div class="order-1 lg:order-2 col-span-12 lg:col-span-7 bg-white p-6 sm:p-10 lg:p-14 flex flex-col justify-center">
                <div class="flex items-center justify-between mb-6">
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#B6F500]/20 text-xs font-bold text-[#141513]">
                        <span class="w-2 h-2 rounded-full bg-[#1A1C19]"></span>
                        <span>Admin Portal</span>
                    </div>
                    <span class="text-xs font-medium text-[#7A7D78]">Encrypted Session</span>
                </div>

                <div class="mb-7">
                    <h2 class="font-display font-extrabold text-3xl tracking-tight text-[#141513]">Admin Sign In</h2>
                    <p class="text-sm text-[#7A7D78] mt-1.5">Enter your administrator credentials to continue.</p>
                </div>

                @if($errors->any())
                    <div class="mb-5 px-4 py-3 rounded-2xl bg-red-50 border border-red-200 text-red-700 text-xs font-medium flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                        <span>{{ $errors->first() }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
                    @csrf
                    <div>
                        <label for="email" class="block text-xs font-bold text-[#141513] mb-1.5">Email Address</label>
                        <div class="relative flex items-center">
                            <svg class="w-4 h-4 text-[#7A7D78] absolute left-4 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>
                            </svg>
                            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                                   placeholder="Enter admin email"
                                   class="w-full pl-11 pr-4 py-3.5 rounded-2xl bg-[#F4F4F2] border border-transparent focus:border-[#1A1C19] focus:bg-white focus:outline-none text-sm transition">
                        </div>
                    </div>

                    <div>
                        <label for="password" class="block text-xs font-bold text-[#141513] mb-1.5">Password</label>
                        <div class="relative flex items-center">
                            <svg class="w-4 h-4 text-[#7A7D78] absolute left-4 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            <input id="password" name="password" type="password" required autocomplete="current-password"
                                   placeholder="Enter password"
                                   class="w-full pl-11 pr-12 py-3.5 rounded-2xl bg-[#F4F4F2] border border-transparent focus:border-[#1A1C19] focus:bg-white focus:outline-none text-sm transition">
                            <button type="button" onclick="togglePasswordVisibility()" aria-label="Toggle password visibility"
                                    class="absolute right-3.5 p-1.5 rounded-lg text-[#7A7D78] hover:text-[#141513] transition">
                                <svg id="eyeOpenIcon" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                                </svg>
                                <svg id="eyeClosedIcon" class="w-4 h-4 hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-1">
                        <label class="flex items-center gap-2 text-xs font-medium text-[#5D5F5B] cursor-pointer select-none">
                            <input type="checkbox" name="remember" class="rounded border-[#C8CAC4] accent-[#1A1C19] w-4 h-4">
                            <span>Keep session active</span>
                        </label>
                    </div>

                    <button type="submit"
                            class="w-full mt-2 bg-[#1A1C19] text-white rounded-full py-3 px-5 flex items-center justify-between text-sm font-bold shadow-md hover:opacity-95 transition group">
                        <span class="pl-2">Sign In to Console</span>
                        <span class="w-9 h-9 rounded-full bg-[#B6F500] text-[#141513] flex items-center justify-center group-hover:translate-x-0.5 transition-transform">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </span>
                    </button>
                </form>

                <div class="mt-8 px-4 py-3 rounded-2xl bg-[#F4F4F2] flex flex-wrap items-center justify-between gap-2 text-xs text-[#5D5F5B]">
                    <span class="inline-flex items-center gap-1.5 font-semibold">
                        <svg class="w-3.5 h-3.5 text-[#4B6700]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        SSL/TLS Encrypted Access
                    </span>
                    <span class="text-[#7A7D78] font-medium">ISCC Traceability Ready</span>
                </div>
            </div>
        </div>
    </main>

    <footer class="w-full max-w-[1280px] mx-auto px-6 sm:px-10 pb-6 pt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-[#7A7D78]">
        <span>UCO Traceability System</span>
        <span>Admin Access Only</span>
    </footer>

    <script>
        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            const openIcon = document.getElementById('eyeOpenIcon');
            const closedIcon = document.getElementById('eyeClosedIcon');
            if (!input) return;
            if (input.type === 'password') {
                input.type = 'text';
                openIcon.classList.add('hidden');
                closedIcon.classList.remove('hidden');
            } else {
                input.type = 'password';
                openIcon.classList.remove('hidden');
                closedIcon.classList.add('hidden');
            }
        }
    </script>
</body>
</html>
