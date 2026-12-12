# SIMRS Inventaris Rumah Sakit – Kelompok 5

Modul Inventaris untuk Sistem Informasi Manajemen Rumah Sakit (SIMRS).
Dibangun dengan **PHP Native (PDO), MySQL, Bootstrap 5**, dijalankan di **XAMPP**.

> ⚠️ Gunakan **data dummy** saja. Jangan pernah memasukkan data pasien atau data rumah sakit asli ke repo ini.

---

## 1. Pembagian Tugas

| Anggota | Bagian | Folder | File SQL |
|---|---|---|---|
| 1 | Login, Role, Dashboard, User Management, Audit Log, Notifikasi, **layout & file bersama** | `modules/dashboard`, `modules/users`, `auth/`, `config/`, `includes/`, `layouts/`, `assets/` | `01_core_anggota1.sql` |
| 2 | Master Data & Manajemen Gudang | `modules/master-data`, `modules/gudang` | `02_master_data_anggota2.sql` |
| 3 | Transaksi Logistik | `modules/transaksi` | `03_transaksi_anggota3.sql` |
| 4 | Pengadaan & Pembelian | `modules/pengadaan` | `04_pengadaan_anggota4.sql` |
| 5 | Manajemen Aset & Laporan | `modules/aset`, `modules/laporan` | `05_aset_anggota5.sql` |

**Aturan utama: hanya edit folder dan file SQL milikmu sendiri.**
File bersama (`config/`, `includes/`, `layouts/`, `assets/css/style.css`, `assets/js/app.js`) hanya diubah lewat Pull Request yang di-review Anggota 1.

---

## 2. Cara Menjalankan di Laptop (XAMPP)

1. Jalankan **Apache** dan **MySQL** di XAMPP Control Panel.
2. Clone repo ke dalam folder `htdocs`:
   ```bash
   cd C:/xampp/htdocs
   git clone https://github.com/tsamaraamelia/simrs-kelompok-5.git
   ```
3. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`) → tab **Import**, lalu import file di folder `database/` **berurutan**:
   `00_database.sql` → `01_...` → `02_...` → `03_...` → `04_...` → `05_...`
4. Buka `http://localhost/simrs-kelompok-5`

Kalau MySQL-mu pakai password atau port lain, **jangan ubah `config/database.php`**. Buat file `config/database.local.php`:
```php
<?php return ['pass' => 'password_kamu', 'port' => 3307];
```
File `*.local.php` tidak ikut ter-commit.

### Akun uji coba (khusus lokal)

| Username | Password | Role |
|---|---|---|
| admin | admin123 | Admin |
| gudang | password123 | Petugas Gudang |
| kepalaunit | password123 | Kepala Unit |
| pengadaan | password123 | Petugas Pengadaan |
| ipsrs | password123 | Petugas IPSRS |
| manajemen | password123 | Manajemen |

---

## 3. Database

- Satu database: **`simrs_inventaris`**. Satu koneksi: **`config/database.php`** (variabel `$pdo`). Jangan buat koneksi lain.
- Setiap anggota menulis tabelnya di **file SQL miliknya sendiri**. Jangan mengedit file SQL anggota lain.
- Urutan file mengikuti ketergantungan tabel: `users` (01) → master data (02) → transaksi (03) → pengadaan (04) → aset (05).
- **Ada perubahan struktur tabel?** Edit file SQL-mu → commit → kabari grup. Semua anggota lalu **import ulang dari `00`** (file 00 menghapus dan membuat ulang database).
- Sertakan **data contoh (INSERT)** di file SQL-mu supaya anggota lain bisa menguji modulnya.

### Konvensi tabel
- Primary key: `id INT UNSIGNED NOT NULL AUTO_INCREMENT`
- Foreign key: `INT UNSIGNED` (tipe harus sama persis dengan kolom yang dirujuk, kalau beda MySQL akan error)
- Kolom pencatat user (`created_by`, `approved_by`, `received_by`, ...) → `REFERENCES users (id)`
- Nama tabel & kolom: bahasa Inggris, `snake_case`, tabel bentuk jamak (`items`, `suppliers`)
- `ENGINE=InnoDB` (wajib untuk foreign key & database transaction)
- Kolom nomor otomatis wajib `UNIQUE`

Tabel milik Anggota 1 didokumentasikan di [`docs/tabel-anggota1.md`](docs/tabel-anggota1.md).

---

## 4. Membuat Halaman Baru

Salin pola dari `modules/<modulmu>/index.php`:

```php
<?php
// 1. Bootstrap
require_once __DIR__ . '/../../includes/bootstrap.php';

// 2. Login + role (admin selalu boleh)
require_role([ROLE_PETUGAS_GUDANG]);

// 3. Proses data SEBELUM ada output HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    // ... simpan data dengan prepared statement ...
    log_activity('create', 'transaksi', 'Menambah barang masuk BM-202612-0001', 'stock_transactions', $id);
    flash('success', 'Data berhasil disimpan.');
    redirect('modules/transaksi/barang-masuk.php');
}

// 4. Tampilan
$pageTitle = 'Barang Masuk';
require __DIR__ . '/../../layouts/header.php';
?>
<!-- isi halaman -->
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
```

### Fungsi bersama (`includes/`)

| Fungsi | Kegunaan |
|---|---|
| `require_login()` | Wajib login |
| `require_role([ROLE_...])` | Wajib login + role tertentu (tampilkan halaman 403 jika tidak sesuai) |
| `has_role(ROLE_...)` | Cek role, mis. untuk menyembunyikan tombol "Setujui" |
| `current_user()` | Data user login: `id`, `name`, `role_code`, `hospital_unit_id`, ... |
| `e($teks)` | **Wajib** saat menampilkan data ke HTML (cegah XSS) |
| `url('modules/...')`, `redirect('modules/...')` | Bikin link / pindah halaman |
| `csrf_field()` + `verify_csrf()` | **Wajib** di setiap form POST |
| `flash('success', 'pesan')` | Pesan setelah redirect |
| `log_activity($aksi, $modul, $keterangan, $tabel, $id)` | **Wajib** untuk setiap tambah/ubah/hapus/setujui/tolak/batal |
| `notify_user($userId, ...)`, `notify_role(ROLE_..., ...)` | Kirim notifikasi ke lonceng di topbar |
| `generate_number('BM', 'tabel', 'kolom')` | Nomor otomatis `BM-202612-0001` |
| `generate_number('BRG', 'tabel', 'kolom', false)` | Kode master `BRG-00001` |
| `format_rupiah()`, `format_tanggal()` | Format tampilan |
| `notify_low_stock($itemId, $warehouseId)` | **Anggota 3**: panggil setelah transaksi yang mengurangi stok. Mengirim notifikasi "Stok menipis/habis" ke Petugas Gudang (maks. 1× per 24 jam per barang & gudang) |
| `LOW_STOCK_SQL` | Kondisi SQL stok perlu restock (alias `s` = stock, `i` = items), sama dengan indikator di modul Gudang |
| `table_exists('nama_tabel')` | Cek tabel sudah diimport (berguna selama modul anggota lain belum lengkap) |

### Konfirmasi sebelum aksi penting
Jangan pakai `confirm()` sendiri. Tambahkan atribut di `<form>` atau `<a>`, modal akan muncul otomatis:
```html
<form method="post" action="..."
      data-confirm="Barang masuk BM-202612-0001 akan dibatalkan dan stok dikembalikan."
      data-confirm-title="Batalkan transaksi?"
      data-confirm-ok="Batalkan"
      data-confirm-variant="warning">
```
`data-confirm-variant`: `danger` (hapus, default), `warning` (batalkan/nonaktifkan), `success` (setujui), `primary` (lainnya).

### Menambah menu
Jangan edit `layouts/sidebar.php`. Edit file **`modules/<modulmu>/menu.php`**:
```php
return [
    ['heading' => 'Operasional'],                                   // judul kelompok (opsional)
    ['label' => 'Laporan', 'icon' => 'bi-file-earmark', 'url' => 'modules/laporan/index.php', 'roles' => [ROLE_MANAJEMEN]],
    ['label' => 'Transaksi', 'icon' => 'bi-arrow-left-right', 'roles' => [ROLE_PETUGAS_GUDANG], 'children' => [
        ['label' => 'Barang Masuk', 'url' => 'modules/transaksi/barang-masuk.php'],
    ]],
];
```
`roles` kosong = semua user yang login bisa melihat. Ikon: [icons.getbootstrap.com](https://icons.getbootstrap.com).

---

## 5. Konvensi

**Role** (pakai konstanta, jangan tulis string sendiri):
`ROLE_ADMIN`, `ROLE_PETUGAS_GUDANG`, `ROLE_KEPALA_UNIT`, `ROLE_PETUGAS_PENGADAAN`, `ROLE_PETUGAS_IPSRS`, `ROLE_MANAJEMEN`

**Prefix nomor otomatis**

| Prefix | Dipakai untuk | Anggota |
|---|---|---|
| `BRG`, `KAT`, `GDG`, `UNT`, `SUP` | Kode barang, kategori, gudang, unit, pemasok | 2 |
| `BM`, `BK`, `PMT`, `MTS`, `SO` | Barang masuk, keluar, permintaan, mutasi, stok opname | 3 |
| `PR`, `PO`, `PNR`, `RTR` | Purchase request, purchase order, penerimaan, retur | 4 |
| `AST`, `MTA`, `PML`, `KAL` | Aset, mutasi aset, pemeliharaan, kalibrasi | 5 |

**Tipe notifikasi:** `stok_minimum`, `permintaan`, `kalibrasi`, `pengadaan`, `pemeliharaan`, `sistem`

**Aksi audit log:** `create`, `update`, `delete`, `approve`, `reject`, `cancel`, `export`

**Keamanan (wajib):**
- Semua query pakai **prepared statement** (`$pdo->prepare(...)->execute([...])`). Jangan menempel variabel langsung ke SQL.
- Proses yang mengubah stok pakai **database transaction** (`beginTransaction()` / `commit()` / `rollBack()`).
- Upload file disimpan di `uploads/<modul>/`, cek ekstensi & ukuran.

---

## 6. Titik Integrasi Antar Anggota

Bagian ini yang paling rawan error. Sepakati di awal sebelum coding.

| Dari → Ke | Yang disepakati |
|---|---|
| 2 → 3, 4, 5 | Nama kolom `items`, `warehouses`, `hospital_units`, `suppliers`, `stock` **final** sebelum anggota lain mulai query |
| 3 ↔ 2 | Kolom jumlah di tabel `stock` **hanya diubah oleh proses transaksi Anggota 3**, tidak pernah lewat form master |
| 3 → 4 | Anggota 3 menyediakan **satu fungsi penambah stok** (mis. `modules/transaksi/stok_functions.php`) yang juga dipanggil Anggota 4 saat penerimaan pembelian, supaya stok tidak bertambah dua kali dan tetap tercatat di kartu stok. `stock_transactions` sebaiknya punya kolom `ref_type` + `ref_id` (mis. `purchase_receipt`, 12) |
| 3 → 1 | Setelah stok berkurang, Anggota 3 memanggil `notify_low_stock($itemId, $warehouseId)` (sudah tersedia di `includes/functions.php`) |
| 3 → 1 | Kepala Unit hanya menyetujui permintaan unitnya sendiri → pakai `current_user()['hospital_unit_id']` |
| 5 → 1 | Cara memicu notifikasi jadwal kalibrasi (mis. dicek saat dashboard dibuka, H-7) |
| 1 ← 2, 3, 5 | Dashboard membaca `items`, `stock`, `stock_transactions`, `assets` → nama kolom harus dikabari ke Anggota 1 |
| 5 ← semua | Laporan membaca tabel semua anggota → jangan rename kolom tanpa kabar |

---

## 7. Alur Kerja Git

```bash
# Sebelum mulai kerja
git checkout main
git pull

# Buat branch: anggotaX/nama-fitur
git checkout -b anggota3/barang-masuk

# Setelah selesai sebagian
git add .
git commit -m "Tambah form dan proses simpan barang masuk"
git push -u origin anggota3/barang-masuk
```

Lalu buka GitHub → **Compare & pull request** → minta review → **Merge** oleh Anggota 1.

**Aturan:**
1. Tidak ada push langsung ke `main`.
2. Satu Pull Request = satu fitur. Jangan menumpuk seminggu kerja dalam satu PR.
3. Pesan commit menjelaskan apa yang berubah ("Tambah validasi stok minus", bukan "update").
4. Pastikan halamanmu jalan di XAMPP sebelum membuat PR.
5. Jangan commit password, file `.local.php`, atau isi folder `uploads/`.
6. Mengubah tabel/kolom yang dipakai anggota lain → kabari grup **sebelum** merge.