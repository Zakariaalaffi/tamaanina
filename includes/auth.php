<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (defined('TAMAANINA_AUTH_LOADED')) {
    return;
}

define('TAMAANINA_AUTH_LOADED', true);

function clear_public_access(): void
{
    clear_assessment_access();
    clear_assessment_started_at();

    unset(
        $_SESSION['pending_pin_request_id'],
        $_SESSION['pending_subscription_id'],
        $_SESSION['pending_user_id'],
        $_SESSION['completed_assessment_access']
    );
}

function assessment_auth_failure(
    string $message,
    bool $ajax = false,
    int $statusCode = 401,
    string $redirectPath = 'subscribe.php'
): never {
    if ($ajax || is_ajax_request()) {
        json_error(
            $message,
            $statusCode,
            [
                'redirect_url' => app_url($redirectPath),
            ]
        );
    }

    set_flash_message(
        $statusCode === 403
            ? 'danger'
            : 'warning',
        $message
    );

    redirect($redirectPath);
}

/**
 * @return array<string, mixed>|null
 */
function get_session_subscription(): ?array
{
    $userId = current_user_id();
    $subscriptionId = current_subscription_id();

    if (
        $userId === null ||
        $subscriptionId === null
    ) {
        return null;
    }

    try {
        $statement = db()->prepare(
            'SELECT
                s.id,
                s.user_id,
                s.fingerprint_hash,
                s.pin_expires_at,
                s.pin_attempts,
                s.pin_requests,
                s.status,
                s.verified_at,
                s.used_at,
                s.created_at,

                u.email,
                u.status AS user_status,
                u.risk_score,
                u.is_blocked,

                a.id AS assessment_id,
                a.ai_status AS assessment_ai_status,
                a.completed_at AS assessment_completed_at

             FROM subscriptions AS s

             INNER JOIN users AS u
                ON u.id = s.user_id

             LEFT JOIN assessments AS a
                ON a.subscription_id = s.id

             WHERE s.id = :subscription_id
               AND s.user_id = :user_id

             LIMIT 1'
        );

        $statement->execute([
            'subscription_id' => $subscriptionId,
            'user_id' => $userId,
        ]);

        $subscription = $statement->fetch();

        return $subscription ?: null;
    } catch (Throwable $exception) {
        log_app_error(
            'Read Session Subscription',
            $exception
        );

        return null;
    }
}

/**
 * @return array<string, mixed>
 */
function require_active_assessment_access(
    bool $ajax = false
): array {
    if (!has_assessment_access()) {
        assessment_auth_failure(
            'يرجى التحقق من البريد الإلكتروني قبل بدء التقييم.',
            $ajax,
            401
        );
    }

    $subscription = get_session_subscription();

    if ($subscription === null) {
        clear_public_access();

        assessment_auth_failure(
            'انتهت جلسة الاشتراك. اطلب رمز تحقق جديدًا.',
            $ajax,
            401
        );
    }

    if (
        (int) $subscription['is_blocked'] === 1 ||
        $subscription['user_status'] === 'restricted'
    ) {
        clear_public_access();

        assessment_auth_failure(
            'لا يمكن استخدام هذا الحساب حاليًا.',
            $ajax,
            403
        );
    }

    $assessmentId =
        !empty($subscription['assessment_id'])
            ? (int) $subscription['assessment_id']
            : null;

    if (
        $subscription['status'] === 'used' ||
        $assessmentId !== null
    ) {
        if ($assessmentId !== null) {
            set_completed_assessment_access(
                $assessmentId,
                (int) $subscription['user_id'],
                (int) $subscription['id']
            );
        }

        if ($ajax || is_ajax_request()) {
            json_error(
                'تم إرسال هذا التقييم مسبقًا.',
                409,
                [
                    'redirect_url' => app_url('result.php'),
                ]
            );
        }

        redirect('result.php');
    }

    if ($subscription['status'] !== 'active') {
        clear_public_access();

        $message = match ($subscription['status']) {
            'pending' =>
                'يجب التحقق من رمز البريد أولًا.',
            'expired' =>
                'انتهت صلاحية هذا الاشتراك. اطلب رمزًا جديدًا.',
            'blocked' =>
                'تم إيقاف هذا الاشتراك بسبب تجاوز المحاولات.',
            default =>
                'هذا الاشتراك غير صالح لبدء التقييم.',
        };

        assessment_auth_failure(
            $message,
            $ajax,
            403
        );
    }

    set_assessment_started_at();

    return $subscription;
}

function set_completed_assessment_access(
    int $assessmentId,
    int $userId,
    int $subscriptionId
): void {
    if (
        $assessmentId <= 0 ||
        $userId <= 0 ||
        $subscriptionId <= 0
    ) {
        throw new InvalidArgumentException(
            'بيانات صلاحية النتيجة غير صالحة.'
        );
    }

    session_regenerate_id(true);

    $_SESSION['assessment_access'] = [
        'user_id' => $userId,
        'subscription_id' => $subscriptionId,
        'verified_at' => time(),
    ];

    $_SESSION['completed_assessment_access'] = [
        'assessment_id' => $assessmentId,
        'user_id' => $userId,
        'subscription_id' => $subscriptionId,
        'granted_at' => time(),
    ];

    clear_assessment_started_at();
    regenerate_csrf_token();
}

function current_completed_assessment_id(): ?int
{
    $assessmentId =
        $_SESSION['completed_assessment_access']['assessment_id']
        ?? null;

    if (
        !is_int($assessmentId) &&
        !ctype_digit((string) $assessmentId)
    ) {
        return null;
    }

    $assessmentId = (int) $assessmentId;

    return $assessmentId > 0
        ? $assessmentId
        : null;
}

function discover_completed_assessment_id(): ?int
{
    $userId = current_user_id();
    $subscriptionId = current_subscription_id();

    if (
        $userId === null ||
        $subscriptionId === null
    ) {
        return null;
    }

    try {
        $statement = db()->prepare(
            'SELECT id
             FROM assessments
             WHERE user_id = :user_id
               AND subscription_id = :subscription_id
             LIMIT 1'
        );

        $statement->execute([
            'user_id' => $userId,
            'subscription_id' => $subscriptionId,
        ]);

        $assessmentId = $statement->fetchColumn();

        return $assessmentId === false
            ? null
            : (int) $assessmentId;
    } catch (Throwable $exception) {
        log_app_error(
            'Discover Assessment Result',
            $exception
        );

        return null;
    }
}

/**
 * @return array<string, mixed>
 */
function require_result_access(
    bool $ajax = false
): array {
    $userId = current_user_id();
    $subscriptionId = current_subscription_id();

    if (
        $userId === null ||
        $subscriptionId === null
    ) {
        assessment_auth_failure(
            'لا توجد نتيجة مرتبطة بهذه الجلسة.',
            $ajax,
            401
        );
    }

    $assessmentId = current_completed_assessment_id();

    if ($assessmentId === null) {
        $assessmentId = discover_completed_assessment_id();
    }

    if ($assessmentId === null) {
        assessment_auth_failure(
            'لم يتم العثور على نتيجة محفوظة لهذه الجلسة.',
            $ajax,
            404
        );
    }

    try {
        $statement = db()->prepare(
            'SELECT
                a.id,
                a.user_id,
                a.subscription_id,
                a.answers_json,
                a.total_score,
                a.severity_level,
                a.ai_analysis,
                a.ai_status,
                a.requires_immediate_support,
                a.started_at,
                a.completed_at,

                s.status AS subscription_status,
                s.used_at,

                u.email

             FROM assessments AS a

             INNER JOIN subscriptions AS s
                ON s.id = a.subscription_id

             INNER JOIN users AS u
                ON u.id = a.user_id

             WHERE a.id = :assessment_id
               AND a.user_id = :user_id
               AND a.subscription_id = :subscription_id

             LIMIT 1'
        );

        $statement->execute([
            'assessment_id' => $assessmentId,
            'user_id' => $userId,
            'subscription_id' => $subscriptionId,
        ]);

        $assessment = $statement->fetch();

        if (!$assessment) {
            unset(
                $_SESSION['completed_assessment_access']
            );

            assessment_auth_failure(
                'تعذر الوصول إلى هذه النتيجة.',
                $ajax,
                403
            );
        }

        $_SESSION['completed_assessment_access'] = [
            'assessment_id' => (int) $assessment['id'],
            'user_id' => (int) $assessment['user_id'],
            'subscription_id' =>
                (int) $assessment['subscription_id'],
            'granted_at' => time(),
        ];

        return $assessment;
    } catch (Throwable $exception) {
        log_app_error(
            'Require Result Access',
            $exception
        );

        assessment_auth_failure(
            'تعذر تحميل النتيجة حاليًا.',
            $ajax,
            500
        );
    }
}
