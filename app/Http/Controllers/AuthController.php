<?php

namespace App\Http\Controllers;

use App\Mail\SendOtpMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;

class AuthController extends Controller {

    public function showLogin() {
        return view('login');
    }

    public function login(Request $request) {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt([...$credentials, 'is_active' => true])) {
            $request->session()->regenerate();

            return match (Auth::user()->role) {
                User::ROLE_ADMIN => redirect()->route('DashboardAdmin'),
                User::ROLE_LEADER => redirect()->route('leader.dashboard'),
                User::ROLE_SUPERVISOR => redirect()->route('supervisor.dashboard'),
                User::ROLE_MANAGER => redirect()->route('manager.dashboard'),
                default => redirect()->route('dashboard'),
            };
        }

        return back()->withErrors(['email' => 'Email atau password salah.']);
    }

    public function showRegister() {
        return view('register');
    }

    /**
     * Langkah 1: Validasi & Kirim OTP
     */
    public function register(Request $request) {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|confirmed|min:6',
        ]);

        // Generate 6 Digit Kode Random
        $otp = random_int(100000, 999999);

        // Simpan data pendaftaran sementara di Session
        Session::put('register_data', [
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password), // Hash sekarang agar siap simpan
            'otp' => $otp,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        // Kirim Email (Menggunakan Mail Inline agar simpel)
        $emailSent = false;
        try {
            Mail::to($request->email)->send(new SendOtpMail((string) $otp, 'registration'));
            $emailSent = true;
        } catch (\Exception $e) {
            Log::error('Registration OTP email delivery failed.', [
                'exception' => $e::class,
            ]);
        }

        if ($emailSent) {
            return redirect()->route('register.verify.show')->with('success', 'Kode OTP telah dikirim ke email Anda.');
        }

        Session::forget('register_data');

        return redirect()->route('register')
            ->withErrors(['email' => 'Email verifikasi tidak dapat dikirim saat ini. Silakan coba lagi nanti.']);
    }

    /**
     * Langkah 2: Tampilkan Halaman Input OTP
     */
    public function showVerifyOtp() {
        if (!Session::has('register_data')) {
            return redirect()->route('register');
        }
        return view('verify'); // Pastikan Anda membuat view ini
    }

    /**
     * Langkah 3: Validasi OTP & Simpan User ke DB
     */
    public function verifyOtp(Request $request) {
        $request->validate([
            'otp' => 'required|digits:6'
        ]);

        $sessionData = Session::get('register_data');

        if (!$sessionData) {
            return redirect()->route('register')->withErrors(['email' => 'Sesi berakhir, silakan daftar ulang.']);
        }

        if (($sessionData['expires_at'] ?? 0) <= now()->timestamp) {
            Session::forget('register_data');
            return redirect()->route('register')->withErrors(['email' => 'Kode verifikasi kedaluwarsa. Silakan daftar kembali.']);
        }

        if (hash_equals((string) $sessionData['otp'], (string) $request->otp)) {
            // Jika Cocok, Buat User Permanen
            User::create([
                'name' => $sessionData['name'],
                'email' => $sessionData['email'],
                'password' => $sessionData['password'],
                'role' => User::ROLE_USER,
            ]);

            // Hapus Session
            Session::forget('register_data');

            return redirect()->route('login')->with('success', 'Akun berhasil diverifikasi! Silakan login.');
        }

        return back()->withErrors(['otp' => 'Kode OTP salah atau tidak sesuai.']);
    }

    public function showForgotPassword() {
    return view('forgot-password');
}

public function sendResetOtp(Request $request) {
    $request->validate(['email' => 'required|email|exists:users,email']);

    Session::forget('otp_verified');
    $otp = random_int(100000, 999999);

    // Simpan di session sementara
    Session::put('reset_password_data', [
        'email' => $request->email,
        'otp' => $otp,
        'expires_at' => now()->addMinutes(10)->timestamp,
    ]);

    $emailSent = false;
    try {
        Mail::to($request->email)->send(new SendOtpMail((string) $otp, 'password_reset'));
        $emailSent = true;
    } catch (\Exception $e) {
        Log::error('Password reset OTP email delivery failed.', [
            'exception' => $e::class,
        ]);
    }

    if ($emailSent) {
        return redirect()->route('password.verify.show')->with('success', 'Kode OTP terkirim.');
    }

    Session::forget(['reset_password_data', 'otp_verified']);

    return redirect()->route('password.request')
        ->withErrors(['email' => 'Email verifikasi tidak dapat dikirim saat ini. Silakan coba lagi nanti.']);
}

public function showVerifyResetOtp() {
    if (!Session::has('reset_password_data')) return redirect()->route('password.request');
    return view('verify-reset');
}

public function verifyResetOtp(Request $request) {
    $request->validate(['otp' => 'required|digits:6']);
    $sessionData = Session::get('reset_password_data');

    if (!$sessionData) {
        return redirect()->route('password.request')->withErrors(['email' => 'Sesi verifikasi berakhir. Silakan minta kode baru.']);
    }

    if (($sessionData['expires_at'] ?? 0) <= now()->timestamp) {
        Session::forget(['reset_password_data', 'otp_verified']);
        return redirect()->route('password.request')->withErrors(['email' => 'Kode verifikasi kedaluwarsa. Silakan minta kode baru.']);
    }

    if (hash_equals((string) $sessionData['otp'], (string) $request->otp)) {
        Session::put('otp_verified', true);
        return redirect()->route('password.reset.show');
    }

    return back()->withErrors(['otp' => 'Kode OTP salah.']);
}

public function showResetPassword() {
    $sessionData = Session::get('reset_password_data');
    if (!Session::get('otp_verified') || !$sessionData || ($sessionData['expires_at'] ?? 0) <= now()->timestamp) {
        Session::forget(['reset_password_data', 'otp_verified']);
        return redirect()->route('password.request');
    }

    return view('reset-password');
}

public function resetPassword(Request $request) {
    $request->validate([
        'password' => 'required|confirmed|min:6',
    ]);

    $sessionData = Session::get('reset_password_data');
    if (!Session::get('otp_verified') || !$sessionData || ($sessionData['expires_at'] ?? 0) <= now()->timestamp) {
        Session::forget(['reset_password_data', 'otp_verified']);
        return redirect()->route('password.request')->withErrors(['email' => 'Sesi verifikasi berakhir. Silakan minta kode baru.']);
    }

    $user = User::where('email', $sessionData['email'])->first();
    if (!$user) {
        Session::forget(['reset_password_data', 'otp_verified']);
        return redirect()->route('password.request')->withErrors(['email' => 'Akun tidak ditemukan. Silakan coba kembali.']);
    }

    $user->update([
        'password' => Hash::make($request->password)
    ]);

    Session::forget(['reset_password_data', 'otp_verified']);

    return redirect()->route('login')->with('success', 'Password berhasil diubah!');
}

    public function logout(Request $request) {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function editProfile() {
        $user = Auth::user();
        return view('profile.edit', compact('user'));
    }

    public function updateProfile(Request $request) {
        /** @var \App\Models\User $user */
        $user = Auth::user();

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', 'min:8'],
        ]);

        $currentUser = User::find($user->id);
        $currentUser->name = $request->name;
        $currentUser->email = $request->email;

        if ($request->filled('password')) {
            $currentUser->password = Hash::make($request->password);
        }

        $currentUser->save();

        return back()->with('success', 'Profil berhasil diperbarui!');
    }
}
