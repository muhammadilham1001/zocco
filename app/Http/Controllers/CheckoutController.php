<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\EmailNotificationService;
use App\Services\MidtransService;
use App\Services\RajaOngkirService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    // Rekening tujuan untuk opsi transfer manual (fallback jika belum pakai Midtrans)
    private array $bankAccount = [
        'name' => 'Bank Central Asia (BCA)',
        'number' => '1234567890',
        'holder' => 'PT Zocco Coffee Indonesia',
    ];

    // Perkiraan berat per unit produk (gram) untuk hitung ongkir otomatis.
    // Sesuaikan / tambahkan kolom `weight_gram` di tabel produk untuk akurasi lebih baik.
    private array $weightPerUnit = [
        'bean' => 250,
        'merch' => 500,
    ];

    public function __construct(protected RajaOngkirService $rajaOngkir, protected MidtransService $midtrans) {}

    public function index()
    {
        $cartItems = CartItem::where('user_id', Auth::id())->get();

        abort_if($cartItems->isEmpty(), 404, 'Keranjang Anda kosong.');

        $items = $cartItems->map(function (CartItem $item) {
            $product = $item->product();

            return (object) [
                'id' => $item->id,
                'product_type' => $item->product_type,
                'name' => $product->name ?? '-',
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'subtotal' => $item->subtotal,
            ];
        });

        $subtotal = $items->sum('subtotal');

        $totalWeightGram = $cartItems->sum(
            fn (CartItem $item) => ($this->weightPerUnit[$item->product_type] ?? 500) * $item->quantity
        );

        $bankAccount = $this->bankAccount;

        // Midtrans: hanya aktif jika CLIENT KEY terisi di .env
        $midtransClientKey = config('services.midtrans.client_key');
        $midtransServerKey = config('services.midtrans.server_key');
        $midtransEnabled = ! empty($midtransClientKey) && ! empty($midtransServerKey);
        $midtransIsProduction = (bool) config('services.midtrans.is_production');

        return view('checkout', compact(
            'items', 'subtotal', 'totalWeightGram', 'bankAccount',
            'midtransEnabled', 'midtransClientKey', 'midtransIsProduction'
        ));
    }

    public function store(Request $request, EmailNotificationService $emailNotifications)
    {
        $fulfillmentMethod = (string) $request->input('fulfillment_method', 'courier');
        $isCourier = $fulfillmentMethod === 'courier';
        $isPickup = $fulfillmentMethod === 'pickup';
        $isOjol = $fulfillmentMethod === 'ojol';

        $validated = $request->validate([
            'fulfillment_method' => 'required|in:pickup,courier,ojol',
            'recipient_name' => 'required|string|max:255',
            'recipient_phone' => 'required|string|max:30',
            'shipping_address' => [Rule::requiredIf(! $isPickup), 'nullable', 'string', 'max:2000'],
            'destination_city_id' => [Rule::requiredIf($isCourier), 'nullable', 'integer', 'min:1'],
            'destination_city_name' => [Rule::requiredIf($isCourier), 'nullable', 'string', 'max:255'],
            'courier' => [Rule::requiredIf($isCourier), 'nullable', 'in:jne,tiki,pos,jnt'],
            'courier_service' => [Rule::requiredIf($isCourier), 'nullable', 'string', 'max:20'],
            'payment_method' => [
                Rule::requiredIf(! $isOjol),
                'nullable',
                Rule::in($isOjol ? ['whatsapp_confirmation'] : ['midtrans_auto', 'manual_transfer']),
            ],
            'payment_proof' => 'required_if:payment_method,manual_transfer|nullable|image|mimes:jpg,jpeg,png|max:2048',
            'notes' => 'nullable|string',
        ], [
            'payment_proof.required_if' => 'Bukti transfer wajib diunggah untuk metode transfer manual.',
        ]);

        $destination = null;
        $shippingOption = null;
        if ($isCourier) {
            $destination = collect($this->rajaOngkir->searchDestinations($validated['destination_city_name']))
                ->firstWhere('id', (int) $validated['destination_city_id']);
            if (! $destination) {
                $message = 'Lokasi tujuan tidak valid. Silakan cari dan pilih lokasi kembali.';

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => $message,
                        'errors' => ['destination_city_id' => [$message]],
                    ], 422);
                }

                throw ValidationException::withMessages([
                    'destination_city_id' => $message,
                ]);
            }
        }

        $cartItems = CartItem::where('user_id', Auth::id())->get();
        abort_if($cartItems->isEmpty(), 404, 'Keranjang Anda kosong.');

        if ($isCourier) {
            $totalWeightGram = $cartItems->sum(
                fn (CartItem $item) => ($this->weightPerUnit[$item->product_type] ?? 500) * $item->quantity
            );
            $shippingOption = $this->rajaOngkir->findCost(
                (int) config('services.rajaongkir.origin_city_id'),
                (int) $validated['destination_city_id'],
                $totalWeightGram,
                $validated['courier'],
                $validated['courier_service']
            );

            abort_if(! $shippingOption, 422, 'Tarif real-time tidak tersedia. Periksa konfigurasi RajaOngkir atau pilih kurir/layanan lain.');
        }

        $paymentMethod = $isOjol ? 'whatsapp_confirmation' : $validated['payment_method'];
        $isAutoPayment = $paymentMethod === 'midtrans_auto';
        abort_if(
            $isAutoPayment && ! $this->midtrans->isReady(),
            503,
            'Pembayaran otomatis belum tersedia. Silakan pilih transfer manual atau hubungi admin.'
        );

        $order = DB::transaction(function () use (
            $request,
            $validated,
            $cartItems,
            $shippingOption,
            $isAutoPayment,
            $isPickup,
            $isOjol,
            $paymentMethod,
            $destination,
        ) {
            $subtotal = $cartItems->sum(fn (CartItem $i) => $i->subtotal);
            $shippingCost = (float) ($shippingOption['cost'] ?? 0);
            $total = $subtotal + $shippingCost;

            $proofPath = $paymentMethod === 'manual_transfer' && $request->hasFile('payment_proof')
                ? $request->file('payment_proof')->store('payment_proofs', 'public')
                : null;
            $shippingAddress = $isPickup
                ? 'Ambil di Zocco Coffee Sulfat'
                : $validated['shipping_address'];
            $shippingCity = $destination['city_name'] ?? ($isPickup ? 'Sulfat' : 'Dalam kota');
            $shippingProvince = $destination['province_name'] ?? ($isPickup ? 'Sulfat' : 'Dalam kota');
            $shippingAreaName = match (true) {
                $isPickup => 'Pickup di Zocco Coffee Sulfat',
                $isOjol => 'Ojol dalam kota — ongkir dikonfirmasi admin',
                default => $destination['label'],
            };

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => Auth::id(),
                'recipient_name' => $validated['recipient_name'],
                'recipient_phone' => $validated['recipient_phone'],
                'fulfillment_method' => $validated['fulfillment_method'],
                'shipping_address' => $shippingAddress,
                'shipping_city' => $shippingCity,
                'shipping_district' => $destination['district_name'] ?? null,
                'shipping_subdistrict' => $destination['subdistrict_name'] ?? null,
                'shipping_village' => $destination['subdistrict_name'] ?? null,
                'shipping_province' => $shippingProvince,
                'shipping_postal_code' => $destination['zip_code'] ?? null,
                'destination_city_id' => $destination['id'] ?? null,
                'destination_city_name' => $destination['label'] ?? null,
                'destination_district_id' => null,
                'destination_subdistrict_id' => null,
                'shipping_area_name' => $shippingAreaName,
                'courier' => $shippingOption['courier'] ?? null,
                'courier_service' => $shippingOption['service'] ?? null,
                'shipping_cost' => $shippingCost,
                'subtotal' => $subtotal,
                'total' => $total,
                'payment_method' => $paymentMethod,
                'is_auto_payment' => $isAutoPayment,
                'bank_destination_name' => $paymentMethod === 'manual_transfer' ? $this->bankAccount['name'] : null,
                'bank_destination_number' => $paymentMethod === 'manual_transfer' ? $this->bankAccount['number'] : null,
                'bank_destination_holder' => $paymentMethod === 'manual_transfer' ? $this->bankAccount['holder'] : null,
                'payment_proof' => $proofPath,
                'status' => $isAutoPayment ? 'pending_payment' : 'waiting_confirmation',
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($cartItems as $item) {
                $product = $item->product();
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_type' => $item->product_type,
                    'product_id' => $item->product_id,
                    'product_name' => $product->name ?? 'Produk',
                    'product_image' => $product->image_url ?? null,
                    'price' => $item->unit_price,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                ]);
            }

            if (! $isAutoPayment) {
                CartItem::where('user_id', Auth::id())->delete();
            }

            return $order;
        });

        if ($isAutoPayment) {
            $order->load('items');
            $snapToken = $this->midtrans->createSnapToken($order);
            if (! $snapToken) {
                $order->update(['status' => 'cancelled']);

                return response()->json([
                    'message' => 'Pesanan belum dapat dibayar karena Midtrans tidak merespons. Keranjang Anda tetap tersimpan; silakan coba lagi nanti.',
                ], 502);
            }

            $order->update(['snap_token' => $snapToken]);
            CartItem::where('user_id', Auth::id())->delete();
        }

        $order->loadMissing('items');
        $containsProducts = $order->items->contains(
            fn ($item) => in_array($item->product_type, ['bean', 'merch'], true)
        );
        $emailSent = $emailNotifications->sendNewOrderNotifications($order);
        $orderPageUrl = route('orders.show', $order);
        $whatsappRedirectUrl = $containsProducts
            ? $orderPageUrl.'?open_whatsapp=1'
            : $orderPageUrl;

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'snap_token' => $order->snap_token,
                'redirect_url' => $orderPageUrl,
                'whatsapp_redirect_url' => $whatsappRedirectUrl,
                'email_warning' => ! $emailSent,
                'message' => $paymentMethod === 'whatsapp_confirmation'
                    ? 'Pesanan tercatat. Silakan kirim detail pesanan ke admin lewat WhatsApp untuk konfirmasi ongkir ojol dan pembayaran.'
                    : ($isAutoPayment
                        ? 'Pesanan dibuat! Silakan selesaikan pembayaran.'
                        : 'Pesanan berhasil dibuat!'),
            ]);
        }

        $response = redirect()->to($whatsappRedirectUrl)
            ->with('success', $paymentMethod === 'whatsapp_confirmation'
                ? 'Pesanan tercatat. Silakan kirim detail pesanan ke admin lewat WhatsApp untuk konfirmasi ongkir ojol dan pembayaran.'
                : ($isAutoPayment
                    ? 'Pesanan dibuat! Silakan selesaikan pembayaran di bawah ini.'
                    : 'Pesanan berhasil dibuat! Silakan tunggu konfirmasi pembayaran dari admin.'));
        if (! $emailSent) {
            $response->with('email_warning', 'Pesanan tersimpan, tetapi sebagian notifikasi email tidak terkirim.');
        }

        return $response;
    }
}
