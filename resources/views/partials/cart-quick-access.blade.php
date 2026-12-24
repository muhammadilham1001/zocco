@auth
    @php
        $cartCount = \App\Models\CartItem::where('user_id', Auth::id())->sum('quantity');
    @endphp
    <a href="{{ route('cart.index') }}"
        class="fixed bottom-4 right-4 sm:bottom-5 sm:right-5 z-[60] inline-flex items-center gap-2 sm:gap-3 rounded-full border border-yellow-300/40 bg-yellow-600 px-4 sm:px-5 py-2.5 sm:py-3 text-xs sm:text-sm font-bold text-white shadow-2xl shadow-yellow-900/40 transition hover:-translate-y-1 hover:bg-yellow-500 {{ $cartCount === 0 ? 'hidden' : '' }}"
        aria-label="Buka keranjang belanja" data-cart-entry>
        <svg class="h-4 w-4 sm:h-5 sm:w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5m1.6 8-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 100 4 2 2 0 000-4z" />
        </svg>
        <span>Keranjang</span>
        <span
            class="cart-item-count inline-flex min-w-5 sm:min-w-6 h-5 sm:h-6 items-center justify-center rounded-full bg-slate-950 px-1 sm:px-1.5 text-[10px] sm:text-xs"
            aria-live="polite">{{ $cartCount }}</span>
    </a>

    <div id="cart-feedback" role="status" aria-live="polite"
        class="fixed right-5 bottom-20 z-[60] hidden max-w-sm rounded-xl border px-4 py-3 text-sm font-medium shadow-xl"></div>

    <script>
        document.addEventListener('submit', async (event) => {
            const form = event.target.closest('form[data-cart-ajax]');
            if (!form) return;

            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const originalText = button?.textContent;
            if (button) {
                button.disabled = true;
                button.textContent = 'Menambahkan...';
            }

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const result = await response.json();

                if (!response.ok) {
                    throw new Error(result.message || Object.values(result.errors || {}).flat()[0] || 'Produk gagal ditambahkan.');
                }

                document.querySelectorAll('.cart-item-count').forEach((count) => {
                    count.textContent = result.cart_count;
                });
                document.querySelectorAll('a[data-cart-entry]').forEach((cartLink) => {
                    cartLink.classList.toggle('hidden', result.cart_count === 0);
                });
                showCartFeedback(result.message, true);
            } catch (error) {
                showCartFeedback(error.message || 'Koneksi bermasalah. Silakan coba lagi.', false);
            } finally {
                if (button) {
                    button.disabled = false;
                    button.textContent = originalText;
                }
            }
        });

        function showCartFeedback(message, success) {
            const feedback = document.getElementById('cart-feedback');
            if (!feedback) return;
            feedback.textContent = message;
            feedback.className = `fixed right-5 bottom-20 z-[60] max-w-sm rounded-xl border px-4 py-3 text-sm font-medium shadow-xl ${
                success ? 'border-green-500/40 bg-green-950 text-green-200' : 'border-red-500/40 bg-red-950 text-red-200'
            }`;
            window.clearTimeout(feedback.hideTimeout);
            feedback.hideTimeout = window.setTimeout(() => feedback.classList.add('hidden'), 4000);
        }
    </script>
@endauth
