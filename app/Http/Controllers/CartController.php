<?php

namespace App\Http\Controllers;

use App\Models\CartItem;
use App\Models\CoffeeBean;
use App\Models\Merchandise;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CartController extends Controller
{
    public function index()
    {
        $cartItems = CartItem::where('user_id', Auth::id())->get();

        $items = $cartItems->map(function (CartItem $item) {
            $product = $item->product();
            return (object) [
                'id' => $item->id,
                'product_type' => $item->product_type,
                'name' => $product->name ?? null,
                'image' => $product->image_url ?? null,
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'subtotal' => $item->subtotal,
            ];
        })->filter(fn ($i) => $i->name !== null)->values();

        $subtotal = $items->sum('subtotal');

        return view('cart', compact('items', 'subtotal'));
    }

    // 1 quantity beans = 1 kemasan 250g. Sesuaikan angka ini kalau satuan jualnya beda.
    private const BEAN_PACK_KG = 0.25;

    public function add(Request $request)
    {
        $request->validate([
            'product_type' => 'required|in:bean,merch',
            'product_id' => 'required|integer',
            'quantity' => 'nullable|integer|min:1',
        ]);

        $cartItem = CartItem::firstOrNew([
            'user_id' => Auth::id(),
            'product_type' => $request->product_type,
            'product_id' => $request->product_id,
        ]);

        $requestedQty = ($cartItem->exists ? $cartItem->quantity : 0) + ($request->quantity ?? 1);

        if ($request->product_type === 'bean') {
            $bean = CoffeeBean::findOrFail($request->product_id);
            $requiredKg = $requestedQty * self::BEAN_PACK_KG;

            if ($requiredKg > $bean->global_stock_kg) {
                $maxQty = floor($bean->global_stock_kg / self::BEAN_PACK_KG);
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => "Stok {$bean->name} tidak cukup. Stok tersedia setara {$maxQty} kemasan (250g).",
                    ], 422);
                }

                return back()->with('error', "Stok {$bean->name} tidak cukup. Stok tersedia setara {$maxQty} kemasan (250g).");
            }
        } else {
            $merch = Merchandise::findOrFail($request->product_id);

            if ($requestedQty > $merch->global_stock_unit) {
                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => "Stok {$merch->name} tidak cukup. Sisa stok: {$merch->global_stock_unit} pcs.",
                    ], 422);
                }

                return back()->with('error', "Stok {$merch->name} tidak cukup. Sisa stok: {$merch->global_stock_unit} pcs.");
            }
        }

        $cartItem->quantity = $requestedQty;
        $cartItem->save();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Produk ditambahkan ke keranjang.',
                'cart_count' => CartItem::where('user_id', Auth::id())->sum('quantity'),
            ]);
        }

        return back()->with('success', 'Produk ditambahkan ke keranjang.');
    }

    public function update(Request $request, CartItem $cartItem)
    {
        abort_if($cartItem->user_id !== Auth::id(), 403);

        $request->validate(['quantity' => 'required|integer|min:1|max:99']);

        if ($cartItem->product_type === 'bean') {
            $bean = CoffeeBean::find($cartItem->product_id);
            $requiredKg = $request->quantity * self::BEAN_PACK_KG;
            if ($bean && $requiredKg > $bean->global_stock_kg) {
                $maxQty = floor($bean->global_stock_kg / self::BEAN_PACK_KG);
                return back()->with('error', "Stok tidak cukup. Maksimal {$maxQty} kemasan (250g).");
            }
        } else {
            $merch = Merchandise::find($cartItem->product_id);
            if ($merch && $request->quantity > $merch->global_stock_unit) {
                return back()->with('error', "Stok tidak cukup. Sisa stok: {$merch->global_stock_unit} pcs.");
            }
        }

        $cartItem->update(['quantity' => $request->quantity]);

        return back()->with('success', 'Keranjang diperbarui.');
    }

    public function remove(CartItem $cartItem)
    {
        abort_if($cartItem->user_id !== Auth::id(), 403);
        $cartItem->delete();

        return back()->with('success', 'Produk dihapus dari keranjang.');
    }
}
