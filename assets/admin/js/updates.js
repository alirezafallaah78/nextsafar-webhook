/**
NextSafar Updates - AJAX-based updates (Fixed Version)
*/
document.addEventListener("DOMContentLoaded", function () {
  // دکمه بررسی مجدد
  const checkAgainBtn = document.getElementById("nextsafar-check-updates");
  if (checkAgainBtn) {
    checkAgainBtn.addEventListener("click", async function () {
      this.disabled = true;
      this.textContent = "در حال بررسی...";
      try {
        const formData = new FormData();
        formData.append("action", "nextsafar_check_updates");
        formData.append("nonce", nextsafarUpdates.nonce);
        const response = await fetch(nextsafarUpdates.ajaxUrl, {
          method: "POST",
          body: formData,
        });
        const result = await response.json();
        if (result.success) {
          alert("به‌روزرسانی‌ها با موفقیت بررسی شدند. در حال بارگذاری مجدد صفحه...");
          window.location.reload();
        } else {
          alert(result.data?.message || "بررسی به‌روزرسانی‌ها ناموفق بود.");
        }
      } catch (error) {
        console.error(error);
        alert("بررسی به‌روزرسانی‌ها ناموفق بود.");
      } finally {
        this.disabled = false;
        this.textContent = "↻ بررسی مجدد";
      }
    });
  }

  // ============================================================
  // افزونه‌ها: انتخاب همه و به‌روزرسانی
  // ============================================================
  const selectAllPlugins = document.getElementById("nextsafar-select-all-plugins");
  const pluginCheckboxes = document.querySelectorAll(".nextsafar-plugin-checkbox");
  const updateSelectedPluginsBtn = document.getElementById("nextsafar-update-selected-plugins");

  if (selectAllPlugins) {
    selectAllPlugins.addEventListener("change", function () {
      pluginCheckboxes.forEach((cb) => (cb.checked = selectAllPlugins.checked));
      updatePluginsButtonState();
    });
  }
  pluginCheckboxes.forEach((cb) => {
    cb.addEventListener("change", function () {
      if (selectAllPlugins) {
        const checkedCount = document.querySelectorAll(".nextsafar-plugin-checkbox:checked").length;
        selectAllPlugins.checked = checkedCount === pluginCheckboxes.length && pluginCheckboxes.length > 0;
        selectAllPlugins.indeterminate = checkedCount > 0 && checkedCount < pluginCheckboxes.length;
      }
      updatePluginsButtonState();
    });
  });

  function updatePluginsButtonState() {
    if (!updateSelectedPluginsBtn) return;
    const count = document.querySelectorAll(".nextsafar-plugin-checkbox:checked").length;
    updateSelectedPluginsBtn.disabled = count === 0;
    updateSelectedPluginsBtn.textContent =
      count > 0 ? `به‌روزرسانی ${count} افزونه` : "به‌روزرسانی افزونه‌های انتخاب‌شده";
  }

  document.querySelectorAll(".nextsafar-update-single-plugin").forEach((btn) => {
    btn.addEventListener("click", function () {
      const item = this.closest(".nextsafar-plugin-update");
      updatePlugin(item.dataset.pluginFile, item);
    });
  });

  if (updateSelectedPluginsBtn) {
    updateSelectedPluginsBtn.addEventListener("click", async function () {
      const selected = Array.from(document.querySelectorAll(".nextsafar-plugin-checkbox:checked")).map((cb) => cb.value);
      if (selected.length === 0) return;
      if (!confirm(`آیا از به‌روزرسانی ${selected.length} افزونه مطمئن هستید؟`)) return;

      for (const pluginFile of selected) {
        const item = document.querySelector(`.nextsafar-plugin-update[data-plugin-file="${CSS.escape(pluginFile)}"]`);
        if (item) await updatePlugin(pluginFile, item);
      }
    });
  }

  // تابع آپدیت پلاگین
  async function updatePlugin(pluginFile, item) {
    const progressBar = item.querySelector(".nextsafar-update-progress");
    const progressFill = item.querySelector(".nextsafar-progress-fill");
    const progressText = item.querySelector(".nextsafar-progress-text");
    const statusDiv = item.querySelector(".nextsafar-update-status");
    const actionBtn = item.querySelector(".nextsafar-update-single-plugin");

    progressBar.style.display = "block";
    progressFill.style.width = "30%";
    progressText.textContent = "در حال آماده‌سازی به‌روزرسانی...";
    statusDiv.style.display = "none";
    if (actionBtn) {
      actionBtn.disabled = true;
      actionBtn.textContent = "در حال به‌روزرسانی...";
    }

    try {
      const formData = new FormData();
      formData.append("action", "nextsafar_update_plugin");
      formData.append("nonce", nextsafarUpdates.nonce);
      formData.append("plugin", pluginFile);

      progressFill.style.width = "60%";
      progressText.textContent = "در حال دانلود...";

      const response = await fetch(nextsafarUpdates.ajaxUrl, { method: "POST", body: formData });

      progressFill.style.width = "90%";
      progressText.textContent = "در حال نصب...";

      const result = await response.json();
      progressFill.style.width = "100%";

      if (result.success) {
        progressText.textContent = "به‌روزرسانی شد!";
        statusDiv.style.display = "block";
        statusDiv.className = "nextsafar-update-status nextsafar-update-status-success";
        statusDiv.innerHTML = "✓ " + (result.data?.message || "افزونه با موفقیت به‌روزرسانی شد");
        if (actionBtn) actionBtn.style.display = "none";
      } else {
        throw new Error(result.data?.message || "به‌روزرسانی ناموفق بود");
      }
    } catch (error) {
      console.error("Update error:", error);
      progressBar.style.display = "none";
      statusDiv.style.display = "block";
      statusDiv.className = "nextsafar-update-status nextsafar-update-status-error";
      statusDiv.innerHTML = "✗ " + error.message;
      if (actionBtn) {
        actionBtn.disabled = false;
        actionBtn.textContent = "تلاش مجدد";
      }
    }
  }

  // ============================================================
  // پوسته‌ها: انتخاب همه و به‌روزرسانی
  // ============================================================
  const selectAllThemes = document.getElementById("nextsafar-select-all-themes");
  const themeCheckboxes = document.querySelectorAll(".nextsafar-theme-checkbox");
  const updateSelectedThemesBtn = document.getElementById("nextsafar-update-selected-themes");

  if (selectAllThemes) {
    selectAllThemes.addEventListener("change", function () {
      themeCheckboxes.forEach((cb) => (cb.checked = selectAllThemes.checked));
      updateThemesButtonState();
    });
  }
  themeCheckboxes.forEach((cb) => {
    cb.addEventListener("change", function () {
      if (selectAllThemes) {
        const checkedCount = document.querySelectorAll(".nextsafar-theme-checkbox:checked").length;
        selectAllThemes.checked = checkedCount === themeCheckboxes.length && themeCheckboxes.length > 0;
        selectAllThemes.indeterminate = checkedCount > 0 && checkedCount < themeCheckboxes.length;
      }
      updateThemesButtonState();
    });
  });

  function updateThemesButtonState() {
    if (!updateSelectedThemesBtn) return;
    const count = document.querySelectorAll(".nextsafar-theme-checkbox:checked").length;
    updateSelectedThemesBtn.disabled = count === 0;
    updateSelectedThemesBtn.textContent =
      count > 0 ? `به‌روزرسانی ${count} پوسته` : "به‌روزرسانی پوسته‌های انتخاب‌شده";
  }

  document.querySelectorAll(".nextsafar-update-single-theme").forEach((btn) => {
    btn.addEventListener("click", function () {
      const item = this.closest(".nextsafar-theme-update");
      updateTheme(item.dataset.themeSlug, item);
    });
  });

  if (updateSelectedThemesBtn) {
    updateSelectedThemesBtn.addEventListener("click", async function () {
      const selected = Array.from(document.querySelectorAll(".nextsafar-theme-checkbox:checked")).map((cb) => cb.value);
      if (selected.length === 0) return;
      if (!confirm(`آیا از به‌روزرسانی ${selected.length} پوسته مطمئن هستید؟`)) return;

      for (const themeSlug of selected) {
        const item = document.querySelector(`.nextsafar-theme-update[data-theme-slug="${CSS.escape(themeSlug)}"]`);
        if (item) await updateTheme(themeSlug, item);
      }
    });
  }

  // تابع آپدیت تم
  async function updateTheme(themeSlug, item) {
    const progressBar = item.querySelector(".nextsafar-update-progress");
    const progressFill = item.querySelector(".nextsafar-progress-fill");
    const progressText = item.querySelector(".nextsafar-progress-text");
    const statusDiv = item.querySelector(".nextsafar-update-status");
    const actionBtn = item.querySelector(".nextsafar-update-single-theme");

    progressBar.style.display = "block";
    progressFill.style.width = "30%";
    progressText.textContent = "در حال آماده‌سازی به‌روزرسانی...";
    statusDiv.style.display = "none";
    if (actionBtn) {
      actionBtn.disabled = true;
      actionBtn.textContent = "در حال به‌روزرسانی...";
    }

    try {
      const formData = new FormData();
      formData.append("action", "nextsafar_update_theme");
      formData.append("nonce", nextsafarUpdates.nonce);
      formData.append("slug", themeSlug);

      progressFill.style.width = "60%";
      progressText.textContent = "در حال دانلود...";

      const response = await fetch(nextsafarUpdates.ajaxUrl, { method: "POST", body: formData });

      progressFill.style.width = "90%";
      progressText.textContent = "در حال نصب...";

      const result = await response.json();
      progressFill.style.width = "100%";

      if (result.success) {
        progressText.textContent = "به‌روزرسانی شد!";
        statusDiv.style.display = "block";
        statusDiv.className = "nextsafar-update-status nextsafar-update-status-success";
        statusDiv.innerHTML = "✓ " + (result.data?.message || "پوسته با موفقیت به‌روزرسانی شد");
        if (actionBtn) actionBtn.style.display = "none";
      } else {
        throw new Error(result.data?.message || "به‌روزرسانی ناموفق بود");
      }
    } catch (error) {
      console.error("Update error:", error);
      progressBar.style.display = "none";
      statusDiv.style.display = "block";
      statusDiv.className = "nextsafar-update-status nextsafar-update-status-error";
      statusDiv.innerHTML = "✗ " + error.message;
      if (actionBtn) {
        actionBtn.disabled = false;
        actionBtn.textContent = "تلاش مجدد";
      }
    }
  }

  // ============================================================
  // آپدیت هسته وردپرس
  // ============================================================
  const updateCoreBtn = document.querySelector(".nextsafar-update-core-btn");
  if (updateCoreBtn) {
    updateCoreBtn.addEventListener("click", async function () {
      const newVersion = this.dataset.version;
      if (!confirm(`آیا از به‌روزرسانی وردپرس به نسخه ${newVersion} مطمئن هستید؟\n\nحتماً ابتدا پشتیبان بگیرید!`)) return;

      this.disabled = true;
      const originalText = this.textContent;
      this.textContent = "در حال به‌روزرسانی وردپرس...";

      const actionsDiv = this.closest(".nextsafar-core-update-actions");
      const progressDiv = document.createElement("div");
      progressDiv.className = "nextsafar-update-progress";
      progressDiv.style.marginTop = "16px";
      progressDiv.innerHTML = `
                <div class="nextsafar-progress-bar"><div class="nextsafar-progress-fill" style="width: 10%;"></div></div>
                <span class="nextsafar-progress-text">در حال دانلود وردپرس ${newVersion}...</span>
            `;
      actionsDiv.appendChild(progressDiv);

      const progressFill = progressDiv.querySelector(".nextsafar-progress-fill");
      const progressText = progressDiv.querySelector(".nextsafar-progress-text");

      try {
        progressFill.style.width = "30%";
        progressText.textContent = "در حال آماده‌سازی به‌روزرسانی...";
        await new Promise((r) => setTimeout(r, 1000));

        progressFill.style.width = "50%";
        progressText.textContent = "در حال دانلود فایل‌ها...";

        const formData = new FormData();
        formData.append("action", "nextsafar_update_core");
        formData.append("nonce", nextsafarUpdates.nonce);

        const response = await fetch(nextsafarUpdates.ajaxUrl, { method: "POST", body: formData });

        progressFill.style.width = "80%";
        progressText.textContent = "در حال نصب به‌روزرسانی...";

        const result = await response.json();
        if (result.success) {
          progressFill.style.width = "100%";
          progressText.textContent = "به‌روزرسانی کامل شد! در حال بارگذاری مجدد صفحه...";
          await new Promise((r) => setTimeout(r, 1500));
          window.location.reload();
        } else {
          throw new Error(result.data?.message || "به‌روزرسانی ناموفق بود");
        }
      } catch (error) {
        console.error("Core update error:", error);
        progressDiv.innerHTML = `<div class="nextsafar-update-status nextsafar-update-status-error">✗ ${error.message}</div>`;
        this.disabled = false;
        this.textContent = originalText;
      }
    });
  }
});