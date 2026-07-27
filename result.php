<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$assessment = require_result_access();

$pageTitle = 'نتيجة التقييم';

$pageDescription =
    'عرض نتيجة التقييم الأولي المحفوظة والتفسير الداعم باللغة العربية.';

$totalScore =
    (int) $assessment['total_score'];

$severityLevel =
    (string) $assessment['severity_level'];

$requiresImmediateSupport =
    (int) $assessment['requires_immediate_support'] === 1;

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

$resultBadgeClass = match (true) {
    $totalScore <= 9 =>
    'badge-success-soft',

    $totalScore <= 15 =>
    'badge-info-soft',

    $totalScore <= 23 =>
    'badge-warning-soft',

    default =>
    'badge-danger-soft',
};

$lifelineNumber = (string) app_config(
    'support.lifeline_number',
    '1564'
);

$emergencyNumber = (string) app_config(
    'support.emergency_number',
    '140'
);

require_once __DIR__ .
    '/includes/header.php';

?>

<section class="section-padding-sm">

    <div class="container">

        <div class="content-narrow">

            <div class="page-heading page-heading-center">

                <span class="page-eyebrow">
                    تم حفظ النتيجة
                </span>

                <h1 class="page-title">
                    نتيجة التقييم الأولي
                </h1>

                <p class="page-description">
                    تم حفظ النتيجة والتفسير، ويمكنك مراجعتها
                    أو تحميلها بصيغة PDF.
                </p>

            </div>

            <?php if (
                $requiresImmediateSupport
            ): ?>

                <div
                    class="alert alert-danger mb-4"
                    role="alert"
                    aria-labelledby="urgent-support-title">
                    <h2
                        class="h4 fw-bold mb-3"
                        id="urgent-support-title">
                        تحتاج إحدى إجاباتك إلى اهتمام فوري
                    </h2>

                    <p>
                        تشير إحدى إجاباتك إلى أنك قد تحتاج إلى دعم فوري.
                        هذا الاختبار لا يستطيع تقييم سلامتك بشكل كامل.
                    </p>

                    <p>
                        يرجى التواصل الآن مع شخص تثق به أو مع مختص في
                        الصحة النفسية. إذا كنت تشعر أنك قد تؤذي نفسك أو
                        أنك في خطر مباشر، فاتصل بخدمات الطوارئ المحلية
                        أو توجّه إلى أقرب قسم طوارئ.
                    </p>

                    <p class="mb-0 fw-bold">
                        في لبنان: خط الدعم النفسي

                        <span dir="ltr">
                            <?= e($lifelineNumber) ?>
                        </span>

                        — والصليب الأحمر اللبناني

                        <span dir="ltr">
                            <?= e($emergencyNumber) ?>
                        </span>.
                    </p>
                </div>

            <?php endif; ?>

            <div class="app-card mb-4">

                <div class="app-card-body text-center">

                    <div class="result-score-circle">

                        <strong>
                            <?= $totalScore ?>
                        </strong>

                        <span>
                            النتيجة الكلية
                        </span>

                    </div>

                    <span
                        class="app-badge <?= e(
                                                $resultBadgeClass
                                            ) ?> mb-3">
                        <?= e($severityLevel) ?>
                    </span>

                    <h2
                        class="section-title"
                        style="font-size: 25px;">
                        ماذا تعني هذه النتيجة؟
                    </h2>

                    <p class="section-description mx-auto">
                        تشير إجاباتك إلى وجود مؤشرات بالمستوى الموضح أعلاه،
                        وهذه النتيجة لا تمثل تشخيصًا طبيًا نهائيًا.
                    </p>

                </div>

            </div>

            <div class="app-card mb-4">

                <div class="app-card-body">

                    <div
                        class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">

                        <div>

                            <span class="page-eyebrow mb-2">
                                تفسير داعم
                            </span>

                            <h2
                                class="section-title mb-0"
                                style="font-size: 26px;">
                                شرح النتيجة والاقتراحات
                            </h2>

                        </div>

                        <span
                            class="app-badge <?= $aiStatus === 'success'
                                                    ? 'badge-success-soft'
                                                    : 'badge-info-soft' ?>">
                            <?= $aiStatus === 'success'
                                ? 'تفسير بالذكاء الاصطناعي'
                                : 'تفسير مخصص للنتيجة' ?>
                        </span>

                    </div>

                    <div class="ai-analysis">
                        <?= nl2br(
                            e($aiAnalysis)
                        ) ?>
                    </div>

                </div>

            </div>

            <div
                class="alert alert-light border mb-4"
                role="note">
                <strong>
                    تنبيه:
                </strong>

                هذا التقييم أداة مسح أولي للتوعية، ولا يغني عن التشخيص
                أو الاستشارة لدى اختصاصي في الصحة النفسية.
            </div>

            <div class="button-row justify-content-center">

                <a
                    href="<?= e(
                                app_url(
                                    'download-result.php'
                                )
                            ) ?>"
                    class="btn btn-primary">
                    تحميل النتيجة PDF
                </a>

                <a
                    href="<?= e(
                                app_url('subscribe.php')
                            ) ?>"
                    class="btn btn-outline-primary">
                    إجراء تقييم جديد
                </a>

                <a
                    href="<?= e(
                                app_url('index.php')
                            ) ?>"
                    class="btn btn-outline-secondary">
                    العودة إلى الرئيسية
                </a>

            </div>

        </div>

    </div>

</section>

<?php

require_once __DIR__ .
    '/includes/footer.php';
