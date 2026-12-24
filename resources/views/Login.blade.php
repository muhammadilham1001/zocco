<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Zocco</title>
    <link rel="icon" type="image/png" href="{{ asset('icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Playfair+Display:ital,wght@0,700;1,700&family=Poppins:wght@300;400;600&display=swap"
        rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="{{ asset('css/responsive.css') }}">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        .font-serif {
            font-family: 'Playfair Display', serif;
        }

        body {
            font-family: 'Poppins', sans-serif;
        }

        .bg-slate-dark {
            background-color: #020617;
        }

        .text-yellow-zocco {
            color: #ca8a04;
        }

        .bg-yellow-zocco {
            background-color: #ca8a04;
        }

        .glass-effect {
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .input-zocco {
            background: #0f172a;
            border: 1px solid #1e293b;
            color: white;
            transition: all 0.3s ease;
        }

        .input-zocco:focus {
            border-color: #ca8a04;
            box-shadow: 0 0 0 2px rgba(202, 138, 4, 0.2);
            outline: none;
        }
    </style>
    @include('layouts.UserTypography')
</head>

<body class="bg-slate-dark flex items-start sm:items-center justify-center min-h-screen p-4 relative overflow-x-hidden overflow-y-auto">

    {{-- Efek Dekorasi Background --}}
    <div class="absolute top-[-10%] left-0 w-[40%] h-[40%] bg-yellow-600/10 rounded-full blur-[120px]"></div>
    <div class="absolute bottom-[-10%] right-0 w-[40%] h-[40%] bg-blue-600/5 rounded-full blur-[120px]"></div>

    <main
        class="my-auto w-full max-w-4xl glass-effect rounded-[2rem] sm:rounded-[2.5rem] overflow-hidden shadow-2xl flex flex-col md:flex-row min-h-[550px] z-10">

        {{-- Sisi Kiri: Visual --}}
        {{-- Sisi Kiri: Visual --}}
        <div
            class="hidden md:flex md:w-1/2 relative items-center justify-center p-12 overflow-hidden border-r border-white/5">
            <img src="https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?q=80&w=800"
                class="absolute inset-0 w-full h-full object-cover opacity-40" alt="Coffee Background">
            <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/60 to-transparent"></div>

            <div class="relative z-10 text-center">
                <div
                    class="w-32 h-32 rounded-2xl flex items-center justify-center mb-2 mx-auto shadow-lg rotate-3 overflow-hidden">
                    <img src="{{ asset('icon.png') }}" alt="Logo Zocco" class="w-28 h-28 object-contain">
                </div>

                <h2 class="font-serif text-4xl text-white mb-4 italic uppercase tracking-tighter">Zocco Coffee.</h2>
                <p class="text-gray-400 text-sm font-light italic tracking-wide">
                    "Crafted Selection untuk melengkapi momen spesial Anda."
                </p>
            </div>
        </div>

        {{-- Sisi Kanan: Form --}}
        <div class="w-full md:w-1/2 p-8 sm:p-12 flex flex-col justify-center bg-slate-900/50">
            <div class="mb-10">
                <h1 class="font-serif text-3xl text-white italic mb-2">Selamat Datang</h1>
                <p class="text-gray-400 text-xs uppercase tracking-[0.2em]">Silakan masuk ke akun Anda</p>
            </div>

            {{-- Alert Error --}}
            @if ($errors->any())
                <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-500 text-xs italic">
                    @foreach ($errors->all() as $error)
                        <p>• {{ $error }}</p>
                    @endforeach
                </div>
            @endif

            {{-- Form Login --}}
            <form action="{{ route('login.post') }}" method="POST" class="space-y-5">
                @csrf
                <div>
                    <label
                        class="block text-[10px] font-bold uppercase tracking-widest text-yellow-zocco mb-2">Email</label>
                    <div class="relative">
                        <i data-lucide="mail"
                            class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-500"></i>
                        <input type="email" name="email" value="{{ old('email') }}" placeholder="nama@email.com"
                            autocomplete="username" required
                            class="input-zocco w-full pl-12 pr-4 py-3.5 rounded-xl text-sm @error('email') border-red-500 @enderror">
                    </div>
                </div>

                <div>
                    <div class="flex justify-between mb-2">
                        <label
                            class="text-[10px] font-bold uppercase tracking-widest text-yellow-zocco">Password</label>
                        <a href="{{ route('password.request') }}"
                            class="text-[10px] text-gray-500 hover:text-yellow-zocco transition font-bold uppercase tracking-widest">Lupa?</a>
                    </div>
                    <div class="relative">
                        <i data-lucide="lock"
                            class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-500"></i>
                        <input id="login-password" type="password" name="password" autocomplete="current-password"
                            placeholder="••••••••" required
                            class="input-zocco w-full pl-12 pr-12 py-3.5 rounded-xl text-sm">
                        <button id="toggle-password" type="button"
                            class="absolute right-3 top-1/2 -translate-y-1/2 rounded-lg p-2 text-gray-400 transition hover:text-yellow-zocco focus:outline-none focus:ring-2 focus:ring-yellow-600"
                            aria-label="Tampilkan password" aria-pressed="false">
                            <svg data-password-icon="eye" class="h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            <svg data-password-icon="eye-off" class="hidden h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3 3l18 18M10.585 10.587a2 2 0 002.828 2.828" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9.88 5.09A10.94 10.94 0 0112 4.9c4.478 0 8.268 2.943 9.542 7a10.97 10.97 0 01-4.12 5.57M6.61 6.61A10.97 10.97 0 002.458 12c1.274 4.057 5.065 7 9.542 7 1.15 0 2.25-.2 3.28-.56" />
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit"
                    class="bg-yellow-zocco hover:bg-yellow-700 text-white w-full py-3 sm:py-4 rounded-xl font-bold text-[10px] sm:text-xs uppercase tracking-[0.15em] sm:tracking-[0.2em] transition-all transform active:scale-95 shadow-xl shadow-yellow-900/20 mt-4">
                    Masuk Sekarang
                </button>
            </form>

            <div class="mt-8">
                <div class="relative flex items-center justify-center mb-6">
                    <div class="absolute inset-0 flex items-center">
                        <div class="w-full border-t border-white/10"></div>
                    </div>
                </div>

            </div>

            <p class="text-center mt-10 text-[10px] text-gray-500 font-bold uppercase tracking-widest">
                Belum punya akun?
                <a href="{{ route('register') }}"
                    class="text-yellow-zocco hover:underline decoration-2 underline-offset-4">Daftar</a>
            </p>
        </div>
    </main>

    <script>
        lucide.createIcons();

        const passwordInput = document.getElementById('login-password');
        const passwordToggle = document.getElementById('toggle-password');
        passwordToggle.addEventListener('click', () => {
            const showPassword = passwordInput.type === 'password';
            passwordInput.type = showPassword ? 'text' : 'password';
            passwordToggle.setAttribute('aria-pressed', String(showPassword));
            passwordToggle.setAttribute('aria-label', showPassword ? 'Sembunyikan password' : 'Tampilkan password');
            passwordToggle.querySelector('[data-password-icon="eye"]').classList.toggle('hidden', showPassword);
            passwordToggle.querySelector('[data-password-icon="eye-off"]').classList.toggle('hidden', !showPassword);
        });
    </script>
</body>

</html>
