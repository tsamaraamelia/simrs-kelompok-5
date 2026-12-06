<?php
/**
 * LAYOUT BERSAMA – bagian bawah halaman (milik Anggota 1)
 */
?>
        </main>
<?php if (current_user()): ?>
        <footer class="app-footer">
            &copy; <?= date('Y') ?> <?= e(HOSPITAL_NAME) ?> &middot; <?= e(APP_NAME) ?>
        </footer>
    </div><!-- /.app-main -->
</div><!-- /.app-wrapper -->
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>?v=<?= filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
<?php if (!empty($pageScripts)) echo $pageScripts; /* script khusus halaman, mis. Chart.js */ ?>
</body>
</html>