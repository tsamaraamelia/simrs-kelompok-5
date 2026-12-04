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

    // Konfirmasi sebelum aksi berbahaya:
    // <form ... data-confirm="Yakin hapus data ini?"> atau <a ... data-confirm="...">
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!confirm(form.getAttribute('data-confirm'))) e.preventDefault();
        });
    });
    document.querySelectorAll('a[data-confirm]').forEach(function (link) {
        link.addEventListener('click', function (e) {
            if (!confirm(link.getAttribute('data-confirm'))) e.preventDefault();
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
