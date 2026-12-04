-- =====================================================================
-- 04_pengadaan_anggota4.sql  (milik Anggota 4: Pengadaan & Pembelian)
-- Tabel : purchase_requests, purchase_request_details, purchase_orders, purchase_order_details,
--         purchase_receipts, purchase_receipt_details, purchase_returns, purchase_return_details
-- =====================================================================
-- Aturan:
--  * Semua primary key: id INT UNSIGNED NOT NULL AUTO_INCREMENT
--  * Semua foreign key: INT UNSIGNED (tipe HARUS sama persis dengan kolom yang dirujuk)
--  * Kolom pencatat user (created_by, approved_by, ...) -> REFERENCES users (id)
--  * Kolom nomor otomatis (transaction_no, po_no, ...) wajib UNIQUE
--  * ENGINE=InnoDB (wajib supaya foreign key dan database transaction berfungsi)
--  * Pakai CREATE TABLE biasa (database dibuat ulang lewat file 00)
--  * Hanya pemilik file yang mengedit file ini
-- Bergantung pada: users (01), items, suppliers, warehouses, hospital_units (02),
--                  stock_transactions (03) untuk integrasi penerimaan -> barang masuk.
-- =====================================================================
USE simrs_inventaris;

-- (tulis CREATE TABLE dan data contoh di bawah ini)
