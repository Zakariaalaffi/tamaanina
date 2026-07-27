<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$subscription = require_active_assessment_access();
$questions = require __DIR__ . '/data/questions.php';

$pageTitle = 'التقييم النفسي الأولي';
$pageDescription =
    'أجب عن جميع محاور التقييم للحصول على نتيجة أولية وتفسير داعم وآمن.';

require_once __DIR__ . '/includes/header.php';

$totalQuestions = count($questions);

?>

<section class="section-padding-sm">

    <div class="container">

        <div class="content-narrow">

            <div class="page-heading page-heading-center">

                <span class="page-eyebrow">
                    التقييم النفسي الأولي
                </span>

                <h1 class="page-title">
                    أجب بهدوء وبحسب شعورك الحقيقي
                </h1>

                <p class="page-description">
                    يتكوّن التقييم من <?= $totalQuestions ?> محورًا.
                    يجب اختيار إجابة واحدة لكل محور قبل إرسال النتيجة.
                </p>

            </div>

            <div
                class="alert alert-info"
                role="note">
                لا توجد إجابة صحيحة أو خاطئة. اختر العبارة الأقرب إلى
                حالتك، ولا تغلق الصفحة قبل إكمال التقييم.
            </div>

            <div
                id="assessmentMessage"
                class="inline-message"></div>

            <form
                id="assessmentForm"
                novalidate>
                <?= csrf_field() ?>

                <div class="assessment-progress-wrapper">

                    <div class="assessment-progress-meta">
                        <span id="questionCounter">
                            السؤال 1 من <?= $totalQuestions ?>
                        </span>

                        <span id="answeredCounter">
                            تمت الإجابة عن 0 من <?= $totalQuestions ?>
                        </span>
                    </div>

                    <div
                        class="progress"
                        role="progressbar"
                        aria-label="تقدم التقييم"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-valuenow="0">
                        <div
                            class="progress-bar"
                            id="assessmentProgressBar"
                            style="width: 0%;"></div>
                    </div>

                </div>

                <?php foreach ($questions as $index => $question): ?>

                    <?php
                    $questionId = (int) $question['id'];
                    $isFirst = $index === 0;
                    ?>

                    <section
                        class="question-step <?= $isFirst ? '' : 'd-none' ?>"
                        data-question-index="<?= $index ?>"
                        data-question-id="<?= $questionId ?>"
                        aria-labelledby="question-title-<?= $questionId ?>">

                        <div class="question-card">

                            <div class="d-flex align-items-center justify-content-between gap-3 mb-3">

                                <span class="app-badge badge-info-soft">
                                    المحور <?= $questionId ?>
                                </span>

                                <?php if (($question['safety_critical'] ?? false) === true): ?>
                                    <span class="app-badge badge-neutral-soft">
                                        سؤال مهم للسلامة
                                    </span>
                                <?php endif; ?>

                            </div>

                            <h2
                                class="question-title"
                                id="question-title-<?= $questionId ?>">
                                <?= e($question['title']) ?>
                            </h2>

                            <div
                                class="answer-options"
                                role="radiogroup"
                                aria-labelledby="question-title-<?= $questionId ?>">

                                <?php foreach ($question['options'] as $optionIndex => $option): ?>

                                    <?php
                                    $optionId = (string) $option['id'];
                                    $inputId = 'answer-' . $optionId;
                                    ?>

                                    <label
                                        class="answer-option"
                                        for="<?= e($inputId) ?>">
                                        <input
                                            class="form-check-input"
                                            type="radio"
                                            name="answers[<?= $questionId ?>]"
                                            id="<?= e($inputId) ?>"
                                            value="<?= e($optionId) ?>"
                                            <?= $optionIndex === 0 ? 'required' : '' ?>>

                                        <span>
                                            <?= e($option['text']) ?>
                                        </span>
                                    </label>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    </section>

                <?php endforeach; ?>

                <div class="assessment-actions">

                    <button
                        type="button"
                        class="btn btn-outline-primary"
                        id="previousQuestionButton"
                        disabled>
                        السؤال السابق
                    </button>

                    <button
                        type="button"
                        class="btn btn-primary"
                        id="nextQuestionButton">
                        السؤال التالي
                    </button>

                    <button
                        type="button"
                        class="btn btn-primary d-none"
                        id="reviewAssessmentButton">
                        مراجعة وإرسال النتيجة
                    </button>

                </div>

            </form>

        </div>

    </div>

</section>

<div
    class="modal fade"
    id="assessmentConfirmationModal"
    tabindex="-1"
    aria-labelledby="assessmentConfirmationTitle"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">

        <div class="modal-content">

            <div class="modal-header">

                <h2
                    class="modal-title"
                    id="assessmentConfirmationTitle">
                    تأكيد إرسال التقييم
                </h2>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="إغلاق"></button>

            </div>

            <div class="modal-body">

                <div
                    id="confirmationMessage"
                    class="inline-message"></div>

                <p>
                    لقد أجبت عن جميع المحاور. بعد الإرسال ستُحسب
                    النتيجة داخل الخادم، وسيُستهلك هذا الاشتراك ولا
                    يمكن إرسال التقييم نفسه مرة ثانية.
                </p>

                <div
                    class="alert alert-warning mb-0"
                    role="note">
                    تأكد أن اختياراتك تعبّر عن شعورك الحقيقي قبل المتابعة.
                </div>

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-outline-primary"
                    data-bs-dismiss="modal">
                    العودة للمراجعة
                </button>

                <button
                    type="button"
                    class="btn btn-primary"
                    id="confirmAssessmentSubmissionButton">
                    تأكيد وإظهار النتيجة
                </button>

            </div>

        </div>

    </div>
</div>

<script>
    (function($) {
        'use strict';

        const totalQuestions = <?= $totalQuestions ?>;
        const $steps = $('.question-step');
        const confirmationModal =
            bootstrap.Modal.getOrCreateInstance(
                document.getElementById(
                    'assessmentConfirmationModal'
                )
            );

        let currentIndex = 0;
        let submissionStarted = false;

        function selectedAnswerFor(index) {
            const questionId = String(
                $steps.eq(index).data('question-id')
            );

            return $(
                'input[name="answers[' +
                questionId +
                ']"]:checked'
            );
        }

        function answeredCount() {
            let count = 0;

            $steps.each(function() {
                const questionId = String(
                    $(this).data('question-id')
                );

                if (
                    $('input[name="answers[' +
                        questionId +
                        ']"]:checked').length
                ) {
                    count++;
                }
            });

            return count;
        }

        function updateProgress() {
            const answered = answeredCount();
            const percentage = Math.round(
                (answered / totalQuestions) * 100
            );

            $('#questionCounter').text(
                'السؤال ' +
                (currentIndex + 1) +
                ' من ' +
                totalQuestions
            );

            $('#answeredCounter').text(
                'تمت الإجابة عن ' +
                answered +
                ' من ' +
                totalQuestions
            );

            $('#assessmentProgressBar')
                .css('width', percentage + '%')
                .closest('.progress')
                .attr('aria-valuenow', percentage);
        }

        function updateNavigation() {
            $('#previousQuestionButton')
                .prop('disabled', currentIndex === 0);

            const isLast =
                currentIndex === totalQuestions - 1;

            $('#nextQuestionButton')
                .toggleClass('d-none', isLast);

            $('#reviewAssessmentButton')
                .toggleClass('d-none', !isLast);
        }

        function showQuestion(index) {
            if (index < 0 || index >= totalQuestions) {
                return;
            }

            currentIndex = index;

            $steps.addClass('d-none');
            $steps.eq(currentIndex).removeClass('d-none');

            updateProgress();
            updateNavigation();

            const top =
                $('#assessmentForm').offset().top - 105;

            window.scrollTo({
                top: Math.max(top, 0),
                behavior: 'smooth'
            });
        }

        function validateCurrentQuestion() {
            if (selectedAnswerFor(currentIndex).length) {
                Tamaanina.hideInlineMessage(
                    '#assessmentMessage'
                );

                return true;
            }

            Tamaanina.showInlineMessage(
                '#assessmentMessage',
                'يرجى اختيار إجابة لهذا المحور قبل المتابعة.',
                'warning'
            );

            return false;
        }

        function markSelectedOption(input) {
            const $input = $(input);
            const questionName = $input.attr('name');

            $('input[name="' + questionName + '"]')
                .closest('.answer-option')
                .removeClass('is-selected');

            $input
                .closest('.answer-option')
                .addClass('is-selected');
        }

        function firstUnansweredIndex() {
            let unansweredIndex = -1;

            $steps.each(function(index) {
                if (!selectedAnswerFor(index).length) {
                    unansweredIndex = index;
                    return false;
                }
            });

            return unansweredIndex;
        }

        $(document).on(
            'change',
            '#assessmentForm input[type="radio"]',
            function() {
                markSelectedOption(this);
                updateProgress();
                Tamaanina.hideInlineMessage(
                    '#assessmentMessage'
                );
            }
        );

        $('#nextQuestionButton').on(
            'click',
            function() {
                if (!validateCurrentQuestion()) {
                    return;
                }

                showQuestion(currentIndex + 1);
            }
        );

        $('#previousQuestionButton').on(
            'click',
            function() {
                showQuestion(currentIndex - 1);
            }
        );

        $('#reviewAssessmentButton').on(
            'click',
            function() {
                if (!validateCurrentQuestion()) {
                    return;
                }

                const unansweredIndex =
                    firstUnansweredIndex();

                if (unansweredIndex !== -1) {
                    showQuestion(unansweredIndex);

                    Tamaanina.showInlineMessage(
                        '#assessmentMessage',
                        'هناك محور لم تتم الإجابة عنه. أكمله قبل الإرسال.',
                        'warning'
                    );

                    return;
                }

                Tamaanina.hideInlineMessage(
                    '#confirmationMessage'
                );

                confirmationModal.show();
            }
        );

        $('#confirmAssessmentSubmissionButton').on(
            'click',
            function() {
                if (submissionStarted) {
                    return;
                }

                const unansweredIndex =
                    firstUnansweredIndex();

                if (unansweredIndex !== -1) {
                    confirmationModal.hide();
                    showQuestion(unansweredIndex);

                    Tamaanina.showInlineMessage(
                        '#assessmentMessage',
                        'يرجى الإجابة عن جميع المحاور قبل الإرسال.',
                        'warning'
                    );

                    return;
                }

                submissionStarted = true;

                const button = this;

                Tamaanina.setButtonLoading(
                    button,
                    true,
                    'جارٍ حساب النتيجة...'
                );

                Tamaanina.hideInlineMessage(
                    '#confirmationMessage'
                );

                $.ajax({
                        url: Tamaanina.appUrl(
                            'ajax/submit-assessment.php'
                        ),
                        method: 'POST',
                        data: $('#assessmentForm').serialize(),
                        dataType: 'json'
                    })
                    .done(function(response) {
                        if (!response.success) {
                            submissionStarted = false;

                            Tamaanina.showInlineMessage(
                                '#confirmationMessage',
                                response.message,
                                'danger'
                            );

                            return;
                        }

                        window.location.href =
                            response.data.redirect_url;
                    })
                    .fail(function(xhr) {
                        submissionStarted = false;

                        const responseData =
                            xhr.responseJSON &&
                            xhr.responseJSON.data ?
                            xhr.responseJSON.data :
                            {};

                        if (responseData.redirect_url) {
                            window.location.href =
                                responseData.redirect_url;

                            return;
                        }

                        Tamaanina.showInlineMessage(
                            '#confirmationMessage',
                            Tamaanina.getAjaxErrorMessage(xhr),
                            'danger'
                        );
                    })
                    .always(function() {
                        if (!submissionStarted) {
                            Tamaanina.setButtonLoading(
                                button,
                                false
                            );
                        }
                    });
            }
        );

        window.addEventListener(
            'beforeunload',
            function(event) {
                if (
                    submissionStarted ||
                    answeredCount() === 0
                ) {
                    return;
                }

                event.preventDefault();
                event.returnValue = '';
            }
        );

        updateProgress();
        updateNavigation();

    })(jQuery);
</script>

<?php

require_once __DIR__ . '/includes/footer.php';
