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

-- ---------------------------------------------------------------------
-- 1. PERMINTAAN PEMBELIAN (purchase_requests)
--    Prefix nomor otomatis: PR (contoh: PR-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_requests (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pr_no            VARCHAR(30)  NOT NULL,
    pr_date          DATE         NOT NULL,
    hospital_unit_id INT UNSIGNED NULL,       -- unit pemohon (opsional, NULL jika pengadaan stok gudang)
    warehouse_id     INT UNSIGNED NULL,       -- gudang tujuan pemenuhan stok
    needed_date      DATE         NULL,
    priority         ENUM('rendah','normal','tinggi','cito') NOT NULL DEFAULT 'normal',
    notes            TEXT         NULL,
    status           ENUM('draft','menunggu','disetujui','ditolak','diproses_po','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by      INT UNSIGNED NULL,
    approved_at      DATETIME     NULL,
    reject_reason    VARCHAR(255) NULL,
    form_token       CHAR(32)     NULL,
    created_by       INT UNSIGNED NOT NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pr_no (pr_no),
    UNIQUE KEY uq_pr_token (form_token),
    KEY idx_pr_date (pr_date),
    KEY idx_pr_status (status),
    KEY idx_pr_unit (hospital_unit_id),
    KEY idx_pr_warehouse (warehouse_id),
    KEY idx_pr_approved_by (approved_by),
    KEY idx_pr_created_by (created_by),
    CONSTRAINT fk_pr_unit        FOREIGN KEY (hospital_unit_id) REFERENCES hospital_units (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pr_warehouse   FOREIGN KEY (warehouse_id)     REFERENCES warehouses (id)     ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pr_approved_by FOREIGN KEY (approved_by)      REFERENCES users (id)          ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pr_created_by  FOREIGN KEY (created_by)       REFERENCES users (id)          ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. DETAIL PERMINTAAN PEMBELIAN (purchase_request_details)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_request_details (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_request_id INT UNSIGNED  NOT NULL,
    item_id             INT UNSIGNED  NOT NULL,
    quantity            INT UNSIGNED  NOT NULL,
    estimated_price     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes               VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_prd_pr_item (purchase_request_id, item_id),
    KEY idx_prd_item (item_id),
    CONSTRAINT fk_prd_pr   FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_prd_item FOREIGN KEY (item_id)             REFERENCES items (id)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. SURAT PESANAN PEMBELIAN (purchase_orders)
--    Prefix nomor otomatis: PO (contoh: PO-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_orders (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    po_no               VARCHAR(30)   NOT NULL,
    po_date             DATE          NOT NULL,
    expected_date       DATE          NULL,
    purchase_request_id INT UNSIGNED  NULL,   -- NULL jika PO dibuat langsung tanpa PR
    supplier_id         INT UNSIGNED  NOT NULL,
    warehouse_id        INT UNSIGNED  NOT NULL,
    subtotal            DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    tax_percent         DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    tax_amount          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    discount_amount     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_amount        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    payment_terms       VARCHAR(100)  NULL,
    notes               TEXT          NULL,
    status              ENUM('draft','menunggu','disetujui','ditolak','dikirim','diterima_sebagian','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by         INT UNSIGNED  NULL,
    approved_at         DATETIME      NULL,
    reject_reason       VARCHAR(255)  NULL,
    form_token          CHAR(32)      NULL,
    created_by          INT UNSIGNED  NOT NULL,
    created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_po_no (po_no),
    UNIQUE KEY uq_po_token (form_token),
    KEY idx_po_date (po_date),
    KEY idx_po_status (status),
    KEY idx_po_pr (purchase_request_id),
    KEY idx_po_supplier (supplier_id),
    KEY idx_po_warehouse (warehouse_id),
    KEY idx_po_approved_by (approved_by),
    KEY idx_po_created_by (created_by),
    CONSTRAINT fk_po_pr          FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_po_supplier    FOREIGN KEY (supplier_id)         REFERENCES suppliers (id)         ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_po_warehouse   FOREIGN KEY (warehouse_id)        REFERENCES warehouses (id)        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_po_approved_by FOREIGN KEY (approved_by)         REFERENCES users (id)             ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_po_created_by  FOREIGN KEY (created_by)          REFERENCES users (id)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. DETAIL SURAT PESANAN PEMBELIAN (purchase_order_details)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_order_details (
    id                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_order_id INT UNSIGNED  NOT NULL,
    item_id           INT UNSIGNED  NOT NULL,
    quantity          INT UNSIGNED  NOT NULL,
    received_quantity INT UNSIGNED  NOT NULL DEFAULT 0,
    unit_price        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    subtotal          DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    notes             VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pod_po_item (purchase_order_id, item_id),
    KEY idx_pod_item (item_id),
    CONSTRAINT fk_pod_po   FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pod_item FOREIGN KEY (item_id)           REFERENCES items (id)           ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. PENERIMAAN PEMBELIAN (purchase_receipts)
--    Prefix nomor otomatis: PNR (contoh: PNR-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_receipts (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_no        VARCHAR(30)  NOT NULL,
    receipt_date      DATETIME     NOT NULL,
    purchase_order_id INT UNSIGNED NOT NULL,
    supplier_id       INT UNSIGNED NOT NULL,
    warehouse_id      INT UNSIGNED NOT NULL,
    delivery_note_no  VARCHAR(50)  NULL,      -- nomor surat jalan pemasok
    invoice_no        VARCHAR(50)  NULL,      -- nomor faktur/invoice pemasok
    proof_file        VARCHAR(255) NULL,
    notes             TEXT         NULL,
    status            ENUM('draft','diterima','dibatalkan') NOT NULL DEFAULT 'diterima',
    received_by       INT UNSIGNED NOT NULL,
    created_by        INT UNSIGNED NOT NULL,
    form_token        CHAR(32)     NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pnr_no (receipt_no),
    UNIQUE KEY uq_pnr_token (form_token),
    KEY idx_pnr_date (receipt_date),
    KEY idx_pnr_status (status),
    KEY idx_pnr_po (purchase_order_id),
    KEY idx_pnr_supplier (supplier_id),
    KEY idx_pnr_warehouse (warehouse_id),
    KEY idx_pnr_received_by (received_by),
    KEY idx_pnr_created_by (created_by),
    CONSTRAINT fk_pnr_po          FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_supplier    FOREIGN KEY (supplier_id)       REFERENCES suppliers (id)       ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_warehouse   FOREIGN KEY (warehouse_id)      REFERENCES warehouses (id)      ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_received_by FOREIGN KEY (received_by)       REFERENCES users (id)           ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnr_created_by  FOREIGN KEY (created_by)        REFERENCES users (id)           ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. DETAIL PENERIMAAN PEMBELIAN (purchase_receipt_details)
--    stock_transaction_id terhubung ke stock_transactions (Anggota 3)
--    saat penerimaan memanggil stok_catat('barang_masuk', ...).
-- ---------------------------------------------------------------------
CREATE TABLE purchase_receipt_details (
    id                       INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_receipt_id      INT UNSIGNED  NOT NULL,
    purchase_order_detail_id INT UNSIGNED  NULL,
    item_id                  INT UNSIGNED  NOT NULL,
    quantity_received        INT UNSIGNED  NOT NULL,
    unit_price               DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    batch_no                 VARCHAR(50)   NULL,
    expiry_date              DATE          NULL,
    item_condition           ENUM('baik','rusak','tidak_sesuai') NOT NULL DEFAULT 'baik',
    stock_transaction_id     INT UNSIGNED  NULL,
    notes                    VARCHAR(255)  NULL,
    PRIMARY KEY (id),
    KEY idx_pnrd_receipt (purchase_receipt_id),
    KEY idx_pnrd_pod (purchase_order_detail_id),
    KEY idx_pnrd_item (item_id),
    KEY idx_pnrd_stock_trx (stock_transaction_id),
    CONSTRAINT fk_pnrd_receipt   FOREIGN KEY (purchase_receipt_id)      REFERENCES purchase_receipts (id)      ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_pnrd_pod       FOREIGN KEY (purchase_order_detail_id) REFERENCES purchase_order_details (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_pnrd_item      FOREIGN KEY (item_id)                  REFERENCES items (id)                  ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pnrd_stock_trx FOREIGN KEY (stock_transaction_id)     REFERENCES stock_transactions (id)     ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 7. RETUR PEMBELIAN (purchase_returns)
--    Prefix nomor otomatis: RTR (contoh: RTR-202612-0001)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_returns (
    id                  INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    return_no           VARCHAR(30)   NOT NULL,
    return_date         DATE          NOT NULL,
    purchase_receipt_id INT UNSIGNED  NOT NULL,
    purchase_order_id   INT UNSIGNED  NULL,
    supplier_id         INT UNSIGNED  NOT NULL,
    warehouse_id        INT UNSIGNED  NOT NULL,
    reason              VARCHAR(255)  NOT NULL,
    resolution          ENUM('tukar_barang','potong_tagihan','refund') NOT NULL DEFAULT 'tukar_barang',
    total_amount        DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    status              ENUM('menunggu','disetujui','dikirim_ke_supplier','selesai','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu',
    approved_by         INT UNSIGNED  NULL,
    approved_at         DATETIME      NULL,
    notes               TEXT          NULL,
    form_token          CHAR(32)      NULL,
    created_by          INT UNSIGNED  NOT NULL,
    created_at          DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME      NULL ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_rtr_no (return_no),
    UNIQUE KEY uq_rtr_token (form_token),
    KEY idx_rtr_date (return_date),
    KEY idx_rtr_status (status),
    KEY idx_rtr_receipt (purchase_receipt_id),
    KEY idx_rtr_po (purchase_order_id),
    KEY idx_rtr_supplier (supplier_id),
    KEY idx_rtr_warehouse (warehouse_id),
    KEY idx_rtr_approved_by (approved_by),
    KEY idx_rtr_created_by (created_by),
    CONSTRAINT fk_rtr_receipt     FOREIGN KEY (purchase_receipt_id) REFERENCES purchase_receipts (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtr_po          FOREIGN KEY (purchase_order_id)   REFERENCES purchase_orders (id)   ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_rtr_supplier    FOREIGN KEY (supplier_id)         REFERENCES suppliers (id)         ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtr_warehouse   FOREIGN KEY (warehouse_id)        REFERENCES warehouses (id)        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtr_approved_by FOREIGN KEY (approved_by)         REFERENCES users (id)             ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_rtr_created_by  FOREIGN KEY (created_by)          REFERENCES users (id)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 8. DETAIL RETUR PEMBELIAN (purchase_return_details)
-- ---------------------------------------------------------------------
CREATE TABLE purchase_return_details (
    id                         INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    purchase_return_id         INT UNSIGNED  NOT NULL,
    purchase_receipt_detail_id INT UNSIGNED  NULL,
    item_id                    INT UNSIGNED  NOT NULL,
    quantity                   INT UNSIGNED  NOT NULL,
    unit_price                 DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    subtotal                   DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    batch_no                   VARCHAR(50)   NULL,
    reason                     VARCHAR(255)  NULL,
    stock_transaction_id       INT UNSIGNED  NULL,
    PRIMARY KEY (id),
    KEY idx_rtrd_return (purchase_return_id),
    KEY idx_rtrd_pnrd (purchase_receipt_detail_id),
    KEY idx_rtrd_item (item_id),
    KEY idx_rtrd_stock_trx (stock_transaction_id),
    CONSTRAINT fk_rtrd_return    FOREIGN KEY (purchase_return_id)         REFERENCES purchase_returns (id)         ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_rtrd_pnrd      FOREIGN KEY (purchase_receipt_detail_id) REFERENCES purchase_receipt_details (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_rtrd_item      FOREIGN KEY (item_id)                    REFERENCES items (id)                    ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_rtrd_stock_trx FOREIGN KEY (stock_transaction_id)       REFERENCES stock_transactions (id)       ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================================================================
-- DATA DEMO AWAL (HANYA UNTUK PENGUJIAN MODUL PENGADAAN)
-- Referensi user: 3=kepalaunit, 4=pengadaan, 6=manajemen, 2=gudang
-- =====================================================================

-- [DATA DEMO] 2 Purchase Request
INSERT INTO purchase_requests
(id, pr_no, pr_date, hospital_unit_id, warehouse_id, needed_date, priority, notes, status, approved_by, approved_at, created_by) VALUES
(1, 'PR-202612-0001', '2026-12-01', 1, 1, '2026-12-05', 'tinggi', '[DATA DEMO] Pengadaan restock sarung tangan dan kasa steril untuk IGD & Gudang Pusat.', 'selesai', 6, '2026-12-01 14:00:00', 4),
(2, 'PR-202612-0002', '2026-12-10', 2, 2, '2026-12-18', 'normal', '[DATA DEMO] Pengajuan tambahan antiseptik dan termometer untuk Rawat Inap Mawar.', 'menunggu', NULL, NULL, 3);

INSERT INTO purchase_request_details
(id, purchase_request_id, item_id, quantity, estimated_price, notes) VALUES
(1, 1, 2, 30, 65000.00,  '[DATA DEMO] Stok menipis di bawah minimum'),
(2, 1, 4, 50, 18000.00,  '[DATA DEMO] Kebutuhan tindakan triase IGD'),
(3, 2, 7, 20, 48000.00,  '[DATA DEMO] Persiapan stok cairan antiseptik'),
(4, 2, 9,  4, 410000.00, '[DATA DEMO] Penggantian termometer unit');

-- [DATA DEMO] 2 Purchase Order
INSERT INTO purchase_orders
(id, po_no, po_date, expected_date, purchase_request_id, supplier_id, warehouse_id, subtotal, tax_percent, tax_amount, discount_amount, total_amount, payment_terms, notes, status, approved_by, approved_at, created_by) VALUES
(1, 'PO-202612-0001', '2026-12-02', '2026-12-05', 1, 1, 1, 2850000.00, 11.00, 313500.00, 0.00, 3163500.00, 'Net 30', '[DATA DEMO] PO pemenuhan PR-202612-0001 ke PT Medika Nusantara Jaya.', 'selesai', 6, '2026-12-02 10:30:00', 4),
(2, 'PO-202612-0002', '2026-12-12', '2026-12-19', NULL, 3, 2, 1450000.00, 11.00, 159500.00, 0.00, 1609500.00, 'Net 14', '[DATA DEMO] PO langsung restock cairan infus NaCl 0.9% untuk Gudang Farmasi.', 'disetujui', 6, '2026-12-12 15:15:00', 4);

INSERT INTO purchase_order_details
(id, purchase_order_id, item_id, quantity, received_quantity, unit_price, subtotal, notes) VALUES
(1, 1, 2, 30, 30, 65000.00, 1950000.00, '[DATA DEMO] Sarung Tangan Nitril Non-Powder'),
(2, 1, 4, 50, 50, 18000.00,  900000.00, '[DATA DEMO] Kasa Steril 16x16 cm'),
(3, 2, 5, 100, 0, 14500.00, 1450000.00, '[DATA DEMO] Cairan Infus NaCl 0.9% 500 ml');

-- [DATA DEMO] 1 Penerimaan Pembelian (atas PO-202612-0001)
INSERT INTO purchase_receipts
(id, receipt_no, receipt_date, purchase_order_id, supplier_id, warehouse_id, delivery_note_no, invoice_no, notes, status, received_by, created_by) VALUES
(1, 'PNR-202612-0001', '2026-12-05 09:45:00', 1, 1, 1, 'SJ-MNJ-20261205', 'INV-MNJ-0081', '[DATA DEMO] Penerimaan barang PO-202612-0001 di Gudang Logistik Pusat.', 'diterima', 2, 4);

INSERT INTO purchase_receipt_details
(id, purchase_receipt_id, purchase_order_detail_id, item_id, quantity_received, unit_price, batch_no, expiry_date, item_condition, stock_transaction_id, notes) VALUES
(1, 1, 1, 2, 30, 65000.00, 'BCH-NT-2612', '2027-12-31', 'baik', NULL, '[DATA DEMO] 28 box baik, 2 box terdeteksi kemasan penyok saat QC'),
(2, 1, 2, 4, 50, 18000.00, 'BCH-KS-2612', '2027-09-30', 'baik', NULL, '[DATA DEMO] Seluruh kemasan steril dalam kondisi baik');

-- [DATA DEMO] 1 Retur Pembelian (atas PNR-202612-0001)
INSERT INTO purchase_returns
(id, return_no, return_date, purchase_receipt_id, purchase_order_id, supplier_id, warehouse_id, reason, resolution, total_amount, status, approved_by, approved_at, notes, created_by) VALUES
(1, 'RTR-202612-0001', '2026-12-06', 1, 1, 1, 1, '[DATA DEMO] Kemasan luar 2 box sarung tangan penyok dan segel terbuka', 'tukar_barang', 130000.00, 'disetujui', 6, '2026-12-06 11:20:00', '[DATA DEMO] Menunggu penggantian unit baru dari PT Medika Nusantara Jaya.', 4);

INSERT INTO purchase_return_details
(id, purchase_return_id, purchase_receipt_detail_id, item_id, quantity, unit_price, subtotal, batch_no, reason, stock_transaction_id) VALUES
(1, 1, 1, 2, 2, 65000.00, 130000.00, 'BCH-NT-2612', '[DATA DEMO] Segel box terbuka saat pengecekan gudang', NULL);
