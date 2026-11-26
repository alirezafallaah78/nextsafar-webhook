/**
 * NextSafar Admin - Bootstrap File (Clean Version)
 * این فایل فقط کارهای مشترک و غیر ماژولار را انجام می‌دهد
 * ماژول‌های Search, Notifications, Topbar, Sidebar, Media به صورت خودکار initialize می‌شوند
 * ⚠️ کنترل‌کننده‌ی Screen Options فقط در modules/topbar.js است (نسخه‌ی تکراری اینجا حذف شد)
 */
(function ($) {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    /* ============================================================
       📋 POSTS PAGE - Select All Checkbox
    ============================================================ */
    const selectAllPosts = document.getElementById("nextsafar-select-all");
    const postCheckboxes = document.querySelectorAll(
      ".nextsafar-post-checkbox",
    );

    if (selectAllPosts && postCheckboxes.length > 0) {
      selectAllPosts.addEventListener("change", function () {
        postCheckboxes.forEach(function (checkbox) {
          checkbox.checked = selectAllPosts.checked;
        });
      });

      postCheckboxes.forEach(function (checkbox) {
        checkbox.addEventListener("change", function () {
          const checkedCount = document.querySelectorAll(
            ".nextsafar-post-checkbox:checked",
          ).length;
          selectAllPosts.checked =
            checkedCount === postCheckboxes.length && postCheckboxes.length > 0;
          selectAllPosts.indeterminate =
            checkedCount > 0 && checkedCount < postCheckboxes.length;
        });
      });
    }

    /* ============================================================
       📱 MOBILE MENU (Fallback اگر ماژول لود نشد)
    ============================================================ */
    const mobileMenu = document.querySelector(".nextsafar-mobile-menu");
    const mainSidebar = document.querySelector(".nextsafar-sidebar");

    if (mobileMenu && mainSidebar && !window.NextSafarSidebar) {
      mobileMenu.addEventListener("click", function () {
        mainSidebar.classList.toggle("open");
      });
    }

    /* ============================================================
       🔍 DEBUG: Module Availability Check
    ============================================================ */
    if (window.location.search.indexOf("debug=1") !== -1) {
      console.log("📦 Module Status:", {
        NextSafarUtils: typeof window.NextSafarUtils !== "undefined",
        NextSafarAjax: typeof window.NextSafarAjax !== "undefined",
        NextSafarState: typeof window.NextSafarState !== "undefined",
        NextSafarSearch: typeof window.NextSafarSearch !== "undefined",
        NextSafarNotifications:
          typeof window.NextSafarNotifications !== "undefined",
        NextSafarTopbar: typeof window.NextSafarTopbar !== "undefined",
        NextSafarSidebar: typeof window.NextSafarSidebar !== "undefined",
        NextSafarMediaLibrary:
          typeof window.NextSafarMediaLibrary !== "undefined",
      });
    }
  });
})(jQuery);