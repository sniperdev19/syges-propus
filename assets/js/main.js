/* ================================================================
   SYGES PROPUS — JavaScript Principal
   ================================================================ */

document.addEventListener("DOMContentLoaded", () => {
  // ── Sidebar mobile toggle ──────────────────────────────────────
  const sidebar = document.querySelector(".sidebar");
  const overlay = document.querySelector(".sidebar-overlay");
  const menuBtn = document.getElementById("menuToggle");

  if (menuBtn && sidebar) {
    menuBtn.addEventListener("click", () => {
      sidebar.classList.toggle("open");
      overlay && overlay.classList.toggle("open");
    });
  }
  if (overlay) {
    overlay.addEventListener("click", () => {
      sidebar && sidebar.classList.remove("open");
      overlay.classList.remove("open");
    });
  }

  // ── Auth tabs ─────────────────────────────────────────────────
  document.querySelectorAll(".auth-tab-btn").forEach((btn) => {
    btn.addEventListener("click", () => {
      const target = btn.dataset.tab;
      document
        .querySelectorAll(".auth-tab-btn")
        .forEach((b) => b.classList.remove("active"));
      document
        .querySelectorAll(".auth-tab-pane")
        .forEach((p) => p.classList.remove("active"));
      btn.classList.add("active");
      const pane = document.getElementById(target);
      if (pane) pane.classList.add("active");
    });
  });

  // ── Generic tabs ──────────────────────────────────────────────
  document.querySelectorAll(".tab-btn").forEach((btn) => {
    btn.addEventListener("click", () => {
      const group =
        btn.closest("[data-tab-group]") || btn.closest(".tabs")?.parentElement;
      if (!group) return;
      group
        .querySelectorAll(".tab-btn")
        .forEach((b) => b.classList.remove("active"));
      group
        .querySelectorAll(".tab-pane")
        .forEach((p) => p.classList.remove("active"));
      btn.classList.add("active");
      const pane = group.querySelector("#" + btn.dataset.tab);
      if (pane) pane.classList.add("active");
    });
  });

  // ── Password eye toggle ────────────────────────────────────────
  document.querySelectorAll(".eye-toggle").forEach((btn) => {
    btn.addEventListener("click", () => {
      const input = btn
        .closest(".auth-input-wrap, .form-group")
        ?.querySelector("input");
      if (!input) return;
      const isHidden = input.type === "password";
      input.type = isHidden ? "text" : "password";
      btn.querySelector("i").className = isHidden
        ? "fas fa-eye-slash"
        : "fas fa-eye";
    });
  });

  // ── Modals ────────────────────────────────────────────────────
  // Open: <button data-modal="modalId">
  document.querySelectorAll("[data-modal]").forEach((trigger) => {
    trigger.addEventListener("click", () => {
      const overlay = document.getElementById(trigger.dataset.modal);
      if (overlay) overlay.classList.add("open");
    });
  });

  // Close via .modal-close or overlay click
  document.querySelectorAll(".modal-overlay").forEach((overlay) => {
    overlay.addEventListener("click", (e) => {
      if (e.target === overlay) overlay.classList.remove("open");
    });
    overlay.querySelector(".modal-close")?.addEventListener("click", () => {
      overlay.classList.remove("open");
    });
  });

  // Escape key closes modals
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      document
        .querySelectorAll(".modal-overlay.open")
        .forEach((o) => o.classList.remove("open"));
    }
  });

  // ── Confirm dialogs ───────────────────────────────────────────
  // <form data-confirm="Êtes-vous sûr ?">
  document.querySelectorAll("form[data-confirm]").forEach((form) => {
    form.addEventListener("submit", (e) => {
      if (!confirm(form.dataset.confirm)) e.preventDefault();
    });
  });
  // <a data-confirm="...">
  document.querySelectorAll("a[data-confirm]").forEach((link) => {
    link.addEventListener("click", (e) => {
      if (!confirm(link.dataset.confirm)) e.preventDefault();
    });
  });

  // ── Auto-dismiss alerts ───────────────────────────────────────
  document.querySelectorAll(".alert[data-auto-dismiss]").forEach((alert) => {
    const delay = parseInt(alert.dataset.autoDismiss, 10) || 4000;
    setTimeout(() => {
      alert.style.transition =
        "opacity .4s ease, max-height .4s ease, margin .4s ease";
      alert.style.opacity = "0";
      alert.style.maxHeight = "0";
      alert.style.overflow = "hidden";
      alert.style.marginBottom = "0";
    }, delay);
  });

  // ── Table search filter ────────────────────────────────────────
  document.querySelectorAll("[data-search-table]").forEach((input) => {
    const tableId = input.dataset.searchTable;
    const table = document.getElementById(tableId);
    if (!table) return;
    input.addEventListener("input", () => {
      const q = input.value.toLowerCase();
      table.querySelectorAll("tbody tr").forEach((row) => {
        row.style.display = row.textContent.toLowerCase().includes(q)
          ? ""
          : "none";
      });
    });
  });

  // ── CSV Export ─────────────────────────────────────────────────
  document.querySelectorAll("[data-export-table]").forEach((btn) => {
    btn.addEventListener("click", () => {
      const table = document.getElementById(btn.dataset.exportTable);
      if (!table) return;
      const rows = [];
      table.querySelectorAll("tr").forEach((tr) => {
        const cells = [...tr.querySelectorAll("th, td")].map(
          (c) => '"' + c.textContent.trim().replace(/"/g, '""') + '"',
        );
        rows.push(cells.join(","));
      });
      const csv = "\uFEFF" + rows.join("\n");
      const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = (btn.dataset.filename || "export") + ".csv";
      a.click();
      URL.revokeObjectURL(url);
    });
  });

  // ── File input label update ────────────────────────────────────
  document.querySelectorAll(".file-input").forEach((input) => {
    const label = input.closest(".file-field")?.querySelector(".file-label");
    if (!label) return;
    input.addEventListener("change", () => {
      label.textContent = input.files[0]?.name || "Aucun fichier choisi";
    });
  });

  // ── Identifiant format hint ────────────────────────────────────
  const identInput = document.getElementById("identifiant");
  if (identInput) {
    identInput.addEventListener("input", () => {
      const val = identInput.value;
      const ok = val.trim().length >= 2;
      identInput.style.borderColor =
        val.length === 0 ? "" : ok ? "#059669" : "";
    });
  }
});
