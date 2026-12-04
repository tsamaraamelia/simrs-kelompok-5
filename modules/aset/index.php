<?php
/**
 * MODUL : Manajemen Aset
 * PEMILIK: Anggota 5
 * Tabel  : asset_categories, assets, asset_transfers, maintenance_records, calibration_records
 *
 * Ini halaman PLACEHOLDER. Ganti isinya dengan fitur modulmu,
 * tapi PERTAHANKAN pola 4 langkah di bawah ini di setiap halaman.
 */

// 1. Bootstrap: session, koneksi $pdo, fungsi bersama, autentikasi
require_once __DIR__ . '/../../includes/bootstrap.php';

// 2. Wajib login + batasi role (admin selalu boleh)
require_role([ROLE_PETUGAS_IPSRS, ROLE_MANAJEMEN]);

// 3. Proses data di sini (query, simpan form, redirect), SEBELUM ada output HTML.
//    Contoh simpan data:
//    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//        verify_csrf();
//        $stmt = $pdo->prepare('INSERT INTO ... VALUES (?, ?)');
//        $stmt->execute([$a, $b]);
//        log_activity('create', 'aset', 'Menambah ...', 'nama_tabel', $pdo->lastInsertId());
//        flash('success', 'Data berhasil disimpan.');
//        redirect('modules/aset/index.php');
//    }

// 4. Tampilan
$pageTitle = 'Manajemen Aset';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-body">
        <h5 class="card-title mb-1">Manajemen Aset</h5>
        <p class="text-muted mb-3">Modul ini sedang dikerjakan oleh <strong>Anggota 5</strong>.</p>
        <ul class="mb-0">
                <li>Data aset & kode inventaris</li>
                <li>Mutasi aset</li>
                <li>Pemeliharaan</li>
                <li>Kalibrasi alat kesehatan</li>
        </ul>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
