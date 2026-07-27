<?php

declare(strict_types=1);

$pageTitle = 'الرئيسية';

$pageDescription =
    'طمأنينة: تقييم أولي لمؤشرات الاكتئاب مع شرح عربي مدعوم بالذكاء الاصطناعي.';

require_once __DIR__ . '/includes/header.php';

?>

<section class="section-padding">

    <div class="container">

        <div class="row align-items-center g-5">

            <div class="col-lg-7">

                <div class="page-heading">

                    <span class="page-eyebrow">
                        افهم حالتك بهدوء وخصوصية
                    </span>

                    <h1 class="page-title">
                        افهم حالتك النفسية
                    </h1>

                    <p class="page-description">
                        أجب عن أسئلة قصيرة واحصل على نتيجة
                        واضحة مع شرح عربي مدعوم بالذكاء
                        الاصطناعي واقتراحات مناسبة.
                    </p>

                </div>

                <div class="button-row mb-4">

                    <a
                        href="<?= e(
                                    app_url('subscribe.php')
                                ) ?>"
                        class="btn btn-primary btn-lg">
                        ابدأ التقييم
                    </a>

                    <a
                        href="#how-it-works"
                        class="btn btn-outline-primary btn-lg">
                        كيف يعمل؟
                    </a>

                </div>

                <div class="row g-3">

                    <div class="col-sm-4">

                        <div class="soft-card h-100">

                            <strong
                                class="d-block mb-1"
                                style="color: var(--app-primary-dark);">
                                سريع
                            </strong>

                            <small class="text-muted-app">
                                خطوات بسيطة وواضحة
                            </small>

                        </div>

                    </div>

                    <div class="col-sm-4">

                        <div class="soft-card h-100">

                            <strong
                                class="d-block mb-1"
                                style="color: var(--app-primary-dark);">
                                خاص
                            </strong>

                            <small class="text-muted-app">
                                نحمي بياناتك وخصوصيتك
                            </small>

                        </div>

                    </div>

                    <div class="col-sm-4">

                        <div class="soft-card h-100">

                            <strong
                                class="d-block mb-1"
                                style="color: var(--app-primary-dark);">
                                مدعوم بالذكاء الاصطناعي
                            </strong>

                            <small class="text-muted-app">
                                شرح عربي سهل للنتيجة
                            </small>

                        </div>

                    </div>

                </div>

            </div>

            <div class="col-lg-5">

                <div class="app-card">

                    <div class="app-card-body">

                        <div
                            class="text-center mb-4"
                            aria-hidden="true">
                            <div
                                class="brand-mark mx-auto"
                                style="
                                    width: 78px;
                                    height: 78px;
                                    font-size: 38px;
                                    border-radius: 24px;
                                ">
                                ط
                            </div>
                        </div>

                        <h2
                            class="section-title text-center"
                            style="font-size: 27px;">
                            طمأنينة
                        </h2>

                        <p
                            class="section-description text-center mb-4">
                            تقييم أولي لمؤشرات الاكتئاب
                        </p>

                        <div
                            class="alert alert-warning mb-4"
                            role="note">
                            <strong class="d-block mb-1">
                                تنبيه مهم
                            </strong>

                            النتيجة للتوعية الأولية فقط،
                            ولا تُعد تشخيصًا طبيًا ولا تغني
                            عن استشارة مختص.
                        </div>

                        <ul
                            class="list-unstyled mb-0"
                            style="line-height: 2.1;">
                            <li class="d-flex gap-2">

                                <span
                                    aria-hidden="true"
                                    style="color: var(--app-success);">
                                    ✓
                                </span>

                                <span>
                                    أجب بصدق حسب شعورك الحالي.
                                </span>

                            </li>

                            <li class="d-flex gap-2">

                                <span
                                    aria-hidden="true"
                                    style="color: var(--app-success);">
                                    ✓
                                </span>

                                <span>
                                    تحصل على نتيجة وشرح مباشر.
                                </span>

                            </li>

                            <li class="d-flex gap-2">

                                <span
                                    aria-hidden="true"
                                    style="color: var(--app-success);">
                                    ✓
                                </span>

                                <span>
                                    يمكنك الدخول بالبريد أو Google.
                                </span>

                            </li>
                        </ul>

                    </div>

                </div>

            </div>

        </div>

    </div>

</section>

<section
    class="section-padding"
    id="how-it-works"
    style="background: rgba(255, 255, 255, 0.55);">

    <div class="container">

        <div class="page-heading page-heading-center">

            <span class="page-eyebrow">
                ثلاث خطوات فقط
            </span>

            <h2 class="section-title">
                كيف يعمل التقييم؟
            </h2>

        </div>

        <div class="row g-4 justify-content-center align-items-stretch">

            <div class="col-md-6 col-xl-4 d-flex">

                <article class="info-card h-100 w-100">

                    <span class="info-card-number">
                        1
                    </span>

                    <h3>
                        سجّل الدخول
                    </h3>

                    <p>
                        استخدم بريدك ورمز التحقق،
                        أو تابع مباشرة باستخدام Google.
                    </p>

                </article>

            </div>

            <div class="col-md-6 col-xl-4 d-flex">

                <article class="info-card h-100 w-100">

                    <span class="info-card-number">
                        2
                    </span>

                    <h3>
                        أجب عن الأسئلة
                    </h3>

                    <p>
                        اختر الإجابات الأقرب إلى شعورك
                        بكل هدوء وصدق.
                    </p>

                </article>

            </div>

            <div class="col-md-6 col-xl-4 d-flex">

                <article class="info-card h-100 w-100">

                    <span class="info-card-number">
                        3
                    </span>

                    <h3>
                        افهم النتيجة
                    </h3>

                    <p>
                        شاهد النتيجة مع شرح عربي
                        مدعوم بالذكاء الاصطناعي.
                    </p>

                </article>

            </div>

        </div>

    </div>

</section>

<section class="section-padding">

    <div class="container">

        <div class="app-card content-narrow">

            <div class="app-card-body text-center">

                <span class="page-eyebrow">
                    ابدأ الآن
                </span>

                <h2 class="section-title">
                    خذ خطوة بسيطة لفهم حالتك
                </h2>

                <p class="page-description mx-auto mb-4">
                    التقييم قصير، خاص، وسهل الاستخدام.
                </p>

                <a
                    href="<?= e(
                                app_url('subscribe.php')
                            ) ?>"
                    class="btn btn-primary btn-lg">
                    ابدأ التقييم
                </a>

            </div>

        </div>

    </div>

</section>

<?php

require_once __DIR__ . '/includes/footer.php';
