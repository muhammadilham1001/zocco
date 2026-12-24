<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\EmailNotificationService;
use App\Services\MidtransService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransNotificationController extends Controller
{
    public function handle(
        Request $request,
        MidtransService $midtrans,
        EmailNotificationService $emailNotifications,
    ): JsonResponse
    {
        $notification = $request->all();
        $transaction = $midtrans->verifyNotification($notification);

        if (! $transaction) {
            return response()->json(['message' => 'Notifikasi pembayaran tidak dapat diverifikasi.'], 422);
        }

        $order = Order::where('order_number', $transaction['order_id'] ?? null)
            ->where('is_auto_payment', true)
            ->first();

        if (! $order) {
            return response()->json(['message' => 'Pesanan pembayaran tidak ditemukan.'], 404);
        }

        if ((int) round((float) ($transaction['gross_amount'] ?? 0)) !== (int) round((float) $order->total)) {
            Log::warning('Jumlah pembayaran Midtrans tidak sesuai pesanan.', [
                'order_number' => $order->order_number,
            ]);

            return response()->json(['message' => 'Jumlah pembayaran tidak sesuai.'], 422);
        }

        $transactionStatus = $transaction['transaction_status'] ?? '';
        $fraudStatus = $transaction['fraud_status'] ?? null;
        $newStatus = match ($transactionStatus) {
            'settlement' => 'paid',
            'capture' => $fraudStatus === 'accept' ? 'paid' : null,
            'cancel', 'deny', 'expire' => 'cancelled',
            'pending' => 'pending_payment',
            default => null,
        };

        $updates = [
            'payment_type' => $transaction['payment_type'] ?? null,
            'transaction_id' => $transaction['transaction_id'] ?? null,
            'va_bank' => $transaction['va_numbers'][0]['bank']
                ?? (isset($transaction['permata_va_number']) ? 'permata' : null),
            'va_number' => $transaction['va_numbers'][0]['va_number']
                ?? $transaction['permata_va_number'] ?? null,
            'payment_expired_at' => $transaction['expiry_time'] ?? null,
        ];

        foreach ($transaction['actions'] ?? [] as $action) {
            if (($action['name'] ?? '') === 'generate-qr-code') {
                $updates['qr_code_url'] = $action['url'] ?? null;
                break;
            }
        }

        $statusChanged = DB::transaction(function () use ($order, $updates, $newStatus): bool {
            $lockedOrder = Order::query()->lockForUpdate()->findOrFail($order->id);
            $previousStatus = $lockedOrder->status;

            if ($newStatus === 'paid') {
                $updates['status'] = 'paid';
                $updates['paid_at'] = $lockedOrder->paid_at ?? now();
            } elseif ($newStatus && $lockedOrder->status !== 'paid') {
                $updates['status'] = $newStatus;
            }

            $lockedOrder->update($updates);

            return $lockedOrder->status !== $previousStatus;
        });

        if ($statusChanged) {
            $emailNotifications->sendOrderStatusNotification($order->refresh());
        }

        return response()->json(['message' => 'Notifikasi pembayaran diproses.']);
    }
}
