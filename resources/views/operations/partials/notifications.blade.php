<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    (() => {
        const validationErrors = @json($errors->all());
        const successMessage = @json(session('success'));
        const errorMessage = @json(session('error'));

        const escapeHtml = (value) => String(value).replace(/[&<>"']/g, (character) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        })[character]);

        document.addEventListener('DOMContentLoaded', () => {
            if (!window.Swal) return;

            if (validationErrors.length) {
                window.Swal.fire({
                    icon: 'error',
                    title: 'Periksa kembali',
                    html: `<ul class="text-left">${validationErrors.map((message) => `<li>${escapeHtml(message)}</li>`).join('')}</ul>`,
                    confirmButtonText: 'Mengerti',
                    confirmButtonColor: '#4f46e5',
                });
            } else if (errorMessage) {
                window.Swal.fire({
                    icon: 'error',
                    title: 'Tidak berhasil',
                    text: errorMessage,
                    confirmButtonText: 'Mengerti',
                    confirmButtonColor: '#4f46e5',
                });
            } else if (successMessage) {
                window.Swal.fire({
                    icon: 'success',
                    title: 'Berhasil',
                    text: successMessage,
                    confirmButtonText: 'Oke',
                    confirmButtonColor: '#4f46e5',
                });
            }
        });

        document.addEventListener('submit', (event) => {
            const form = event.target;
            if (
                !(form instanceof HTMLFormElement)
                || !form.dataset.swalConfirm
                || form.dataset.swalConfirmed === 'true'
            ) {
                return;
            }

            event.preventDefault();
            const message = form.dataset.swalConfirm;
            if (!window.Swal) {
                if (window.confirm(message)) {
                    form.dataset.swalConfirmed = 'true';
                    if (event.submitter) {
                        form.requestSubmit(event.submitter);
                    } else {
                        form.requestSubmit();
                    }
                }

                return;
            }

            window.Swal.fire({
                icon: form.dataset.swalIcon || 'warning',
                title: form.dataset.swalTitle || 'Konfirmasi tindakan',
                text: message,
                showCancelButton: true,
                reverseButtons: true,
                confirmButtonText: form.dataset.swalConfirmButton || 'Ya, lanjutkan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#4f46e5',
                cancelButtonColor: '#64748b',
            }).then((result) => {
                if (!result.isConfirmed) return;

                form.dataset.swalConfirmed = 'true';
                if (event.submitter) {
                    form.requestSubmit(event.submitter);
                } else {
                    form.requestSubmit();
                }
            });
        });
    })();
</script>
