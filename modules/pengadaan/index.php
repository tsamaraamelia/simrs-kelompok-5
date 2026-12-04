<?php
/**
 * MODUL : Pengadaan & Pembelian
 * PEMILIK: Anggota 4
 * Tabel  : purchase_requests, purchase_orders, purchase_receipts, purchase_returns (+ tabel detail masing-masing)
 *
 * Ini halaman PLACEHOLDER. Ganti isinya dengan fitur modulmu,
 * tapi PERTAHANKAN pola 4 langkah di bawah ini di setiap halaman.
 */

// 1. Bootstrap: session, koneksi $pdo, fungsi bersama, autentikasi
require_once __DIR__ . '/../../includes/bootstrap.php';

// 2. Wajib login + batasi role (admin selalu boleh)
require_role([ROLE_PETUGAS_PENGADAAN, ROLE_MANAJEMEN, ROLE_PETUGAS_GUDANG]);

// 3. Proses data di sini (query, simpan form, redirect), SEBELUM ada output HTML.
//    Contoh simpan data:
//    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
//        verify_csrf();
//        $stmt = $pdo->prepare('INSERT INTO ... VALUES (?, ?)');
//        $stmt->execute([$a, $b]);
//        log_activity('create', 'pengadaan', 'Menambah ...', 'nama_tabel', $pdo->lastInsertId());
//        flash('success', 'Data berhasil disimpan.');
//        redirect('modules/pengadaan/index.php');
//    }

// 4. Tampilan
$pageTitle = 'Pengadaan & Pembelian';
require __DIR__ . '/../../layouts/header.php';
?>

<div class="card">
    <div class="card-body">
        <h5 class="card-title mb-1">Pengadaan & Pembelian</h5>
        <p class="text-muted mb-3">Modul ini sedang dikerjakan oleh <strong>Anggota 4</strong>.</p>
        <ul class="mb-0">
                <li>Purchase Request & Purchase Order</li>
                <li>Penerimaan pembelian</li>
                <li>Retur pembelian</li>
                <li>Riwayat pengadaan</li>
        </ul>
    </div>
</div>

<?php require __DIR__ . '/../../layouts/footer.php'; ?>
