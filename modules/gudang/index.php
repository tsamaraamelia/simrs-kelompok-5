<?php
/**
 * MODUL : Manajemen Gudang
 * PEMILIK: Anggota 2
 * Tabel  : warehouses, stock
 *
 * Ini halaman PLACEHOLDER. Ganti isinya dengan fitur modulmu,
 * tapi PERTAHANKAN pola 4 langkah di bawah ini di setiap halaman.
 */

// 1. Bootstrap: session, koneksi $pdo, fungsi bersama, autentikasi
require_once __DIR__ . '/../../includes/bootstrap.php';

// 2. Wajib login + batasi role (admin selalu boleh)
require_role([ROLE_PETUGAS_GUDANG, ROLE_MANAJEMEN]);

// 3. Proses data di sini (query, simpan form, redirect), SEBELUM ada output HTML.
//    Contoh simpan data:
//    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//        verify_csrf();
//        $stmt = $pdo->prepare('INSERT INTO ... VALUES (?, ?)');
//        $stmt->execute([$a, $b]);
//        log_activity('create', 'gudang', 'Menambah ...', 'nama_tabel', $pdo->lastInsertId());
//        flash('success', 'Data berhasil disimpan.');
//        redirect('modules/gudang/index.php');
//    }

// 4. Tampilan
$pageTitle = 'Manajemen Gudang';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-body">
        <h5 class="card-title mb-1">Manajemen Gudang</h5>
        <p class="text-muted mb-3">Modul ini sedang dikerjakan oleh <strong>Anggota 2</strong>.</p>
        <ul class="mb-0">
                <li>Data gudang</li>
                <li>Stok per gudang</li>
                <li>Indikator stok minimum/maksimum</li>
        </ul>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
