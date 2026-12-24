<?php

namespace App\Http\Controllers;

use App\Exceptions\TrackingProviderException;
use App\Models\Order;
use App\Services\EmailNotificationService;
use App\Services\Tracking17TrackService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManagerOrderController extends Controller
{
    private const ORDER_STATUSES = [
        'waiting_confirmation',
        'pending_payment',
        'paid',
        'processing',
        'shipped',
        'completed',
        'cancelled',
    ];

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(self::ORDER_STATUSES)],
            'type' => ['nullable', Rule::in(['bean', 'merch'])],
        ]);

        $orders = Order::query()
            ->whereHas('items', fn ($query) => $query->whereIn('product_type', ['bean', 'merch']))
            ->with(['items', 'paymentVerifier', 'rejector'])
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn ($query, string $type) => $query->whereHas(
                'items',
                fn ($itemQuery) => $itemQuery->where('product_type', $type),
            ))
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($orderQuery) use ($search): void {
                    $orderQuery->where('order_number', 'like', "%{$search}%")
                        ->orWhere('recipient_name', 'like', "%{$search}%")
                        ->orWhere('recipient_phone', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $orders->getCollection()->each(function (Order $order): void {
            $order->setAttribute('manager_actions', $this->availableActions($order));
        });

        return view('operations.orders', [
            'orders' => $orders,
            'filters' => $filters,
            'statusLabels' => [
                'waiting_confirmation' => 'Menunggu konfirmasi',
                'pending_payment' => 'Menunggu pembayaran',
                'paid' => 'Sudah dibayar',
                'processing' => 'Diproses',
                'shipped' => 'Dikirim',
                'completed' => 'Selesai',
                'cancelled' => 'Dibatalkan',
            ],
            'role' => $request->user()->role,
            'menu' => config('operations.navigation.manager', []),
        ]);
    }

    public function updateStatus(
        Request $request,
        Order $order,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['paid', 'processing', 'shipped', 'completed', 'cancelled'])],
            'rejection_reason' => [
                Rule::requiredIf($request->input('status') === 'cancelled'),
                'nullable',
                'string',
                'min:5',
                'max:1000',
            ],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter.',
            'rejection_reason.max' => 'Alasan penolakan maksimal 1000 karakter.',
        ]);

        DB::transaction(function () use ($request, $order, $data): void {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedOrder->load('items');

            if (! $lockedOrder->items->contains(
                fn ($item) => in_array($item->product_type, ['bean', 'merch'], true)
            )) {
                abort(404);
            }

            $targetStatus = $data['status'];
            if ($targetStatus === 'cancelled') {
                $this->rejectOrder($lockedOrder, $request, $data['rejection_reason']);

                return;
            }
            if ($targetStatus === 'paid') {
                $this->verifyPayment($lockedOrder, $request);

                return;
            }

            $transitions = [
                'paid' => ['processing'],
                'processing' => ['shipped', 'completed'],
                'shipped' => ['completed'],
            ];
            if (! in_array($targetStatus, $transitions[$lockedOrder->status] ?? [], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Perubahan status pesanan ini tidak diperbolehkan.',
                ]);
            }

            if (
                $targetStatus === 'shipped'
                && $lockedOrder->fulfillment_method === 'courier'
                && blank($lockedOrder->tracking_number)
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Masukkan nomor resi sebelum menandai pesanan sebagai dikirim.',
                ]);
            }

            $lockedOrder->update(['status' => $targetStatus]);
        });

        $emailSent = $emailNotifications->sendOrderStatusNotification($order->refresh());
        $response = back()->with('success', 'Status pesanan berhasil diperbarui.');
        if (! $emailSent) {
            $response->with('email_warning', 'Status tersimpan, tetapi email pembaruan kepada pelanggan gagal dikirim.');
        }

        return $response;
    }

    public function updateTracking(
        Request $request,
        Order $order,
        Tracking17TrackService $tracking,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $data = $request->validate([
            'tracking_number' => ['required', 'string', 'max:100'],
        ], [
            'tracking_number.required' => 'Nomor resi wajib diisi.',
            'tracking_number.max' => 'Nomor resi maksimal 100 karakter.',
        ]);
        $trackingNumber = trim($data['tracking_number']);

        $trackingChanged = DB::transaction(function () use ($order, $trackingNumber): bool {
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $lockedOrder->load('items');

            if (! $lockedOrder->items->contains(
                fn ($item) => in_array($item->product_type, ['bean', 'merch'], true)
            )) {
                abort(404);
            }

            if (
                $lockedOrder->fulfillment_method !== 'courier'
                || ! in_array($lockedOrder->status, ['processing', 'shipped'], true)
                || ! in_array(strtolower((string) $lockedOrder->courier), ['jne', 'tiki', 'pos', 'jnt'], true)
            ) {
                throw ValidationException::withMessages([
                    'tracking_number' => 'Nomor resi hanya dapat diisi untuk pesanan kurir yang sedang diproses atau sudah dikirim.',
                ]);
            }

            if ($lockedOrder->tracking_number !== $trackingNumber) {
                $lockedOrder->update([
                    'tracking_number' => $trackingNumber,
                    'tracking_data' => null,
                    'tracking_synced_at' => null,
                    'tracking_registered_at' => null,
                ]);

                return true;
            }

            return false;
        });

        $order->refresh();
        $emailSent = ! $trackingChanged || $emailNotifications->sendOrderStatusNotification($order);
        if (! $order->tracking_registered_at) {
            if (! $tracking->isConfigured()) {
                $response = back()
                    ->with('success', 'Nomor resi berhasil disimpan.')
                    ->with('tracking_warning', 'Tracking otomatis belum aktif. Atur TRACKING_17TRACK_API_KEY untuk mendaftarkan resi ke 17TRACK.');
                if (! $emailSent) {
                    $response->with('email_warning', 'Nomor resi tersimpan, tetapi email pembaruan kepada pelanggan gagal dikirim.');
                }

                return $response;
            }

            try {
                $tracking->register($order);
            } catch (TrackingProviderException $exception) {
                Log::warning('Gagal mendaftarkan resi ke 17TRACK.', [
                    'order_id' => $order->getKey(),
                    'message' => $exception->getMessage(),
                ]);

                $response = back()
                    ->with('success', 'Nomor resi berhasil disimpan.')
                    ->with('tracking_warning', 'Resi tersimpan, tetapi 17TRACK belum menerima pendaftaran: '.$exception->getMessage());
                if (! $emailSent) {
                    $response->with('email_warning', 'Nomor resi tersimpan, tetapi email pembaruan kepada pelanggan gagal dikirim.');
                }

                return $response;
            }
        }

        $response = back()->with('success', 'Nomor resi berhasil disimpan dan didaftarkan untuk pelacakan.');
        if (! $emailSent) {
            $response->with('email_warning', 'Nomor resi tersimpan, tetapi email pembaruan kepada pelanggan gagal dikirim.');
        }

        return $response;
    }

    private function verifyPayment(Order $order, Request $request): void
    {
        if (
            $order->status !== 'waiting_confirmation'
            || $order->is_auto_payment
            || ! in_array($order->payment_method, ['manual_transfer', 'whatsapp_confirmation'], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'Pembayaran ini tidak dapat dikonfirmasi secara manual.',
            ]);
        }

        if ($order->payment_method === 'manual_transfer' && ! $order->payment_proof) {
            throw ValidationException::withMessages([
                'status' => 'Bukti transfer belum tersedia untuk diperiksa.',
            ]);
        }

        $order->update([
            'status' => 'paid',
            'paid_at' => now(),
            'payment_verified_by' => $request->user()->id,
        ]);
    }

    private function rejectOrder(Order $order, Request $request, string $reason): void
    {
        if (
            $order->status !== 'waiting_confirmation'
            || $order->is_auto_payment
            || ! in_array($order->payment_method, ['manual_transfer', 'whatsapp_confirmation'], true)
        ) {
            throw ValidationException::withMessages([
                'status' => 'Pesanan ini tidak dapat ditolak dari status saat ini.',
            ]);
        }

        $order->update([
            'status' => 'cancelled',
            'rejection_reason' => $reason,
            'rejected_by' => $request->user()->id,
        ]);
    }

    private function availableActions(Order $order): array
    {
        if (
            $order->status === 'waiting_confirmation'
            && ! $order->is_auto_payment
            && in_array($order->payment_method, ['manual_transfer', 'whatsapp_confirmation'], true)
        ) {
            $actions = ['cancelled' => 'Tolak pesanan'];
            if ($order->payment_method === 'whatsapp_confirmation' || $order->payment_proof) {
                $actions = ['paid' => 'Konfirmasi pembayaran', ...$actions];
            }

            return $actions;
        }

        return match ($order->status) {
            'paid' => ['processing' => 'Mulai diproses'],
            'processing' => [
                'shipped' => 'Tandai dikirim',
                'completed' => 'Tandai selesai',
            ],
            'shipped' => ['completed' => 'Tandai selesai'],
            default => [],
        };
    }
}
