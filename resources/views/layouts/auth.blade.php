<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sign in') · Officemate RCSA System UAT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: { navy: '#0f4c5c', blue: '#147a8c', gold: '#c9782b' }
                    },
                    fontFamily: {
                        sans: ['Manrope', 'Segoe UI', 'Helvetica Neue', 'Arial', 'sans-serif']
                    }
                }
            }
        }
    </script>
</head>
<body class="min-h-screen antialiased font-sans text-slate-900 bg-slate-950">
    <div class="min-h-screen grid lg:grid-cols-2">
        <aside class="relative hidden lg:flex flex-col justify-between overflow-hidden p-10 text-white"
            style="background:
                radial-gradient(circle at 18% 20%, rgba(20,122,140,.42), transparent 42%),
                radial-gradient(circle at 82% 78%, rgba(201,120,43,.24), transparent 40%),
                linear-gradient(160deg, #07181f 0%, #0f4c5c 55%, #0b2e38 100%);">
            <div>
                <div class="inline-flex items-center gap-3">
                    <div class="h-11 w-11 rounded-2xl bg-white/10 border border-white/15 flex items-center justify-center">
                        <i class="fa-solid fa-clipboard-check"></i>
                    </div>
                    <div>
                        <p class="text-sm font-extrabold tracking-wide">Officemate RCSA System</p>
                        <p class="text-[11px] text-teal-100/80 uppercase tracking-[0.18em]">UAT Environment</p>
                    </div>
                </div>
                <h1 class="mt-14 text-4xl font-extrabold leading-tight max-w-md">
                    @yield('hero_title', 'Branch self-assessment made clear for Head Office and branches.')
                </h1>
                <p class="mt-4 text-sm text-teal-50/85 max-w-md leading-relaxed">
                    @yield('hero_text', 'Head Office and Directors oversee. Branch users complete and submit monthly RCSA reports.')
                </p>
            </div>
            <div class="space-y-3 text-sm text-teal-50/90">
                <div class="flex items-start gap-3">
                    <i class="fa-solid fa-shield-halved mt-0.5 text-amber-300"></i>
                    <p>Secure sign-in with role-aware dashboards.</p>
                </div>
                <div class="flex items-start gap-3">
                    <i class="fa-solid fa-code-branch mt-0.5 text-amber-300"></i>
                    <p>Branch users only see and submit for their branch.</p>
                </div>
            </div>
        </aside>

        <main class="flex flex-col justify-center px-6 py-10 sm:px-10 bg-slate-50">
            <div class="lg:hidden mb-8">
                <div class="inline-flex items-center gap-3">
                    <div class="h-10 w-10 rounded-2xl bg-brand-navy text-white flex items-center justify-center">
                        <i class="fa-solid fa-clipboard-check"></i>
                    </div>
                    <div>
                        <p class="text-sm font-extrabold">Officemate RCSA System</p>
                        <p class="text-[11px] text-slate-500 uppercase tracking-wider">UAT</p>
                    </div>
                </div>
            </div>

            <div class="w-full max-w-md mx-auto">
                @if (session('status'))
                    <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs text-emerald-800">
                        {{ session('status') }}
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    </div>
    @stack('scripts')
</body>
</html>
