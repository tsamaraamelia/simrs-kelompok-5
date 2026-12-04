<?php
/**
 * MODUL : Transaksi Logistik
 * PEMILIK: Anggota 3
 * Tabel  : stock_transactions, requests, request_details, stock_transfers, stock_transfer_details, stock_opname, stock_opname_details
 *
 * Ini halaman PLACEHOLDER. Ganti isinya dengan fitur modulmu,
 * tapi PERTAHANKAN pola 4 langkah di bawah ini di setiap halaman.
 */

// 1. Bootstrap: session, koneksi $pdo, fungsi bersama, autentikasi
require_once __DIR__ . '/../../includes/bootstrap.php';

// 2. Wajib login + batasi role (admin selalu boleh)
require_role([ROLE_PETUGAS_GUDANG, ROLE_KEPALA_UNIT]);

// 3. Proses data di sini (query, simpan form, redirect), SEBELUM ada output HTML.
//    Contoh simpan data:
//    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//        verify_csrf();
//        $stmt = $pdo->prepare('INSERT INTO ... VALUES (?, ?)');
//        $stmt->execute([$a, $b]);
//        log_activity('create', 'transaksi', 'Menambah ...', 'nama_tabel', $pdo->lastInsertId());
//        flash('success', 'Data berhasil disimpan.');
//        redirect('modules/transaksi/index.php');
//    }

// 4. Tampilan
$pageTitle = 'Transaksi Logistik';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-body">
        <h5 class="card-title mb-1">Transaksi Logistik</h5>
        <p class="text-muted mb-3">Modul ini sedang dikerjakan oleh <strong>Anggota 3</strong>.</p>
        <ul class="mb-0">
                <li>Barang masuk & keluar</li>
                <li>Permintaan barang + persetujuan</li>
                <li>Mutasi antar gudang</li>
                <li>Kartu stok</li>
                <li>Stok opname</li>
        </ul>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
