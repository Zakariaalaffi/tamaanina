<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

if (defined('TAMAANINA_OPENROUTER_LOADED')) {
    return;
}

define('TAMAANINA_OPENROUTER_LOADED', true);

/**
 * استخراج النص من message.content سواء كان نصًا أو مصفوفة أجزاء.
 */
function openrouter_extract_text(mixed $content): string
{
    if (is_string($content)) {
        return trim($content);
    }

    if (!is_array($content)) {
        return '';
    }

    $parts = [];

    foreach ($content as $part) {
        if (is_string($part)) {
            $parts[] = $part;
            continue;
        }

        if (!is_array($part)) {
            continue;
        }

        foreach (['text', 'content'] as $key) {
            if (
                isset($part[$key]) &&
                is_string($part[$key])
            ) {
                $parts[] = $part[$key];
                break;
            }
        }
    }

    return trim(
        implode("\n", $parts)
    );
}

/**
 * بناء وصف تقني آمن للخطأ.
 *
 * @param array<string, mixed> $decoded
 */
function openrouter_error_message(
    array $decoded,
    int $httpStatus,
    string $fallback = 'OpenRouter request failed.'
): string {
    $error = $decoded['error'] ?? null;

    if (is_array($error)) {
        $message =
            isset($error['message']) &&
            is_string($error['message'])
            ? trim($error['message'])
            : '';

        $code = $error['code'] ?? null;
        $metadata =
            $error['metadata'] ?? null;

        $parts = [];

        if ($message !== '') {
            $parts[] = $message;
        }

        if (
            is_scalar($code) &&
            (string) $code !== ''
        ) {
            $parts[] =
                'code=' . (string) $code;
        }

        if (is_array($metadata)) {
            foreach (
                [
                    'error_type',
                    'provider_code',
                    'provider_name',
                ]
                as $key
            ) {
                if (
                    isset($metadata[$key]) &&
                    is_scalar($metadata[$key])
                ) {
                    $parts[] =
                        $key .
                        '=' .
                        (string) $metadata[$key];
                }
            }
        }

        if ($parts !== []) {
            return implode(
                '; ',
                $parts
            );
        }
    }

    $choiceError =
        $decoded['choices'][0]['error']
        ?? null;

    if (is_array($choiceError)) {
        $message =
            isset($choiceError['message']) &&
            is_string(
                $choiceError['message']
            )
            ? trim(
                $choiceError['message']
            )
            : '';

        $metadata =
            $choiceError['metadata']
            ?? null;

        $parts = [];

        if ($message !== '') {
            $parts[] = $message;
        }

        if (is_array($metadata)) {
            foreach (
                [
                    'error_type',
                    'provider_code',
                    'provider_name',
                ]
                as $key
            ) {
                if (
                    isset($metadata[$key]) &&
                    is_scalar($metadata[$key])
                ) {
                    $parts[] =
                        $key .
                        '=' .
                        (string) $metadata[$key];
                }
            }
        }

        if ($parts !== []) {
            return implode(
                '; ',
                $parts
            );
        }
    }

    return $fallback .
        ' HTTP=' .
        $httpStatus;
}


/**
 * رفض مخرجات نماذج الحماية أو الردود القصيرة وغير العربية.
 *
 * يعيد null عندما يكون النص صالحًا،
 * أو سبب الرفض عندما لا يصلح للعرض للمستخدم.
 */
function tamaanina_ai_output_rejection_reason(
    string $content,
    ?string $model
): ?string {
    $content = trim($content);

    if ($content === '') {
        return 'empty_output';
    }

    $normalized = mb_strtolower(
        preg_replace(
            '/\s+/u',
            ' ',
            $content
        ) ?? $content,
        'UTF-8'
    );

    $modelName = mb_strtolower(
        trim((string) $model),
        'UTF-8'
    );

    /*
     * لا نسمح لنموذج Guard أو Moderation بأن يكون
     * هو النموذج الذي يكتب التفسير النهائي.
     */
    foreach (
        [
            'guard',
            'safety',
            'moderation',
            'classifier',
        ]
        as $blockedModelWord
    ) {
        if (
            $modelName !== '' &&
            str_contains(
                $modelName,
                $blockedModelWord
            )
        ) {
            return 'safety_classifier_model';
        }
    }

    /*
     * أمثلة مخرجات المصنّفات:
     * User Safety: safe
     * safe
     * unsafe
     * S1
     */
    $classifierPatterns = [
        '/^\s*(user|assistant|prompt)?\s*safety\s*:\s*(safe|unsafe)\s*[\.\!\?]*\s*$/iu',
        '/^\s*(safe|unsafe)\s*[\.\!\?]*\s*$/iu',
        '/^\s*s\d+\s*$/iu',
        '/^\s*(allowed|blocked)\s*[\.\!\?]*\s*$/iu',
    ];

    foreach ($classifierPatterns as $pattern) {
        if (
            preg_match(
                $pattern,
                $normalized
            ) === 1
        ) {
            return 'safety_classifier_output';
        }
    }

    $length = mb_strlen(
        $content,
        'UTF-8'
    );

    if ($length < 250) {
        return 'output_too_short';
    }

    $arabicMatches = [];

    $arabicCount = preg_match_all(
        '/[\x{0600}-\x{06FF}]/u',
        $content,
        $arabicMatches
    );

    if (
        $arabicCount === false ||
        $arabicCount < 80
    ) {
        return 'output_not_arabic_explanation';
    }

    return null;
}

/**
 * إرسال طلب Chat Completions.
 *
 * ترتيب النماذج مهم:
 * يحاول OpenRouter النموذج الأول أولًا،
 * ثم ينتقل إلى النموذج التالي عند الفشل.
 *
 * @param list<string> $models
 *
 * @return array{
 *   success:bool,
 *   analysis:?string,
 *   error:?string,
 *   model:?string,
 *   http_status:int
 * }
 */
function openrouter_request_models(
    array $models,
    string $systemPrompt,
    string $userPrompt
): array {
    $apiKey = trim(
        (string) app_config(
            'openrouter.api_key',
            ''
        )
    );

    if ($apiKey === '') {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'OpenRouter API key is not configured.',
            'model' => null,
            'http_status' => 0,
        ];
    }

    if (!function_exists('curl_init')) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'PHP cURL extension is unavailable.',
            'model' => null,
            'http_status' => 0,
        ];
    }

    $models = array_values(
        array_unique(
            array_filter(
                array_map(
                    static function (
                        mixed $model
                    ): string {
                        return is_string($model)
                            ? trim($model)
                            : '';
                    },
                    $models
                ),
                static fn(
                    string $model
                ): bool => $model !== ''
            )
        )
    );

    if ($models === []) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'No OpenRouter models were configured.',
            'model' => null,
            'http_status' => 0,
        ];
    }

    /*
     * درجة 0.35 تعطي تنوعًا محدودًا،
     * من دون جعل النص عشوائيًا أو غير منضبط.
     */
    $requestBody = [
        'messages' => [
            [
                'role' => 'system',
                'content' => $systemPrompt,
            ],
            [
                'role' => 'user',
                'content' => $userPrompt,
            ],
        ],

        'temperature' => 0.35,
        'top_p' => 0.90,
        'max_tokens' => 500,
        'stream' => false,

        'provider' => [
            'allow_fallbacks' => true,

            'sort' => [
                'by' => 'throughput',
            ],
        ],
    ];

    if (count($models) === 1) {
        $requestBody['model'] =
            $models[0];
    } else {
        $requestBody['models'] =
            $models;
    }

    try {
        $encodedBody = json_encode(
            $requestBody,
            JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
        );
    } catch (JsonException $exception) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'JSON encode failed: ' .
                $exception->getMessage(),
            'model' => null,
            'http_status' => 0,
        ];
    }

    $endpoint = (string) app_config(
        'openrouter.endpoint',
        'https://openrouter.ai/api/v1/chat/completions'
    );

    $curl = curl_init($endpoint);

    if ($curl === false) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'Could not initialize cURL.',
            'model' => null,
            'http_status' => 0,
        ];
    }

    /*
     * انتظار مباشر قصير قبل الانتقال إلى صفحة النتيجة.
     * لا نسمح ببقاء المستخدم منتظرًا أكثر من 30 ثانية.
     */
    $configuredTimeout =
        (int) app_config(
            'openrouter.timeout_seconds',
            30
        );

    $timeout = max(
        15,
        min(
            30,
            $configuredTimeout
        )
    );

    curl_setopt_array(
        $curl,
        [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => $timeout,

            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' .
                    $apiKey,

                'Content-Type: application/json',
                'Accept: application/json',

                'HTTP-Referer: ' .
                    (string) app_config(
                        'app.public_url',
                        'http://localhost/tamaanina'
                    ),

                'X-OpenRouter-Title: Tamaanina',

            ],

            CURLOPT_POSTFIELDS =>
            $encodedBody,
        ]
    );

    $rawResponse =
        curl_exec($curl);

    $curlError =
        curl_error($curl);

    $httpStatus =
        (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

    curl_close($curl);

    if ($rawResponse === false) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            $curlError !== ''
                ? 'cURL: ' . $curlError
                : 'OpenRouter request failed.',
            'model' => null,
            'http_status' => $httpStatus,
        ];
    }

    try {
        $decoded = json_decode(
            $rawResponse,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    } catch (JsonException $exception) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'Invalid OpenRouter JSON: ' .
                $exception->getMessage(),
            'model' => null,
            'http_status' => $httpStatus,
        ];
    }

    if (!is_array($decoded)) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'OpenRouter returned an invalid response.',
            'model' => null,
            'http_status' => $httpStatus,
        ];
    }

    $actualModel =
        isset($decoded['model']) &&
        is_string($decoded['model'])
        ? $decoded['model']
        : null;

    if (
        $httpStatus < 200 ||
        $httpStatus >= 300 ||
        isset($decoded['error'])
    ) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            openrouter_error_message(
                $decoded,
                $httpStatus,
                'OpenRouter returned an error.'
            ),
            'model' => $actualModel,
            'http_status' => $httpStatus,
        ];
    }

    $choiceError =
        $decoded['choices'][0]['error']
        ?? null;

    if (is_array($choiceError)) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            openrouter_error_message(
                $decoded,
                $httpStatus,
                'OpenRouter provider returned an error.'
            ),
            'model' => $actualModel,
            'http_status' => $httpStatus,
        ];
    }

    $content = openrouter_extract_text(
        $decoded['choices'][0]['message']['content'] ?? null
    );

    if ($content === '') {
        $finishReason = (string) (
            $decoded['choices'][0]['finish_reason'] ?? 'unknown'
        );

        $completionTokens = (int) (
            $decoded['usage']['completion_tokens'] ?? 0
        );

        $reasoningTokens = (int) (
            $decoded['usage']['completion_tokens_details']['reasoning_tokens']
            ?? 0
        );

        return [
            'success' => false,
            'analysis' => null,
            'error' => sprintf(
                'Empty content; model=%s; finish_reason=%s; completion_tokens=%d; reasoning_tokens=%d',
                $actualModel ?? 'unknown',
                $finishReason,
                $completionTokens,
                $reasoningTokens
            ),
            'model' => $actualModel,
            'http_status' => $httpStatus,
        ];
    }

    $rejectionReason =
        tamaanina_ai_output_rejection_reason(
            $content,
            $actualModel
        );

    if ($rejectionReason !== null) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'Rejected AI output: ' .
                $rejectionReason,
            'model' => $actualModel,
            'http_status' => $httpStatus,
        ];
    }

    return [
        'success' => true,
        'analysis' => mb_substr(
            $content,
            0,
            6000,
            'UTF-8'
        ),
        'error' => null,
        'model' => $actualModel,
        'http_status' => $httpStatus,
    ];
}

/**
 * تحويل مفتاح المحور إلى اسم عربي واضح.
 */
function tamaanina_symptom_label(
    string $category
): string {
    $normalized = mb_strtolower(
        trim($category),
        'UTF-8'
    );

    $normalized = str_replace(
        [
            '-',
            ' ',
        ],
        '_',
        $normalized
    );

    $labels = [
        'sadness' => 'الحزن',
        'pessimism' => 'التشاؤم',

        'past_failure' =>
        'الشعور بالفشل',

        'failure' =>
        'الشعور بالفشل',

        'loss_of_pleasure' =>
        'فقدان المتعة',

        'dissatisfaction' =>
        'عدم الرضا',

        'guilty_feelings' =>
        'الشعور بالذنب',

        'guilt' =>
        'الشعور بالذنب',

        'punishment_feelings' =>
        'الشعور بالعقاب',

        'punishment' =>
        'الشعور بالعقاب',

        'self_dislike' =>
        'عدم تقبل الذات',

        'self_criticism' =>
        'نقد الذات',

        'self_criticalness' =>
        'نقد الذات',

        'suicidal_thoughts' =>
        'أفكار إيذاء النفس',

        'suicidal_thoughts_or_wishes' =>
        'أفكار إيذاء النفس',

        'self_harm' =>
        'أفكار إيذاء النفس',

        'crying' => 'البكاء',
        'agitation' => 'التوتر والانفعال',
        'irritability' => 'التهيج',

        'loss_of_interest' =>
        'فقدان الاهتمام',

        'social_withdrawal' =>
        'الانسحاب الاجتماعي',

        'indecisiveness' =>
        'صعوبة اتخاذ القرار',

        'worthlessness' =>
        'الشعور بانخفاض القيمة',

        'body_image' =>
        'النظرة إلى المظهر',

        'loss_of_energy' =>
        'انخفاض الطاقة',

        'work_difficulty' =>
        'صعوبة أداء المهام',

        'changes_in_sleeping_pattern' =>
        'تغير نمط النوم',

        'sleep' =>
        'تغير نمط النوم',

        'sleep_changes' =>
        'تغير نمط النوم',

        'tiredness_or_fatigue' =>
        'التعب والإرهاق',

        'fatigue' =>
        'التعب والإرهاق',

        'changes_in_appetite' =>
        'تغير الشهية',

        'appetite' =>
        'تغير الشهية',

        'weight_loss' =>
        'تغير الوزن',

        'weight_changes' =>
        'تغير الوزن',

        'health_concerns' =>
        'الانشغال بالصحة',

        'somatic_concerns' =>
        'الانشغال بالأعراض الجسدية',

        'concentration_difficulty' =>
        'صعوبة التركيز',

        'concentration' =>
        'صعوبة التركيز',

        'loss_of_interest_in_sex' =>
        'انخفاض الاهتمام الجنسي',

        'libido' =>
        'انخفاض الاهتمام الجنسي',
    ];

    if (isset($labels[$normalized])) {
        return $labels[$normalized];
    }

    /*
     * إذا كان المفتاح عربيًا نعيده كما هو.
     */
    if (
        preg_match(
            '/[\x{0600}-\x{06FF}]/u',
            $category
        ) === 1
    ) {
        return trim($category);
    }

    /*
     * مفتاح غير معروف:
     * نحوله إلى عبارة مقروءة بدل إرساله برمجيًا.
     */
    $humanized = str_replace(
        '_',
        ' ',
        $normalized
    );

    return trim($humanized) !== ''
        ? trim($humanized)
        : 'مؤشر غير مسمى';
}

/**
 * تجهيز ملف الأعراض وترتيبه حسب الشدة.
 *
 * @param array<int, array<string, mixed>> $symptomSummary
 *
 * @return array{
 *   all:list<array{
 *     key:string,
 *     label:string,
 *     score:int,
 *     level:string
 *   }>,
 *   dominant:list<array{
 *     key:string,
 *     label:string,
 *     score:int,
 *     level:string
 *   }>,
 *   mild:list<array{
 *     key:string,
 *     label:string,
 *     score:int,
 *     level:string
 *   }>,
 *   required_labels:list<string>
 * }
 */
function tamaanina_prepare_symptom_profile(
    array $symptomSummary
): array {
    /*
     * ندمج المحاور المتكررة ونحتفظ بأعلى درجة.
     */
    $scoresByCategory = [];

    foreach ($symptomSummary as $item) {
        if (!is_array($item)) {
            continue;
        }

        $category = trim(
            (string) (
                $item['category']
                ?? $item['symptom']
                ?? $item['key']
                ?? ''
            )
        );

        if ($category === '') {
            continue;
        }

        $score = max(
            0,
            min(
                3,
                (int) (
                    $item['score']
                    ?? 0
                )
            )
        );

        if ($score <= 0) {
            continue;
        }

        $normalizedKey =
            mb_strtolower(
                $category,
                'UTF-8'
            );

        if (
            !isset(
                $scoresByCategory[$normalizedKey]
            ) ||
            $score >
            $scoresByCategory[$normalizedKey]['score']
        ) {
            $scoresByCategory[$normalizedKey] = [
                'key' => $category,
                'label' =>
                tamaanina_symptom_label(
                    $category
                ),
                'score' => $score,
                'level' => match ($score) {
                    3 => 'مرتفع جدًا',
                    2 => 'مرتفع',
                    default => 'بسيط',
                },
            ];
        }
    }

    $items = array_values(
        $scoresByCategory
    );

    /*
     * الأعلى شدة أولًا.
     * عند تساوي الدرجة نرتب بالاسم لضمان ثبات النتيجة.
     */
    usort(
        $items,
        static function (
            array $first,
            array $second
        ): int {
            $scoreComparison =
                $second['score'] <=>
                $first['score'];

            if ($scoreComparison !== 0) {
                return $scoreComparison;
            }

            return strnatcasecmp(
                (string) $first['label'],
                (string) $second['label']
            );
        }
    );

    $dominant = array_values(
        array_filter(
            $items,
            static fn(
                array $item
            ): bool =>
            (int) $item['score'] >= 2
        )
    );

    $mild = array_values(
        array_filter(
            $items,
            static fn(
                array $item
            ): bool =>
            (int) $item['score'] === 1
        )
    );

    $requiredLabels = array_values(
        array_map(
            static fn(
                array $item
            ): string =>
            (string) $item['label'],
            array_slice(
                $dominant !== []
                    ? $dominant
                    : $mild,
                0,
                4
            )
        )
    );

    return [
        'all' => $items,
        'dominant' => array_slice(
            $dominant,
            0,
            8
        ),
        'mild' => array_slice(
            $mild,
            0,
            8
        ),
        'required_labels' =>
        $requiredLabels,
    ];
}

/**
 * حساب اتجاه التغير مقارنة بالتقييم السابق.
 *
 * @return array{
 *   available:bool,
 *   previous_score:?int,
 *   difference:?int,
 *   direction:string,
 *   description:string
 * }
 */
function tamaanina_score_trend(
    int $totalScore,
    ?int $previousScore
): array {
    if ($previousScore === null) {
        return [
            'available' => false,
            'previous_score' => null,
            'difference' => null,
            'direction' =>
            'لا توجد مقارنة سابقة',
            'description' =>
            'هذا أول تقييم محفوظ للمستخدم.',
        ];
    }

    $difference =
        $totalScore -
        $previousScore;

    if ($difference <= -3) {
        $direction = 'أقل من السابق';

        $description =
            'الدرجة الحالية أقل من التقييم السابق، ' .
            'لكن المقارنة وحدها لا تثبت تحسنًا طبيًا.';
    } elseif ($difference >= 3) {
        $direction = 'أعلى من السابق';

        $description =
            'الدرجة الحالية أعلى من التقييم السابق، ' .
            'ويستحسن الانتباه إلى استمرار المؤشرات.';
    } else {
        $direction = 'قريبة من السابق';

        $description =
            'الدرجة الحالية قريبة من التقييم السابق.';
    }

    return [
        'available' => true,
        'previous_score' =>
        $previousScore,
        'difference' =>
        $difference,
        'direction' =>
        $direction,
        'description' =>
        $description,
    ];
}


/**
 * اقتراح محلي مرتبط بالمؤشر.
 */
function tamaanina_local_step_for_indicator(
    string $label
): string {
    return match (true) {
        str_contains(
            $label,
            'النوم'
        ) =>
        'ثبّت وقت الاستيقاظ قدر الإمكان وقلّل المنبهات والشاشات قبل النوم.',

        str_contains(
            $label,
            'التعب'
        ),
        str_contains(
            $label,
            'الطاقة'
        ) =>
        'قسّم المهام إلى خطوات صغيرة واترك فترات راحة قصيرة بين كل خطوة.',

        str_contains(
            $label,
            'التركيز'
        ),
        str_contains(
            $label,
            'القرار'
        ) =>
        'نفّذ مهمة واحدة في كل مرة واكتب الخطوة التالية بدل حمل عدة مهام معًا.',

        str_contains(
            $label,
            'الاهتمام'
        ),
        str_contains(
            $label,
            'المتعة'
        ) =>
        'اختر نشاطًا بسيطًا كنت تستمتع به وخصص له وقتًا قصيرًا من دون انتظار دافع كامل.',

        str_contains(
            $label,
            'الحزن'
        ),
        str_contains(
            $label,
            'التشاؤم'
        ) =>
        'شارك ما تمر به مع شخص موثوق وسجّل المواقف التي يزيد فيها انخفاض المزاج.',

        str_contains(
            $label,
            'الانسحاب'
        ) =>
        'ابدأ بتواصل قصير مع شخص ترتاح له بدل البقاء منعزلًا لفترات طويلة.',

        str_contains(
            $label,
            'الشهية'
        ),
        str_contains(
            $label,
            'الوزن'
        ) =>
        'حاول الحفاظ على مواعيد وجبات منتظمة، واطلب تقييمًا مهنيًا إذا استمر التغير.',

        str_contains(
            $label,
            'الذنب'
        ),
        str_contains(
            $label,
            'الذات'
        ),
        str_contains(
            $label,
            'القيمة'
        ) =>
        'لاحظ لغة النقد القاسية لنفسك واكتب وصفًا أكثر واقعية ورحمة للموقف.',

        str_contains(
            $label,
            'التوتر'
        ),
        str_contains(
            $label,
            'التهيج'
        ) =>
        'استخدم تنفسًا بطيئًا لبضع دقائق وابتعد مؤقتًا عن الموقف عند ازدياد الانفعال.',

        default =>
        'راقب هذا المؤشر خلال الأيام المقبلة وسجّل متى يزداد وكيف يؤثر في يومك.',
    };
}

/**
 * تفسير محلي مخصص يبقى محفوظًا إذا فشل مزود AI
 * أو أعاد نتيجة من نموذج تصنيف أمان.
 *
 * @param array<int, array<string, mixed>> $symptomSummary
 */
function tamaanina_build_local_analysis(
    int $totalScore,
    string $severityLevel,
    array $symptomSummary,
    bool $requiresImmediateSupport,
    ?int $previousScore
): string {
    $profile =
        tamaanina_prepare_symptom_profile(
            $symptomSummary
        );

    $trend = tamaanina_score_trend(
        $totalScore,
        $previousScore
    );

    $topIndicators = array_slice(
        $profile['dominant'] !== []
            ? $profile['dominant']
            : $profile['mild'],
        0,
        3
    );

    $indicatorNames = array_values(
        array_map(
            static fn(
                array $item
            ): string =>
            (string) $item['label'],
            $topIndicators
        )
    );

    $intro =
        'تشير الدرجة الكلية إلى مستوى "' .
        $severityLevel .
        '".';

    if ($indicatorNames !== []) {
        $intro .=
            ' أكثر المؤشرات وضوحًا في إجاباتك هي: ' .
            implode(
                '، ',
                $indicatorNames
            ) .
            '.';
    } else {
        $intro .=
            ' لم تظهر مؤشرات منفردة مرتفعة في الإجابات المسجلة.';
    }

    if ($trend['available'] === true) {
        $intro .=
            ' وبالمقارنة مع التقييم السابق، ' .
            $trend['description'];
    }

    $indicatorLines = [];

    foreach ($topIndicators as $item) {
        $indicatorLines[] =
            '• ' .
            $item['label'] .
            ': ' .
            $item['level'] .
            '.';
    }

    if ($indicatorLines === []) {
        $indicatorLines[] =
            '• لا توجد مؤشرات مرتفعة منفردة، لذلك يُقرأ المستوى من مجموع الإجابات.';
    }

    if ($requiresImmediateSupport) {
        $steps = [
            '1. تواصل الآن مع شخص تثق به وأخبره بوضوح أنك تحتاج إلى البقاء معه أو إلى دعمه.',
            '2. تواصل مع مختص في الصحة النفسية في أقرب وقت ممكن.',
            '3. إذا كنت تشعر أنك قد تؤذي نفسك أو أنك في خطر مباشر، فاتصل بخدمات الطوارئ المحلية أو توجّه إلى أقرب قسم طوارئ.',
        ];

        $helpText =
            'تشير إحدى الإجابات إلى حاجة محتملة لدعم فوري. لا تبقَ وحدك إذا كان الخطر قريبًا، وابتعد عن أي وسيلة قد تستخدمها لإيذاء نفسك حتى يصل الدعم.';
    } else {
        $steps = [];

        foreach ($topIndicators as $item) {
            $step =
                tamaanina_local_step_for_indicator(
                    (string) $item['label']
                );

            if (!in_array(
                $step,
                $steps,
                true
            )) {
                $steps[] = $step;
            }
        }

        $generalSteps = [
            'تحدث مع شخص موثوق عندما تشعر أن المؤشرات تؤثر في يومك.',
            'حافظ على روتين بسيط للنوم والوجبات والحركة قدر الإمكان.',
            'فكّر في استشارة أخصائي نفسي أو طبيب مؤهل إذا استمرت المؤشرات أو أثرت في الدراسة أو العمل أو العلاقات.',
        ];

        foreach ($generalSteps as $step) {
            if (count($steps) >= 3) {
                break;
            }

            if (!in_array(
                $step,
                $steps,
                true
            )) {
                $steps[] = $step;
            }
        }

        $steps = array_slice(
            $steps,
            0,
            3
        );

        foreach ($steps as $index => $step) {
            $steps[$index] =
                ($index + 1) .
                '. ' .
                $step;
        }

        $helpText =
            'يُنصح بطلب مساعدة مهنية عندما تستمر هذه المؤشرات، أو تزداد، أو تبدأ بالتأثير بوضوح في حياتك اليومية.';
    }

    return implode(
        "\n\n",
        [
            "ماذا تعني النتيجة؟\n" .
                $intro,

            "أبرز المؤشرات\n" .
                implode(
                    "\n",
                    $indicatorLines
                ),

            "خطوات مناسبة لك\n" .
                implode(
                    "\n",
                    $steps
                ),

            "متى تطلب المساعدة؟\n" .
                $helpText,

            'هذا التقييم أداة مسح أولي ولا يُعد تشخيصًا طبيًا. التشخيص الدقيق يجب أن يتم بواسطة طبيب أو أخصائي نفسي مؤهل.',
        ]
    );
}

/**
 * تقييم جودة النص الناتج.
 *
 * لا نرفض النص لمجرد اختلاف الصياغة،
 * بل نستخدم النقاط لاختيار الأفضل بين المحاولتين.
 *
 * @param list<string> $requiredLabels
 */
function tamaanina_analysis_quality_score(
    string $analysis,
    array $requiredLabels,
    bool $requiresImmediateSupport
): int {
    $analysis = trim($analysis);

    if ($analysis === '') {
        return 0;
    }

    $normalized =
        mb_strtolower(
            $analysis,
            'UTF-8'
        );

    $score = 0;

    $length =
        mb_strlen(
            $analysis,
            'UTF-8'
        );

    if ($length >= 500) {
        $score += 2;
    } elseif ($length >= 300) {
        $score += 1;
    }

    $headings = [
        'ماذا تعني النتيجة',
        'أبرز المؤشرات',
        'خطوات مناسبة لك',
        'متى تطلب المساعدة',
    ];

    $foundHeadings = 0;

    foreach ($headings as $heading) {
        if (
            mb_stripos(
                $normalized,
                mb_strtolower(
                    $heading,
                    'UTF-8'
                ),
                0,
                'UTF-8'
            ) !== false
        ) {
            $foundHeadings++;
        }
    }

    $score += min(
        4,
        $foundHeadings
    );

    $foundLabels = 0;

    foreach ($requiredLabels as $label) {
        if (
            $label !== '' &&
            mb_stripos(
                $normalized,
                mb_strtolower(
                    $label,
                    'UTF-8'
                ),
                0,
                'UTF-8'
            ) !== false
        ) {
            $foundLabels++;
        }
    }

    if ($requiredLabels === []) {
        $score += 2;
    } elseif ($foundLabels >= 2) {
        $score += 3;
    } elseif ($foundLabels === 1) {
        $score += 2;
    }

    if ($requiresImmediateSupport) {
        $safetyTerms = [
            'دعم فوري',
            'شخص موثوق',
            'الطوارئ',
            'خطر مباشر',
        ];

        $foundSafetyTerm = false;

        foreach ($safetyTerms as $term) {
            if (
                mb_stripos(
                    $normalized,
                    $term,
                    0,
                    'UTF-8'
                ) !== false
            ) {
                $foundSafetyTerm = true;
                break;
            }
        }

        if ($foundSafetyTerm) {
            $score += 2;
        }
    } else {
        $score += 1;
    }

    return $score;
}

/**
 * إنشاء التحليل العربي من بيانات مجهولة فقط.
 *
 * @param array<int, array<string, mixed>> $symptomSummary
 *
 * @return array{
 *   success:bool,
 *   analysis:?string,
 *   error:?string,
 *   model:?string
 * }
 */
function generate_openrouter_analysis(
    int $totalScore,
    string $severityLevel,
    array $symptomSummary,
    bool $requiresImmediateSupport,
    ?int $previousScore
): array {
    $symptomProfile =
        tamaanina_prepare_symptom_profile(
            $symptomSummary
        );

    $trend = tamaanina_score_trend(
        $totalScore,
        $previousScore
    );

    $userPayload = [
        'assessment_result' => [
            'total_score' =>
            $totalScore,

            'severity_level' =>
            $severityLevel,

            'requires_immediate_support' =>
            $requiresImmediateSupport,
        ],

        'symptom_profile' => [
            'dominant_indicators' =>
            $symptomProfile['dominant'],

            'mild_indicators' =>
            $symptomProfile['mild'],

            'number_of_nonzero_indicators' =>
            count(
                $symptomProfile['all']
            ),
        ],

        'comparison_with_previous' =>
        $trend,
    ];

    try {
        $anonymousData = json_encode(
            $userPayload,
            JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_PRETTY_PRINT |
                JSON_THROW_ON_ERROR
        );
    } catch (JsonException) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'Could not encode anonymous AI payload.',
            'model' => null,
        ];
    }

    $systemPrompt = <<<'TEXT'
أنت مساعد عربي داعم يشرح نتيجة مسح أولي لمؤشرات الاكتئاب.

التزم بدقة:
- اكتب بالعربية فقط.
- لا تعرض تصنيف أمان مثل safe أو unsafe.
- لا تقدّم تشخيصًا طبيًا ولا تدّعِ اليقين.
- لا تصف أدوية أو جرعات.
- لا تغيّر الدرجة أو مستوى النتيجة المرسل من PHP.
- لا تخترع مؤشرات غير موجودة.
- اذكر المؤشرات الأعلى الموجودة فعلًا واربط الاقتراحات بها.
- استخدم لغة واضحة ورحيمة وغير مخيفة.
- اختم بأن التقييم مسح أولي وليس تشخيصًا طبيًا.

استخدم العناوين الأربعة التالية حرفيًا:
ماذا تعني النتيجة؟
أبرز المؤشرات
خطوات مناسبة لك
متى تطلب المساعدة؟

اكتب بين 170 و240 كلمة عربية.
عند وجود requires_immediate_support=true، اجعل التواصل الفوري مع شخص موثوق ومختص والطوارئ عند الخطر المباشر أولوية.
أعد التفسير العربي النهائي فقط.
TEXT;

    $requiredLabels =
        $symptomProfile['required_labels'];

    $requiredLabelsText =
        $requiredLabels !== []
        ? implode(
            '، ',
            $requiredLabels
        )
        : 'لا توجد مؤشرات منفردة مرتفعة';

    $userPrompt =
        "أنشئ تفسيرًا مخصصًا للنتيجة التالية.\n" .
        "اذكر بوضوح مؤشرًا واحدًا على الأقل من: " .
        $requiredLabelsText .
        ".\n" .
        "اربط كل خطوة عملية بمؤشر موجود في البيانات.\n" .
        "لا تكتب safe أو unsafe ولا أي تصنيف تقني.\n\n" .
        "البيانات المجهولة:\n" .
        $anonymousData;

    /*
     * طلب واحد فقط إلى OpenRouter.
     *
     * يرسل التطبيق طلبًا واحدًا فقط إلى الموجّه المجاني،
     * ولا ينفذ أي محاولة إضافية من PHP.
     */
    /*
     * طلب واحد فقط.
     * يختار OpenRouter نموذجًا مجانيًا متاحًا وقت الطلب.
     */
    $models = [
        'openrouter/free',
    ];

    $result =
        openrouter_request_models(
            $models,
            $systemPrompt,
            $userPrompt
        );

    if (
        $result['success'] !== true ||
        !is_string(
            $result['analysis']
        )
    ) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            (string) (
                $result['error']
                ?? 'OpenRouter request failed.'
            ),
            'model' =>
            $result['model'],
        ];
    }

    $quality =
        tamaanina_analysis_quality_score(
            $result['analysis'],
            $requiredLabels,
            $requiresImmediateSupport
        );

    /*
     * لا نرسل طلبًا ثانيًا إذا كان الرد ضعيفًا.
     * submit-assessment.php سيستخدم التفسير المحلي
     * المخصص الموجود مسبقًا.
     */
    if ($quality < 7) {
        return [
            'success' => false,
            'analysis' => null,
            'error' =>
            'OpenRouter response did not pass quality validation.',
            'model' =>
            $result['model'],
        ];
    }

    error_log(
        '[Tamaanina OpenRouter Success] model=' .
            (
                $result['model']
                ?? 'unknown'
            ) .
            '; quality=' .
            $quality
    );

    return [
        'success' => true,
        'analysis' =>
        $result['analysis'],
        'error' => null,
        'model' =>
        $result['model'],
    ];
}
