<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

const TAMAANINA_MAX_UNVERIFIED_EMAILS_PER_FINGERPRINT = 3;

function fingerprint_service_is_blocked(
    string $fingerprintHash
): bool {
    $statement = db()->prepare(
        'SELECT 1
         FROM fingerprint_blocks
         WHERE fingerprint_hash = :fingerprint_hash
           AND is_active = 1
         LIMIT 1'
    );

    $statement->execute([
        'fingerprint_hash' => $fingerprintHash,
    ]);

    return $statement->fetchColumn() !== false;
}

/**
 * @return array{
 *     current_count:int,
 *     projected_count:int,
 *     current_email_already_counted:bool,
 *     last_verified_at:?string
 * }
 */
function fingerprint_unverified_email_projection(
    string $fingerprintHash,
    string $email
): array {
    $pdo = db();

    $verifiedStatement = $pdo->prepare(
        'SELECT MAX(COALESCE(verified_at, created_at))
         FROM pin_requests
         WHERE fingerprint_hash = :fingerprint_hash
           AND email IS NOT NULL
           AND status = "verified"'
    );

    $verifiedStatement->execute([
        'fingerprint_hash' => $fingerprintHash,
    ]);

    $lastVerifiedAt = $verifiedStatement->fetchColumn();
    $whereAfter = '';
    $parameters = [
        'fingerprint_hash' => $fingerprintHash,
    ];

    if (
        is_string($lastVerifiedAt) &&
        $lastVerifiedAt !== ''
    ) {
        $whereAfter = ' AND created_at > :last_verified_at';
        $parameters['last_verified_at'] = $lastVerifiedAt;
    } else {
        $lastVerifiedAt = null;
    }

    $countStatement = $pdo->prepare(
        'SELECT COUNT(DISTINCT email)
         FROM pin_requests
         WHERE fingerprint_hash = :fingerprint_hash
           AND email IS NOT NULL
           AND status IN ("pending", "expired", "blocked")
         ' . $whereAfter
    );

    $countStatement->execute($parameters);
    $currentCount = (int) $countStatement->fetchColumn();

    $emailParameters = $parameters;
    $emailParameters['email'] = $email;

    $emailStatement = $pdo->prepare(
        'SELECT 1
         FROM pin_requests
         WHERE fingerprint_hash = :fingerprint_hash
           AND email = :email
           AND status IN ("pending", "expired", "blocked")
         ' . $whereAfter . '
         LIMIT 1'
    );

    $emailStatement->execute($emailParameters);
    $alreadyCounted = $emailStatement->fetchColumn() !== false;

    return [
        'current_count' => $currentCount,
        'projected_count' =>
            $currentCount + ($alreadyCounted ? 0 : 1),
        'current_email_already_counted' => $alreadyCounted,
        'last_verified_at' =>
            is_string($lastVerifiedAt)
                ? $lastVerifiedAt
                : null,
    ];
}

function permanently_block_fingerprint_service(
    string $fingerprintHash,
    int $differentEmailCount,
    string $reason
): void {
    $pdo = db();
    $pdo->beginTransaction();

    try {
        /*
         * different_phone_count اسم قديم في قاعدة البيانات.
         * نستخدمه مؤقتًا لعدد عناوين البريد المختلفة.
         */
        $blockStatement = $pdo->prepare(
            'INSERT INTO fingerprint_blocks (
                fingerprint_hash,
                reason,
                different_phone_count,
                is_active,
                blocked_at,
                unblocked_at
             ) VALUES (
                :fingerprint_hash,
                :reason,
                :different_email_count,
                1,
                NOW(),
                NULL
             )
             ON DUPLICATE KEY UPDATE
                reason = VALUES(reason),
                different_phone_count = VALUES(different_phone_count),
                is_active = 1,
                blocked_at = NOW(),
                unblocked_at = NULL'
        );

        $blockStatement->execute([
            'fingerprint_hash' => $fingerprintHash,
            'reason' => $reason,
            'different_email_count' => $differentEmailCount,
        ]);

        $existingLogStatement = $pdo->prepare(
            'SELECT 1
             FROM fraud_logs
             WHERE fingerprint_hash = :fingerprint_hash
               AND event_type = "permanent_fingerprint_block"
             LIMIT 1'
        );

        $existingLogStatement->execute([
            'fingerprint_hash' => $fingerprintHash,
        ]);

        if ($existingLogStatement->fetchColumn() === false) {
            $logStatement = $pdo->prepare(
                'INSERT INTO fraud_logs (
                    user_id,
                    fingerprint_hash,
                    event_type,
                    details,
                    created_at
                 ) VALUES (
                    NULL,
                    :fingerprint_hash,
                    "permanent_fingerprint_block",
                    :details,
                    NOW()
                 )'
            );

            $logStatement->execute([
                'fingerprint_hash' => $fingerprintHash,
                'details' => $reason,
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
