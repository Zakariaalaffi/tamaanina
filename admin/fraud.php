<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';

require_admin_auth();

$pdo = db();
$eventType = trim((string) ($_GET['event_type'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$eventLabels = [
    'wrong_pin' => 'رمز PIN خاطئ',
    'too_many_phone_pin_requests' => 'طلبات هاتف قديمة',
    'too_many_email_pin_requests' => 'طلبات كثيرة من البريد',
    'too_many_fingerprint_pin_requests' => 'طلبات كثيرة من البصمة',
    'many_phones_same_fingerprint' => 'أرقام هاتف قديمة من جهاز واحد',
    'many_emails_same_fingerprint' => 'عناوين بريد عديدة من جهاز واحد',
    'permanent_fingerprint_block' => 'حظر دائم لبصمة المتصفح',
    'reused_or_invalid_pin' => 'إعادة استخدام رمز غير صالح',
    'expired_pin_use' => 'استخدام رمز منتهي',
    'waiting_period_violation' => 'محاولة قبل انتهاء الانتظار',
    'used_subscription_access' => 'محاولة دخول باشتراك مستخدم',
    'duplicate_assessment_submission' => 'إرسال تقييم مكرر',
];

if (is_post_request()) {
    require_valid_csrf();

    $userId = (int) input('user_id', 0);
    $action = trim((string) input('action', ''));
    $returnEventType = trim((string) input('return_event_type', ''));
    $returnPage = max(1, (int) input('return_page', 1));

    if ($userId <= 0 || !in_array($action, ['block', 'unblock'], true)) {
        set_flash_message('danger', 'بيانات الإجراء غير صالحة.');
    } else {
        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare(
                'SELECT id
                 FROM users
                 WHERE id = :id
                 LIMIT 1
                 FOR UPDATE'
            );
            $lock->execute(['id' => $userId]);

            if (!$lock->fetch()) {
                throw new RuntimeException('المستخدم غير موجود.');
            }

            if ($action === 'block') {
                $statement = $pdo->prepare(
                    'UPDATE users
                     SET
                        is_blocked = 1,
                        status = "restricted"
                     WHERE id = :id'
                );

                $statement->execute([
                    'id' => $userId,
                ]);

                $message =
                    'تم حظر المستخدم المرتبط بالحدث.';
            } else {
                $statement = $pdo->prepare(
                    'UPDATE users
                     SET
                        is_blocked = 0,
                        risk_score = 0,
                        status = "active"
                     WHERE id = :id'
                );

                $statement->execute([
                    'id' => $userId,
                ]);

                $message =
                    'تم إلغاء الحظر وإعادة تفعيل المستخدم.';
            }

            $pdo->commit();
            set_flash_message('success', $message);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            log_app_error('Admin Fraud Action', $exception);
            set_flash_message('danger', 'تعذر تنفيذ الإجراء المطلوب.');
        }
    }

    $query = array_filter([
        'event_type' => $returnEventType !== '' ? $returnEventType : null,
        'page' => $returnPage > 1 ? $returnPage : null,
    ], static fn ($value) => $value !== null);

    header('Location: ' . app_url('admin/fraud.php') . ($query ? '?' . http_build_query($query) : ''));
    exit;
}

try {
    $eventTypesStatement = $pdo->query(
        'SELECT DISTINCT event_type
         FROM fraud_logs
         ORDER BY event_type ASC'
    );
    $availableEventTypes = array_map(
        static fn (array $row): string => (string) $row['event_type'],
        $eventTypesStatement->fetchAll()
    );

    if ($eventType !== '' && !in_array($eventType, $availableEventTypes, true)) {
        $eventType = '';
    }

    $whereSql = '';
    $params = [];

    if ($eventType !== '') {
        $whereSql = 'WHERE f.event_type = :event_type';
        $params['event_type'] = $eventType;
    }

    $summaryStatement = $pdo->query(
        'SELECT
            (SELECT COUNT(*) FROM fraud_logs) AS total_events,
            (SELECT COUNT(*) FROM users WHERE risk_score BETWEEN 30 AND 59 AND is_blocked = 0) AS suspicious_users,
            (SELECT COUNT(*) FROM users WHERE risk_score >= 60 OR is_blocked = 1) AS restricted_users'
    );
    $summary = $summaryStatement->fetch() ?: [];

    $countStatement = $pdo->prepare(
        'SELECT COUNT(*)
         FROM fraud_logs AS f
         ' . $whereSql
    );
    $countStatement->execute($params);
    $totalRows = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $logsStatement = $pdo->prepare(
        'SELECT
            f.id,
            f.user_id,
            f.event_type,
            f.details,
            f.created_at,
            u.email,
            u.risk_score,
            u.is_blocked,
            u.status AS user_status
         FROM fraud_logs AS f
         LEFT JOIN users AS u ON u.id = f.user_id
         ' . $whereSql . '
         ORDER BY f.created_at DESC
         LIMIT :limit OFFSET :offset'
    );

    foreach ($params as $key => $value) {
        $logsStatement->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }

    $logsStatement->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $logsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $logsStatement->execute();
    $logs = $logsStatement->fetchAll();
} catch (Throwable $exception) {
    log_app_error('Admin Fraud Page', $exception);
    $availableEventTypes = [];
    $summary = [];
    $logs = [];
    $totalRows = 0;
    $totalPages = 1;
    set_flash_message('danger', 'تعذر تحميل سجل الحماية من الاحتيال.');
}

$adminPageTitle = 'الحماية من الاحتيال';
$adminPageSubtitle = 'مراجعة أحداث الحماية وإدارة الحسابات المرتبطة بها';
$adminActivePage = 'fraud';

require_once __DIR__ . '/../includes/admin-header.php';

?>

<section class="admin-grid-stats">
    <article class="admin-stat-card" style="--stat-color:#b36b00;--stat-soft:#fffaeb;">
        <div class="admin-stat-head">
            <div>
                <p class="admin-stat-label">إجمالي الأحداث</p>
                <p class="admin-stat-value"><?= number_format((int) ($summary['total_events'] ?? 0)) ?></p>
            </div>
            <span class="admin-stat-icon"><i class="fa-solid fa-shield-halved"></i></span>
        </div>
        <div class="admin-stat-meta">كل أحداث Fraud Guard</div>
    </article>

    <article class="admin-stat-card" style="--stat-color:#b42318;--stat-soft:#fef3f2;">
        <div class="admin-stat-head">
            <div>
                <p class="admin-stat-label">مستخدمون مقيدون</p>
                <p class="admin-stat-value"><?= number_format((int) ($summary['restricted_users'] ?? 0)) ?></p>
            </div>
            <span class="admin-stat-icon"><i class="fa-solid fa-user-lock"></i></span>
        </div>
        <div class="admin-stat-meta"><?= number_format((int) ($summary['suspicious_users'] ?? 0)) ?> مستخدم مشتبه</div>
    </article>
</section>

<form method="get" class="admin-filter-bar">
    <div class="row g-3 align-items-end">
        <div class="col-lg-8">
            <label for="eventType" class="form-label fw-bold">نوع الحدث</label>
            <select class="form-select" id="eventType" name="event_type">
                <option value="">كل الأحداث</option>
                <?php foreach ($availableEventTypes as $type): ?>
                    <option value="<?= e($type) ?>" <?= $eventType === $type ? 'selected' : '' ?>>
                        <?= e($eventLabels[$type] ?? $type) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-lg-4">
            <div class="d-flex gap-2">
                <button type="submit" class="admin-btn admin-btn-primary flex-grow-1">تطبيق الفلتر</button>
                <a href="<?= e(app_url('admin/fraud.php')) ?>" class="admin-btn admin-btn-light d-inline-flex align-items-center">إعادة ضبط</a>
            </div>
        </div>
    </div>
</form>

<div class="alert alert-warning admin-alert" role="note">
    لا تعتمد الإدارة على البصمة وحدها في الحظر؛
    فقد يستخدم أفراد العائلة جهازًا مشتركًا.
    يبقى الحظر وإلغاؤه قرارًا إداريًا.
</div>

<section class="admin-card admin-table-card">
    <header class="admin-card-header">
        <div>
            <h2>سجل الأحداث</h2>
            <p><?= number_format($totalRows) ?> حدث مطابق</p>
        </div>

        <span class="admin-badge info">صفحة <?= $page ?> من <?= $totalPages ?></span>
    </header>

    <?php if ($logs === []): ?>
        <div class="admin-empty-state">
            <i class="fa-solid fa-shield-circle-check"></i>
            <p class="mb-0">لا توجد أحداث مطابقة للفلتر الحالي.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                <tr>
                    <th>نوع الحدث</th>
                    <th>المستخدم</th>
                    <th>التفاصيل</th>
                    <th>التاريخ</th>
                    <th>حالة المستخدم</th>
                    <th>الإجراءات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <?php
                        $riskScore = $log['risk_score'] !== null
                            ? (int) $log['risk_score']
                            : 0;
                    ?>
                    <tr>
                        <td>
                            <strong><?= e($eventLabels[$log['event_type']] ?? (string) $log['event_type']) ?></strong>
                            <small class="d-block text-secondary mt-1"><?= e((string) $log['event_type']) ?></small>
                        </td>
                        <td>
                            <?php if (
                                $log['email'] !== null &&
                                trim((string) $log['email']) !== ''
                            ): ?>
                                <strong dir="ltr">
                                    <?= e(
                                        (string) $log['email']
                                    ) ?>
                                </strong>
                            <?php else: ?>
                                <span class="admin-badge neutral">
                                    غير مرتبط بحساب
                                </span>
                            <?php endif; ?>
                        </td>
                        <td style="min-width:260px;"><?= e((string) $log['details']) ?></td>
                        <td><?= e(format_datetime_ar((string) $log['created_at'])) ?></td>
                        <td>
                            <?php if ($log['user_id'] === null): ?>
                                <span class="admin-badge neutral">غير مرتبط</span>
                            <?php elseif ((int) $log['is_blocked'] === 1): ?>
                                <span class="admin-badge danger">محظور</span>
                            <?php elseif ($riskScore >= 60): ?>
                                <span class="admin-badge danger">مقيد</span>
                            <?php elseif ($riskScore >= 30): ?>
                                <span class="admin-badge warning">مشتبه</span>
                            <?php else: ?>
                                <span class="admin-badge success">طبيعي</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($log['user_id'] !== null): ?>
                                <div class="admin-action-group">
                                    <?php if ((int) $log['is_blocked'] === 1): ?>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="user_id" value="<?= (int) $log['user_id'] ?>">
                                            <input type="hidden" name="action" value="unblock">
                                            <input type="hidden" name="return_event_type" value="<?= e($eventType) ?>">
                                            <input type="hidden" name="return_page" value="<?= $page ?>">
                                            <button type="submit" class="admin-action-button success" data-admin-confirm="هل تريد إلغاء حظر المستخدم؟">إلغاء الحظر</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="user_id" value="<?= (int) $log['user_id'] ?>">
                                            <input type="hidden" name="action" value="block">
                                            <input type="hidden" name="return_event_type" value="<?= e($eventType) ?>">
                                            <input type="hidden" name="return_page" value="<?= $page ?>">
                                            <button type="submit" class="admin-action-button danger" data-admin-confirm="هل تريد حظر المستخدم؟">حظر</button>
                                        </form>
                                    <?php endif; ?>


                                </div>
                            <?php else: ?>
                                <span class="text-secondary small">لا توجد إجراءات</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($totalPages > 1): ?>
    <nav class="mt-4" aria-label="صفحات سجل الاحتيال">
        <ul class="pagination justify-content-center admin-pagination">
            <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                <?php
                    $query = array_filter([
                        'event_type' => $eventType !== '' ? $eventType : null,
                        'page' => $pageNumber,
                    ], static fn ($value) => $value !== null);
                ?>
                <li class="page-item <?= $pageNumber === $page ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e(app_url('admin/fraud.php') . '?' . http_build_query($query)) ?>">
                        <?= $pageNumber ?>
                    </a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin-footer.php'; ?>
