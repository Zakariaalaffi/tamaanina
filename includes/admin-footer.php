<?php

declare(strict_types=1);

$adminExtraScripts = isset($adminExtraScripts) && is_array($adminExtraScripts)
    ? $adminExtraScripts
    : [];

?>
        </main>

        <footer class="admin-footer">
            <span>&copy; <?= date('Y') ?> طمأنينة</span>
            <span>لوحة إدارة المشروع الأكاديمي</span>
        </footer>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(app_url('assets/js/admin.js')) ?>?v=1.0.0"></script>

<?php foreach ($adminExtraScripts as $script): ?>
    <?php if (is_string($script) && trim($script) !== ''): ?>
        <script src="<?= e($script) ?>"></script>
    <?php endif; ?>
<?php endforeach; ?>

</body>
</html>
