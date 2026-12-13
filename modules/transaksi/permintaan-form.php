<?php
/** Pengajuan permintaan barang oleh unit (Anggota 3) */
require_once __DIR__ . '/../../includes/bootstrap.php';
require_role([ROLE_KEPALA_UNIT]);
require_once __DIR__ . '/_helpers.php';

$isAdmin = current_user()['role_code'] === ROLE_ADMIN;
$myUnit  = (int) current_user()['hospital_unit_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $newId = 0;
    $ok = trx_run(function () use ($pdo, $isAdmin, $myUnit, &$newId) {
        $date    = trx_date((string) ($_POST['request_date'] ?? ''));
        $purpose = trx_text('purpose', 255, true, 'Tujuan penggunaan');
        $unitId  = $isAdmin ? (int) ($_POST['hospital_unit_id'] ?? 0) : $myUnit; // unit tidak bisa dipalsukan
        $unit    = trx_row('SELECT id, unit_name FROM hospital_units WHERE id = ? AND is_active = 1', [$unitId], 'Akun Anda belum terhubung ke unit aktif.');
        $items   = trx_item_rows();

        $no = generate_number('PMT', 'requests', 'request_no');
        $pdo->prepare('INSERT INTO requests (request_no, request_date, hospital_unit_id, purpose, form_token, created_by) VALUES (?,?,?,?,?,?)')
            ->execute([$no, $date, $unit['id'], $purpose, trx_token(), current_user()['id']]);
        $newId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO request_details (request_id, item_id, quantity) VALUES (?,?,?)');
        foreach ($items as $itemId => $qty) {
            $ins->execute([$newId, $itemId, $qty]);
        }
        log_activity('create', 'transaksi', "Permintaan {$no} dari {$unit['unit_name']}", 'requests', $newId);
        foreach (trx_all('SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = ? AND u.hospital_unit_id = ? AND u.is_active = 1', [ROLE_KEPALA_UNIT, $unit['id']]) as $k) {
            notify_user((int) $k['id'], 'permintaan', 'Permintaan menunggu persetujuan', "{$no} dari {$unit['unit_name']}", 'modules/transaksi/permintaan-detail.php?id=' . $newId);
        }
        flash('success', "Permintaan {$no} diajukan, menunggu persetujuan kepala unit.");
    });
    redirect($ok ? 'modules/transaksi/permintaan-detail.php?id=' . $newId : 'modules/transaksi/permintaan-form.php');
}

$pageTitle = 'Ajukan Permintaan';
require __DIR__ . '/../../layouts/header.php';
?>
<div class="card">
    <div class="card-header">Formulir Permintaan Barang</div>
    <div class="card-body">
        <form method="post" class="row g-3">
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= bin2hex(random_bytes(16)) ?>">
            <div class="col-md-4"><label class="form-label">Tanggal permintaan *</label><input type="date" name="request_date" class="form-control" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required></div>
            <div class="col-md-8"><label class="form-label">Unit *</label>
                <select name="hospital_unit_id" class="form-select" <?= $isAdmin ? 'required' : 'disabled' ?>>
                    <?php foreach (trx_all('SELECT id, unit_name FROM hospital_units WHERE is_active = 1 ORDER BY unit_name') as $u): ?>
                        <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $myUnit ? 'selected' : '' ?>><?= e($u['unit_name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="col-12"><label class="form-label">Tujuan penggunaan *</label><input type="text" name="purpose" class="form-control" maxlength="255" required></div>
            <?php $pageScripts = trx_item_inputs(); ?>
            <div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-primary">Ajukan</button><a class="btn btn-light" href="<?= e(url('modules/transaksi/permintaan.php')) ?>">Batal</a></div>
        </form>
    </div>
</div>
<?php require __DIR__ . '/../../layouts/footer.php'; ?>
