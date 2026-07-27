<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/openrouter.php';

require_post_request();
require_valid_csrf();

$subscription = require_active_assessment_access(true);
$questions = require __DIR__ . '/../data/questions.php';

$answersInput = input('answers', []);

if (!is_array($answersInput)) {
    json_error(
        'صيغة الإجابات غير صالحة.',
        422
    );
}

/**
 * تحديد مستوى النتيجة وفق النطاقات المعتمدة في المشروع.
 */
$classifyScore = static function (int $score): string {
    return match (true) {
        $score <= 9 =>
        'لا تظهر مؤشرات اكتئاب واضحة وفق هذا المقياس',

        $score <= 15 =>
        'مؤشرات اكتئاب بسيطة',

        $score <= 23 =>
        'مؤشرات اكتئاب متوسطة',

        $score <= 36 =>
        'مؤشرات اكتئاب شديدة',

        default =>
        'مؤشرات اكتئاب شديدة جدًا',
    };
};

$totalScore = 0;
$requiresImmediateSupport = false;
$savedAnswers = [];
$symptomSummary = [];

foreach ($questions as $question) {
    $questionId = (int) $question['id'];

    $selectedOptionId =
        $answersInput[$questionId]
        ?? $answersInput[(string) $questionId]
        ?? null;

    if (!is_string($selectedOptionId)) {
        json_error(
            'يرجى الإجابة عن جميع محاور التقييم.',
            422,
            [
                'question_id' => $questionId,
            ]
        );
    }

    $selectedOption = null;

    foreach ($question['options'] as $option) {
        if (
            hash_equals(
                (string) $option['id'],
                $selectedOptionId
            )
        ) {
            $selectedOption = $option;
            break;
        }
    }

    if ($selectedOption === null) {
        json_error(
            'تحتوي الإجابات على اختيار غير صالح.',
            422
        );
    }

    $score = (int) $selectedOption['score'];
    $totalScore += $score;

    $savedAnswers[] = [
        'question_id' => $questionId,
        'option_id' => $selectedOptionId,
        'score' => $score,
    ];

    if ($score > 0) {
        $symptomSummary[] = [
            'category' =>
            (string) $question['symptom_key'],
            'score' => $score,
        ];
    }

    if (
        ($question['safety_critical'] ?? false) === true &&
        $score > 0
    ) {
        $requiresImmediateSupport = true;
    }
}

if (count($savedAnswers) !== count($questions)) {
    json_error(
        'يرجى الإجابة عن جميع محاور التقييم.',
        422
    );
}

$severityLevel = $classifyScore($totalScore);
try {
    $answersJson = json_encode(
        $savedAnswers,
        JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_THROW_ON_ERROR
    );
} catch (JsonException $exception) {
    log_app_error(
        'Assessment Answers JSON',
        $exception
    );

    json_error(
        'تعذر معالجة الإجابات حاليًا.',
        500
    );
}

$userId = (int) $subscription['user_id'];
$subscriptionId = (int) $subscription['id'];
$startedAt = assessment_started_at();
$waitingDays = max(
    1,
    get_int_setting(
        'waiting_days',
        (int) app_config(
            'assessment.waiting_days',
            30
        )
    )
);

$nextAllowedAt = date(
    'Y-m-d H:i:s',
    strtotime('+' . $waitingDays . ' days')
);

$pdo = db();
$assessmentId = null;
$previousScore = null;

try {
    $previousStatement = $pdo->prepare(
        'SELECT total_score
         FROM assessments
         WHERE user_id = :user_id
           AND subscription_id <> :subscription_id
         ORDER BY completed_at DESC
         LIMIT 1'
    );

    $previousStatement->execute([
        'user_id' => $userId,
        'subscription_id' => $subscriptionId,
    ]);

    $previousValue =
        $previousStatement->fetchColumn();

    if ($previousValue !== false) {
        $previousScore = (int) $previousValue;
    }

    $fallbackAnalysis =
        tamaanina_build_local_analysis(
            $totalScore,
            $severityLevel,
            $symptomSummary,
            $requiresImmediateSupport,
            $previousScore
        );

    $pdo->beginTransaction();

    $lockStatement = $pdo->prepare(
        'SELECT status, user_id
         FROM subscriptions
         WHERE id = :subscription_id
         LIMIT 1
         FOR UPDATE'
    );

    $lockStatement->execute([
        'subscription_id' => $subscriptionId,
    ]);

    $lockedSubscription =
        $lockStatement->fetch();

    if (
        !$lockedSubscription ||
        (int) $lockedSubscription['user_id'] !== $userId
    ) {
        throw new RuntimeException(
            'Subscription ownership mismatch.'
        );
    }

    $existingStatement = $pdo->prepare(
        'SELECT id
         FROM assessments
         WHERE subscription_id = :subscription_id
         LIMIT 1'
    );

    $existingStatement->execute([
        'subscription_id' => $subscriptionId,
    ]);

    $existingAssessmentId =
        $existingStatement->fetchColumn();

    if (
        $lockedSubscription['status'] !== 'active' ||
        $existingAssessmentId !== false
    ) {
        $duplicatePoints = max(
            0,
            (int) app_config(
                'fraud.duplicate_submission_points',
                40
            )
        );

        $fingerprintHash =
            $subscription['fingerprint_hash']
            ?? null;

        $fraudStatement = $pdo->prepare(
            'INSERT INTO fraud_logs (
                user_id,
                fingerprint_hash,
                event_type,
                details
             ) VALUES (
                :user_id,
                :fingerprint_hash,
                "duplicate_assessment_submission",
                :details
             )'
        );

        $fraudStatement->execute([
            'user_id' => $userId,
            'fingerprint_hash' => $fingerprintHash,
            'details' =>
            'محاولة إرسال تقييم سبق استخدام اشتراكه.',
        ]);

        if ($duplicatePoints > 0) {
            $restrictedThreshold = max(
                1,
                (int) app_config(
                    'fraud.restricted_threshold',
                    60
                )
            );

            $riskStatement = $pdo->prepare(
                'UPDATE users
                 SET
                    risk_score = risk_score + ?,
                    status = CASE
                        WHEN risk_score + ? >= ?
                        THEN "restricted"
                        ELSE status
                    END
                 WHERE id = ?'
            );

            $riskStatement->execute([
                $duplicatePoints,
                $duplicatePoints,
                $restrictedThreshold,
                $userId,
            ]);
        }

        $pdo->commit();

        if ($existingAssessmentId !== false) {
            set_completed_assessment_access(
                (int) $existingAssessmentId,
                $userId,
                $subscriptionId
            );
        }

        json_error(
            'تم إرسال هذا التقييم مسبقًا.',
            409,
            [
                'redirect_url' =>
                app_url('result.php'),
            ]
        );
    }

    $insertStatement = $pdo->prepare(
        'INSERT INTO assessments (
            user_id,
            subscription_id,
            answers_json,
            total_score,
            severity_level,
            ai_analysis,
            ai_status,
            requires_immediate_support,
            started_at,
            completed_at
         ) VALUES (
            :user_id,
            :subscription_id,
            :answers_json,
            :total_score,
            :severity_level,
            :ai_analysis,
            "pending",
            :requires_immediate_support,
            :started_at,
            NOW()
         )'
    );

    $insertStatement->execute([
        'user_id' => $userId,
        'subscription_id' => $subscriptionId,
        'answers_json' => $answersJson,
        'total_score' => $totalScore,
        'severity_level' => $severityLevel,
        'ai_analysis' => $fallbackAnalysis,
        'requires_immediate_support' =>
        $requiresImmediateSupport ? 1 : 0,
        'started_at' => $startedAt,
    ]);

    $assessmentId = (int) $pdo->lastInsertId();

    $subscriptionUpdate = $pdo->prepare(
        'UPDATE subscriptions
         SET
            status = "used",
            used_at = NOW()
         WHERE id = :subscription_id'
    );

    $subscriptionUpdate->execute([
        'subscription_id' => $subscriptionId,
    ]);

    $userUpdate = $pdo->prepare(
        'UPDATE users
         SET
            next_allowed_at = :next_allowed_at,
            last_seen_at = NOW()
         WHERE id = :user_id'
    );

    $userUpdate->execute([
        'next_allowed_at' => $nextAllowedAt,
        'user_id' => $userId,
    ]);

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    log_app_error(
        'Save Assessment',
        $exception
    );

    json_error(
        'تعذر حفظ التقييم حاليًا. لم يتم استهلاك الاشتراك، ويمكنك المحاولة مجددًا.',
        500
    );
}

if ($assessmentId === null || $assessmentId <= 0) {
    json_error(
        'تعذر إنشاء النتيجة.',
        500
    );
}

set_completed_assessment_access(
    $assessmentId,
    $userId,
    $subscriptionId
);

/*
|--------------------------------------------------------------------------
| الاتصال بالذكاء الاصطناعي بعد حفظ النتيجة
|--------------------------------------------------------------------------
*/

$aiResult = generate_openrouter_analysis(
    $totalScore,
    $severityLevel,
    $symptomSummary,
    $requiresImmediateSupport,
    $previousScore
);

try {
    if (
        $aiResult['success'] === true &&
        is_string($aiResult['analysis'])
    ) {
        $aiUpdate = $pdo->prepare(
            'UPDATE assessments
             SET
                ai_analysis = :ai_analysis,
                ai_status = "success"
             WHERE id = :assessment_id'
        );

        $aiUpdate->execute([
            'ai_analysis' => $aiResult['analysis'],
            'assessment_id' => $assessmentId,
        ]);
    } else {
        $aiUpdate = $pdo->prepare(
            'UPDATE assessments
             SET ai_status = "failed"
             WHERE id = :assessment_id'
        );

        $aiUpdate->execute([
            'assessment_id' => $assessmentId,
        ]);

        if (!empty($aiResult['error'])) {
            error_log(
                '[Tamaanina OpenRouter] ' .
                    $aiResult['error']
            );
        }
    }
} catch (Throwable $exception) {
    log_app_error(
        'Update AI Analysis',
        $exception
    );

    /*
     * لا نفشل الطلب هنا؛ النتيجة والتفسير المحلي
     * محفوظان بالفعل.
     */
}

json_success(
    'تم حفظ التقييم وحساب النتيجة بنجاح.',
    [
        'redirect_url' =>
        app_url('result.php'),
    ]
);
