<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';

require_admin_auth();

$pdo = db();
$period = (string) ($_GET['period'] ?? '30');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$allowedPeriods = [
    '7' => 'آخر 7 أيام',
    '30' => 'آخر 30 يومًا',
    'all' => 'كل المدة',
];

if (!array_key_exists($period, $allowedPeriods)) {
    $period = '30';
}

$whereSql = match ($period) {
    '7' => 'WHERE pv.visited_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)',
    '30' => 'WHERE pv.visited_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
    default => '',
};

$pageLabels = [
    'home' => 'الرئيسية',
    'subscription' => 'الاشتراك',
    'pin_verification' => 'التحقق من رمز البريد',
    'assessment' => 'التقييم',
    'result' => 'النتيجة',
];

$deviceLabels = [
    'desktop' => 'كمبيوتر',
    'mobile' => 'هاتف',
    'tablet' => 'جهاز لوحي',
    'unknown' => 'غير معروف',
];

try {
    $summaryStatement = $pdo->query(
        'SELECT
            COUNT(*) AS total_views,
            COUNT(
                DISTINCT fingerprint_hash
            ) AS unique_visitors,

            SUM(
                DATE(visited_at) = CURDATE()
            ) AS visits_today
         FROM page_views AS pv
         ' . $whereSql
    );
    $summary = $summaryStatement->fetch() ?: [];

    $byPageStatement = $pdo->query(
        'SELECT
            page_name,
            COUNT(*) AS total_views,
            COUNT(
                DISTINCT fingerprint_hash
            ) AS unique_visitors,

            SUM(
                DATE(visited_at) = CURDATE()
            ) AS visits_today
         FROM page_views AS pv
         ' . $whereSql . '
         GROUP BY page_name
         ORDER BY total_views DESC'
    );
    $pageSummary = $byPageStatement->fetchAll();

    $countStatement = $pdo->query(
        'SELECT COUNT(*)
         FROM page_views AS pv
         ' . $whereSql
    );
    $totalRows = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $visitsStatement = $pdo->prepare(
        'SELECT
            pv.page_name,
            pv.device_type,
            pv.browser,
            pv.visited_at,
            u.email
         FROM page_views AS pv
         LEFT JOIN users AS u ON u.id = pv.user_id
         ' . $whereSql . '
         ORDER BY pv.visited_at DESC
         LIMIT :limit OFFSET :offset'
    );
    $visitsStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $visitsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $visitsStatement->execute();
    $recentVisits = $visitsStatement->fetchAll();
} catch (Throwable $exception) {
    log_app_error('Admin Page Views', $exception);
    $summary = [];
    $pageSummary = [];
    $recentVisits = [];
    $totalRows = 0;
    $totalPages = 1;
    set_flash_message('danger', 'تعذر تحميل إحصاءات الزيارات.');
}

$adminPageTitle = 'مشاهدات الصفحات';
$adminPageSubtitle = 'إحصاءات بسيطة تحافظ على الخصوصية ولا تخزن عناوين IP الخام';
$adminActivePage = 'page_views';

require_once __DIR__ . '/../includes/admin-header.php';

?>

<section class="admin-grid-stats">
    <article class="admin-stat-card" style="--stat-color:#0f766e;--stat-soft:#dff7f3;">
        <div class="admin-stat-head">
            <div>
                <p class="admin-stat-label">إجمالي المشاهدات</p>
                <p class="admin-stat-value"><?= number_format((int) ($summary['total_views'] ?? 0)) ?></p>
            </div>
            <span class="admin-stat-icon"><i class="fa-solid fa-eye"></i></span>
        </div>
        <div class="admin-stat-meta"><?= e($allowedPeriods[$period]) ?></div>
    </article>

    <article class="admin-stat-card" style="--stat-color:#175cd3;--stat-soft:#eff8ff;">
        <div class="admin-stat-head">
            <div>
                <p class="admin-stat-label">الزوار التقريبيون</p>
                <p class="admin-stat-value"><?= number_format((int) ($summary['unique_visitors'] ?? 0)) ?></p>
            </div>
            <span class="admin-stat-icon"><i class="fa-solid fa-user-group"></i></span>
        </div>
        <div class="admin-stat-meta">حسب بصمة المتصفح الفريدة</div>
    </article>

    <article class="admin-stat-card" style="--stat-color:#7a5af8;--stat-soft:#f4f3ff;">
        <div class="admin-stat-head">
            <div>
                <p class="admin-stat-label">زيارات اليوم</p>
                <p class="admin-stat-value"><?= number_format((int) ($summary['visits_today'] ?? 0)) ?></p>
            </div>
            <span class="admin-stat-icon"><i class="fa-solid fa-calendar-day"></i></span>
        </div>
        <div class="admin-stat-meta">منذ بداية اليوم الحالي</div>
    </article>
</section>

<form method="get" class="admin-filter-bar">
    <div class="row g-3 align-items-end">
        <div class="col-lg-8">
            <label for="period" class="form-label fw-bold">الفترة الزمنية</label>
            <select class="form-select" id="period" name="period">
                <?php foreach ($allowedPeriods as $value => $label): ?>
                    <option value="<?= e($value) ?>" <?= $period === $value ? 'selected' : '' ?>>
                        <?= e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-lg-4">
            <button type="submit" class="admin-btn admin-btn-primary w-100">
                تطبيق الفلتر
            </button>
        </div>
    </div>
</form>

<section class="admin-card admin-table-card mb-4">
    <header class="admin-card-header">
        <div>
            <h2>المشاهدات حسب الصفحة</h2>
            <p>إجمالي المشاهدات والبصمات الفريدة وزيارات اليوم</p>
        </div>
    </header>

    <?php if ($pageSummary === []): ?>
        <div class="admin-empty-state">
            <i class="fa-regular fa-eye-slash"></i>
            <p class="mb-0">لا توجد مشاهدات مسجلة ضمن هذه الفترة.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>الصفحة</th>
                        <th>إجمالي المشاهدات</th>
                        <th>الزوار التقريبيون</th>
                        <th>زيارات اليوم</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pageSummary as $row): ?>
                        <tr>
                            <td><strong><?= e($pageLabels[$row['page_name']] ?? (string) $row['page_name']) ?></strong></td>
                            <td><?= number_format((int) $row['total_views']) ?></td>
                            <td><?= number_format((int) $row['unique_visitors']) ?></td>
                            <td><?= number_format((int) $row['visits_today']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="admin-card admin-table-card">
    <header class="admin-card-header">
        <div>
            <h2>آخر الزيارات</h2>
            <p>لا يتم تخزين عنوان IP أو عرض البصمة الكاملة</p>
        </div>

        <span class="admin-badge info">صفحة <?= $page ?> من <?= $totalPages ?></span>
    </header>

    <?php if ($recentVisits === []): ?>
        <div class="admin-empty-state">
            <i class="fa-solid fa-chart-column"></i>
            <p class="mb-0">لا توجد زيارات لعرضها.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>الصفحة</th>
                        <th>البريد الإلكتروني</th>
                        <th>نوع الجهاز</th>
                        <th>المتصفح</th>
                        <th>وقت الزيارة</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recentVisits as $visit): ?>
                        <tr>
                            <td><span class="admin-badge neutral"><?= e($pageLabels[$visit['page_name']] ?? (string) $visit['page_name']) ?></span></td>
                            <td>
                                <?php if (
                                    $visit['email'] !== null &&
                                    trim(
                                        (string) $visit['email']
                                    ) !== ''
                                ): ?>

                                    <strong dir="ltr">
                                        <?= e(
                                            (string) $visit['email']
                                        ) ?>
                                    </strong>

                                <?php else: ?>

                                    <span class="admin-badge neutral">
                                        زائر غير مسجل
                                    </span>

                                <?php endif; ?>
                            </td>
                            <td><?= e($deviceLabels[$visit['device_type']] ?? (string) $visit['device_type']) ?></td>
                            <td><?= e((string) $visit['browser']) ?></td>
                            <td><?= e(format_datetime_ar((string) $visit['visited_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($totalPages > 1): ?>
    <nav class="mt-4" aria-label="صفحات سجل الزيارات">
        <ul class="pagination justify-content-center admin-pagination">
            <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                    <a
                        class="page-link"
                        href="<?= e(app_url('admin/page-views.php') . '?' . http_build_query(['period' => $period, 'page' => $pageNumber])) ?>">
                        <?= $pageNumber ?>
                    </a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>