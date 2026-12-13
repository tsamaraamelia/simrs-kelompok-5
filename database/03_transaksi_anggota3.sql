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

-- ---------------------------------------------------------------------
-- 1. BUKU BESAR STOK (stock_transactions)
--    Setiap perubahan stock.quantity = tepat satu baris di sini (kartu stok).
--    transaction_type: 'barang_masuk' atau 'keluar' (pembatalan barang masuk,
--    ditandai ref_type = 'reversal'). Jenis lain menyusul per fitur.
--    Baris tidak pernah dihapus: koreksi dilakukan lewat baris pembalik.
-- ---------------------------------------------------------------------
CREATE TABLE stock_transactions (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    transaction_no   VARCHAR(30)   NOT NULL,
    transaction_type VARCHAR(30)   NOT NULL,
    transaction_date DATETIME      NOT NULL,
    item_id          INT UNSIGNED  NOT NULL,
    warehouse_id     INT UNSIGNED  NOT NULL,
    quantity         INT UNSIGNED  NOT NULL,
    balance_after    INT UNSIGNED  NOT NULL,            -- saldo gudang setelah transaksi
    unit_price       DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    source           VARCHAR(150)  NULL,                -- asal barang
    hospital_unit_id INT UNSIGNED  NULL,                -- unit penerima (barang keluar)
    invoice_no       VARCHAR(50)   NULL,
    batch_no         VARCHAR(50)   NULL,
    expiry_date      DATE          NULL,
    proof_file       VARCHAR(255)  NULL,
    notes            VARCHAR(255)  NULL,
    ref_type         VARCHAR(30)   NULL,                -- mis. purchase_receipt, reversal
    ref_id           INT UNSIGNED  NULL,
    reversal_of      INT UNSIGNED  NULL,                -- diisi pada baris pembalik
    form_token       CHAR(32)      NULL,                -- pencegah simpan ganda
    created_by       INT UNSIGNED  NOT NULL,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_st_no (transaction_no),
    UNIQUE KEY uq_st_reversal (reversal_of),            -- satu transaksi hanya bisa dibatalkan sekali
    UNIQUE KEY uq_st_token (form_token),
    KEY idx_st_item_wh (item_id, warehouse_id),
    KEY idx_st_type_date (transaction_type, transaction_date),
    CONSTRAINT fk_st_item      FOREIGN KEY (item_id)          REFERENCES items (id),
    CONSTRAINT fk_st_warehouse FOREIGN KEY (warehouse_id)     REFERENCES warehouses (id),
    CONSTRAINT fk_st_unit      FOREIGN KEY (hospital_unit_id) REFERENCES hospital_units (id),
    CONSTRAINT fk_st_reversal  FOREIGN KEY (reversal_of)      REFERENCES stock_transactions (id),
    CONSTRAINT fk_st_user      FOREIGN KEY (created_by)       REFERENCES users (id)
) ENGINE=InnoDB;
