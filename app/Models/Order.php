<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    protected $fillable = [
        'public_id', 'order_number', 'user_id',
        'recipient_name', 'recipient_phone',
        'shipping_address', 'shipping_city', 'shipping_district', 'shipping_subdistrict', 'shipping_village',
        'shipping_province', 'shipping_postal_code',
        'fulfillment_method',
        'destination_city_id', 'destination_city_name',
        'destination_district_id', 'destination_subdistrict_id',
        'shipping_rate_id', 'shipping_area_name', 'shipping_cost', 'courier', 'courier_service',
        'tracking_number', 'tracking_data', 'tracking_synced_at', 'tracking_registered_at',
        'subtotal', 'total',
        'payment_method', 'is_auto_payment',
        'bank_destination_name', 'bank_destination_number', 'bank_destination_holder', 'payment_proof',
        'snap_token', 'payment_type', 'transaction_id', 'va_bank', 'va_number', 'qr_code_url', 'payment_expired_at',
        'paid_at', 'payment_verified_by', 'rejection_reason', 'rejected_by', 'status', 'notes',
    ];

    protected $casts = [
        'shipping_cost' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
        'paid_at' => 'datetime',
        'payment_expired_at' => 'datetime',
        'is_auto_payment' => 'boolean',
        'tracking_data' => 'array',
        'tracking_synced_at' => 'datetime',
        'tracking_registered_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->public_id ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function paymentVerifier()
    {
        return $this->belongsTo(User::class, 'payment_verified_by');
    }

    public function rejector()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public static function generateOrderNumber(): string
    {
        return 'ZC-' . now()->format('Ymd') . '-' . strtoupper(Str::random(8));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'pending_payment' => 'Menunggu Pembayaran',
            'waiting_confirmation' => 'Menunggu Konfirmasi Admin',
            'paid' => 'Sudah Dibayar',
            'processing' => 'Diproses',
            'shipped' => 'Dikirim',
            'completed' => 'Selesai',
            'cancelled' => $this->rejection_reason ? 'Ditolak' : 'Dibatalkan',
            default => ucfirst($this->status),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'pending_payment' => 'bg-gray-500',
            'waiting_confirmation' => 'bg-yellow-600',
            'paid' => 'bg-blue-600',
            'processing' => 'bg-indigo-600',
            'shipped' => 'bg-purple-600',
            'completed' => 'bg-green-600',
            'cancelled' => 'bg-red-600',
            default => 'bg-gray-500',
        };
    }

    public function paymentTypeLabel(): string
    {
        return match ($this->payment_type) {
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'bank_transfer' => 'Virtual Account ' . strtoupper($this->va_bank ?? ''),
            'echannel' => 'Mandiri Bill Payment',
            default => $this->is_auto_payment ? 'Otomatis (Midtrans)' : 'Transfer Manual',
        };
    }

    public function trackingPortalUrl(): ?string
    {
        return match (strtolower((string) $this->courier)) {
            'jne' => 'https://www.jne.co.id/en/tracking-package',
            'tiki' => 'https://www.tiki.id/',
            'pos' => 'https://www.posindonesia.co.id/id/tracking',
            'jnt' => 'https://jet.co.id/track',
            default => null,
        };
    }
}
