<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk — SIM-CAPSTONE</title>
    <x-favicon />
    <script src="{{ asset('vendor/tailwindcss-3.4.17.js') }}"></script>
    <script>
        tailwind.config = { theme: { extend: { colors: {
            brand: { DEFAULT: '#A61010', dark: '#7E0B0B', night: '#5C0808', light: '#C6413F' },
        } } } }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body{font-family:'Inter',ui-sans-serif,system-ui,sans-serif;font-feature-settings:'cv11','ss01'}</style>
</head>
<body class="h-full bg-gradient-to-br from-[#5C0808] via-[#7E0B0B] to-[#A61010]">
<div class="min-h-full flex items-center justify-center p-4 relative overflow-hidden">
    <div aria-hidden="true" class="pointer-events-none absolute -top-24 -left-24 h-72 w-72 rounded-full bg-pink-400/25 blur-3xl"></div>
    <div aria-hidden="true" class="pointer-events-none absolute -bottom-24 -right-24 h-72 w-72 rounded-full bg-rose-500/20 blur-3xl"></div>

    <div class="w-full max-w-md relative">
        <div class="text-center text-white mb-6">
            <x-logo class="w-16 h-16 mx-auto mb-3" />
            <h1 class="text-3xl font-extrabold tracking-tight">SIM-CAPSTONE</h1>
            <p class="text-pink-100/80 text-sm mt-1">Sistem Informasi Manajemen Capstone Project</p>
            <p class="text-pink-100/80 text-xs mt-1">D3 Sistem Informasi Akuntansi</p>
        </div>

        <div class="bg-white/95 backdrop-blur rounded-3xl shadow-2xl shadow-black/30 p-8 border border-white/20">
            <h2 class="text-lg font-bold text-brand-dark mb-1">Masuk ke Akun</h2>
            <p class="text-sm text-slate-500 mb-6">Gunakan Email atau NIM/NIP Anda.</p>

            @php $hasError = $errors->any(); @endphp
            @if($hasError)
                <div id="login-error" role="alert" class="mb-4 rounded-xl bg-pink-50 border border-pink-200 px-4 py-3 text-sm text-pink-700">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="login" class="block text-sm font-semibold text-slate-700 mb-1">Email / NIM / NIP</label>
                    <input id="login" name="login" value="{{ old('login') }}" required autofocus
                           autocomplete="username" autocapitalize="none" spellcheck="false"
                           @if($hasError) aria-invalid="true" aria-describedby="login-error" @endif
                           class="w-full rounded-xl border border-rose-200 px-3 py-2.5 focus:border-brand focus:ring focus:ring-rose-200 outline-none transition"
                           placeholder="cth: 2101001 atau nama@kampus.ac.id">
                </div>
                <div>
                    <label for="password" class="block text-sm font-semibold text-slate-700 mb-1">Kata Sandi</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           @if($hasError) aria-invalid="true" aria-describedby="login-error" @endif
                           class="w-full rounded-xl border border-rose-200 px-3 py-2.5 focus:border-brand focus:ring focus:ring-rose-200 outline-none transition">
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-rose-300 text-brand focus:ring-rose-200"> Ingat saya
                </label>
                <button class="w-full rounded-xl bg-gradient-to-r from-brand to-brand-dark hover:from-brand-dark hover:to-brand-night text-white font-semibold py-2.5 shadow-md shadow-rose-900/20 transition">
                    Masuk
                </button>
            </form>

            <div class="mt-4 text-center">
                <a href="https://wa.me/6282219008199?text={{ rawurlencode('Halo Admin, saya lupa kata sandi akun SIM-CAPSTONE. Mohon bantuan reset. NIM/Email saya: ') }}"
                   target="_blank" rel="noopener"
                   class="inline-flex items-center gap-1.5 text-sm text-brand hover:text-brand-dark hover:underline">
                    {!! \App\Support\Icon::svg('key', 'inline-block w-4 h-4 align-[-3px] mr-1') !!}Lupa kata sandi? Hubungi admin via WhatsApp
                </a>
            </div>
        </div>
        <p class="text-center text-pink-100/80 text-xs mt-6">© {{ date('Y') }} Program Studi D3 SIA · SIM-CAPSTONE v2.0</p>
    </div>
</div>
</body>
</html>
