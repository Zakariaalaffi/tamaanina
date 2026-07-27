(function ($) {
  "use strict";

  const STORAGE_KEY = "tamaanina_browser_id_v1";

  /**
   * تحويل الأرقام العربية والفارسية إلى أرقام إنجليزية.
   */
  function toEnglishDigits(value) {
    const digitMap = {
      "٠": "0",
      "١": "1",
      "٢": "2",
      "٣": "3",
      "٤": "4",
      "٥": "5",
      "٦": "6",
      "٧": "7",
      "٨": "8",
      "٩": "9",

      "۰": "0",
      "۱": "1",
      "۲": "2",
      "۳": "3",
      "۴": "4",
      "۵": "5",
      "۶": "6",
      "۷": "7",
      "۸": "8",
      "۹": "9",
    };

    return String(value).replace(/[٠-٩۰-۹]/g, function (digit) {
      return digitMap[digit] || digit;
    });
  }

  /**
   * توليد معرّف متصفح عشوائي.
   *
   * لا يحاول هذا المعرّف التعرف إلى الشخص الحقيقي.
   */
  function generateBrowserId() {
    if (window.crypto && typeof window.crypto.randomUUID === "function") {
      return window.crypto.randomUUID();
    }

    if (window.crypto && typeof window.crypto.getRandomValues === "function") {
      const bytes = new Uint8Array(16);

      window.crypto.getRandomValues(bytes);

      bytes[6] = (bytes[6] & 0x0f) | 0x40;
      bytes[8] = (bytes[8] & 0x3f) | 0x80;

      const hex = Array.from(bytes)
        .map(function (byte) {
          return byte.toString(16).padStart(2, "0");
        })
        .join("");

      return [
        hex.substring(0, 8),
        hex.substring(8, 12),
        hex.substring(12, 16),
        hex.substring(16, 20),
        hex.substring(20),
      ].join("-");
    }

    return [
      Date.now().toString(36),
      Math.random().toString(36).substring(2),
      Math.random().toString(36).substring(2),
    ].join("-");
  }

  /**
   * قراءة معرّف المتصفح أو إنشاؤه.
   */
  function getBrowserId() {
    try {
      let browserId = window.localStorage.getItem(STORAGE_KEY);

      if (
        typeof browserId !== "string" ||
        browserId.length < 20 ||
        browserId.length > 100
      ) {
        browserId = generateBrowserId();

        window.localStorage.setItem(STORAGE_KEY, browserId);
      }

      return browserId;
    } catch (error) {
      /*
       * قد يكون localStorage محظورًا في بعض المتصفحات.
       * نستخدم معرّفًا مؤقتًا عندها.
       */
      return generateBrowserId();
    }
  }

  /**
   * قراءة اسم المنصة مع دعم المتصفحات الحديثة.
   */
  function getPlatform() {
    if (navigator.userAgentData && navigator.userAgentData.platform) {
      return String(navigator.userAgentData.platform);
    }

    return String(navigator.platform || "unknown");
  }

  /**
   * قراءة المنطقة الزمنية بصورة آمنة.
   */
  function getTimezone() {
    try {
      return String(
        Intl.DateTimeFormat().resolvedOptions().timeZone || "unknown",
      );
    } catch (error) {
      return "unknown";
    }
  }

  /**
   * بيانات الجهاز المسموح بجمعها.
   */
  function getDeviceData() {
    return {
      browser_id: getBrowserId(),
      user_agent: String(navigator.userAgent || "unknown"),
      platform: getPlatform(),
      language: String(navigator.language || "unknown"),
      timezone: getTimezone(),
      screen_width: Number(
        window.screen && window.screen.width ? window.screen.width : 0,
      ),
      screen_height: Number(
        window.screen && window.screen.height ? window.screen.height : 0,
      ),
    };
  }

  /**
   * ملء الحقول المخفية الخاصة ببيانات الجهاز.
   *
   * مثال:
   * <input type="hidden" data-device-field="browser_id">
   */
  function populateDeviceFields(context) {
    const deviceData = getDeviceData();
    const $context = context ? $(context) : $(document);

    Object.keys(deviceData).forEach(function (fieldName) {
      $context
        .find('[data-device-field="' + fieldName + '"]')
        .val(deviceData[fieldName]);
    });
  }

  /**
   * إنشاء Toast آمن من دون إدخال HTML من الخادم.
   */
  function showToast(message, type) {
    const allowedTypes = ["success", "danger", "warning", "info"];

    const toastType = allowedTypes.includes(type) ? type : "info";

    const $container = $("#appToastContainer");

    if (!$container.length) {
      return;
    }

    const $toast = $("<div>", {
      class: "toast app-toast app-toast-" + toastType,
      role: "alert",
      "aria-live": "assertive",
      "aria-atomic": "true",
    });

    const $body = $("<div>", {
      class: "toast-body d-flex " + "align-items-start gap-3",
    });

    const $message = $("<div>", {
      class: "flex-grow-1",
    }).text(String(message || "حدث خطأ غير متوقع."));

    const $closeButton = $("<button>", {
      type: "button",
      class: "btn-close flex-shrink-0",
      "data-bs-dismiss": "toast",
      "aria-label": "إغلاق",
    });

    $body.append($message, $closeButton);

    $toast.append($body);
    $container.append($toast);

    const toastInstance = bootstrap.Toast.getOrCreateInstance($toast[0], {
      delay: toastType === "danger" ? 7000 : 4500,
    });

    $toast.on("hidden.bs.toast", function () {
      $toast.remove();
    });

    toastInstance.show();
  }

  /**
   * عرض رسالة داخل عنصر موجود في الصفحة.
   */
  function showInlineMessage(selector, message, type) {
    const allowedTypes = ["success", "danger", "warning", "info"];

    const messageType = allowedTypes.includes(type) ? type : "info";

    const $element = $(selector);

    if (!$element.length) {
      showToast(message, messageType);
      return;
    }

    $element
      .removeClass(
        "alert-success " + "alert-danger " + "alert-warning " + "alert-info",
      )
      .addClass("alert alert-" + messageType + "inline-message is-visible")
      .text(String(message))
      .attr("role", "alert");

    const elementTop = $element.offset().top - 100;

    window.scrollTo({
      top: Math.max(elementTop, 0),
      behavior: "smooth",
    });
  }

  /**
   * إخفاء الرسالة الداخلية.
   */
  function hideInlineMessage(selector) {
    $(selector).removeClass("is-visible").empty();
  }

  /**
   * تغيير حالة تحميل الزر.
   */
  function setButtonLoading(button, isLoading, loadingText) {
    const $button = $(button);

    if (!$button.length) {
      return;
    }

    if (isLoading) {
      if (typeof $button.data("original-html") === "undefined") {
        $button.data("original-html", $button.html());
      }

      const accessibleText = loadingText || "جارٍ المعالجة...";

      $button
        .prop("disabled", true)
        .addClass("btn-loading")
        .attr("aria-busy", "true")
        .html(
          '<span class="button-spinner" ' +
            'aria-hidden="true"></span>' +
            '<span class="button-text">' +
            $("<div>").text(accessibleText).html() +
            "</span>",
        );

      return;
    }

    const originalHtml = $button.data("original-html");

    $button
      .prop("disabled", false)
      .removeClass("btn-loading")
      .removeAttr("aria-busy");

    if (typeof originalHtml !== "undefined") {
      $button.html(originalHtml);
      $button.removeData("original-html");
    }
  }

  /**
   * استخراج رسالة خطأ مفهومة من استجابة AJAX.
   */
  function getAjaxErrorMessage(xhr) {
    if (
      xhr &&
      xhr.responseJSON &&
      typeof xhr.responseJSON.message === "string" &&
      xhr.responseJSON.message.trim() !== ""
    ) {
      return xhr.responseJSON.message;
    }

    if (xhr && xhr.status === 419) {
      return "انتهت صلاحية الصفحة. حدّث الصفحة وحاول مجددًا.";
    }

    if (xhr && xhr.status === 429) {
      return "تم تنفيذ محاولات كثيرة. حاول مرة أخرى لاحقًا.";
    }

    if (xhr && (xhr.status === 0 || xhr.readyState === 0)) {
      return "تعذر الاتصال بالخادم. تحقق من اتصالك وحاول مجددًا.";
    }

    return "حدث خطأ غير متوقع. حاول مرة أخرى.";
  }

  /**
   * الحصول على رابط داخلي.
   */
  function appUrl(path) {
    const rawBaseUrl = $("body").attr("data-base-url");

    const baseUrl =
      typeof rawBaseUrl === "string"
        ? rawBaseUrl.replace(/\/+$/, "")
        : "/tamaanina";

    const cleanPath = String(path || "").replace(/^\/+/, "");

    if (!cleanPath) {
      return baseUrl || "/";
    }

    return (baseUrl ? baseUrl : "") + "/" + cleanPath;
  }

  /*
    |--------------------------------------------------------------------------
    | إعداد AJAX
    |--------------------------------------------------------------------------
    */

  const csrfToken = String($('meta[name="csrf-token"]').attr("content") || "");

  $.ajaxSetup({
    headers: {
      "X-Requested-With": "XMLHttpRequest",
      "X-CSRF-Token": csrfToken,
    },
    cache: false,
  });

  /*
    |--------------------------------------------------------------------------
    | أحداث عامة
    |--------------------------------------------------------------------------
    */

  $(function () {
    populateDeviceFields(document);

    /*
     * تحويل الأرقام العربية داخل حقول رمز التحقق.
     */
    $(document).on("input", "[data-english-digits]", function () {
      const normalizedValue = toEnglishDigits($(this).val());

      if ($(this).val() !== normalizedValue) {
        $(this).val(normalizedValue);
      }
    });

    /*
     * التحقق من Bootstrap Forms.
     */
    $(document).on("submit", ".needs-validation", function (event) {
      if (!this.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();

        const $firstInvalid = $(this).find(":invalid").first();

        if ($firstInvalid.length) {
          $firstInvalid.trigger("focus");
        }
      }

      $(this).addClass("was-validated");
    });

    /*
     * طلب تأكيد قبل بعض الإجراءات.
     */
    $(document).on("click", "[data-confirm]", function (event) {
      const message = String(
        $(this).data("confirm") || "هل أنت متأكد من تنفيذ هذا الإجراء؟",
      );

      if (!window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation();
      }
    });

    /*
     * تعبئة البصمة عند فتح نافذة أو نموذج جديد.
     */
    $(document).on("shown.bs.modal", ".modal", function () {
      populateDeviceFields(this);

      $(this)
        .find('input:not([type="hidden"]),' + "select," + "textarea")
        .filter(":visible")
        .first()
        .trigger("focus");
    });

    /*
     * إغلاق قائمة الهاتف المحمول بعد الضغط على رابط.
     */
    $(document).on("click", ".navbar-collapse .nav-link", function () {
      const collapseElement = document.getElementById("mainNavigation");

      if (collapseElement && collapseElement.classList.contains("show")) {
        bootstrap.Collapse.getOrCreateInstance(collapseElement).hide();
      }
    });
  });

  /*
    |--------------------------------------------------------------------------
    | واجهة عامة لبقية ملفات JavaScript
    |--------------------------------------------------------------------------
    */

  window.Tamaanina = {
    appUrl: appUrl,
    csrfToken: csrfToken,
    getBrowserId: getBrowserId,
    getDeviceData: getDeviceData,
    populateDeviceFields: populateDeviceFields,
    showToast: showToast,
    showInlineMessage: showInlineMessage,
    hideInlineMessage: hideInlineMessage,
    setButtonLoading: setButtonLoading,
    getAjaxErrorMessage: getAjaxErrorMessage,
    toEnglishDigits: toEnglishDigits,
  };
})(jQuery);
