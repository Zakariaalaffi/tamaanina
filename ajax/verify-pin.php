<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/email-service.php';

require_post_request();
require_valid_csrf();

$pin = convert_to_english_digits(
    trim((string) input('pin', ''))
);

if (!preg_match('/^\d{6}$/', $pin)) {
    json_error(
        'أدخل رمزًا مكوّنًا من ستة أرقام.',
        422
    );
}

$pinRequestId =
    $_SESSION['pending_pin_request_id']
    ?? null;

if (
    !is_int($pinRequestId) &&
    !ctype_digit((string) $pinRequestId)
) {
    json_error(
        'لا يوجد طلب تحقق نشط. اطلب رمزًا جديدًا.',
        400
    );
}

$pinRequestId = (int) $pinRequestId;

$wrongPinPoints = max(
    0,
    (int) app_config(
        'fraud.wrong_pin_points',
        5
    )
);

$restrictedThreshold = max(
    1,
    (int) app_config(
        'fraud.restricted_threshold',
        60
    )
);

$pdo = db();

$recordFraudEvent = static function (
    PDO $pdo,
    ?int $userId,
    string $fingerprintHash,
    string $eventType,
    string $details,
    int $riskPoints
): void {
    $statement = $pdo->prepare(
        'INSERT INTO fraud_logs (
            user_id,
            fingerprint_hash,
            event_type,
            details
         ) VALUES (
            :user_id,
            :fingerprint_hash,
            :event_type,
            :details
         )'
    );

    $statement->execute([
        'user_id' => $userId,
        'fingerprint_hash' => $fingerprintHash,
        'event_type' => $eventType,
        'details' => $details,
    ]);
};

try {
    $pdo->beginTransaction();

    $requestStatement = $pdo->prepare(
        'SELECT
            id,
            email,
            fingerprint_hash,
            pin_hash,
            expires_at,
            retry_allowed_at,
            attempts,
            status,
            created_at
         FROM pin_requests
         WHERE id = :pin_request_id
         LIMIT 1
         FOR UPDATE'
    );

    $requestStatement->execute([
        'pin_request_id' => $pinRequestId,
    ]);

    $pinRequest = $requestStatement->fetch();

    if (!$pinRequest) {
        $pdo->rollBack();
        unset($_SESSION['pending_pin_request_id']);

        json_error(
            'تعذر العثور على طلب التحقق. اطلب رمزًا جديدًا.',
            404
        );
    }

    $email = normalize_email_address(
        (string) ($pinRequest['email'] ?? '')
    );

    if ($email === null) {
        $pdo->rollBack();
        unset($_SESSION['pending_pin_request_id']);

        json_error(
            'طلب التحقق غير مرتبط ببريد صالح.',
            409
        );
    }

    $fingerprintHash =
        (string) $pinRequest['fingerprint_hash'];

    $existingUserStatement = $pdo->prepare(
        'SELECT
            id,
            status,
            risk_score,
            is_blocked
         FROM users
         WHERE email = :email
         LIMIT 1
         FOR UPDATE'
    );

    $existingUserStatement->execute([
        'email' => $email,
    ]);

    $existingUser =
        $existingUserStatement->fetch();

    $existingUserId = $existingUser
        ? (int) $existingUser['id']
        : null;

    if (
        $existingUser &&
        (
            (int) $existingUser['is_blocked'] === 1 ||
            $existingUser['status'] === 'restricted'
        )
    ) {
        $pdo->rollBack();

        json_error(
            'لا يمكن استخدام هذا الحساب حاليًا.',
            403
        );
    }

    $expiresAtTimestamp = strtotime(
        (string) $pinRequest['expires_at']
    );

    if (
        $pinRequest['status'] === 'pending' &&
        $expiresAtTimestamp <= time()
    ) {
        $expireStatement = $pdo->prepare(
            'UPDATE pin_requests
             SET status = "expired"
             WHERE id = :pin_request_id'
        );

        $expireStatement->execute([
            'pin_request_id' => $pinRequestId,
        ]);

        $recordFraudEvent(
            $pdo,
            $existingUserId,
            $fingerprintHash,
            'expired_pin_use',
            'انتهت صلاحية رمز البريد بعد خمس دقائق من دون تحقق.',
            0
        );

        $pdo->commit();
        unset($_SESSION['pending_pin_request_id']);

        json_error(
            'انتهت صلاحية الرمز القديم. يمكنك الآن طلب رمز جديد.',
            410,
            [
                'expired' => true,
                'expiration_type' => 'five_minutes',
                'can_request_new_pin' => true,
                'remaining_seconds' => 0,
            ]
        );
    }

    if ($pinRequest['status'] === 'verified') {
        $pdo->rollBack();

        json_error(
            'تم استخدام هذا الرمز مسبقًا.',
            410
        );
    }

    if ($pinRequest['status'] === 'expired') {
        $pdo->rollBack();
        unset($_SESSION['pending_pin_request_id']);

        json_error(
            'انتهت صلاحية الرمز القديم. يمكنك طلب رمز جديد.',
            410,
            [
                'expired' => true,
                'can_request_new_pin' => true,
                'remaining_seconds' => 0,
            ]
        );
    }

    if ($pinRequest['status'] === 'blocked') {
        $retryAllowedAt =
            !empty($pinRequest['retry_allowed_at'])
                ? strtotime(
                    (string) $pinRequest['retry_allowed_at']
                )
                : false;

        if (
            $retryAllowedAt !== false &&
            $retryAllowedAt <= time()
        ) {
            $expireStatement = $pdo->prepare(
                'UPDATE pin_requests
                 SET status = "expired"
                 WHERE id = :pin_request_id'
            );

            $expireStatement->execute([
                'pin_request_id' => $pinRequestId,
            ]);

            $pdo->commit();
            unset($_SESSION['pending_pin_request_id']);

            json_error(
                'بدأ يوم جديد. يمكنك الآن طلب رمز جديد.',
                410,
                [
                    'expired' => true,
                    'expiration_type' => 'next_day',
                    'can_request_new_pin' => true,
                    'remaining_seconds' => 0,
                ]
            );
        }

        $remainingSeconds =
            $retryAllowedAt !== false
                ? max(1, $retryAllowedAt - time())
                : 1;

        $pdo->rollBack();

        json_error(
            'استخدمت محاولتك الوحيدة وأدخلت رمزًا غير صحيح. يمكنك طلب رمز جديد عند بداية اليوم التالي الساعة 00:00.',
            429,
            [
                'locked' => true,
                'lock_type' => 'next_day',
                'remaining_attempts' => 0,
                'remaining_seconds' => $remainingSeconds,
                'retry_allowed_at' =>
                    !empty($pinRequest['retry_allowed_at'])
                        ? format_datetime_ar(
                            (string) $pinRequest['retry_allowed_at']
                        )
                        : null,
            ]
        );
    }

    if ($pinRequest['status'] !== 'pending') {
        $pdo->rollBack();

        json_error(
            'حالة طلب التحقق غير صالحة. اطلب رمزًا جديدًا.',
            409
        );
    }

    $currentAttempts =
        (int) $pinRequest['attempts'];

    /*
     * password_verify تقارن الرمز المدخل بالـHash
     * من دون تخزين أو مقارنة PIN الخام داخل قاعدة البيانات.
     */
    if (
        !password_verify(
            $pin,
            (string) $pinRequest['pin_hash']
        )
    ) {
        $retryAllowedAtObject =
            (new DateTimeImmutable('tomorrow'))
                ->setTime(0, 0, 0);

        $retryAllowedAt =
            $retryAllowedAtObject->format(
                'Y-m-d H:i:s'
            );

        $retryAllowedTimestamp =
            $retryAllowedAtObject->getTimestamp();

        $updateAttemptStatement = $pdo->prepare(
            'UPDATE pin_requests
             SET
                attempts = 1,
                status = "blocked",
                retry_allowed_at = :retry_allowed_at
             WHERE id = :pin_request_id'
        );

        $updateAttemptStatement->execute([
            'retry_allowed_at' => $retryAllowedAt,
            'pin_request_id' => $pinRequestId,
        ]);

        $recordFraudEvent(
            $pdo,
            $existingUserId,
            $fingerprintHash,
            'wrong_pin',
            'تم إدخال رمز بريد غير صحيح وانتهت المحاولة الوحيدة.',
            $wrongPinPoints
        );

        if (
            $existingUserId !== null &&
            $wrongPinPoints > 0
        ) {
            $riskStatement = $pdo->prepare(
                'UPDATE users
                 SET
                    risk_score = risk_score + :points,
                    status = CASE
                        WHEN risk_score + :points_again >= :threshold
                        THEN "restricted"
                        ELSE status
                    END
                 WHERE id = :user_id'
            );

            $riskStatement->execute([
                'points' => $wrongPinPoints,
                'points_again' => $wrongPinPoints,
                'threshold' => $restrictedThreshold,
                'user_id' => $existingUserId,
            ]);
        }

        $remainingSeconds = max(
            1,
            $retryAllowedTimestamp - time()
        );

        $pdo->commit();

        json_error(
            'رمز التحقق غير صحيح. انتهت محاولتك الوحيدة، ويمكنك طلب رمز جديد عند بداية اليوم التالي الساعة 00:00.',
            429,
            [
                'locked' => true,
                'lock_type' => 'next_day',
                'remaining_attempts' => 0,
                'remaining_seconds' => $remainingSeconds,
                'retry_allowed_at' =>
                    format_datetime_ar($retryAllowedAt),
            ]
        );
    }

    if ($existingUserId === null) {
        $insertUserStatement = $pdo->prepare(
            'INSERT INTO users (
                email,
                status,
                risk_score,
                is_blocked,
                next_allowed_at,
                created_at,
                last_seen_at
             ) VALUES (
                :email,
                "active",
                0,
                0,
                NULL,
                NOW(),
                NOW()
             )'
        );

        $insertUserStatement->execute([
            'email' => $email,
        ]);

        $userId = (int) $pdo->lastInsertId();
    } else {
        $userId = $existingUserId;

        $updateUserStatement = $pdo->prepare(
            'UPDATE users
             SET
                next_allowed_at = NULL,
                last_seen_at = NOW()
             WHERE id = :user_id'
        );

        $updateUserStatement->execute([
            'user_id' => $userId,
        ]);
    }

    /*
     * كل تحقق صحيح ينشئ اشتراكًا جديدًا.
     * ننهي أي اشتراك active قديم غير مستخدم.
     */
    $expireActiveStatement = $pdo->prepare(
        'UPDATE subscriptions
         SET status = "expired"
         WHERE user_id = :user_id
           AND status = "active"'
    );

    $expireActiveStatement->execute([
        'user_id' => $userId,
    ]);

    $invalidPinHash = password_hash(
        bin2hex(random_bytes(32)),
        PASSWORD_DEFAULT
    );

    if ($invalidPinHash === false) {
        throw new RuntimeException(
            'تعذر إبطال الرمز بعد التحقق.'
        );
    }

    $insertSubscriptionStatement = $pdo->prepare(
        'INSERT INTO subscriptions (
            user_id,
            auth_method,
            fingerprint_hash,
            pin_hash,
            pin_expires_at,
            pin_attempts,
            pin_requests,
            last_pin_requested_at,
            status,
            verified_at,
            created_at
         ) VALUES (
            :user_id,
            "email",
            :fingerprint_hash,
            :pin_hash,
            :pin_expires_at,
            :pin_attempts,
            1,
            :last_pin_requested_at,
            "active",
            NOW(),
            NOW()
         )'
    );

    $insertSubscriptionStatement->execute([
        'user_id' => $userId,
        'fingerprint_hash' => $fingerprintHash,
        'pin_hash' => $invalidPinHash,
        'pin_expires_at' =>
            (string) $pinRequest['expires_at'],
        'pin_attempts' => $currentAttempts,
        'last_pin_requested_at' =>
            (string) $pinRequest['created_at'],
    ]);

    $subscriptionId =
        (int) $pdo->lastInsertId();

    $replacementHash = password_hash(
        bin2hex(random_bytes(32)),
        PASSWORD_DEFAULT
    );

    if ($replacementHash === false) {
        throw new RuntimeException(
            'تعذر إنهاء طلب التحقق.'
        );
    }

    $verifyRequestStatement = $pdo->prepare(
        'UPDATE pin_requests
         SET
            status = "verified",
            verified_at = NOW(),
            retry_allowed_at = NULL,
            pin_hash = :replacement_hash
         WHERE id = :pin_request_id'
    );

    $verifyRequestStatement->execute([
        'replacement_hash' => $replacementHash,
        'pin_request_id' => $pinRequestId,
    ]);

    $pdo->commit();

    set_assessment_access(
        $userId,
        $subscriptionId
    );

    unset($_SESSION['pending_pin_request_id']);

    json_success(
        'تم التحقق من البريد بنجاح. تم إنشاء اشتراك جديد للتقييم.',
        [
            'redirect_url' =>
                app_url('assessment.php'),
            'csrf_token' =>
                regenerate_csrf_token(),
        ]
    );
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    log_app_error(
        'Verify Email PIN',
        $exception
    );

    json_error(
        'تعذر التحقق من الرمز حاليًا. حاول مرة أخرى.',
        500
    );
}
