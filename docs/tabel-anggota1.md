# Dokumentasi Tabel – Anggota 1

File: `database/01_core_anggota1.sql`

## `roles`
Daftar peran pengguna. Isinya tetap (6 baris), tidak dikelola lewat aplikasi.

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| code | VARCHAR(30) UNIQUE | Kode yang dipakai di kode program (`ROLE_...` di `config/app.php`) |
| name | VARCHAR(50) | Nama tampilan |
| description | VARCHAR(255) | |

| id | code | name |
|---|---|---|
| 1 | admin | Admin |
| 2 | petugas_gudang | Petugas Gudang |
| 3 | kepala_unit | Kepala Unit |
| 4 | petugas_pengadaan | Petugas Pengadaan |
| 5 | petugas_ipsrs | Petugas IPSRS |
| 6 | manajemen | Manajemen |

## `users`
Akun pengguna. **Dirujuk oleh tabel semua anggota** (`created_by`, `approved_by`, dll).

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| name | VARCHAR(100) | Nama lengkap |
| username | VARCHAR(50) UNIQUE | Untuk login |
| email | VARCHAR(100) UNIQUE | |
| password_hash | VARCHAR(255) | Hasil `password_hash()`. Jangan pernah menyimpan password asli |
| role_id | INT UNSIGNED FK → roles.id | |
| hospital_unit_id | INT UNSIGNED NULL | Unit yang dipimpin (Kepala Unit). FK ke `hospital_units` ditambahkan di file 02 |
| is_active | TINYINT(1) | 1 = aktif, 0 = nonaktif (tidak bisa login, langsung ter-logout) |
| last_login_at | DATETIME NULL | |
| created_at / updated_at | DATETIME | |

**Catatan untuk anggota lain:**
- Untuk kolom pencatat user, pakai `INT UNSIGNED` + `REFERENCES users (id)`.
- Ambil ID user yang login dengan `current_user()['id']` atau `$_SESSION['user_id']`.
- User yang sudah punya transaksi **tidak boleh dihapus**, hanya dinonaktifkan. Foreign key dengan `ON DELETE RESTRICT` di tabel kalian akan menjaga ini.

## `audit_logs`
Catatan semua aktivitas. Diisi lewat `log_activity()`, jangan INSERT manual.

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| user_id | INT UNSIGNED NULL FK → users.id | NULL untuk login gagal |
| action | VARCHAR(30) | create, update, delete, approve, reject, cancel, export, login, logout, login_failed |
| module | VARCHAR(50) | Nama folder modul |
| description | VARCHAR(500) | Keterangan yang bisa dibaca manusia, sertakan nomor dokumen |
| ref_table / ref_id | | Tabel & ID data yang diubah |
| ip_address, user_agent | | Diisi otomatis |
| created_at | DATETIME | Diisi otomatis |

## `notifications`
Notifikasi per user (muncul di ikon lonceng). Diisi lewat `notify_user()` / `notify_role()`.

| Kolom | Tipe | Keterangan |
|---|---|---|
| id | INT UNSIGNED PK | |
| user_id | INT UNSIGNED FK → users.id | Penerima |
| type | VARCHAR(30) | stok_minimum, permintaan, kalibrasi, pengadaan, pemeliharaan, sistem |
| title | VARCHAR(150) | |
| message | VARCHAR(255) | |
| link | VARCHAR(255) NULL | Path internal, mis. `modules/transaksi/permintaan.php?id=5` |
| is_read, read_at | | Diisi saat notifikasi diklik |
| created_at | DATETIME | |

## Tabel anggota lain yang dibutuhkan Anggota 1 (dashboard & notifikasi)

| Kebutuhan | Tabel | Pemilik | Kolom yang perlu dikonfirmasi |
|---|---|---|---|
| Total jenis barang | items | 2 | status aktif |
| Total stok & stok minimum | stock, items | 2 | jumlah stok, stok minimum |
| Barang masuk/keluar & grafik | stock_transactions | 3 | jenis transaksi, tanggal, jumlah |
| Notifikasi permintaan | requests | 3 | status, unit pemohon |
| Total aset & barang rusak | assets | 5 | kondisi aset |
| Notifikasi kalibrasi | calibration_records | 5 | tanggal kalibrasi berikutnya |
