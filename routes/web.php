<?php

use App\Http\Controllers;
use App\Http\Controllers\AdminBeansmerController;
use App\Http\Controllers\AdminCategoryController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminManajemenDashboardController;
use App\Http\Controllers\AdminMenuController;
use App\Http\Controllers\AdminOutletController;
use App\Http\Controllers\AdminPesananController;
use App\Http\Controllers\AdminReservasiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DetailOutletController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OperationsProductController;
use App\Http\Controllers\OperationsDashboardController;
use App\Http\Controllers\ManagerOrderController;
use App\Http\Controllers\HrOperationsController;
use App\Http\Controllers\SupervisorMenuController;
use App\Services\RajaOngkirService;
use App\Models\Category;
use App\Models\Menu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Route;

// --- PUBLIC ROUTES ---
Route::get('DetailMenuMadbaker', [DashboardController::class, 'detailmenu2'])->name('DetailMenuMadbaker');
Route::get('DetailMenuHeritage', [DashboardController::class, 'detailmenu3'])->name('DetailMenuHeritage');
Route::get('/outlet/{id}', [DetailOutletController::class, 'detailoulet'])->name('outlet.detail');
Route::get('/outlet/{id}/full-menu', [DetailOutletController::class, 'DetailMenu'])->name('DetailMenu');
Route::get('/products', [DashboardController::class, 'allProducts'])->name('products');
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/', [DashboardController::class, 'index'])->name('home');

Route::get('/reservasi', [DashboardController::class, 'reservasi'])->name('user.reservation');
Route::post('/reservasi', [DashboardController::class, 'storeReservasi'])
    ->middleware('throttle:5,1')
    ->name('user.reservation.store');

Route::get('/get-categories/{outlet_id}', function ($outlet_id) {
    $categories = Category::where('outlet_id', $outlet_id)->get(['id', 'name']);
    return Response::json($categories);
});

Route::get('/api/menus', function (Request $request) {
    $outletId = $request->query('outlet_id');
    if (!$outletId) return Response::json([]);
    $menus = Menu::where('outlet_id', $outletId)->where('is_available', 1)->get();
    return Response::json($menus);
});

Route::post('/midtrans/notification', [\App\Http\Controllers\MidtransNotificationController::class, 'handle'])
    ->name('midtrans.notification');

// --- GUEST ONLY (Hanya untuk yang BELUM login) ---
Route::middleware('guest')->group(function () {

    // Login dengan Throttle (10 kali percobaan per menit)
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,2')
        ->name('login.post');

    // Registrasi dengan Throttle
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:10,2')
        ->name('register.post');

    // Verifikasi OTP Registrasi dengan Throttle
    Route::get('/register/verify', [AuthController::class, 'showVerifyOtp'])->name('register.verify.show');
    Route::post('/register/verify', [AuthController::class, 'verifyOtp'])
        ->middleware('throttle:10,2')
        ->name('register.verify.post');

    // Lupa Password Flow dengan Throttle
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetOtp'])
        ->middleware('throttle:10,2')
        ->name('password.email');

    Route::get('/verify-reset-password', [AuthController::class, 'showVerifyResetOtp'])->name('password.verify.show');
    Route::post('/verify-reset-password', [AuthController::class, 'verifyResetOtp'])
        ->middleware('throttle:10,2')
        ->name('password.verify.post');

    Route::get('/reset-password', [AuthController::class, 'showResetPassword'])->name('password.reset.show');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:10,2')
        ->name('password.update');
});

// --- AUTH REQUIRED (Hanya untuk yang SUDAH login) ---
Route::middleware('auth')->group(function () {
    Route::get('/leader/dashboard', OperationsDashboardController::class)
        ->middleware('role:leader')
        ->name('leader.dashboard');
    Route::get('/supervisor/dashboard', OperationsDashboardController::class)
        ->middleware('role:supervisor')
        ->name('supervisor.dashboard');
    Route::get('/supervisor/menus', [SupervisorMenuController::class, 'index'])
        ->middleware('role:supervisor')
        ->name('supervisor.menus');
    Route::post('/supervisor/menus', [SupervisorMenuController::class, 'store'])
        ->middleware('role:supervisor')
        ->name('supervisor.menus.store');
    Route::put('/supervisor/menus/{menu}', [SupervisorMenuController::class, 'update'])
        ->middleware('role:supervisor')
        ->name('supervisor.menus.update');
    Route::delete('/supervisor/menus/{menu}', [SupervisorMenuController::class, 'destroy'])
        ->middleware('role:supervisor')
        ->name('supervisor.menus.destroy');
    Route::middleware('role:manager')->prefix('/operations/beans')->name('operations.beans.')->group(function () {
        Route::get('/', [OperationsProductController::class, 'index'])->name('index');
        Route::post('/', [AdminBeansmerController::class, 'storeBean'])->name('store');
        Route::put('/{id}', [AdminBeansmerController::class, 'updateBean'])->name('update');
        Route::delete('/{id}', [AdminBeansmerController::class, 'destroyBean'])->name('destroy');
    });
    Route::middleware('role:manager')->prefix('/operations/beans/categories')->name('operations.beans.categories.')->group(function () {
        Route::post('/', [OperationsProductController::class, 'storeBeanCategory'])->name('store');
        Route::put('/{id}', [OperationsProductController::class, 'updateBeanCategory'])->name('update');
        Route::delete('/{id}', [OperationsProductController::class, 'destroyBeanCategory'])->name('destroy');
    });
    Route::middleware('role:manager')->prefix('/operations/merchandise')->name('operations.merchandise.')->group(function () {
        Route::post('/', [OperationsProductController::class, 'storeMerchandise'])->name('store');
        Route::put('/{id}', [OperationsProductController::class, 'updateMerchandise'])->name('update');
        Route::delete('/{id}', [OperationsProductController::class, 'destroyMerchandise'])->name('destroy');
    });
    Route::get('/manager/dashboard', OperationsDashboardController::class)
        ->middleware('role:manager')
        ->name('manager.dashboard');
    Route::middleware('role:manager')->prefix('/manager/orders')->name('manager.orders.')->group(function () {
        Route::get('/', [ManagerOrderController::class, 'index'])->name('index');
        Route::put('/{order}/tracking', [ManagerOrderController::class, 'updateTracking'])->name('tracking');
        Route::post('/{order}/status', [ManagerOrderController::class, 'updateStatus'])->name('status');
    });

    Route::prefix('operations')->name('hr.operations.')->middleware('role:user,leader,supervisor,manager,admin')->group(function () {
        Route::get('/payroll/{id}/export', [HrOperationsController::class, 'exportPayroll'])->name('payroll.export');
        Route::get('/attendance/export', [HrOperationsController::class, 'exportAttendance'])->name('attendance.export');
        Route::get('/spv-schedules/export', [HrOperationsController::class, 'exportSpvSchedules'])->name('spv-schedules.export');
        Route::get('/schedules/export', [HrOperationsController::class, 'exportSchedules'])->name('schedules.export');
        Route::post('/attendance/preview', [HrOperationsController::class, 'previewAttendance'])->name('attendance.preview');
        Route::get('/{module}', [HrOperationsController::class, 'index'])->name('index');
        Route::post('/{module}', [HrOperationsController::class, 'store'])->name('store');
        Route::post('/{module}/{id}/action', [HrOperationsController::class, 'action'])->name('action');
    });

    Route::middleware('role:user,admin')->group(function () {
        Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
        Route::post('/keranjang/tambah', [CartController::class, 'add'])->name('cart.add');
        Route::patch('/keranjang/{cartItem}', [CartController::class, 'update'])->name('cart.update');
        Route::delete('/keranjang/{cartItem}', [CartController::class, 'remove'])->name('cart.remove');

        Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
        Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

        Route::get('/pesanan', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/pesanan/{order:public_id}/status', [OrderController::class, 'status'])->name('orders.status');
        Route::post('/pesanan/{order:public_id}/tracking/refresh', [OrderController::class, 'refreshTracking'])
            ->middleware('throttle:5,1')
            ->name('orders.tracking.refresh');
        Route::get('/pesanan/{order:public_id}', [OrderController::class, 'show'])->name('orders.show');
    });

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::middleware('role:user,admin')->group(function () {
        Route::get('/profile', [AuthController::class, 'editProfile'])->name('profile.edit');
        Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile.update');
    });

    // --- KHUSUS ROLE ADMIN ---
    Route::middleware('role:admin')->group(function () {
        Route::get('dashboardadmin', [AdminDashboardController::class, 'dashboardadmin'])->name('DashboardAdmin');
        Route::get('/admin/reservations/{id}/details', [AdminMenuController::class, 'getDetails'])->name('admin.reservations.details');

        Route::prefix('admin')->group(function () {
            Route::get('/dashboard-management', [AdminManajemenDashboardController::class, 'managedashboard'])->name('ManajemenDashboard');
        Route::post('/hero/update', [AdminManajemenDashboardController::class, 'updateHero'])->name('hero.update');
            Route::post('/foto-store', [AdminManajemenDashboardController::class, 'storeFoto'])->name('admin.foto.store');
            Route::delete('/foto-delete/{id}', [AdminManajemenDashboardController::class, 'destroyFoto'])->name('admin.foto.delete');
            Route::post('/text-update', [AdminManajemenDashboardController::class, 'updateText'])->name('admin.text.update');
        });

        Route::get('Manajemenoutlet', [AdminOutletController::class, 'manageoutlet'])->name('Manajemenoutlet');
        Route::post('Manajemenoutlet', [AdminOutletController::class, 'store'])->name('Manajemenoutlet.store');
        Route::put('Manajemenoutlet/{outlet}', [AdminOutletController::class, 'update'])->name('Manajemenoutlet.update');
        Route::delete('Manajemenoutlet/{outlet}', [AdminOutletController::class, 'destroy'])->name('Manajemenoutlet.destroy');

        Route::get('manajemenkategori', [AdminCategoryController::class, 'index'])->name('ManajemenKategori');
        Route::post('manajemenkategori', [AdminCategoryController::class, 'store'])->name('ManajemenKategori.store');
        Route::put('manajemenkategori/{id}', [AdminCategoryController::class, 'update'])->name('ManajemenKategori.update');
        Route::delete('manajemenkategori/{id}', [AdminCategoryController::class, 'destroy'])->name('ManajemenKategori.destroy');

        Route::get('manajemenmenu', [AdminMenuController::class, 'manajemenmenu'])->name('ManajemenMenu');
        Route::post('manajemenmenu', [AdminMenuController::class, 'store'])->name('ManajemenMenu.store');
        Route::put('manajemenmenu/{id}', [AdminMenuController::class, 'update'])->name('ManajemenMenu.update');
        Route::delete('manajemenmenu/{id}', [AdminMenuController::class, 'destroy'])->name('ManajemenMenu.destroy');

        Route::get('ManajemenBeanmer', [AdminBeansmerController::class, 'managebeanmer'])->name('ManajemenBeanmer');
        Route::post('beans/store', [AdminBeansmerController::class, 'storeBean'])->name('beans.store');
        Route::put('beans/update/{id}', [AdminBeansmerController::class, 'updateBean'])->name('beans.update');
        Route::delete('beans/destroy/{id}', [AdminBeansmerController::class, 'destroyBean'])->name('beans.destroy');
        Route::post('merch/store', [AdminBeansmerController::class, 'storeMerch'])->name('merch.store');
        Route::put('merch/update/{id}', [AdminBeansmerController::class, 'updateMerch'])->name('merch.update');
        Route::delete('merch/destroy/{id}', [AdminBeansmerController::class, 'destroyMerch'])->name('merch.destroy');

        Route::get('reservation', [AdminReservasiController::class, 'reservation'])->name('Reservation');
        Route::put('/admin/reservation/payment/{id}', [AdminReservasiController::class, 'updatePaymentStatus'])->name('Reservation.updatePayment');
        Route::prefix('admin/reservation')->group(function () {
            Route::post('/store', [AdminReservasiController::class, 'store'])->name('Reservation.store');
            Route::put('/update-status/{id}', [AdminReservasiController::class, 'updateStatus'])->name('Reservation.updateStatus');
            Route::delete('/destroy/{id}', [AdminReservasiController::class, 'destroy'])->name('Reservation.destroy');
        });
        Route::get('manajemenpesanan', [AdminPesananController::class, 'manajemenpesanan'])->name('ManajemenPesanan');
    });

    // --- KHUSUS ROLE USER ---
    Route::middleware('role:user')->group(function () {
        Route::delete('/reservasi/{id}', [DashboardController::class, 'destroyReservasi'])->name('user.reservation.destroy');
    });

    // --- SHIPPING API (RajaOngkir) ---
    Route::middleware('role:user,admin')->group(function () {
        Route::get('/api/shipping/provinces', function (RajaOngkirService $rajaOngkir) {
            return response()->json($rajaOngkir->getProvinces());
        })->name('shipping.provinces');

        Route::get('/api/shipping/cities', function (Request $request, RajaOngkirService $rajaOngkir) {
            $provinceId = (int) $request->query('province_id', 0);
            return response()->json($rajaOngkir->getCities($provinceId));
        })->name('shipping.cities');

        Route::get('/api/shipping/districts', function (Request $request, RajaOngkirService $rajaOngkir) {
            $cityId = (int) ($request->query('city_id', 0) ?: $request->query('cityId', 0));
            return response()->json($rajaOngkir->getDistricts($cityId));
        })->name('shipping.districts');

        Route::get('/api/shipping/destinations', function (Request $request, RajaOngkirService $rajaOngkir) {
            $validated = $request->validate([
                'search' => 'required|string|min:3|max:100',
            ]);

            if (empty(config('services.rajaongkir.api_key'))) {
                return response()->json([
                    'message' => 'API key RajaOngkir Komerce belum dikonfigurasi.',
                ], 503);
            }

            $destinations = $rajaOngkir->searchDestinations($validated['search']);
            if ($destinations === []) {
                return response()->json([
                    'message' => 'Lokasi tidak ditemukan atau API RajaOngkir menolak permintaan. Periksa API key Komerce.',
                ], 503);
            }

            return response()->json($destinations);
        })->name('shipping.destinations');

        Route::post('/api/shipping/cost', function (Request $request, RajaOngkirService $rajaOngkir) {
            $validated = $request->validate([
                'destination_city_id' => 'required|integer|min:1',
                'weight' => 'required|integer|min:1|max:30000',
                'courier' => 'required|in:jne,tiki,pos,jnt',
            ]);
            $originCityId = (int) config('services.rajaongkir.origin_city_id', 0);
            if ($originCityId <= 0) {
                return response()->json([
                    'message' => 'ID lokasi asal RajaOngkir Komerce belum dikonfigurasi.',
                ], 503);
            }

            $destinationCityId = (int) $validated['destination_city_id'];
            $weight = (int) $validated['weight'];
            $courier = $validated['courier'];

            $options = $rajaOngkir->getAvailableCosts($originCityId, $destinationCityId, $weight, $courier);
            if (empty($options)) {
                return response()->json([
                    'message' => 'Tarif real-time tidak tersedia. Pastikan API key dan ID lokasi asal berasal dari dashboard RajaOngkir Komerce, lalu periksa kurir di akun Anda.',
                ], 503);
            }
            return response()->json($options);
        })->name('shipping.cost');
    });
});
