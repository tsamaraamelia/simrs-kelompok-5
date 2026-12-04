-- =====================================================================
-- 03_transaksi_anggota3.sql  (milik Anggota 3: Transaksi Logistik)
-- Tabel : stock_transactions, requests, request_details, stock_transfers, stock_transfer_details, stock_opname, stock_opname_details
-- =====================================================================
-- Aturan:
--  * Semua primary key: id INT UNSIGNED NOT NULL AUTO_INCREMENT
--  * Semua foreign key: INT UNSIGNED (tipe HARUS sama persis dengan kolom yang dirujuk)
--  * Kolom pencatat user (created_by, approved_by, ...) -> REFERENCES users (id)
--  * Kolom nomor otomatis (transaction_no, po_no, ...) wajib UNIQUE
--  * ENGINE=InnoDB (wajib supaya foreign key dan database transaction berfungsi)
--  * Pakai CREATE TABLE biasa (database dibuat ulang lewat file 00)
--  * Hanya pemilik file yang mengedit file ini
-- Bergantung pada: users (01), items, warehouses, hospital_units, stock (02).
-- =====================================================================
USE simrs_inventaris;

-- (tulis CREATE TABLE dan data contoh di bawah ini)
