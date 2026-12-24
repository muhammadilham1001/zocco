<?php

namespace App\Http\Controllers;

use App\Exceptions\TrackingProviderException;
use App\Models\Order;
use App\Services\Tracking17TrackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{
    public function index()
    {
        $orders = Order::where('user_id', Auth::id())->latest()->paginate(10);
        return view('index', compact('orders'));
    }

    public function show(Order $order, Tracking17TrackService $tracking)
    {
        abort_if($order->user_id !== Auth::id(), 404);
        $order->load('items');
        $trackingProviderEnabled = $tracking->isConfigured();
        $midtransClientKey = config('services.midtrans.client_key');
        $midtransIsProduction = (bool) config('services.midtrans.is_production');
        $adminWhatsapp = preg_replace('/\D+/', '', (string) config('services.whatsapp.admin_phone')) ?? '';
        if (str_starts_with($adminWhatsapp, '0')) {
            $adminWhatsapp = '62'.substr($adminWhatsapp, 1);
        }
        $adminWhatsappConfigured = preg_match('/^62\d{8,13}$/', $adminWhatsapp) === 1;
        $containsProducts = $order->items->contains(
            fn ($item) => in_array($item->product_type, ['bean', 'merch'], true)
        );
        $canPrintReceipt = $order->paid_at !== null
            || in_array($order->status, ['paid', 'processing', 'shipped', 'completed'], true);
        $receiptPaymentMethod = match ($order->payment_method) {
            'manual_transfer' => 'Transfer manual',
            'whatsapp_confirmation' => 'Konfirmasi melalui WhatsApp',
            default => $order->paymentTypeLabel(),
        };

        $fulfillment = match ($order->fulfillment_method) {
            'pickup' => 'Pickup di Zocco Coffee Sulfat',
            'ojol' => 'Ojol dalam kota; ongkir dikonfirmasi admin',
            default => 'Kurir '.$order->courier.' - '.$order->courier_service,
        };
        $shipping = $order->fulfillment_method === 'ojol'
            ? 'Dikonfirmasi admin'
            : 'Rp '.number_format((float) $order->shipping_cost, 0, ',', '.');
        $itemsMessage = $order->items
            ->map(fn ($item) => "- {$item->product_name} x{$item->quantity}: Rp ".number_format((float) $item->subtotal, 0, ',', '.'))
            ->implode("\n");
        $whatsappMessage = implode("\n", [
            'Halo Admin Zocco, saya ingin konfirmasi pesanan:',
            'No. pesanan: '.$order->order_number,
            'Nama: '.$order->recipient_name,
            'WhatsApp pembeli: '.$order->recipient_phone,
            'Pilihan: '.$fulfillment,
            'Alamat: '.$order->shipping_address,
            'Item:',
            $itemsMessage,
            'Subtotal: Rp '.number_format((float) $order->subtotal, 0, ',', '.'),
            'Ongkir: '.$shipping,
            ($order->fulfillment_method === 'ojol' ? 'Total sementara: ' : 'Total: ')
                .'Rp '.number_format((float) $order->total, 0, ',', '.'),
        ]);

        return view('show', compact(
            'order',
            'midtransClientKey',
            'midtransIsProduction',
            'adminWhatsapp',
            'adminWhatsappConfigured',
            'containsProducts',
            'canPrintReceipt',
            'receiptPaymentMethod',
            'whatsappMessage',
            'trackingProviderEnabled',
        ));
    }

    public function refreshTracking(Order $order, Tracking17TrackService $tracking): RedirectResponse
    {
        abort_if($order->user_id !== Auth::id(), 404);
        abort_if(
            $order->fulfillment_method !== 'courier' || blank($order->tracking_number),
            404,
        );

        try {
            if (! $order->tracking_registered_at) {
                $tracking->register($order);
            }

            $trackingData = $tracking->fetch($order);
            $order->update([
                'tracking_data' => $trackingData,
                'tracking_synced_at' => now(),
            ]);
        } catch (TrackingProviderException $exception) {
            Log::warning('Gagal memperbarui status resi dari 17TRACK.', [
                'order_id' => $order->getKey(),
                'message' => $exception->getMessage(),
            ]);

            return back()->with('tracking_warning', $exception->getMessage());
        }

        return back()->with('success', 'Status pelacakan berhasil diperbarui.');
    }

    public function status(Order $order)
    {
        abort_if($order->user_id !== Auth::id(), 404);

        return response()->json([
            'status' => $order->status,
            'status_label' => $order->statusLabel(),
        ]);
    }
}
