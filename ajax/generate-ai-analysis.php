<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/openrouter.php';

require_post_request();
require_valid_csrf();

$assessment = require_result_access(true);

$assessmentId =
    (int) $assessment['id'];

$currentStatus =
    (string) $assessment['ai_status'];

$currentAnalysis = trim(
    (string) (
        $assessment['ai_analysis']
        ?? ''
    )
);

if (
    $currentStatus === 'success' &&
    $currentAnalysis !== ''
) {
    json_success(
        'التفسير محفوظ مسبقًا.',
        [
            'generated' => true,
            'analysis' => $currentAnalysis,
            'status' => 'success',
        ]
    );
}

try {
    $answers = json_decode(
        (string) $assessment['answers_json'],
        true,
        512,
        JSON_THROW_ON_ERROR
    );
} catch (JsonException $exception) {
    log_app_error(
        'Background AI Answers JSON',
        $exception
    );

    $answers = [];
}

if (!is_array($answers) || $answers === []) {
    json_success(
        'تعذر تجهيز بيانات التفسير الإضافي.',
        [
            'generated' => false,
            'status' => 'failed',
        ]
    );
}

$questions = require __DIR__ .
    '/../data/questions.php';

$questionsById = [];

foreach ($questions as $question) {
    $questionsById[(int) $question['id']] = $question;
}

$symptomSummary = [];

foreach ($answers as $answer) {
    if (!is_array($answer)) {
        continue;
    }

    $questionId =
        (int) (
            $answer['question_id']
            ?? 0
        );

    $score =
        (int) (
            $answer['score']
            ?? 0
        );

    if (
        $score <= 0 ||
        !isset(
            $questionsById[$questionId]
        )
    ) {
        continue;
    }

    $symptomSummary[] = [
        'category' =>
        (string) $questionsById[$questionId]['symptom_key'],

        'score' => $score,
    ];
}

$pdo = db();
$previousScore = null;

try {
    $previousStatement =
        $pdo->prepare(
            'SELECT total_score
             FROM assessments
             WHERE user_id = :user_id
               AND subscription_id <> :subscription_id
             ORDER BY completed_at DESC
             LIMIT 1'
        );

    $previousStatement->execute([
        'user_id' =>
        (int) $assessment['user_id'],

        'subscription_id' =>
        (int) $assessment['subscription_id'],
    ]);

    $previousValue =
        $previousStatement
        ->fetchColumn();

    if ($previousValue !== false) {
        $previousScore =
            (int) $previousValue;
    }
} catch (Throwable $exception) {
    log_app_error(
        'Background AI Previous Score',
        $exception
    );
}

$aiResult =
    generate_openrouter_analysis(
        (int) $assessment['total_score'],

        (string) $assessment['severity_level'],

        $symptomSummary,

        (int) $assessment['requires_immediate_support'] === 1,

        $previousScore
    );

try {
    if (
        $aiResult['success'] === true &&
        is_string(
            $aiResult['analysis']
        ) &&
        trim(
            $aiResult['analysis']
        ) !== ''
    ) {
        $analysis =
            trim(
                $aiResult['analysis']
            );

        $updateStatement =
            $pdo->prepare(
                'UPDATE assessments
                 SET
                    ai_analysis = :analysis,
                    ai_status = "success"
                 WHERE id = :assessment_id
                   AND user_id = :user_id
                   AND subscription_id = :subscription_id'
            );

        $updateStatement->execute([
            'analysis' => $analysis,

            'assessment_id' =>
            $assessmentId,

            'user_id' =>
            (int) $assessment['user_id'],

            'subscription_id' =>
            (int) $assessment['subscription_id'],
        ]);

        json_success(
            'تم إنشاء التفسير بنجاح.',
            [
                'generated' => true,
                'analysis' => $analysis,
                'status' => 'success',
                'model' =>
                $aiResult['model']
                    ?? null,
            ]
        );
    }

    $failedStatement =
        $pdo->prepare(
            'UPDATE assessments
             SET ai_status = "failed"
             WHERE id = :assessment_id
               AND ai_status <> "success"'
        );

    $failedStatement->execute([
        'assessment_id' =>
        $assessmentId,
    ]);

    if (!empty($aiResult['error'])) {
        error_log(
            '[Tamaanina Background OpenRouter] ' .
                (string) $aiResult['error']
        );
    }
} catch (Throwable $exception) {
    log_app_error(
        'Background AI Update',
        $exception
    );
}

json_success(
    'تعذر الحصول على رد إضافي حاليًا. بقي التفسير الآمن ظاهرًا.',
    [
        'generated' => false,
        'status' => 'failed',
    ]
);
