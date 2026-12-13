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
--    transaction_type: barang_masuk, barang_keluar, mutasi_masuk, mutasi_keluar,
--    serta 'masuk' / 'keluar' untuk koreksi (ref_type: reversal atau opname).
--    Baris tidak pernah dihapus: koreksi dilakukan lewat baris pembalik.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS stock_transactions (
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

-- ---------------------------------------------------------------------
-- 2. PERMINTAAN BARANG
--    status: menunggu -> disetujui (kepala unit) -> diproses (gudang) -> selesai
--            atau ditolak
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS requests (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_no       VARCHAR(30)  NOT NULL,
    request_date     DATE         NOT NULL,
    hospital_unit_id INT UNSIGNED NOT NULL,
    purpose          VARCHAR(255) NOT NULL,
    status           ENUM('menunggu','disetujui','ditolak','diproses','selesai') NOT NULL DEFAULT 'menunggu',
    approved_by      INT UNSIGNED NULL,
    approved_at      DATETIME     NULL,
    processed_by     INT UNSIGNED NULL,
    processed_at     DATETIME     NULL,
    completed_at     DATETIME     NULL,
    reject_reason    VARCHAR(150) NULL,
    form_token   CHAR(32)     NULL,
    created_by   INT UNSIGNED NOT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_req_no (request_no),
    UNIQUE KEY uq_req_token (form_token),
    CONSTRAINT fk_req_unit      FOREIGN KEY (hospital_unit_id) REFERENCES hospital_units (id),
    CONSTRAINT fk_req_approver  FOREIGN KEY (approved_by)      REFERENCES users (id),
    CONSTRAINT fk_req_processor FOREIGN KEY (processed_by)     REFERENCES users (id),
    CONSTRAINT fk_req_user      FOREIGN KEY (created_by)       REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS request_details (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id INT UNSIGNED NOT NULL,
    item_id    INT UNSIGNED NOT NULL,
    quantity   INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reqd (request_id, item_id),
    CONSTRAINT fk_reqd_req  FOREIGN KEY (request_id) REFERENCES requests (id) ON DELETE CASCADE,
    CONSTRAINT fk_reqd_item FOREIGN KEY (item_id)    REFERENCES items (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. MUTASI ANTAR GUDANG
--    menunggu -> dikirim (disetujui, stok asal berkurang) -> diterima (stok tujuan bertambah)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS stock_transfers (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_no       VARCHAR(30)  NOT NULL,
    transfer_date     DATE         NOT NULL,
    from_warehouse_id INT UNSIGNED NOT NULL,
    to_warehouse_id   INT UNSIGNED NOT NULL,
    notes             VARCHAR(255) NULL,
    status            ENUM('menunggu','dikirim','diterima','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by       INT UNSIGNED NULL,
    approved_at       DATETIME     NULL,
    received_by       INT UNSIGNED NULL,
    received_at       DATETIME     NULL,
    reject_reason     VARCHAR(150) NULL,
    form_token   CHAR(32)     NULL,
    created_by   INT UNSIGNED NOT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_trf_no (transfer_no),
    UNIQUE KEY uq_trf_token (form_token),
    CONSTRAINT fk_trf_from     FOREIGN KEY (from_warehouse_id) REFERENCES warehouses (id),
    CONSTRAINT fk_trf_to       FOREIGN KEY (to_warehouse_id)   REFERENCES warehouses (id),
    CONSTRAINT fk_trf_approver FOREIGN KEY (approved_by)       REFERENCES users (id),
    CONSTRAINT fk_trf_receiver FOREIGN KEY (received_by)       REFERENCES users (id),
    CONSTRAINT fk_trf_user     FOREIGN KEY (created_by)        REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_transfer_details (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_id INT UNSIGNED NOT NULL,
    item_id     INT UNSIGNED NOT NULL,
    quantity    INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_trfd (transfer_id, item_id),
    CONSTRAINT fk_trfd_trf  FOREIGN KEY (transfer_id) REFERENCES stock_transfers (id) ON DELETE CASCADE,
    CONSTRAINT fk_trfd_item FOREIGN KEY (item_id)     REFERENCES items (id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. STOK OPNAME
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS stock_opname (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    opname_no     VARCHAR(30)  NOT NULL,
    opname_date   DATE         NOT NULL,
    warehouse_id  INT UNSIGNED NOT NULL,
    notes         VARCHAR(255) NULL,
    status        ENUM('menunggu','disetujui','ditolak') NOT NULL DEFAULT 'menunggu',
    approved_by   INT UNSIGNED NULL,
    approved_at   DATETIME     NULL,
    reject_reason VARCHAR(150) NULL,
    form_token   CHAR(32)     NULL,
    created_by   INT UNSIGNED NOT NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_so_no (opname_no),
    UNIQUE KEY uq_so_token (form_token),
    CONSTRAINT fk_so_wh       FOREIGN KEY (warehouse_id) REFERENCES warehouses (id),
    CONSTRAINT fk_so_approver FOREIGN KEY (approved_by)  REFERENCES users (id),
    CONSTRAINT fk_so_user     FOREIGN KEY (created_by)   REFERENCES users (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_opname_details (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    opname_id    INT UNSIGNED NOT NULL,
    item_id      INT UNSIGNED NOT NULL,
    system_qty   INT UNSIGNED NOT NULL,
    physical_qty INT UNSIGNED NOT NULL,
    difference   INT          NOT NULL,
    notes        VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sod (opname_id, item_id),
    CONSTRAINT fk_sod_so   FOREIGN KEY (opname_id) REFERENCES stock_opname (id) ON DELETE CASCADE,
    CONSTRAINT fk_sod_item FOREIGN KEY (item_id)   REFERENCES items (id)
) ENGINE=InnoDB;
