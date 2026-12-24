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

        /* Gaya khusus untuk input OTP agar terlihat renggang */
        .otp-input {
            letter-spacing: 0.75rem;
            text-align: center;
            padding-left: 1rem;
            font-size: 1.25rem;
        }

        @media (min-width: 640px) {
            .otp-input {
                letter-spacing: 1.5rem;
                padding-left: 2rem;
                font-size: 1.5rem;
            }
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
        <div
            class="hidden md:flex md:w-1/2 relative items-center justify-center p-12 overflow-hidden border-r border-white/5">
            <img src="https://images.unsplash.com/photo-1511920170033-f8396924c348?q=80&w=800"
                class="absolute inset-0 w-full h-full object-cover opacity-40" alt="Coffee Steam">
            <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/60 to-transparent"></div>

            <div class="relative z-10 text-center">
                <div
                    class="w-32 h-32 rounded-2xl flex items-center justify-center mb-2 mx-auto shadow-lg -rotate-3 overflow-hidden">
                    <img src="{{ asset('icon.png') }}" alt="Logo Zocco" class="w-28 h-28 object-contain">
                </div>

                <h2 class="font-serif text-4xl text-white mb-4 italic uppercase tracking-tighter">Cek Email Anda.</h2>
                <p class="text-gray-400 text-sm font-light italic tracking-wide">
                    "Kami telah mengirimkan kode rahasia untuk memastikan keamanan akun Anda."
                </p>
            </div>
        </div>

        {{-- Sisi Kanan: Form --}}
        <div class="w-full md:w-1/2 p-8 sm:p-12 flex flex-col justify-center bg-slate-900/50">
            <div class="mb-10 text-left">
                <h1 class="font-serif text-3xl text-white italic mb-2">Verifikasi OTP</h1>
                <p class="text-gray-400 text-xs uppercase tracking-[0.2em]">Masukkan 6-digit kode yang kami kirimkan</p>
            </div>

            {{-- Pesan Sukses (Jika ada) --}}
            @if (session('success'))
                <div
                    class="mb-6 p-4 rounded-xl bg-green-500/10 border border-green-500/20 text-green-500 text-xs italic">
                    {{ session('success') }}
                </div>
            @endif

            {{-- Alert Error --}}
            @if ($errors->any())
                <div class="mb-6 p-4 rounded-xl bg-red-500/10 border border-red-500/20 text-red-500 text-xs italic">
                    @foreach ($errors->all() as $error)
                        <p>• {{ $error }}</p>
                    @endforeach
                </div>
            @endif

            {{-- Form Verifikasi OTP --}}
            <form action="{{ route('register.verify.post') }}" method="POST" class="space-y-6">
                @csrf
                <div>
                    <label
                        class="block text-[10px] font-bold uppercase tracking-widest text-yellow-zocco mb-2 ml-1">Kode
                        Verifikasi</label>
                    <div class="relative">
                        <i data-lucide="shield-check"
                            class="absolute left-4 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-500"></i>
                        <input type="text" name="otp" placeholder="000000" maxlength="6" required
                            class="input-zocco otp-input w-full py-4 sm:py-5 rounded-xl text-white font-bold tracking-[0.8em]">
                    </div>
                </div>

                <button type="submit"
                    class="bg-yellow-zocco hover:bg-yellow-700 text-white w-full py-3 sm:py-4 rounded-xl font-bold text-[10px] sm:text-xs uppercase tracking-[0.15em] sm:tracking-[0.2em] transition-all transform active:scale-95 shadow-xl shadow-yellow-900/20 mt-4">
                    Konfirmasi Kode
                </button>
            </form>

            <div class="mt-8">
                <div class="w-full border-t border-white/10 mb-6"></div>
                <p class="text-center text-[10px] text-gray-500 font-bold uppercase tracking-widest">
                    Tidak menerima kode?
                    <a href="#" class="text-yellow-zocco hover:underline decoration-2 underline-offset-4">Kirim
                        Ulang</a>
                </p>
            </div>

            <p class="text-center mt-6 text-[10px] text-gray-500 font-bold uppercase tracking-widest">
                <a href="{{ route('register') }}"
                    class="hover:text-white transition flex items-center justify-center gap-2">
                    <i data-lucide="arrow-left" class="w-3 h-3"></i> Kembali ke Daftar
                </a>
            </p>
        </div>
    </main>

    <script>
        lucide.createIcons();
    </script>
</body>

</html>
