<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Menu;
use App\Models\Outlet;
use App\Models\Gallery;
use App\Models\Setting;
use App\Models\CoffeeBean;
use App\Models\BeanCategory;
use App\Models\HeroSetting;
use App\Models\Merchandise;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Services\EmailNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends Controller
{
    public function index()
    {
        $galleries = Gallery::all();
        $outlets = Outlet::orderBy('updated_at', 'desc')->get();
        $beans = CoffeeBean::take(4)->get();
        $merchandises = Merchandise::take(4)->get();
        
        $heroTitle = HeroSetting::where('key', 'hero_title')->first();
        $heroSubtitle = HeroSetting::where('key', 'hero_subtitle')->first();
        $heroBg = HeroSetting::where('key', 'hero_bg')->first();
        
        $slogan = Setting::where('key', 'slogan_utama')->first();
        $deskripsi = Setting::where('key', 'deskripsi_singkat')->first();

        return view('dashboard', compact('galleries', 'slogan', 'deskripsi', 'outlets', 'beans', 'merchandises', 'heroTitle', 'heroSubtitle', 'heroBg'));
    }

    /**
     * Menampilkan Halaman Riwayat & Form Reservasi User
     */
    public function reservasi(Request $request)
    {
        $outlets = Outlet::all();
        $menus = Menu::where('is_available', true)->get();
        $query = Reservation::with(['outlet', 'items.menu']);

        if (Auth::check()) {
            $query->where('user_id', Auth::id());
            $hasReservations = Reservation::where('user_id', Auth::id())->exists();
        } else {
            $query->whereRaw('1 = 0');
            $hasReservations = false;
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $reservations = $query->orderByDesc('created_at')->paginate(10);
        $reservations->appends($request->all());

        return view('user-reservation', compact('outlets', 'reservations', 'menus', 'hasReservations'));
    }

    /**
     * Menyimpan data Reservasi dengan Kalkulasi DP Otomatis
     */
   public function storeReservasi(Request $request, EmailNotificationService $emailNotifications)
{
    // 1. Validasi Input Dasar dengan Pesan Bahasa Indonesia
    $request->validate([
        'outlet_id'        => 'required|exists:outlets,id',
        'reservation_type' => 'required|in:reguler,vip',
        'order_method'     => 'required|in:onsite,list',
        'reservation_date' => 'required|date|after_or_equal:today',
        'reservation_time' => 'required',
        'guests'           => 'required|integer|min:1',
        'customer_name'    => 'required|string|max:255',
        'phone_number'     => 'required|string|max:30',
        'customer_email'   => [Auth::check() ? 'nullable' : 'required', 'email', 'max:255'],
        'payment_proof'    => 'required|image|mimes:jpeg,png,jpg|max:2048',
        'duration'         => 'required_if:reservation_type,vip|nullable|integer',
        'note'             => 'nullable|string|max:500',
        'cart_data'        => 'nullable|string', 
        'area'             => 'required_if:reservation_type,reguler|nullable|in:indoor,outdoor',
    ], [
        // Custom Messages Bahasa Indonesia
        'outlet_id.required'        => 'Silakan pilih lokasi outlet terlebih dahulu.',
        'reservation_date.required' => 'Tanggal reservasi wajib diisi.',
        'reservation_date.after_or_equal' => 'Tanggal reservasi tidak boleh hari kemarin.',
        'reservation_time.required' => 'Jam kedatangan wajib dipilih.',
        'guests.required'           => 'Jumlah tamu wajib diisi.',
        'guests.min'                => 'Jumlah tamu minimal 1 orang.',
        'phone_number.required'     => 'Nomor telepon wajib diisi.',
        'customer_name.required'   => 'Nama pemesan wajib diisi.',
        'customer_email.required' => 'Email diperlukan agar konfirmasi reservasi dapat dikirim.',
        'payment_proof.required'    => 'Silakan unggah bukti transfer pembayaran DP.',
        'payment_proof.image'       => 'File bukti pembayaran harus berupa gambar.',
        'payment_proof.max'         => 'Ukuran gambar maksimal adalah 2MB.',
        'area.required_if'          => 'Silakan pilih area tempat duduk (Indoor/Outdoor).',
    ]);

    $outlet = Outlet::findOrFail($request->outlet_id);
    if ($request->reservation_type === 'vip' && !$outlet->supportsVipRoom()) {
        return redirect()->back()->withInput()->with(
            'error',
            'VIP Room hanya tersedia di Zocco Elpico dan Zocco Heritage. Silakan pilih salah satu outlet tersebut.'
        );
    }

    // 2. Logika Validasi Waktu (H-2 Jam & Waktu Lampau)
    $reservationDateTime = Carbon::parse($request->reservation_date . ' ' . $request->reservation_time);
    $now = Carbon::now();

    // Cek jika jam sudah lewat
    if ($reservationDateTime->isPast()) {
        return redirect()->back()->withInput()->with('error', 'Waktu yang Anda pilih sudah terlewat. Silakan pilih jam lain.');
    }

    // Cek minimal reservasi 2 jam sebelum kedatangan (khusus hari yang sama)
    if ($reservationDateTime->isToday()) {
        if ($reservationDateTime->diffInMinutes($now) < 120) {
            return redirect()->back()->withInput()->with('error', 'Untuk reservasi hari ini, mohon lakukan pemesanan minimal 2 jam sebelum waktu kedatangan.');
        }
    }

    // 3. Logika S&K Berdasarkan Tipe (Reguler/VIP)
    $resDate = Carbon::parse($request->reservation_date);
    $daysDifference = $now->startOfDay()->diffInDays($resDate->startOfDay(), false);
    
    if ($request->reservation_type === 'reguler') {
        if ($request->guests < 4) {
            return redirect()->back()->withInput()->with('error', 'Mohon maaf, reservasi reguler minimal untuk 4 orang.');
        }
        // Jika ingin mengaktifkan aturan H-1 Reguler:
        // if ($daysDifference < 1) {
        //     return redirect()->back()->withInput()->with('error', 'Reservasi reguler maksimal dilakukan H-1 (sehari sebelum).');
        // }
    }

    if ($request->reservation_type === 'vip' && $daysDifference < 2) {
        return redirect()->back()->withInput()->with('error', 'Reservasi VIP Room harus dilakukan minimal H-2 (dua hari sebelum).');
    }

    // 4. Kalkulasi DP Otomatis
    $guests = (int) $request->guests;
    $totalMinDP = 0;
    if ($guests >= 4 && $guests <= 15) $totalMinDP = $guests * 50000;
    else if ($guests >= 16 && $guests <= 30) $totalMinDP = $guests * 100000;
    else if ($guests >= 31) $totalMinDP = $guests * 200000;

    // 5. Handle Upload Bukti Transfer
    $paymentPath = null;
    if ($request->hasFile('payment_proof')) {
        $paymentPath = $request->file('payment_proof')->store('payments', 'public');
    }

    // 6. Simpan Data Reservasi
    $reservation = Reservation::create([
        'user_id'          => Auth::id(),
        'outlet_id'        => $request->outlet_id,
        'reservation_type' => $request->reservation_type,
        'order_method'     => $request->order_method,
        'customer_name'    => $request->customer_name,
        'phone_number'     => $request->phone_number,
        'customer_email'   => $request->customer_email ?: Auth::user()?->email,
        'reservation_date' => $request->reservation_date,
        'reservation_time' => $request->reservation_time,
        'guests'           => $guests,
        'dp'               => $totalMinDP,
        'duration'         => $request->duration,
        'area'             => $request->reservation_type === 'vip' ? 'vip' : $request->area,
        'note'             => $request->note,
        'status'           => 'pending',
        'payment_proof'    => $paymentPath,
        'payment_status'   => 'pending',
    ]);

    // 7. Simpan Item Menu (Pre-order)
    if ($request->order_method === 'list' && $request->cart_data) {
        $cartData = json_decode($request->cart_data, true);
        if (is_array($cartData)) {
            foreach ($cartData as $item) {
                ReservationItem::create([
                    'reservation_id' => $reservation->id,
                    'menu_id'        => $item['id'],
                    'quantity'       => $item['qty'],
                    'price_at_order' => $item['price'],
                    'options'        => $item['opt'] ?? null,
                    'note'           => $item['note'] ?? null,
                ]);
            }
        }
    }

    // 8. Notifikasi Email
    $customerEmailSent = $emailNotifications->sendReservationNotification($reservation, 'created', 'user');
    $outletEmailSent = $emailNotifications->sendReservationNotification($reservation, 'created', 'admin');

    $response = redirect()->back()->with('success', 'Reservasi Anda berhasil dibuat! Mohon tunggu konfirmasi dari admin kami.');
    if (! $customerEmailSent || ! $outletEmailSent) {
        $response->with('email_warning', 'Reservasi tersimpan, tetapi sebagian notifikasi email tidak terkirim. Silakan hubungi outlet jika perlu konfirmasi.');
    }

    return $response;
}

    /**
     * Memperbarui status reservasi (Fitur Cancel oleh User)
     */
    /**
     * Batalkan reservasi pending dan pertahankan riwayatnya.
     */
    public function destroyReservasi($id, EmailNotificationService $emailNotifications)
    {
        $res = Reservation::where('id', $id)
                ->where('user_id', Auth::id())
                ->firstOrFail();

        if ($res->status !== 'pending') {
            return redirect()->back()->with('error', 'Reservasi tidak dapat dibatalkan pada status ini.');
        }

        $res->update(['status' => 'cancelled']);
        $emailSent = $emailNotifications->sendReservationNotification($res, 'cancelled', 'admin');
        $response = redirect()->back()->with('success', 'Reservasi Anda telah dibatalkan.');
        if (! $emailSent) {
            $response->with('email_warning', 'Reservasi dibatalkan, tetapi email pemberitahuan ke outlet gagal dikirim.');
        }

        return $response;
    }

    public function allProducts()
    {
        $beans = CoffeeBean::all();
        $beanCategories = BeanCategory::query()->withCount('beans')->orderBy('name')->get();
        $merchandises = Merchandise::all()->unique('name');
        return view('detail-beansmer', compact('beans', 'beanCategories', 'merchandises'));
    }
}