<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$assessment = require_result_access();

$autoloadPath =
    __DIR__ . '/vendor/autoload.php';

if (!is_file($autoloadPath)) {
    http_response_code(500);

    exit(
        'مكتبة إنشاء PDF غير مثبتة. ' .
        'شغّل الأمر composer require mpdf/mpdf داخل مجلد المشروع.'
    );
}

require_once $autoloadPath;

$totalScore =
    (int) $assessment['total_score'];

$severityLevel =
    (string) $assessment['severity_level'];

$requiresImmediateSupport =
    (int) $assessment[
        'requires_immediate_support'
    ] === 1;

$aiStatus =
    (string) $assessment['ai_status'];

$aiAnalysis = trim(
    (string) (
        $assessment['ai_analysis']
        ?? ''
    )
);

if ($aiAnalysis === '') {
    $aiAnalysis =
        'تم حفظ النتيجة، لكن تعذر إنشاء تفسير إضافي. ' .
        'هذه النتيجة أداة مسح أولي ولا تمثل تشخيصًا طبيًا نهائيًا.';
}

$completedAt =
    $assessment['completed_at']
    ?? $assessment['created_at']
    ?? null;

$assessmentId =
    (int) (
        $assessment['id']
        ?? 0
    );

$lifelineNumber = (string) app_config(
    'support.lifeline_number',
    '1564'
);

$emergencyNumber = (string) app_config(
    'support.emergency_number',
    '140'
);

$escape = static function (
    mixed $value
): string {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

$analysisHtml = nl2br(
    $escape($aiAnalysis)
);

$statusLabel =
    $aiStatus === 'success'
        ? 'تفسير داعم مولّد بالذكاء الاصطناعي'
        : 'تفسير داعم آمن من النظام';

$dateText =
    $completedAt !== null
        ? format_datetime_ar(
            (string) $completedAt
        )
        : 'غير متوفر';

$urgentHtml = '';

if ($requiresImmediateSupport) {
    $urgentHtml = '
        <div class="urgent">
            <h2>تنبيه يحتاج إلى اهتمام فوري</h2>

            <p>
                تشير إحدى الإجابات إلى احتمال الحاجة إلى دعم فوري.
                يرجى التواصل الآن مع شخص موثوق أو مختص في الصحة النفسية.
            </p>

            <p>
                عند وجود خطر مباشر، اتصل بخدمات الطوارئ المحلية أو توجّه
                إلى أقرب قسم طوارئ.
            </p>

            <p>
                في لبنان: خط الدعم النفسي
                <strong dir="ltr">' .
                    $escape($lifelineNumber) .
                '</strong>
                — والصليب الأحمر اللبناني
                <strong dir="ltr">' .
                    $escape($emergencyNumber) .
                '</strong>.
            </p>
        </div>
    ';
}

$html = '
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">

    <style>
        body {
            direction: rtl;
            text-align: right;
            font-family: dejavusans;
            color: #173333;
            font-size: 13px;
            line-height: 1.9;
        }

        .header {
            text-align: center;
            border-bottom: 2px solid #168c8c;
            padding-bottom: 14px;
            margin-bottom: 24px;
        }

        .brand {
            color: #168c8c;
            font-size: 24px;
            font-weight: bold;
        }

        .subtitle {
            color: #667777;
            font-size: 11px;
        }

        .card {
            border: 1px solid #dceaea;
            border-radius: 10px;
            padding: 18px;
            margin-bottom: 16px;
        }

        .score {
            text-align: center;
            font-size: 42px;
            font-weight: bold;
            color: #087f7f;
        }

        .score-label {
            text-align: center;
            color: #667777;
        }

        .severity {
            text-align: center;
            font-size: 17px;
            font-weight: bold;
            margin-top: 10px;
        }

        h1 {
            font-size: 25px;
            margin: 8px 0;
        }

        h2 {
            font-size: 18px;
            color: #145f5f;
            margin-top: 0;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
        }

        .meta-table td {
            border: 1px solid #e2ecec;
            padding: 8px;
        }

        .meta-label {
            width: 32%;
            font-weight: bold;
            background: #f4fafa;
        }

        .analysis {
            white-space: normal;
        }

        .urgent {
            border: 1px solid #dc3545;
            background: #fff2f3;
            padding: 14px;
            margin-bottom: 16px;
        }

        .urgent h2 {
            color: #a61b29;
        }

        .notice {
            border: 1px solid #e6dddd;
            background: #fffafa;
            padding: 12px;
            font-size: 11px;
        }

        .footer {
            text-align: center;
            color: #7a8888;
            font-size: 10px;
            margin-top: 24px;
            border-top: 1px solid #dceaea;
            padding-top: 10px;
        }
    </style>
</head>

<body>

    <div class="header">
        <div class="brand">طمأنينة</div>

        <div class="subtitle">
            تقييم مؤشرات الاكتئاب والدعم النفسي الأولي
        </div>

        <h1>نتيجة التقييم الأولي</h1>
    </div>

    ' . $urgentHtml . '

    <div class="card">
        <div class="score">' .
            $escape($totalScore) .
        '</div>

        <div class="score-label">
            النتيجة الكلية
        </div>

        <div class="severity">' .
            $escape($severityLevel) .
        '</div>
    </div>

    <div class="card">
        <table class="meta-table">
            <tr>
                <td class="meta-label">
                    تاريخ التقييم
                </td>

                <td>' .
                    $escape($dateText) .
                '</td>
            </tr>

            <tr>
                <td class="meta-label">
                    نوع التفسير
                </td>

                <td>' .
                    $escape($statusLabel) .
                '</td>
            </tr>
        </table>
    </div>

    <div class="card">
        <h2>
            شرح النتيجة والاقتراحات
        </h2>

        <div class="analysis">' .
            $analysisHtml .
        '</div>
    </div>

    <div class="notice">
        <strong>تنبيه مهم:</strong>

        هذا التقييم أداة مسح أولي للتوعية ولا يمثل تشخيصًا طبيًا نهائيًا،
        ولا يغني عن مراجعة اختصاصي في الصحة النفسية.
    </div>

    <div class="footer">
        أُنشئ هذا الملف من النتيجة المحفوظة في منصة طمأنينة،
        من دون إعادة الاتصال بخدمة الذكاء الاصطناعي.
    </div>

</body>
</html>
';

try {
    $mpdf = new \Mpdf\Mpdf([
        'mode' => 'utf-8',
        'format' => 'A4',
        'orientation' => 'P',
        'default_font' => 'dejavusans',
        'margin_top' => 14,
        'margin_right' => 14,
        'margin_bottom' => 14,
        'margin_left' => 14,
    ]);

    $mpdf->SetDirectionality('rtl');

    $mpdf->WriteHTML($html);

    $fileName =
        'tamaanina-result-' .
        (
            $assessmentId > 0
                ? $assessmentId
                : date('Ymd-His')
        ) .
        '.pdf';

    $mpdf->Output(
        $fileName,
        'D'
    );
} catch (Throwable $exception) {
    log_app_error(
        'Download Result PDF',
        $exception
    );

    http_response_code(500);

    exit(
        'تعذر إنشاء ملف PDF حاليًا. حاول مرة أخرى.'
    );
}
