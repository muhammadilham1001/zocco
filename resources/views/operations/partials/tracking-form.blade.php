@if (
    $order->fulfillment_method === 'courier'
    && in_array($order->status, ['processing', 'shipped'], true)
)
    <form method="POST" action="{{ route('manager.orders.tracking', $order) }}"
        class="mt-3 w-full basis-full space-y-2 rounded-lg border border-sky-100 bg-sky-50 p-3">
        @csrf
        @method('PUT')
        <label class="block text-xs font-semibold text-slate-700">
            Nomor resi {{ strtoupper((string) $order->courier) }}
            @if ($order->courier_service)
                · {{ $order->courier_service }}
            @endif
            <input type="text" name="tracking_number" value="{{ $order->tracking_number }}"
                required maxlength="100" autocomplete="off" placeholder="Masukkan nomor resi"
                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal">
        </label>
        <button type="submit"
            class="rounded-lg bg-sky-700 px-3 py-2 text-xs font-bold text-white hover:bg-sky-800">
            Simpan nomor resi
        </button>
    </form>
@endif
