<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['user_id', 'product_type', 'product_id', 'quantity'];

    /**
     * Ambil model produk asli (CoffeeBean atau Merchandise) sesuai product_type.
     * Sesuaikan nama model CoffeeBean/Merchandise jika berbeda di project kamu.
     */
    public function product()
    {
        return $this->product_type === 'bean'
            ? CoffeeBean::find($this->product_id)
            : Merchandise::find($this->product_id);
    }

    public function getUnitPriceAttribute(): float
    {
        $product = $this->product();
        if (! $product) {
            return 0;
        }

        return $this->product_type === 'bean'
            ? (float) $product->price_250g
            : (float) $product->price;
    }

    public function getSubtotalAttribute(): float
    {
        return $this->unit_price * $this->quantity;
    }
}
