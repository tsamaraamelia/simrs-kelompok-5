/* ==================================================================
   JS BERSAMA (milik Anggota 1)
   ================================================================== */
document.addEventListener('DOMContentLoaded', function () {
    // Buka/tutup sidebar di layar kecil
    document.querySelectorAll('[data-sidebar-toggle]').forEach(function (btn) {
        btn.addEventListener('click', function () { document.body.classList.toggle('sidebar-open'); });
    });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
        el.addEventListener('click', function () { document.body.classList.remove('sidebar-open'); });
    });

    // Tampilkan/sembunyikan password: <button data-toggle-password="#idInput">
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.querySelector(btn.getAttribute('data-toggle-password'));
            if (!input) return;
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            var icon = btn.querySelector('i');
            if (icon) icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    });

    /*
     * MODAL KONFIRMASI sebelum aksi penting. Pasang di <form> atau <a>:
     *   data-confirm="Pesan penjelasan"                 (wajib)
     *   data-confirm-title="Hapus barang?"              (opsional, default "Konfirmasi")
     *   data-confirm-ok="Hapus"                         (opsional, teks tombol, default "Ya, lanjutkan")
     *   data-confirm-variant="danger|warning|success|primary"  (opsional, default danger)
     * Contoh:
     *   <form method="post" data-confirm="Barang masuk BM-202612-0001 akan dibatalkan."
     *         data-confirm-title="Batalkan transaksi?" data-confirm-ok="Batalkan" data-confirm-variant="warning">
     */
    var confirmIcons = {
        danger: 'bi-trash3',
        warning: 'bi-exclamation-triangle',
        success: 'bi-check-circle',
        primary: 'bi-question-circle'
    };
    var confirmModalEl = null;
    var confirmModal = null;
    var pendingConfirm = null;

    function buildConfirmModal() {
        confirmModalEl = document.createElement('div');
        confirmModalEl.className = 'modal fade';
        confirmModalEl.id = 'confirmModal';
        confirmModalEl.tabIndex = -1;
        confirmModalEl.setAttribute('aria-hidden', 'true');
        confirmModalEl.setAttribute('aria-labelledby', 'confirmModalTitle');
        confirmModalEl.innerHTML =
            '<div class="modal-dialog modal-dialog-centered">' +
            '  <div class="modal-content border-0 shadow">' +
            '    <div class="modal-body text-center px-4 pt-4 pb-2">' +
            '      <div class="confirm-icon mb-3"><i class="bi"></i></div>' +
            '      <h5 class="mb-2" id="confirmModalTitle"></h5>' +
            '      <p class="text-muted mb-0" id="confirmModalMessage"></p>' +
            '    </div>' +
            '    <div class="modal-footer border-0 justify-content-center gap-2 pb-4">' +
            '      <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Batal</button>' +
            '      <button type="button" class="btn px-4" id="confirmModalOk"></button>' +
            '    </div>' +
            '  </div>' +
            '</div>';
        document.body.appendChild(confirmModalEl);
        confirmModal = new bootstrap.Modal(confirmModalEl);

        confirmModalEl.querySelector('#confirmModalOk').addEventListener('click', function () {
            var action = pendingConfirm;
            pendingConfirm = null;
            confirmModal.hide();
            if (action) action();
        });
        // Fokus ke "Batal" supaya Enter tidak langsung menjalankan aksi berbahaya
        confirmModalEl.addEventListener('shown.bs.modal', function () {
            confirmModalEl.querySelector('[data-bs-dismiss="modal"]').focus();
        });
        confirmModalEl.addEventListener('hidden.bs.modal', function () {
            pendingConfirm = null;
        });
    }

    function askConfirm(el, onConfirm) {
        var message = el.getAttribute('data-confirm');
        // Tanpa Bootstrap JS (mis. halaman login) -> pakai popup bawaan browser
        if (!window.bootstrap) {
            if (window.confirm(message)) onConfirm();
            return;
        }
        if (!confirmModal) buildConfirmModal();

        var variant = el.getAttribute('data-confirm-variant') || 'danger';
        if (!confirmIcons[variant]) variant = 'danger';

        confirmModalEl.querySelector('.confirm-icon').className = 'confirm-icon confirm-icon-' + variant + ' mb-3';
        confirmModalEl.querySelector('.confirm-icon i').className = 'bi ' + confirmIcons[variant];
        // textContent (bukan innerHTML) supaya teks dari database tidak dieksekusi sebagai HTML
        confirmModalEl.querySelector('#confirmModalTitle').textContent = el.getAttribute('data-confirm-title') || 'Konfirmasi';
        confirmModalEl.querySelector('#confirmModalMessage').textContent = message;
        var okBtn = confirmModalEl.querySelector('#confirmModalOk');
        okBtn.textContent = el.getAttribute('data-confirm-ok') || 'Ya, lanjutkan';
        okBtn.className = 'btn px-4 btn-' + variant;

        pendingConfirm = onConfirm;
        confirmModal.show();
    }

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.confirmed === '1') {
                delete form.dataset.confirmed;
                return; // sudah dikonfirmasi -> lanjut submit
            }
            e.preventDefault();
            var submitter = e.submitter || null;
            askConfirm(form, function () {
                form.dataset.confirmed = '1';
                // requestSubmit(submitter) ikut mengirim name/value tombol yang diklik (mis. action=delete)
                if (form.requestSubmit) {
                    form.requestSubmit(submitter);
                } else {
                    form.submit();
                }
            });
        });
    });

    document.querySelectorAll('a[data-confirm]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            askConfirm(link, function () {
                window.location.href = link.href;
            });
        });
    });

    // Cegah submit ganda (mis. tombol simpan transaksi diklik 2x)
    document.querySelectorAll('form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (e.defaultPrevented) return;
            // ditunda supaya name/value tombol yang diklik tetap ikut terkirim
            setTimeout(function () {
                form.querySelectorAll('button[type="submit"]').forEach(function (b) {
                    b.disabled = true;
                });
            }, 0);
        });
    });
});