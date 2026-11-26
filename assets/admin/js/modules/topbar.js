/**
 * NextSafar Topbar Module
 * مدیریت User Menu و تعاملات تاپبار
 */
window.NextSafarTopbar = {
  userTrigger: null,
  userMenu: null,
  isUserMenuOpen: false,

  init() {
    this.userTrigger = document.getElementById("nextsafar-user-trigger");
    this.userMenu = document.getElementById("nextsafar-user-menu");

    if (!this.userTrigger || !this.userMenu) return;

    this.bindEvents();
  },

  bindEvents() {
    // Toggle user menu
    this.userTrigger.addEventListener("click", (e) => {
      e.stopPropagation();
      this.toggleUserMenu();

      // Close notifications if open
      if (window.NextSafarNotifications) {
        window.NextSafarNotifications.close();
      }
    });

    // Close when clicking outside
    document.addEventListener("click", (e) => {
      if (this.isUserMenuOpen && !this.userMenu.contains(e.target)) {
        this.closeUserMenu();
      }
    });

    // Close on Escape
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && this.isUserMenuOpen) {
        this.closeUserMenu();
      }
    });
  },

  toggleUserMenu() {
    if (this.isUserMenuOpen) {
      this.closeUserMenu();
    } else {
      this.openUserMenu();
    }
  },

  openUserMenu() {
    this.userMenu.classList.add("is-open");
    this.isUserMenuOpen = true;
  },

  closeUserMenu() {
    this.userMenu.classList.remove("is-open");
    this.isUserMenuOpen = false;
  },
};

// Auto-initialize
if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", () => {
    window.NextSafarTopbar.init();
  });
} else {
  window.NextSafarTopbar.init();
}

/**
 * 🎯 NextSafar Screen Options Manager (v2)
 * تنها کنترل‌کننده‌ی دراپ‌داون «تنظیمات صفحه» در هدر.
 * نسخه‌ی قدیمی و تکراری این ماژول از admin.js حذف شده است.
 */
(function ($) {
  "use strict";

  const ScreenOptions = {
    isOpen: false,
    isLoading: false,
    requestSeq: 0,

    init() {
      this.bindEvents();
    },

    bindEvents() {
      // باز/بسته کردن دراپ‌داون
      $(document).on("click", "#nextsafar-screen-options-btn", (e) => {
        e.preventDefault();
        e.stopPropagation();
        this.toggle();
      });

      // کلیک بیرون از دراپ‌داون → بسته شود
      $(document).on("click", (e) => {
        if (this.isOpen && !$(e.target).closest(".topbar-screen-options").length) {
          this.close();
        }
      });

      // Escape → بسته شود
      $(document).on("keydown", (e) => {
        if (e.key === "Escape" && this.isOpen) {
          this.close();
        }
      });

      // با باز شدن منوی کاربر یا اعلان‌ها، این دراپ بسته شود.
      // (capture چون هندلر آن دکمه‌ها stopPropagation می‌کند)
      document.addEventListener(
        "click",
        (e) => {
          if (
            this.isOpen &&
            e.target instanceof Element &&
            e.target.closest("#nextsafar-user-trigger, #nextsafar-notification-btn")
          ) {
            this.close();
          }
        },
        true,
      );

      // ثبت فرم تنظیمات
      $(document).on("submit", "#nextsafar-screen-options-form", (e) => {
        e.preventDefault();
        this.submitForm(e.target);
      });
    },

    toggle() {
      if (this.isOpen) {
        this.close();
      } else {
        this.open();
      }
    },

    open() {
      // بستن بقیه دراپ‌داون‌های هدر از طریق ماژول خودشان
      if (window.NextSafarNotifications) window.NextSafarNotifications.close();
      if (window.NextSafarTopbar) window.NextSafarTopbar.closeUserMenu();

      $("#nextsafar-screen-options-dropdown").addClass("is-open");
      this.isOpen = true;

      // هر بار باز شدن، محتوا تازه لود می‌شود (مقادیر همیشه به‌روز)
      this.loadContent();
    },

    close() {
      $("#nextsafar-screen-options-dropdown").removeClass("is-open");
      this.isOpen = false;
    },

    getAjaxConfig() {
      return {
        url:
          typeof nextsafarAdmin !== "undefined" && nextsafarAdmin.ajaxUrl
            ? nextsafarAdmin.ajaxUrl
            : typeof ajaxurl !== "undefined"
              ? ajaxurl
              : "",
        nonce:
          typeof nextsafarAdmin !== "undefined" && nextsafarAdmin.dashboardNonce
            ? nextsafarAdmin.dashboardNonce
            : "",
      };
    },

    // 🆕 ارسال کاملِ context صفحه تا سرور بتواند تنظیمات درست را برگرداند
    getPageContext() {
      const params = new URLSearchParams(window.location.search);
      const ctx = {
        page: params.get("page") || "",
        target: params.get("target") || "",
        extra: params.get("extra") || "",
        post_type: params.get("post_type") || "",
        taxonomy: params.get("taxonomy") || "",
        per_page: params.get("per_page") || "",
        post: params.get("post") || "",
        pagenow: window.location.pathname.split("/").pop() || "",
        screen_id: "",
      };

      // screen_id از body class صفحات وردپرس (مثل nextsafar-admin_page_nextsafar-posts)
      const bodyClasses = document.body.className.split(/\s+/);
      for (const cls of bodyClasses) {
        if (cls.indexOf("page_") !== -1) {
          ctx.screen_id = cls;
          break;
        }
      }

      return ctx;
    },

    loadContent() {
      if (this.isLoading) return;

      const $content = $("#nextsafar-screen-options-content");
      if (!$content.length) return;

      const cfg = this.getAjaxConfig();
      if (!cfg.url || !cfg.nonce) {
        $content.html(
          '<div class="screen-options-empty screen-options-error"><p>خطا: اطلاعات امنیتی لود نشده است. صفحه را رفرش کنید.</p></div>',
        );
        return;
      }

      this.isLoading = true;
      const seq = ++this.requestSeq;

      $content.html(
        '<div class="screen-options-loading"><div class="screen-options-spinner"></div><span>در حال بارگذاری...</span></div>',
      );

      $.ajax({
        url: cfg.url,
        type: "POST",
        data: Object.assign(
          {
            action: "nextsafar_get_screen_options",
            nonce: cfg.nonce,
          },
          this.getPageContext(),
        ),
        success: (response) => {
          if (seq !== this.requestSeq) return;
          if (response && response.success && response.data && response.data.html) {
            $content.html(response.data.html);
          } else {
            $content.html(
              '<div class="screen-options-empty screen-options-error"><p>خطا در دریافت تنظیمات این صفحه.</p></div>',
            );
          }
        },
        error: () => {
          if (seq !== this.requestSeq) return;
          $content.html(
            '<div class="screen-options-empty screen-options-error"><p>خطا در ارتباط با سرور</p></div>',
          );
        },
        complete: () => {
          if (seq === this.requestSeq) this.isLoading = false;
        },
      });
    },

    submitForm(form) {
      const $form = $(form);
      const $button = $form.find('button[type="submit"]');
      const originalText = $button.text();
      const cfg = this.getAjaxConfig();

      // ── ۱) ویجت‌های داشبورد ──
      if ($form.find('input[name="widgets[]"]').length > 0) {
        const enabledWidgets = $form
          .find('input[name="widgets[]"]:checked')
          .map(function () {
            return this.value;
          })
          .get();

        $button.prop("disabled", true).text("در حال ذخیره...");

        $.ajax({
          url: cfg.url,
          type: "POST",
          data: {
            action: "nextsafar_save_dashboard_widgets",
            nonce: cfg.nonce,
            widgets: enabledWidgets,
          },
          success: (response) => {
            if (response && response.success) {
              this.showSuccess($button);
              setTimeout(() => window.location.reload(), 700);
            } else {
              this.showError($button, originalText);
            }
          },
          error: () => this.showError($button, originalText),
        });
        return;
      }

      // ── ۲) تنظیماتی که از طریق URL اعمال می‌شوند (مثل per_page رسانه‌ها) ──
      if ($form.data("apply") === "url") {
        const value = $form.find('[name="per_page"]').val();
        if (!value) return;
        const url = new URL(window.location.href);
        url.searchParams.set("per_page", value);
        url.searchParams.delete("paged");
        this.showSuccess($button);
        setTimeout(() => {
          window.location.href = url.toString();
        }, 400);
        return;
      }

      // ── 🆕 تنظیمات ویرایشگر (چیدمان ستون‌ها + پنل‌ها) ──
      if ($form.data("apply") === "editor") {
        const editorData = {
          action: "nextsafar_save_editor_options",
          nonce: cfg.nonce,
          post_type: $form.find('[name="post_type"]').val(),
          layout: $form.find('[name="layout"]:checked').val() || "2",
          panels: $form
            .find('input[name="panels[]"]:checked')
            .map(function () {
              return this.value;
            })
            .get(),
          known: $form
            .find('input[name="known[]"]')
            .map(function () {
              return this.value;
            })
            .get(),
        };

        $button.prop("disabled", true).text("در حال ذخیره...");

        $.ajax({
          url: cfg.url,
          type: "POST",
          data: editorData,
          success: (response) => {
            if (response && response.success) {
              this.showSuccess($button);
              setTimeout(() => window.location.reload(), 700);
            } else {
              this.showError($button, originalText);
            }
          },
          error: () => this.showError($button, originalText),
        });
        return;
      }

      // ── ۳) ذخیره «تعداد در هر صفحه» در user meta (لیست‌های NextSafar و وردپرس) ──
      const $input = $form.find('[name="per_page"]');
      if (!$input.length) return;

      const min = parseInt($input.attr("min"), 10) || 5;
      const max = parseInt($input.attr("max"), 10) || 200;
      const value = parseInt($input.val(), 10);

      if (isNaN(value) || value < min || value > max) {
        alert("تعداد باید بین " + min + " تا " + max + " باشد");
        return;
      }

      const option =
        $form.find('[name="option_name"]').val() || "nextsafar_items_per_page";

      $button.prop("disabled", true).text("در حال ذخیره...");

      $.ajax({
        url: cfg.url,
        type: "POST",
        data: {
          action: "nextsafar_save_screen_option",
          nonce: cfg.nonce,
          option: option,
          value: value,
        },
        success: (response) => {
          if (response && response.success) {
            this.showSuccess($button);
            setTimeout(() => window.location.reload(), 700);
          } else {
            this.showError($button, originalText);
          }
        },
        error: () => this.showError($button, originalText),
      });
    },

    showSuccess($button) {
      $button.addClass("is-success").text("✓ ذخیره شد");
    },

    showError($button, originalText) {
      $button.addClass("is-error").text("خطا!");
      setTimeout(() => {
        $button
          .prop("disabled", false)
          .removeClass("is-error")
          .text(originalText);
      }, 2000);
    },
  };

  $(document).ready(() => {
    ScreenOptions.init();
  });

  window.NextSafarScreenOptions = ScreenOptions;
})(jQuery);