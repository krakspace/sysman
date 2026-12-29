(() => {
  const root = document.getElementById("sop-module-root");
  if (!root) return;
  const t = window.appText;
  const pageSignal = window.appPageSignal;

  window.SOP_PDF_LIB_URL = root.dataset.pdfLibUrl || "/modul-sop-pdf/assets/pdf-lib.min.js";

  const pageMode = root.dataset.pageMode || "draft";
  if (pageMode === "partinjau") {
    mountPartinjau(root, pageSignal);
    return;
  }
  const canSaveLocalDraft = pageMode === "draft" && root.hasAttribute("data-local-draft-save");
  const accountDraftsUrl = root.dataset.accountDraftsUrl;
  const summaryPage = pageMode === "dashboard";
  const submissionsPage = pageMode === "submissions";
  const publishedPdfPage = pageMode === "published-pdf";
  const revisionDraft = pageMode === "revision-draft";
  const reviewStages = ["Kepala Unit", "Atasan", "Direktur"];
  const sopStatus = window.sopStatusCodes;
  const recordStatusNames = new Map(Object.entries(sopStatus).map(([name, code]) => [code, name]));
  const reviewStatus = window.sopReviewStatus;
  const reviewLabels = {
    [reviewStatus.Pending]: "Menunggu",
    [reviewStatus.Approved]: "Disetujui",
    [reviewStatus.Revision]: "Perlu revisi",
    [reviewStatus.Rejected]: "Ditolak"
  };
  const legacyReviewStatuses = new Map([
    ["pending", reviewStatus.Pending],
    ["approved", reviewStatus.Approved],
    ["revision", reviewStatus.Revision],
    ["rejected", reviewStatus.Rejected]
  ]);
  const legacySignatureRole = "Tanda tangan Direktur (simulasi)";
  const legacyExamples = new Map([
    ["sop-seed-draft-1", ["Pro_KM.75.003", "Permohonan Pengembangan Sistem Aplikasi"]],
    ["sop-seed-review-1", ["Pro_KM.75.008", "Pengelolaan Hak Akses Pengguna Sistem Informasi Rumah Sakit"]],
    ["sop-seed-revision-1", ["Pro_KM.75.012", "Pencadangan (Backup) dan Pemulihan Basis Data"]]
  ]);
  const libraryStatuses = {
    [sopStatus.signed]: "Berlaku",
    [sopStatus.superseded]: "Tergantikan",
    [sopStatus.expired]: "Kedaluwarsa",
    [sopStatus.revoked]: "Dicabut",
    [sopStatus.archived]: "Diarsipkan"
  };
  const organizationOptions = JSON.parse(root.dataset.organizationOptions || "{}");
  const relatedUnitOptions = JSON.parse(root.dataset.relatedUnitOptions || "{}");
  const defaultRelatedUnit = (root.dataset.defaultRelatedUnit || "").trim();
  const autoApprovalUrl = (root.dataset.autoApprovalUrl || "").trim();
  const relatedUnits = window.sopRelatedUnits;
  let dynamicRskmUnits = [];
  const organizationScope = root.dataset.organizationScope;
  const STORAGE_KEY = "sysman.sop.records.v3" + (organizationScope ? ":" + organizationScope : "");
  const LEGACY_STORAGE_KEY = "sysman.sop.records.v2";
  const ORG_NAME = typeof FIXED_ORGANIZATION === "string" ? FIXED_ORGANIZATION : "PT Krakatau Medika";

  const get = (id) => document.getElementById(id);
  const icon = window.sopIcon;

  function hydrateIcons(scope = document) {
    scope.querySelectorAll("[data-icon]").forEach((el) => {
      el.outerHTML = icon(el.dataset.icon);
    });
  }
  hydrateIcons(root);
  document.querySelectorAll(".sop-dialog").forEach((d) => hydrateIcons(d));

  function normalizeRevision(rev) {
    const num = parseInt(String(rev ?? "1"), 10);
    return Number.isFinite(num) && num >= 1 ? String(num) : "1";
  }

  function nextRevisionNumber(rev) {
    return String((parseInt(normalizeRevision(rev), 10) || 1) + 1);
  }

  function resolveOwnUnitName(recordData = data) {
    if (recordData?.organizationId && Object.hasOwn(organizationOptions, recordData.organizationId)) {
      return organizationOptions[recordData.organizationId];
    }
    if (typeof recordData?.unit === "string" && recordData.unit.trim()) {
      return recordData.unit.trim();
    }
    return defaultRelatedUnit || "";
  }

  function fetchAutoRoute(orgKey = "") {
    if (!autoApprovalUrl) return Promise.resolve(null);
    const key = String(orgKey || "").trim();

    const url = new URL(autoApprovalUrl, location.origin);
    if (key) url.searchParams.set("organization_id", key);

    return fetch(url, {
      headers: { Accept: "application/json" },
      cache: "no-store",
      signal: pageSignal
    })
      .then(async response => {
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload) return { available: false, all_units: [] };
        if (Array.isArray(payload.all_units) && payload.all_units.length > 0) {
          dynamicRskmUnits = payload.all_units;
          const relatedSelect = get("related");
          if (relatedSelect) relatedUnits?.addOptions(relatedSelect, dynamicRskmUnits);
        }
        return payload;
      })
      .catch(() => ({ available: false, all_units: [] }));
  }

  if (pageMode === "draft" && autoApprovalUrl) {
    fetchAutoRoute("");
  }

  function blankData(revision = "1") {
    return {
      title: "",
      number: "",
      revision: normalizeRevision(revision),
      unit: "",
      organization: ORG_NAME,
      definition: "",
      purpose: "",
      policy: "",
      procedure: plainProcedure(""),
      related: defaultRelatedUnit || relatedUnits?.defaultValue || ""
    };
  }

  function sanitizeData(raw) {
    if (!raw || typeof raw !== "object") return blankData();
    const clean = blankData(raw.revision);
    clean.organization = ORG_NAME;
    if (Object.hasOwn(organizationOptions, raw.organizationId)) {
      clean.organizationId = raw.organizationId;
    }
    if (typeof raw.reviewDate === "string" && /^\d{4}-\d{2}-\d{2}$/.test(raw.reviewDate)) clean.reviewDate = raw.reviewDate;
    if (raw.unitSettings && ["Private", "Public"].includes(raw.unitSettings.visibility)) {
      clean.unitSettings = { visibility: raw.unitSettings.visibility };
      for (const field of ["private_unit_ids", "invited_unit_ids"]) {
        const selections = raw.unitSettings[field];
        if (Array.isArray(selections)) {
          clean.unitSettings[field] = [...new Set(selections.filter(id => typeof id === "string"))];
        }
      }
    }
    for (const section of sections) {
      for (const [id, , , , max] of section.fields) {
        if (id !== "procedure" && typeof raw[id] === "string") {
          clean[id] = raw[id].slice(0, max || 30000);
        }
      }
    }
    if (relatedUnits && !clean.related.trim()) clean.related = relatedUnits.defaultValue;
    clean.procedure = cleanProcedure(raw.procedure);
    return clean;
  }

  function makeId() {
    return "sop-" + Date.now().toString(36) + "-" + Math.random().toString(36).slice(2, 6);
  }

  function cleanLegacyRecords(records) {
    const byId = new Map(records.filter(record => record?.id).map(record => [record.id, record]));
    let changed = false;
    const remaining = records.filter(record => {
      const visited = new Set();
      let current = record;
      while (current?.id && !visited.has(current.id)) {
        visited.add(current.id);
        const example = legacyExamples.get(current.id);
        if (example) {
          const [number, title] = example;
          const matches = item => item.data?.number === number && item.data?.title === title;
          if (matches(current) && matches(record)) {
            changed = true;
            return false;
          }
        }
        current = byId.get(current.parentId);
      }
      return true;
    }).map(record => {
      if (!Array.isArray(record?.decisions) || !record.decisions.some(decision => decision?.role === legacySignatureRole)) {
        return record;
      }
      changed = true;
      const signed = record.status === sopStatus.signed;
      return {
        ...record,
        status: signed ? sopStatus.approved : record.status,
        effectiveAt: signed ? null : record.effectiveAt,
        decisions: record.decisions.filter(decision => decision?.role !== legacySignatureRole)
      };
    });

    return { records: remaining, changed };
  }

  let lastStoredSnapshot = null;

  function loadRecords() {
    try {
      lastStoredSnapshot = localStorage.getItem(STORAGE_KEY);
      const raw = lastStoredSnapshot ?? (organizationScope ? null : localStorage.getItem(LEGACY_STORAGE_KEY));
      if (raw) {
        const parsed = JSON.parse(raw);
        if (Array.isArray(parsed)) {
          let migratedStatuses = lastStoredSnapshot === null;
          const normalized = parsed.map(record => {
            if (typeof record?.status !== "string" || !Object.hasOwn(sopStatus, record.status)) return record;
            migratedStatuses = true;
            return { ...record, status: sopStatus[record.status] };
          });
          const { records: cleaned, changed } = cleanLegacyRecords(normalized);
          const validRecords = cleaned.filter(record => record &&
            typeof record.id === "string" && recordStatusNames.has(record.status));
          if (summaryPage) return validRecords;

          let migratedDecisions = false;
          const loaded = validRecords
            .map((r) => ({
              id: r.id,
              status: r.status,
              backup: r.backup ?? null,
              parentId: r.parentId || null,
              parentRevision: r.parentRevision || null,
              childDraftId: r.childDraftId || null,
              updatedAt: r.updatedAt || new Date().toISOString(),
              submittedAt: r.submittedAt || null,
              effectiveAt: r.effectiveAt || null,
              statusNote: r.statusNote || null,
              reviewers: Array.isArray(r.reviewers) ? r.reviewers.filter(reviewer => reviewer && typeof reviewer.id === "string" && typeof reviewer.name === "string") : [],
              decisions: Array.isArray(r.decisions) ? r.decisions.map(decision => {
                if (!decision || Number.isInteger(decision.status)) return decision;
                migratedDecisions = true;
                const status = decision.status == null ? reviewStatus.Approved
                  : legacyReviewStatuses.get(decision.status) ?? reviewStatus.Pending;
                return { ...decision, status };
              }) : [],
              revisionNote: r.revisionNote || null,
              data: sanitizeData(r.data)
            }));
          if (!submissionsPage) {
            if (migratedDecisions) saveRecords(loaded);
            else if (migratedStatuses || changed) saveRecords(cleaned);
          }
          return loaded;
        }
      }
    } catch {}
    return [];
  }

  function saveRecords(list) {
    try {
      if (localStorage.getItem(STORAGE_KEY) !== lastStoredSnapshot) return false;
      const snapshot = JSON.stringify(list.filter(record => !record.backup?.account));
      localStorage.setItem(STORAGE_KEY, snapshot);
      lastStoredSnapshot = snapshot;
      return true;
    } catch {
      return false;
    }
  }

  function formatTimestamp(iso) {
    if (!iso) return "—";
    try {
      return new Intl.DateTimeFormat(window.__locale === "en" ? "en-GB" : "id-ID", {
        day: "2-digit",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit"
      }).format(new Date(iso));
    } catch {
      return "—";
    }
  }

  const localSubmissions = get("localSubmissions");
  let records = revisionDraft || publishedPdfPage || (submissionsPage && !localSubmissions) ? [] : loadRecords();
  window.addEventListener("storage", event => {
    if (revisionDraft || publishedPdfPage) return;
    if (event.key !== STORAGE_KEY && event.key !== null && (organizationScope || event.key !== LEGACY_STORAGE_KEY)) return;
    if (summaryPage) {
      refreshDashboard();
      return;
    }
    if (submissionsPage) {
      if (localSubmissions) {
        records = loadRecords();
        renderLocalSubmissions();
      }
      return;
    }
    const previous = findRecord(activeRecordId);
    records = [...records.filter(record => record.backup?.account), ...loadRecords()];
    if (pageMode === "draft") {
      const current = findRecord(activeRecordId);
      if (previous && (current?.status !== sopStatus.draft || previous.updatedAt !== current.updatedAt)) {
        if (hasUnsavedDraftChanges) {
          notify("Draf berubah di tab lain. Salin perubahan yang belum tersimpan sebelum membuka ulang draf.");
          hasDraftConflict = true;
        } else if (current?.status === sopStatus.draft) {
          loadRecordIntoWorkspace(current);
          notify("Draf diperbarui dari tab lain.");
        } else {
          showDraftList();
          notify("Draf ini sudah tidak ada dalam daftar draf.");
        }
      }
      renderDraftList();
      return;
    }
    document.querySelectorAll("dialog[open]:not(#revisionEditor)").forEach(dialog => dialog.close());
    if (pageMode === "needs_revision") renderNeedsRevisionTable();
    else if (pageMode === "in_review") renderInReviewTable();
    else if (pageMode === "library") renderCatalog();
  }, { signal: pageSignal });
  if (summaryPage) {
    renderDashboard();
    window.addEventListener("pageshow", event => {
      if (event.persisted) refreshDashboard();
    }, { signal: pageSignal });
    return;
  }

  let activeRecordId = null;
  let data = blankData();
  let modalPreviewData = null;
  let step = 0;
  let pageIndex = 0;
  let pages = [];
  let timer;
  let feedbackTimer;
  let procedureField = null;
  let quillInstance = null;
  let setRelatedSelection = null;
  let editingRevision = null;
  let pendingReviewId = null;
  let searchQuery = "";
  let hasUnsavedDraftChanges = false;
  let hasDraftConflict = false;
  let accountSaveTimer;
  let accountSavePromise;
  let pendingAccountDraft;

  if (pageMode === "draft" || revisionDraft) {
    window.addEventListener("beforeunload", event => {
      if (!hasUnsavedDraftChanges) return;
      event.preventDefault();
      event.returnValue = true;
    }, { signal: pageSignal });
    root.closest("#app-main")?.addEventListener("app:before-tab-change", event => {
      if (hasUnsavedDraftChanges && !window.confirm(t("Buang perubahan SOP yang belum disimpan?"))) event.preventDefault();
    }, { signal: pageSignal });
  }

  pageSignal?.addEventListener("abort", () => {
    clearTimeout(timer);
    clearTimeout(feedbackTimer);
    clearTimeout(accountSaveTimer);
  }, { once: true });

  function recordsByStatus(status) {
    return records.filter((r) => r.status === status);
  }

  function refreshDashboard() {
    records = loadRecords();
    renderDashboard();
  }

  function renderDashboard() {
    const draft = root.querySelector('[data-sop-count="draft"]') ? listedDrafts().length : 0;
    const inProgress = draft + localPendingSubmissions().length;
    const totals = { draft, "in-progress": inProgress, total: inProgress };
    const format = new Intl.NumberFormat("id-ID");
    root.querySelectorAll("[data-sop-count][data-base-count]").forEach(counter => {
      counter.textContent = format.format(totals[counter.dataset.sopCount] + Number(counter.dataset.baseCount));
    });
  }

  function localPendingSubmissions() {
    const canViewReviews = root.dataset.canViewReviews === "1";
    const canViewRevisions = root.dataset.canViewRevisions === "1";
    return records.filter(record =>
      (canViewReviews && [sopStatus.in_review, sopStatus.approved].includes(record.status)) ||
      (canViewRevisions && isRevisionSource(record))
    );
  }

  function findRecord(id) {
    return records.find((r) => r.id === id) || null;
  }

  function notify(message, success = false, replacements = {}) {
    if (pageSignal?.aborted) return;
    message = t(message, replacements);
    if (success && !document.dispatchEvent(new CustomEvent("sop:feedback", { detail: message, cancelable: true }))) return;
    const fb = get("feedback");
    if (!fb) return;
    fb.textContent = message;
    fb.classList.toggle("sop-toast-success", success);
    fb.hidden = false;
    clearTimeout(feedbackTimer);
    feedbackTimer = setTimeout(() => {
      fb.hidden = true;
    }, 4300);
  }

  function updateActiveDocBadge() {
    const badge = get("activeDocBadge");
    if (!badge) return;
    const rev = normalizeRevision(data.revision);
    if (!activeRecordId && pageMode === "draft") {
      badge.textContent = t("Draf Baru · Revisi :revision", { revision: rev });
      badge.dataset.statusTone = "neutral";
    } else {
      const prefix = data.number?.trim() ? data.number.trim() + " · " : "";
      badge.textContent = prefix + t("Revisi :revision", { revision: rev });
      badge.dataset.statusTone = "info";
    }
  }

  function displayPage() {
    const paper = get("paper");
    if (!paper || !pages.length) return;
    pageIndex = Math.min(Math.max(0, pageIndex), pages.length - 1);
    paper.replaceChildren(renderSheet(pages[pageIndex]));
    root.querySelectorAll(".sop-pagecount").forEach((el) => {
      el.textContent = pageIndex + 1 + " / " + pages.length;
    });
    root.querySelectorAll("[data-page]").forEach((el) => {
      el.disabled = el.dataset.page === "-1" ? pageIndex === 0 : pageIndex === pages.length - 1;
    });
  }

  function refreshPreview() {
    data.organization = ORG_NAME;
    data.revision = normalizeRevision(data.revision);
    pages = createLayout(data);
    displayPage();
  }

  function clearFieldError(element) {
    element.removeAttribute("aria-invalid");
    element.removeAttribute("aria-describedby");
    element.classList.remove("is-invalid");
    const container = element.closest(".sop-field");
    if (container) {
      container.querySelector(".richtext")?.classList.remove("is-invalid");
      container.querySelector(".invalid-feedback")?.remove();
    }
  }

  async function sendAccountDraft(key, method, payload) {
    const response = await fetch(`${accountDraftsUrl}/${encodeURIComponent(key)}`, {
      method,
      headers: { Accept: "application/json", "Content-Type": "application/json", "X-CSRF-TOKEN": root.dataset.csrf },
      body: JSON.stringify(payload),
      signal: pageSignal
    });
    const result = await response.json().catch(() => null);
    if (!response.ok || !result) {
      const error = new Error(Object.values(result?.errors || {}).flat().join(" ") || result?.message || t("Draf gagal disimpan. Coba lagi."));
      error.conflict = response.status === 409;
      throw error;
    }
    return result;
  }

  function accountSaveStatus(message, failed = false) {
    get("save").textContent = t(message);
    get("save").classList.toggle("text-danger", failed);
  }

  function queueAccountDraft(record) {
    pendingAccountDraft = record;
    hasUnsavedDraftChanges = true;
    accountSaveStatus("Menyimpan…");
    clearTimeout(accountSaveTimer);
    accountSaveTimer = setTimeout(flushAccountDraft, 350);
  }

  async function flushAccountDraft() {
    clearTimeout(accountSaveTimer);
    if (accountSavePromise) return accountSavePromise;
    if (!pendingAccountDraft) return !hasUnsavedDraftChanges;
    accountSavePromise = (async () => {
      while (pendingAccountDraft && !pageSignal?.aborted) {
        const record = pendingAccountDraft;
        pendingAccountDraft = null;
        const version = findRecord(record.id)?.backup?.version ?? 0;
        try {
          const result = await sendAccountDraft(record.id, "PUT", { version, data: record.data });
          if (pageSignal?.aborted) return false;
          record.backup = { account: true, version: result.version };
          records = [record, ...records.filter(item => item.id !== record.id)];
        } catch (error) {
          if (pageSignal?.aborted) return false;
          pendingAccountDraft ??= record;
          accountSaveStatus(error.conflict ? "Draf berubah di perangkat lain. Muat ulang sebelum melanjutkan." : "Draf gagal disimpan. Coba lagi.", true);
          hasDraftConflict = Boolean(error.conflict);
          return false;
        }
      }
      hasUnsavedDraftChanges = false;
      accountSaveStatus("Tersimpan di akun");
      return true;
    })();
    try {
      return await accountSavePromise;
    } finally {
      accountSavePromise = null;
      clearTimeout(accountSaveTimer);
    }
  }

  function persistActiveEdit() {
    if (revisionDraft) {
      hasUnsavedDraftChanges = true;
      get("save").textContent = t("Perubahan belum disimpan");
      return false;
    }
    if (pageMode === "needs_revision") {
      if (editingRevision) editingRevision.dirty = true;
      get("save").textContent = t("Perubahan disimpan saat revisi diajukan");
      return false;
    }
    const now = new Date().toISOString();
    data.organization = ORG_NAME;
    data.revision = normalizeRevision(data.revision);

    const existing = findRecord(activeRecordId);
    const record = {
      ...existing,
      id: activeRecordId || makeId(),
      status: sopStatus.draft,
      updatedAt: now,
      data: structuredClone(data)
    };
    if (accountDraftsUrl && (!existing || existing.backup?.account)) {
      if (hasDraftConflict) return false;
      record.backup = existing?.backup ?? { account: true, version: 0 };
      if (!activeRecordId) {
        activeRecordId = record.id;
        setDraftUrl(record.id);
        records = [record, ...records];
      }
      queueAccountDraft(record);
      updateActiveDocBadge();
      return true;
    }
    const next = existing ? records.map(item => item.id === record.id ? record : item) : [record, ...records];
    const ok = !hasDraftConflict && saveRecords(next);
    hasUnsavedDraftChanges = !ok;
    if (ok) {
      records = next;
      if (!activeRecordId) setDraftUrl(record.id);
      activeRecordId = record.id;
    }
    const saveEl = get("save");
    if (saveEl) {
      if (ok) {
        saveEl.innerHTML = icon("check");
        const label = document.createElement("span");
        label.textContent = t("Tersimpan di browser");
        saveEl.append(label);
      } else {
        saveEl.textContent = t("Perubahan belum tersimpan di browser");
      }
      saveEl.classList.toggle("text-danger", !ok);
    }
    updateActiveDocBadge();
    return ok;
  }

  function changed(id, value, element) {
    data[id] = value;
    clearFieldError(element);
    persistActiveEdit();
    clearTimeout(timer);
    timer = setTimeout(refreshPreview, 120);
  }

  function invitedUnitNames(settings) {
    const names = new Set();
    for (const id of settings?.invited_unit_ids ?? []) {
      if (Object.hasOwn(relatedUnitOptions, id)) names.add(relatedUnitOptions[id]);
    }
    return names;
  }

  function updateDraftUnitSettings(form) {
    const previous = invitedUnitNames(data.unitSettings);
    window.SopUnitAccess.sync(form, data.organizationId);
    data.unitSettings = window.SopUnitAccess.read(form);
    const invited = invitedUnitNames(data.unitSettings);
    const added = [...invited].filter(unit => !previous.has(unit));
    const removed = [...previous].filter(unit => !invited.has(unit));
    if (!added.length && !removed.length) return false;

    const kept = relatedUnits.fromText(data.related)
      .filter(unit => unit !== relatedUnits.defaultValue && !removed.includes(unit));
    const next = [...new Set([...kept, ...added])];
    const value = next.join("\n") || relatedUnits.defaultValue;
    if (value === data.related) return false;

    data.related = value;
    setRelatedSelection?.(relatedUnits.fromText(value));
    return true;
  }

  function trimProcedureEdges(procedure) {
    const ops = [...procedure.ops];
    const indexes = [...ops.keys()];
    let changed = false;

    // Keep the newlines that carry Quill's paragraph and list formatting.
    for (const fromEnd of [false, true]) {
      for (const index of fromEnd ? indexes.toReversed() : indexes) {
        const op = ops[index];
        const text = op.insert;
        const trimmed = fromEnd ? text.trimEnd() : text.trimStart();
        const padding = fromEnd ? text.slice(trimmed.length) : text.slice(0, text.length - trimmed.length);
        const lineBreaks = padding.replace(/[^\r\n]/g, "");
        const insert = fromEnd ? trimmed + lineBreaks : lineBreaks + trimmed;

        if (insert !== text) {
          ops[index] = { ...op, insert };
          changed = true;
        }
        if (trimmed !== "") break;
      }
    }

    return changed ? { ops } : procedure;
  }

  function trimEditorFields() {
    let changed = false;
    for (const section of sections) {
      for (const [id] of section.fields) {
        if (typeof data[id] !== "string") continue;
        const value = data[id].trim();
        if (value === data[id]) continue;

        data[id] = value;
        const field = get(id);
        if ((field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement) && !field.readOnly) {
          field.value = value;
        }
        changed = true;
      }
    }

    const procedure = trimProcedureEdges(data.procedure);
    if (procedure !== data.procedure) {
      data.procedure = procedure;
      quillInstance?.setContents(procedure, "silent");
      changed = true;
    }

    if (changed) {
      updateActiveDocBadge();
      refreshPreview();
    }
    return changed;
  }

  function mountProcedure(wrap, label) {
    if (procedureField && quillInstance) {
      quillInstance.setContents(data.procedure, "silent");
      return procedureField;
    }
    const editorBox = document.createElement("div");
    editorBox.className = "richtext";
    const host = document.createElement("div");
    editorBox.append(host);
    label.id = "procedure-label";
    wrap.append(label, editorBox);

    quillInstance = createProcedureEditor(host);
    quillInstance.root.id = "procedure";
    quillInstance.root.setAttribute("role", "textbox");
    quillInstance.root.setAttribute("aria-labelledby", label.id);
    quillInstance.root.setAttribute("aria-multiline", "true");
    quillInstance.root.setAttribute("aria-required", "true");
    label.onclick = () => quillInstance.focus();

    const labels = {
      bold: "Tebal",
      italic: "Miring",
      underline: "Garis bawah",
      ordered: "Daftar bernomor",
      bullet: "Daftar berpoin",
      clean: "Hapus format"
    };
    for (const button of editorBox.querySelectorAll(".ql-toolbar button")) {
      const name = labels[button.value || button.classList[0].slice(3)];
      if (name) {
        button.title = t(name);
        button.setAttribute("aria-label", button.title);
      }
    }
    quillInstance.setContents(data.procedure, "silent");
    quillInstance.on("text-change", () =>
      changed("procedure", cleanProcedure(quillInstance.getContents()), quillInstance.root)
    );
    procedureField = wrap;
    return wrap;
  }

  function renderSystemIdentityStrip() {
    const box = document.createElement("div");
    box.className = "col-12";
    const inner = document.createElement("div");
    inner.className = "row g-2 p-2 rounded-3 bg-surface-secondary border mx-0";

    const colOrg = document.createElement("div");
    colOrg.className = "col-12 col-sm-7";
    colOrg.innerHTML =
      '<div class="small text-body-secondary"></div>' +
      '<div class="fw-semibold small text-body" id="fixedOrgDisplay"></div>';
    colOrg.firstElementChild.textContent = t("Instansi (Tetap)");
    colOrg.querySelector("#fixedOrgDisplay").textContent = ORG_NAME;

    const colRev = document.createElement("div");
    colRev.className = "col-12 col-sm-5";
    colRev.innerHTML =
      '<div class="small text-body-secondary"></div>' +
      '<div class="fw-semibold small text-primary" id="systemRevisionDisplay"></div>';
    colRev.firstElementChild.textContent = t("Nomor Revisi (Otomatis Sistem)");
    colRev.querySelector("#systemRevisionDisplay").textContent = t("Revisi :revision", { revision: normalizeRevision(data.revision) });

    inner.append(colOrg, colRev);
    box.append(inner);
    return box;
  }

  function switchStep(i, focus = false) {
    const form = get("fields");
    if (!form) return;
    step = i;
    const section = sections[i];
    relatedUnits?.destroy(form);
    setRelatedSelection = null;
    form.replaceChildren();

    const heading = document.createElement("h3");
    heading.className = "h3 mb-3 text-body";
    heading.textContent = t(section.title);

    const grid = document.createElement("div");
    grid.className = "row g-3";
    form.append(heading, grid);

    if (i === 0) {
      grid.append(renderSystemIdentityStrip());
    }

    for (const [id, name, type, required, max] of section.fields) {
      const isHalf = ["number", "unit"].includes(id);
      const wrap = document.createElement("div");
      wrap.className = (isHalf ? "col-12 col-md-6" : "col-12") + " sop-field";

      const label = document.createElement("label");
      label.className = "form-label";
      label.htmlFor = id;
      const organizationField = id === "unit" && pageMode === "draft" && Object.keys(organizationOptions).length > 0;
      label.textContent = t(organizationField ? "Organisasi" : name);
      if (required && !(id === "number" && pageMode === "draft")) {
        label.classList.add("required");
      }

      if (type === "quill") {
        grid.append(mountProcedure(wrap, label));
        continue;
      }

      if (id === "related") {
        const select = document.createElement("select");
        select.id = select.name = id;
        select.className = "form-select";
        select.dataset.relatedUnits = "";
        select.multiple = true;
        select.required = required;
        const ownUnit = resolveOwnUnitName(data);
        const fallbackUnit = ownUnit || relatedUnits.defaultValue;
        const selected = data.related && data.related.trim()
          ? relatedUnits.fromText(data.related)
          : [fallbackUnit];
        const units = new Set([
          relatedUnits.defaultValue,
          ...(ownUnit ? [ownUnit] : []),
          ...Object.values(relatedUnitOptions),
          ...dynamicRskmUnits,
          ...selected
        ]);
        for (const unit of units) {
          select.add(new Option(unit, unit, false, selected.includes(unit)));
        }
        wrap.append(label, select);
        grid.append(wrap);
        setRelatedSelection = relatedUnits.enhance(select, value => changed(id, value, select), { fallbackValue: fallbackUnit });
        continue;
      }

      if (organizationField) {
        const select = document.createElement("select");
        select.className = "form-select";
        select.id = id;
        select.required = true;
        select.add(new Option(t("Pilih organisasi"), ""));
        for (const [code, organization] of Object.entries(organizationOptions)) {
          select.add(new Option(organization, code));
        }
        select.value = data.organizationId || "";
        select.addEventListener("change", () => {
          const previousOwnUnit = resolveOwnUnitName(data);
          data.organizationId = select.value;
          const nextOwnUnit = organizationOptions[select.value] || "";
          if (form.querySelector("[data-unit-fields]")) {
            updateDraftUnitSettings(form);
          }
          const currentRelated = (data.related || "").trim();
          const shouldFollowUnit = !currentRelated
            || (previousOwnUnit && currentRelated === previousOwnUnit)
            || (defaultRelatedUnit && currentRelated === defaultRelatedUnit);
          if (nextOwnUnit && shouldFollowUnit) {
            data.related = nextOwnUnit;
            setRelatedSelection?.setFallback?.(nextOwnUnit);
            setRelatedSelection?.([nextOwnUnit]);
          } else if (nextOwnUnit) {
            setRelatedSelection?.setFallback?.(nextOwnUnit);
            const relatedSelect = get("related");
            if (relatedSelect) relatedUnits?.addOptions(relatedSelect, [nextOwnUnit]);
          }
          changed("unit", nextOwnUnit, select);
        });
        wrap.append(label, select);
        grid.append(wrap);
        continue;
      }

      if (id === "number" && pageMode === "draft") {
        const number = document.createElement("input");
        number.id = id;
        number.className = "form-control";
        number.readOnly = true;
        number.value = data.number || t(canSaveLocalDraft ? "Dibuat otomatis saat penetapan" : "Dibuat otomatis saat pengajuan");
        wrap.append(label, number);
        grid.append(wrap);
        continue;
      }

      const el = document.createElement(type === "textarea" ? "textarea" : "input");
      el.className = "form-control";
      if (el.tagName === "INPUT") el.type = type;
      else el.rows = step === 1 ? 3 : 2;
      el.id = id;
      el.name = id;
      el.required = required;
      el.readOnly = id === "number" && (revisionDraft || pageMode === "needs_revision");
      el.maxLength = max || 30000;
      el.value = data[id] || "";
      el.addEventListener("input", () => changed(id, el.value, el));

      wrap.append(label, el);
      grid.append(wrap);
    }

    const unitTemplate = i === 0 && pageMode === "draft" && get("draftUnitSettings");
    if (unitTemplate) {
      const settings = unitTemplate.content.firstElementChild.cloneNode(true);
      grid.append(settings);
      window.SopUnitAccess.restore(form, data.unitSettings, data.organizationId);
      settings.addEventListener("change", () => {
        const relatedChanged = updateDraftUnitSettings(form);
        persistActiveEdit();
        if (relatedChanged) refreshPreview();
      });
    }

    root.querySelectorAll("[data-step]").forEach((b) => {
      const active = Number(b.dataset.step) === i;
      b.classList.toggle("active", active);
      if (active) b.setAttribute("aria-current", "step");
      else b.removeAttribute("aria-current");
    });

    const stepLabel = get("stepLabel");
    if (stepLabel) stepLabel.textContent = t("Bagian :step dari :total", { step: i + 1, total: sections.length });

    const prevBtn = get("prevStep");
    if (prevBtn) prevBtn.hidden = i === 0;

    const nextBtn = get("next");
    if (nextBtn) {
      nextBtn.textContent = t(i === 0 ? "Lanjut ke Isi SOP" : "Simpan Draf");
      if (pageMode === "draft" || pageMode === "needs_revision" || revisionDraft) {
        nextBtn.hidden = i !== 0 && !canSaveLocalDraft;
        const submitBtn = get("submitSopBtn");
        if (submitBtn) submitBtn.hidden = i === 0;
      }
    }

    if (focus) {
      form.querySelector("input, textarea")?.focus();
    }
  }

  function valid() {
    for (const [i, s] of sections.entries()) {
      for (const [id, name, , required] of s.fields) {
        if (id === "number" && (pageMode === "draft" || revisionDraft)) continue;
        const organizationField = id === "unit" && pageMode === "draft" && Object.keys(organizationOptions).length > 0;
        const val = organizationField ? data.organizationId || "" : id === "procedure" ? procedureText(data.procedure) : data[id] || "";
        if (required && !val.trim()) {
          switchStep(i);
          const el = get(id);
          if (!el) return false;
          el.setAttribute("aria-invalid", "true");
          if (id === "procedure") {
            el.closest(".richtext")?.classList.add("is-invalid");
          } else {
            el.classList.add("is-invalid");
          }
          const msg = document.createElement("div");
          msg.className = "invalid-feedback d-block";
          msg.id = id + "-error";
          msg.textContent = t(":field wajib diisi.", { field: t(organizationField ? "Organisasi" : name) });
          el.closest(".sop-field")?.append(msg);
          el.setAttribute("aria-describedby", msg.id);
          el.focus();
          return false;
        }
      }
    }
    return true;
  }

  function loadRecordIntoWorkspace(record, focus = false) {
    if (pageMode === "draft") showDraftEditor("Edit draf SOP", record.id);
    activeRecordId = record.id;
    data = structuredClone(record.data);
    if (pageMode === "draft") {
      const invited = invitedUnitNames(data.unitSettings);
      if (invited.size && relatedUnits.fromText(data.related).every(unit => unit === relatedUnits.defaultValue)) {
        data.related = [...invited].join("\n");
      }
    }
    data.organization = ORG_NAME;
    data.revision = normalizeRevision(data.revision);
    pageIndex = 0;
    if (quillInstance) {
      quillInstance.setContents(data.procedure, "silent");
    }
    if (get("fields")) {
      switchStep(0, focus);
    }
    updateActiveDocBadge();
    refreshPreview();
  }

  function isRevisionSource(record) {
    return record?.status === sopStatus.needs_revision
      || (record?.status === sopStatus.superseded && record.revisionNote && findRecord(record.childDraftId)?.status === sopStatus.draft);
  }

  function listedDrafts() {
    return recordsByStatus(sopStatus.draft).filter(item => !isRevisionSource(findRecord(item.parentId)));
  }

  function renderDraftList() {
    const list = get("draftList");
    if (!list) return;

    const drafts = listedDrafts().sort((a, b) => b.updatedAt.localeCompare(a.updatedAt));
    const filtered = drafts.filter(({ data: item }) =>
      [item.title, item.number, item.unit, "revisi " + item.revision, "rev " + item.revision]
        .join(" ").toLowerCase().includes(searchQuery)
    );
    get("draftSearch").hidden = drafts.length < 2 && !searchQuery;
    const empty = get("draftEmpty");
    empty.hidden = filtered.length > 0;
    empty.textContent = t(searchQuery
      ? "Tidak ada draf yang cocok dengan pencarian."
      : "Belum ada draf tersimpan. Pilih Buat draf SOP untuk mulai.");

    list.replaceChildren(...filtered.map(draftListItem));
  }

  function draftListItem(item) {
    const row = document.createElement("li");
    row.className = "list-group-item d-flex flex-wrap align-items-center gap-3";
    const name = document.createElement("div");
    name.className = "sop-document-name";
    name.append(documentTitle(item.data, item.data.unit));
    if (accountDraftsUrl) name.append(statusBadge(item.backup?.account ? "Akun" : "Browser", "neutral"));

    const updated = document.createElement("time");
    updated.className = "small text-muted";
    updated.dateTime = item.updatedAt;
    updated.textContent = formatTimestamp(item.updatedAt);
    updated.setAttribute("aria-label", t("Diperbarui :date", { date: updated.textContent }));

    const title = item.data.title.trim() || t("Draf tanpa judul");
    const open = makeButton("Buka draf", () => loadRecordIntoWorkspace(item, true), "default", "pencil");
    open.setAttribute("aria-label", t("Buka draf :title, revisi :revision", { title, revision: normalizeRevision(item.data.revision) }));
    const actions = document.createElement("div");
    actions.className = "btn-list";
    const remove = makeButton("Hapus draf", () => deleteLocalDraft(item), "danger", "trash");
    remove.setAttribute("aria-label", t("Hapus draf :title", { title }));
    actions.append(open, remove);
    if (accountDraftsUrl && !item.backup?.account) {
      const move = makeButton("Simpan ke akun", event => moveDraftToAccount(item, event.currentTarget), "default", "device-floppy");
      actions.append(move);
    }
    row.append(actions, name, updated);
    return row;
  }

  async function deleteLocalDraft(draft) {
    const confirmed = await window.appConfirm({
      title: t("Hapus draf ini?"),
      detail: t(draft.backup?.account ? "Draf “:title” akan dihapus dari akun Anda." : "Draf “:title” akan dihapus dari browser ini.", { title: draft.data.title.trim() || t("Draf tanpa judul") }),
      label: t("Hapus"),
      variant: "danger"
    });
    if (!confirmed || pageSignal?.aborted) return;

    const current = listedDrafts().find(item => item.id === draft.id);
    if (!current || current.updatedAt !== draft.updatedAt) {
      notify("Draf sudah berubah. Periksa daftar draf lalu coba lagi.");
      return;
    }

    const remaining = records.filter(item => item.id !== draft.id);
    if (draft.backup?.account) {
      try {
        await sendAccountDraft(draft.id, "DELETE", { version: draft.backup.version });
      } catch (error) {
        notify(error.message);
        return;
      }
      if (pageSignal?.aborted) return;
    } else if (!saveRecords(remaining)) {
      notify("Draf gagal dihapus. Muat ulang halaman lalu coba lagi.");
      return;
    }

    records = records.filter(item => item.id !== draft.id);
    renderDraftList();
    get("draftListHeading").focus();
  }

  async function moveDraftToAccount(draft, button) {
    const confirmed = await window.appConfirm({
      title: t("Simpan draf ke akun Anda?"),
      detail: t("Draf dari browser ini akan tersedia pada perangkat lain setelah disimpan ke akun Anda."),
      label: t("Simpan ke akun")
    });
    if (!confirmed || pageSignal?.aborted) return;
    const current = findRecord(draft.id);
    if (!current || current.updatedAt !== draft.updatedAt || current.backup?.account) return;
    const controls = [...button.parentElement.querySelectorAll('button')];
    controls.forEach(control => { control.disabled = true; });
    button.classList.add("btn-loading");
    try {
      const saved = await sendAccountDraft(draft.id, "PUT", { version: 0, data: draft.data });
      if (pageSignal?.aborted) return;
      const accountDraft = { ...draft, backup: { account: true, version: saved.version } };
      const next = [accountDraft, ...records.filter(item => item.id !== draft.id)];
      if (!saveRecords(next)) throw new Error(t("Draf tersimpan di akun. Muat ulang untuk memperbarui daftar."));
      records = next;
      renderDraftList();
      notify("Draf SOP tersimpan di akun.", true);
    } catch (error) {
      notify(error.message);
    } finally {
      controls.forEach(control => { control.disabled = false; });
      button.classList.remove("btn-loading");
    }
  }

  function makeButton(label, handler, variant = "default", iconName = null) {
    label = t(label);
    const template = get("sop-button-" + variant);
    const button = template.content.firstElementChild.cloneNode(true);
    if (iconName) {
      const icon = get("sop-action-" + iconName).content.firstElementChild.cloneNode(true);
      button.classList.add("btn-icon");
      button.title = label;
      button.setAttribute("aria-label", label);
      button.append(icon);
    } else {
      button.textContent = label;
    }
    button.addEventListener("click", handler);
    return button;
  }

  function documentTitle(documentData, extra = "") {
    const name = document.createElement("div");
    const title = document.createElement("strong");
    title.className = "text-body app-truncated-text";
    title.dataset.truncatedText = "";
    title.textContent = documentData.title.trim() || t("Draf tanpa judul");
    const meta = document.createElement("div");
    meta.className = "small text-muted";
    meta.textContent = [documentData.number.trim(), t("Revisi :revision", { revision: normalizeRevision(documentData.revision) }), extra.trim()]
      .filter(Boolean).join(" · ");
    name.append(title, meta);
    return name;
  }

  function tableCell(content, className = "") {
    const cell = document.createElement("td");
    if (className) cell.className = className;
    if (typeof content === "string") cell.textContent = content;
    else cell.append(content);
    return cell;
  }

  function statusBadge(label, tone = "neutral") {
    const badge = document.createElement("span");
    badge.className = "badge app-status-badge";
    badge.dataset.statusTone = tone;
    badge.textContent = t(label);
    return badge;
  }

  function setDraftUrl(id) {
    const url = new URL(window.location.href);
    if (id) url.searchParams.set("edit", id);
    else url.searchParams.delete("edit");
    if (url.href !== window.location.href) history.replaceState(history.state, "", url);
  }

  function showDraftEditor(heading, id) {
    hasUnsavedDraftChanges = false;
    hasDraftConflict = false;
    get("draftListTitle").hidden = true;
    get("newDraftBtn").hidden = true;
    get("draftListView").hidden = true;
    get("draftSubmitted").hidden = true;
    get("draftEditorView").hidden = false;
    get("draftEditorHeading").hidden = false;
    get("draftEditorHeading").textContent = t(heading);
    get("save").textContent = t(id ? (findRecord(id)?.backup?.account ? "Tersimpan di akun" : "Tersimpan di browser") : (accountDraftsUrl ? "Perubahan disimpan otomatis ke akun" : "Perubahan disimpan otomatis di browser"));
    get("save").classList.remove("text-danger");
    setDraftUrl(id);
  }

  function showDraftList(focusTarget = "draftListHeading") {
    clearTimeout(timer);
    clearTimeout(accountSaveTimer);
    pendingAccountDraft = null;
    activeRecordId = null;
    hasUnsavedDraftChanges = false;
    hasDraftConflict = false;
    get("draftEditorHeading").hidden = true;
    get("draftEditorView").hidden = true;
    get("draftListTitle").hidden = false;
    get("newDraftBtn").hidden = false;
    get("draftListView").hidden = false;
    setDraftUrl(null);
    renderDraftList();
    get(focusTarget).focus();
  }

  function startFreshDraft() {
    showDraftEditor("Buat draf SOP");
    activeRecordId = null;
    data = blankData("1");
    pageIndex = 0;
    switchStep(0, true);
    if (!persistActiveEdit()) {
      notify("Draf belum tersimpan di browser. Coba lagi.");
    }
    refreshPreview();
  }

  async function submitCurrentSop() {
    trimEditorFields();
    if (!valid()) return;
    if (pageMode === "needs_revision") return submitRevision();
    if (hasDraftConflict) {
      notify("Draf berubah di tab lain. Buka versi terbaru sebelum mengajukan.");
      return;
    }

    if (!persistActiveEdit() || (findRecord(activeRecordId)?.backup?.account && !await flushAccountDraft())) {
      notify("Draf gagal disimpan. Coba lagi.");
      return;
    }
    prepareSubmission();
    get("submissionDialog").showModal();
  }

  let prepareSubmission = () => {};
  const submissionForm = get("submissionForm");
  if (submissionForm) {
    const dialog = get("submissionDialog");
    const error = get("submissionError");
    const submit = submissionForm.querySelector('[type="submit"]');
    const cancel = get("cancelSubmission");
    const approverFields = [...submissionForm.querySelectorAll("[data-submission-approver]")];
    const jquery = window.jQuery;
    const hasSelect2 = typeof jquery?.fn.select2 === "function";
    const autoBox = get("submissionAutoBox");
    const autoBadge = get("submissionAutoBadge");
    const autoApplyBtn = get("submissionApplyAuto");
    const autoLoading = get("submissionAutoLoading");
    const autoSummary = get("submissionAutoSummary");
    const autoNote = get("submissionAutoNote");
    let approverDraftId;
    let approverOrgKey = null;
    let currentAutoRoute = null;
    let applyingAuto = false;
    let manuallyEditedApprovers = false;
    let autoRouteRequestId = 0;

    const applyIdsToSelect = (select, ids) => {
      const options = new Map([...select.options].map(option => [option.value, option]));
      for (const option of options.values()) option.selected = false;
      for (const id of ids.filter(id => options.has(id)).slice(0, Number(select.dataset.limit))) {
        const option = options.get(id);
        option.selected = true;
        select.append(option);
      }
      if (hasSelect2) jquery(select).trigger("change.select2");
    };

    const getSelectedIds = select => Array.from(select.selectedOptions, option => option.value);

    const sameIdOrder = (a, b) => a.length === b.length && a.every((id, idx) => id === b[idx]);

    const updateAutoModeBadge = () => {
      if (!autoApprovalUrl || !autoBox || !currentAutoRoute?.available) return;
      const revSelect = approverFields.find(s => s.name === "reviewers");
      const estSelect = approverFields.find(s => s.name === "establishers");
      const autoRev = (currentAutoRoute.reviewer_ids || []).slice(0, Number(revSelect?.dataset.limit || 10));
      const autoEst = (currentAutoRoute.establisher_ids || []).slice(0, Number(estSelect?.dataset.limit || 1));
      const matchesAuto = sameIdOrder(revSelect ? getSelectedIds(revSelect) : [], autoRev)
        && sameIdOrder(estSelect ? getSelectedIds(estSelect) : [], autoEst);

      if (autoBadge) {
        autoBadge.className = matchesAuto ? "badge bg-primary-lt text-primary" : "badge bg-warning-lt text-warning";
        autoBadge.textContent = t(matchesAuto ? "Otomatis (Default)" : "Diedit manual");
      }
      if (autoApplyBtn) {
        autoApplyBtn.hidden = matchesAuto || (autoRev.length === 0 && autoEst.length === 0);
      }
    };

    const applyAutoRouteSelection = routeData => {
      if (!routeData?.available) return;
      applyingAuto = true;
      for (const select of approverFields) {
        const ids = select.name === "reviewers"
          ? (routeData.reviewer_ids || [])
          : (routeData.establisher_ids || []);
        applyIdsToSelect(select, ids);
      }
      applyingAuto = false;
      updateAutoModeBadge();
    };

    const renderAutoRouteSummary = routeData => {
      if (!autoBox || !autoLoading || !autoSummary || !autoNote) return;
      autoLoading.hidden = true;
      autoSummary.replaceChildren();
      autoNote.hidden = true;
      autoNote.textContent = "";

      if (!routeData?.available) {
        autoSummary.hidden = true;
        if (autoBadge) {
          autoBadge.className = "badge bg-secondary-lt text-secondary";
          autoBadge.textContent = t("Manual");
        }
        if (autoApplyBtn) autoApplyBtn.hidden = true;
        autoNote.textContent = t("Rute otomatis belum tersedia saat ini. Pilih Reviewer dan Establisher secara manual.");
        autoNote.hidden = false;
        return;
      }

      autoSummary.hidden = false;
      if (routeData.branch_label) {
        const branchLine = document.createElement("div");
        branchLine.className = "text-secondary mb-1";
        branchLine.textContent = routeData.branch_label;
        autoSummary.append(branchLine);
      }

      const steps = Array.isArray(routeData.steps) ? routeData.steps : [];
      const skippedVacant = Array.isArray(routeData.skipped_vacant) ? routeData.skipped_vacant : [];
      if (steps.length > 0) {
        const list = document.createElement("div");
        list.className = "d-flex flex-wrap align-items-center gap-1";
        let revIndex = 0;
        steps.forEach((step, idx) => {
          if (idx > 0) {
            const arrow = document.createElement("span");
            arrow.className = "text-secondary";
            arrow.textContent = "→";
            list.append(arrow);
          }
          const isEstablisher = step.type === "establisher";
          if (!isEstablisher) revIndex++;
          const labelPrefix = isEstablisher ? t("Establisher") : t("Reviewer :num", { num: revIndex });
          const who = step.matched_user_name || step.holder_name || step.position_name;
          const chip = document.createElement("span");
          chip.className = step.matched_user_id
            ? (isEstablisher ? "badge bg-success-lt text-success" : "badge bg-primary-lt text-primary")
            : "badge bg-warning-lt text-warning";
          chip.textContent = `${labelPrefix}: ${who}`;
          chip.title = step.matched_user_id
            ? `${step.position_name} (${step.organization_name})`
            : step.vacant
              ? t(":pos sedang kosong (vacant)", { pos: step.position_name })
              : t(":pos belum terhubung ke akun lokal dengan izin yang sesuai", { pos: step.position_name });
          list.append(chip);
        });
        autoSummary.append(list);
      }

      if (skippedVacant.length > 0) {
        const skippedRow = document.createElement("div");
        skippedRow.className = "d-flex flex-wrap align-items-center gap-1 mt-2 text-secondary";
        const prefix = document.createElement("span");
        prefix.textContent = t("Dilewati (vacant):");
        skippedRow.append(prefix);
        skippedVacant.forEach(item => {
          const badge = document.createElement("span");
          badge.className = "badge bg-secondary-lt text-secondary";
          badge.textContent = item.organization_name
            ? `${item.position_name} (${item.organization_name})`
            : item.position_name;
          skippedRow.append(badge);
        });
        autoSummary.append(skippedRow);
      }

      const unmatchedCount = steps.filter(s => !s.matched_user_id && !s.vacant).length;
      if ((routeData.reviewer_ids || []).length === 0 && skippedVacant.length > 0) {
        autoNote.textContent = t("Seluruh jabatan atasan pada jalur otomatis sedang kosong (vacant). Pilih minimal satu Reviewer secara manual.");
        autoNote.hidden = false;
      } else if (steps.some(s => s.type === "establisher" && s.vacant)) {
        autoNote.textContent = t("Jabatan Establisher pada jalur otomatis sedang kosong (vacant). Pilih Establisher secara manual.");
        autoNote.hidden = false;
      } else if (unmatchedCount > 0) {
        autoNote.textContent = t(":count posisi pada jalur otomatis belum memiliki akun lokal aktif yang cocok. Lengkapi pilihan secara manual bila diperlukan.", { count: unmatchedCount });
        autoNote.hidden = false;
      } else if (skippedVacant.length > 0) {
        autoNote.textContent = t("Unit dengan jabatan kosong (vacant) dilewati otomatis. Anda dapat menambah atau mengubah Reviewer secara manual di bawah.");
        autoNote.hidden = false;
      } else {
        autoNote.textContent = t("Rute terisi otomatis dari struktur organisasi. Anda dapat menambah, menghapus, atau mengubah urutan Reviewer secara manual.");
        autoNote.hidden = false;
      }
    };

    if (autoApplyBtn) {
      autoApplyBtn.addEventListener("click", () => {
        if (currentAutoRoute?.available) {
          manuallyEditedApprovers = false;
          applyAutoRouteSelection(currentAutoRoute);
        }
      });
    }

    if (hasSelect2) {
      for (const select of approverFields) {
        const widget = jquery(select).select2({
          width: "100%",
          dropdownParent: select.parentElement,
          maximumSelectionLength: Number(select.dataset.limit),
          language: window.__locale
        });
        widget.next(".select2").find(".select2-search__field")
          .attr("aria-label", select.dataset.submissionApprover)
          .attr("aria-describedby", select.getAttribute("aria-describedby"));
        widget.on("select2:select", event => {
          const option = event.params.data.element;
          if (option) {
            // FormData takes selected options in document order.
            select.append(option);
            widget.trigger("change.select2");
          }
          if (!applyingAuto) {
            manuallyEditedApprovers = true;
            updateAutoModeBadge();
          }
        });
        widget.on("select2:unselect", () => {
          if (!applyingAuto) {
            manuallyEditedApprovers = true;
            updateAutoModeBadge();
          }
        });
        pageSignal?.addEventListener("abort", () => widget.off("select2:select select2:unselect").select2("destroy"), { once: true });
      }
      submissionForm.addEventListener("invalid", event => {
        const select = event.target;
        if (!approverFields.includes(select)) return;
        event.preventDefault();
        if (submissionForm.querySelector(":invalid") !== select) return;
        error.textContent = t("Pilih minimal satu :role.", { role: select.dataset.submissionApprover });
        error.hidden = false;
        jquery(select).select2("open");
      }, true);
    } else {
      for (const select of approverFields) {
        select.addEventListener("change", () => {
          if (!applyingAuto) {
            manuallyEditedApprovers = true;
            updateAutoModeBadge();
          }
        });
      }
    }

    prepareSubmission = async () => {
      window.SopUnitAccess.restore(submissionForm, data.unitSettings, data.organizationId);
      const nextOrgKey = String(data.organizationId || "").trim();
      const contextChanged = approverDraftId !== activeRecordId || approverOrgKey !== nextOrgKey;
      if (contextChanged) {
        manuallyEditedApprovers = false;
      }
      approverDraftId = activeRecordId;
      approverOrgKey = nextOrgKey;
      error.hidden = true;

      if (!autoApprovalUrl) {
        if (!contextChanged) return;
        for (const select of approverFields) {
          const key = select.name === "reviewers" ? "defaultReviewers" : "defaultEstablishers";
          const defaults = JSON.parse(root.dataset[key] || "[]");
          applyIdsToSelect(select, defaults);
        }
        return;
      }

      const requestId = ++autoRouteRequestId;
      if (autoBox) autoBox.hidden = false;
      if (autoLoading) autoLoading.hidden = false;
      if (autoSummary) autoSummary.hidden = true;
      if (autoNote) autoNote.hidden = true;
      if (autoApplyBtn) autoApplyBtn.hidden = true;

      const routeData = await fetchAutoRoute(nextOrgKey);
      if (pageSignal?.aborted || requestId !== autoRouteRequestId || approverDraftId !== activeRecordId || approverOrgKey !== nextOrgKey) return;

      currentAutoRoute = routeData;
      renderAutoRouteSummary(routeData);
      if (routeData?.available) {
        if (contextChanged || !manuallyEditedApprovers) {
          applyAutoRouteSelection(routeData);
        } else {
          updateAutoModeBadge();
        }
      }
    };

    submissionForm.addEventListener("change", event => {
      if (!event.target.matches("[data-private-visibility]") && !event.target.closest("[data-unit-fields]")) return;
      const relatedChanged = updateDraftUnitSettings(submissionForm);
      persistActiveEdit();
      if (relatedChanged) refreshPreview();
    });

    cancel.onclick = () => dialog.close();
    const closeButton = dialog.querySelector("[data-submission-close]");
    if (closeButton) {
      closeButton.onclick = () => {
        if (!submit.disabled) dialog.close();
      };
    }
    dialog.addEventListener("cancel", event => {
      if (submit.disabled) event.preventDefault();
    });

    submissionForm.onsubmit = async event => {
      event.preventDefault();
      if (submit.disabled || !activeRecordId || hasDraftConflict) return;
      const form = new FormData(submissionForm);
      const invalidApprover = approverFields.find(select => {
        const ids = form.getAll(select.name);
        return (select.required && ids.length === 0) || ids.length > Number(select.dataset.limit) || new Set(ids).size !== ids.length;
      });
      if (invalidApprover) {
        error.textContent = t(invalidApprover.required
          ? "Pilih 1–:limit akun berbeda untuk :role."
          : "Pilih maksimal :limit akun berbeda untuk :role.", {
          limit: invalidApprover.dataset.limit, role: invalidApprover.dataset.submissionApprover
        });
        error.hidden = false;
        return;
      }
      const draftId = activeRecordId;
      const document = Object.fromEntries(
        ["title", "unit", "definition", "purpose", "policy", "procedure", "related"]
          .map(field => [field, data[field]])
      );
      const payload = {
        draft_key: draftId,
        document: JSON.stringify(document),
        visibility: form.get("visibility"),
        organization_id: data.organizationId || null,
        reviewers: form.getAll("reviewers"),
        establishers: form.getAll("establishers")
      };
      if (form.has("private_unit_ids_present")) payload.private_unit_ids = form.getAll("private_unit_ids[]");
      if (data.reviewDate) payload.review_date = data.reviewDate;
      if (form.has("invited_unit_ids_present")) payload.invited_unit_ids = form.getAll("invited_unit_ids[]");
      const unitFields = submissionForm.querySelector("[data-unit-fields]");
      const privateVisibility = submissionForm.querySelector("[data-private-visibility]");
      error.hidden = true;
      submit.disabled = cancel.disabled = true;
      submit.classList.add("btn-loading");
      unitFields.inert = privateVisibility.disabled = true;
      approverFields.forEach(select => { select.disabled = true; });
      try {
        if (findRecord(draftId)?.backup?.account) {
          if (!await flushAccountDraft()) throw new Error(t("Draf gagal disimpan. Coba lagi."));
          payload.backup_version = findRecord(draftId).backup.version;
        }
        const response = await fetch(submissionForm.action, {
          method: "POST",
          headers: { "Accept": "application/json", "Content-Type": "application/json", "X-CSRF-TOKEN": form.get("_token") },
          body: JSON.stringify(payload)
        });
        const result = await response.json();
        if (!response.ok || !result?.sop_id) {
          throw new Error(Object.values(result?.errors || {}).flat().join(" ") || result?.message || t("Pengajuan gagal disimpan."));
        }
        const next = records.filter(item => item.id !== draftId);
        saveRecords(next);
        records = next;
        if (pageSignal?.aborted) return;
        dialog.close();
        submissionForm.reset();
        approverDraftId = undefined;
        approverOrgKey = null;
        currentAutoRoute = null;
        manuallyEditedApprovers = false;
        get("draftSearchInput").value = searchQuery = "";
        const label = result.number ? "SOP " + result.number : "SOP";
        get("draftSubmittedMessage").textContent = t(result.awaiting_reviewer
          ? ":document masuk ke Dalam Pengajuan dan menunggu penugasan Reviewer."
          : ":document berhasil diajukan untuk diperiksa.", { document: label });
        get("draftSubmitted").hidden = false;
        showDraftList("draftSubmitted");
        notify(":document berhasil diajukan.", true, { document: label });
      } catch (failure) {
        error.textContent = failure.message;
        error.hidden = false;
      } finally {
        unitFields.inert = privateVisibility.disabled = false;
        approverFields.forEach(select => { select.disabled = false; });
        submit.disabled = cancel.disabled = false;
        submit.classList.remove("btn-loading");
      }
    };
  }

  function assignedReviewers(record) {
    if (record.reviewers?.length) return record.reviewers;
    const stages = [...reviewStages];
    const legacyReviewer = returnedReviewNote(record)?.reviewer;
    if (legacyReviewer && !stages.includes(legacyReviewer)) {
      const decided = (record.decisions || []).filter(decision => decision && stages.includes(decision.role)).length;
      stages[Math.min(decided, stages.length - 1)] = legacyReviewer;
    }
    return stages.map(role => ({ id: role, name: role, role }));
  }

  function returnedReviewNote(record) {
    return [sopStatus.needs_revision, sopStatus.rejected, sopStatus.superseded].includes(record.status) ? record.revisionNote : null;
  }

  function reviewDecision(record, reviewer) {
    const decision = (record.decisions || []).find(item => item &&
      (item.reviewerId ? item.reviewerId === reviewer.id : item.role && [reviewer.role, reviewer.name].includes(item.role))
    );
    if (decision) {
      return { status: decision.status, note: decision.note };
    }
    const note = returnedReviewNote(record);
    if (note && [reviewer.name, reviewer.role].includes(note.reviewer)) {
      return { status: record.status === sopStatus.rejected ? reviewStatus.Rejected : reviewStatus.Revision, note: note.note };
    }
    return { status: reviewStatus.Pending };
  }

  function decisionReviewer(record) {
    const reviewers = assignedReviewers(record);
    const reviewer = record.status === sopStatus.in_review
      ? reviewers.find(item => reviewDecision(record, item).status === reviewStatus.Pending) : null;
    return reviewer && (!reviewer.userId || reviewer.userId === root.dataset.reviewUser) ? reviewer : null;
  }

  function reviewerDisplayName(reviewer) {
    if (!reviewer.userId && reviewer.id === reviewer.role && reviewer.name === reviewer.role) {
      return t("Nama belum tersedia");
    }
    return reviewer.name;
  }

  function reviewChecklist(record) {
    const list = document.createElement("ul");
    list.className = "sop-review-checklist list-unstyled mb-0 small";
    const icons = get("reviewStatusIcons").content;
    for (const reviewer of assignedReviewers(record)) {
      const { status, note } = reviewDecision(record, reviewer);
      const item = document.createElement("li");
      const line = document.createElement("div");
      line.className = "d-flex flex-wrap align-items-center gap-2";
      const stateLabel = status === reviewStatus.Pending && record.status !== sopStatus.in_review
        ? "Belum diperiksa" : reviewLabels[status] ?? t("Status :status", { status });
      const tone = {
        [reviewStatus.Approved]: "success",
        [reviewStatus.Revision]: "warning",
        [reviewStatus.Rejected]: "danger"
      }[status];
      const box = statusBadge(stateLabel, tone);
      box.classList.add("sop-review-status");
      box.dataset.decision = status;
      const glyph = icons.querySelector('[data-status="' + status + '"]');
      if (glyph) box.prepend(glyph.cloneNode(true));
      const label = document.createElement("span");
      const name = reviewerDisplayName(reviewer);
      label.textContent = reviewer.role && reviewer.role !== name ? name + " · " + reviewer.role : name;
      line.append(box, label);
      item.append(line);
      if (note && (status === reviewStatus.Revision || status === reviewStatus.Rejected)) {
        const reason = document.createElement("p");
        reason.className = "sop-note text-muted mb-0 ps-4";
        reason.textContent = note;
        item.append(reason);
      }
      list.append(item);
    }
    return list;
  }

  function submittedRecords() {
    return records.filter(item => [sopStatus.in_review, sopStatus.approved, sopStatus.signed, sopStatus.needs_revision, sopStatus.rejected].includes(item.status)
      || (item.status === sopStatus.superseded && (item.submittedAt || item.revisionNote)));
  }

  function renderLocalSubmissions() {
    const rows = localPendingSubmissions().map(record => {
      const row = document.createElement("li");
      row.className = "list-group-item d-flex flex-wrap align-items-center gap-3";
      const preview = makeButton("Pratinjau PDF", () => openPdfModalForData(record.data));
      preview.classList.add("ms-auto");
      preview.setAttribute("aria-haspopup", "dialog");
      row.append(documentTitle(record.data, record.data.unit), preview);
      return row;
    });
    get("localSubmissionList").replaceChildren(...rows);
    localSubmissions.hidden = rows.length === 0;
  }

  function renderInReviewTable() {
    const tbody = get("reviewListBody");
    const list = submittedRecords();
    const filtered = list.filter(item =>
      [item.data.title, item.data.number, item.data.unit, ...assignedReviewers(item).flatMap(reviewer => [reviewerDisplayName(reviewer), reviewer.role])]
        .join(" ").toLowerCase().includes(searchQuery)
    );

    tbody.replaceChildren();
    if (!filtered.length) {
      appendEmptyRow(tbody, list.length ? "Tidak ada SOP yang cocok dengan pencarian." : "Belum ada SOP yang diajukan.");
      return;
    }

    for (const item of filtered) {
      const tr = document.createElement("tr");
      const actions = document.createElement("div");
      actions.className = "d-flex gap-2 flex-wrap";
      actions.append(makeButton("Pratinjau PDF", () => openPdfModalForData(item.data), "default", "file-type-pdf"));
      if (get("decisionDialog") && decisionReviewer(item)) {
        actions.append(makeButton("Beri keputusan",
          () => openReviewDecision(item), "primary", "shield-check"));
      }
      tr.append(
        tableCell(actions, "ps-3"),
        tableCell(documentTitle(item.data), "py-3"),
        tableCell(item.data.unit || "—", "small"),
        tableCell(reviewChecklist(item), "py-3"),
        tableCell(formatTimestamp(item.submittedAt || item.updatedAt), "small text-muted text-nowrap")
      );
      tbody.append(tr);
    }
  }

  function appendEmptyRow(tbody, message) {
    const row = document.createElement("tr");
    const empty = document.createElement("div");
    empty.className = "empty py-4";
    const description = document.createElement("p");
    description.className = "empty-subtitle text-secondary mb-0";
    description.textContent = t(message);
    empty.append(description);
    const cell = tableCell(empty, "p-0");
    cell.colSpan = 5;
    row.append(cell);
    tbody.append(row);
  }

  function renderNeedsRevisionTable() {
    const tbody = get("revisionListBody");
    const list = records.filter(isRevisionSource);
    const filtered = list.filter(item =>
      [item.data.title, item.data.number, item.data.unit, item.revisionNote?.note, item.revisionNote?.reviewer]
        .join(" ").toLowerCase().includes(searchQuery)
    );

    tbody.replaceChildren();
    if (!filtered.length) {
      appendEmptyRow(tbody, list.length ? "Tidak ada SOP yang cocok dengan pencarian." : "Tidak ada SOP yang perlu direvisi saat ini.");
      return;
    }

    for (const item of filtered) {
      const tr = document.createElement("tr");
      const notes = document.createElement("div");
      notes.className = "sop-note";
      notes.textContent = item.revisionNote?.note || "—";
      const reviewer = document.createElement("div");
      reviewer.className = "small text-muted mt-1";
      reviewer.textContent = item.revisionNote?.reviewer || t("Pemeriksa");
      notes.append(reviewer);
      const revise = makeButton(t("Isi revisi :revision", { revision: nextRevisionNumber(item.data.revision) }), () => openRevisionEditor(item), "primary", "file-pencil");
      tr.append(
        tableCell(revise, "ps-3"),
        tableCell(documentTitle(item.data), "py-3"),
        tableCell(item.data.unit || "—", "small"),
        tableCell(notes, "py-3"),
        tableCell(formatTimestamp(item.revisionNote?.returnedAt || item.updatedAt), "small text-muted text-nowrap")
      );
      tbody.append(tr);
    }
  }

  function openRevisionEditor(parent) {
    const child = findRecord(parent.childDraftId);
    const existing = child?.status === sopStatus.draft ? child : null;
    const revision = nextRevisionNumber(parent.data.revision);
    editingRevision = { parentId: parent.id, parentUpdatedAt: parent.updatedAt, draft: existing, dirty: false };
    get("revisionEditorTitle").textContent = t("Revisi :revision", { revision }) + " · " + parent.data.title;
    get("revisionEditorNote").textContent = parent.revisionNote?.note || t("Tidak ada catatan pemeriksa.");
    get("revisionEditorReviewer").textContent = parent.revisionNote?.reviewer || "";
    get("save").textContent = "Perubahan disimpan saat revisi diajukan";
    get("save").classList.remove("text-danger");
    loadRecordIntoWorkspace({ id: existing?.id || null, data: { ...(existing?.data || parent.data), number: parent.data.number, revision } });
    get("revisionEditor").showModal();
    get("revisionEditorTitle").focus();
  }

  function submitRevision() {
    if (!editingRevision) return;
    const parent = findRecord(editingRevision.parentId);
    const draft = editingRevision.draft;
    const save = get("save");
    if (!isRevisionSource(parent) || parent.updatedAt !== editingRevision.parentUpdatedAt ||
        (draft && findRecord(draft.id)?.updatedAt !== draft.updatedAt)) {
      save.textContent = "Versi ini sudah berubah. Tutup formulir dan buka kembali.";
      save.classList.add("text-danger");
      save.setAttribute("tabindex", "-1");
      save.focus();
      return;
    }

    const now = new Date().toISOString();
    const revision = nextRevisionNumber(parent.data.revision);
    const child = {
      id: draft?.id || makeId(),
      status: sopStatus.in_review,
      parentId: parent.id,
      parentRevision: parent.data.revision,
      updatedAt: now,
      submittedAt: now,
      reviewers: assignedReviewers(parent),
      decisions: [],
      data: structuredClone({ ...data, number: parent.data.number, revision })
    };
    const previous = {
      ...parent,
      status: sopStatus.superseded,
      childDraftId: child.id,
      updatedAt: now,
      statusNote: "Digantikan dalam pengajuan oleh Revisi " + revision + "."
    };
    const next = [child, ...records.filter(item => item.id !== child.id).map(item => item.id === previous.id ? previous : item)];
    if (!saveRecords(next)) {
      save.textContent = "Revisi gagal disimpan. Periksa penyimpanan browser dan coba lagi.";
      save.classList.add("text-danger");
      save.setAttribute("tabindex", "-1");
      save.focus();
      return;
    }
    records = next;
    get("revisionEditor").close();
    renderNeedsRevisionTable();
    get("revisionSearchInput").focus();
    notify("Revisi " + revision + " berhasil diajukan.");
  }

  function openReviewDecision(record) {
    const reviewer = decisionReviewer(record);
    if (!reviewer) return;
    pendingReviewId = record.id;
    const context = [record.data.title, "Revisi " + record.data.revision, reviewer.name];
    get("decisionSummary").textContent = context.join(" · ");
    get("reviewNote").value = "";
    get("reviewNote").removeAttribute("aria-invalid");
    get("reviewNote").setAttribute("aria-describedby", "reviewNoteHint");
    get("reviewNoteError").hidden = true;
    get("reviewFeedback").hidden = true;
    get("decisionDialog").showModal();
  }

  function saveReviewDecision(result) {
    const record = findRecord(pendingReviewId);
    const reviewer = record && decisionReviewer(record);
    if (!reviewer) return;
    const noteInput = get("reviewNote");
    const note = noteInput.value.trim();
    if (result !== reviewStatus.Approved && !note) {
      noteInput.setAttribute("aria-invalid", "true");
      noteInput.setAttribute("aria-describedby", "reviewNoteHint reviewNoteError");
      get("reviewNoteError").hidden = false;
      noteInput.focus();
      return;
    }

    const now = new Date().toISOString();
    const reviewers = assignedReviewers(record);
    const decisions = record.decisions || [];
    const needsNote = result === reviewStatus.Revision || result === reviewStatus.Rejected;
    const status = result === reviewStatus.Revision ? sopStatus.needs_revision : result === reviewStatus.Rejected ? sopStatus.rejected
      : reviewers.every(item => item.id === reviewer.id || reviewDecision(record, item).status === reviewStatus.Approved) ? sopStatus.approved : sopStatus.in_review;
    const updated = {
      ...record,
      status,
      updatedAt: now,
      reviewers,
      decisions: [...decisions, { reviewerId: reviewer.id, role: reviewer.role, status: result, at: now, note }],
      revisionNote: needsNote ? { reviewer: reviewer.name, returnedAt: now, note } : null
    };
    const next = records.map(item => item.id === updated.id ? updated : item);
    if (!saveRecords(next)) {
      const feedback = get("reviewFeedback");
      feedback.hidden = false;
      feedback.textContent = "Keputusan gagal disimpan. Periksa penyimpanan browser dan coba lagi.";
      return;
    }
    records = next;
    get("decisionDialog").close();
    renderInReviewTable();
    get("reviewSearchInput").focus();
    notify("Keputusan pemeriksaan disimpan.");
  }

  function catalogAncestors(documentRecord) {
    const ancestors = [];
    const seen = new Set([documentRecord.id]);
    const examples = window.sopCatalog || [];
    let parentId = documentRecord.parentId;
    while (parentId && !seen.has(parentId)) {
      seen.add(parentId);
      const parent = findRecord(parentId) || examples.find(item => item.id === parentId);
      if (!parent) break;
      ancestors.push(parent);
      parentId = parent.parentId;
    }
    return ancestors;
  }

  function displayLineage(documentRecord) {
    const current = documentRecord.data || documentRecord;
    get("catalogLineageDocument").replaceChildren(documentTitle(current));
    const list = get("catalogAncestors");
    list.replaceChildren();
    for (const parent of catalogAncestors(documentRecord)) {
      const entry = document.createElement("li");
      entry.className = "mb-3";
      const status = libraryStatuses[parent.status] ?? recordStatusNames.get(parent.status) ?? parent.status;
      entry.append(documentTitle(parent.data || parent, t(status)));
      const note = parent.revisionNote?.note || parent.statusNote;
      if (note) {
        const text = document.createElement("p");
        text.className = "sop-note small text-muted mb-1";
        text.textContent = note;
        entry.append(text);
      }
      if (parent.data) {
        entry.append(makeButton("Pratinjau PDF", () => openPdfModalForData(parent.data)));
      } else if (parent.detailUrl) {
        const detail = document.createElement("a");
        detail.href = parent.detailUrl;
        detail.textContent = t("Detail versi");
        entry.append(detail);
      }
      list.append(entry);
    }
    if (!list.children.length) {
      const entry = document.createElement("li");
      entry.textContent = documentRecord.parentRevision
        ? t("Data Revisi :revision tidak tersedia.", { revision: documentRecord.parentRevision })
        : t("Data versi sebelumnya tidak tersedia.");
      list.append(entry);
    }
    get("catalogLineage").showModal();
  }

  function localLibraryRecords(active) {
    return records.filter(item => Object.hasOwn(libraryStatuses, item.status) && (item.status === sopStatus.signed) === active);
  }

  function renderCatalog() {
    const tbody = get("catalogRows");
    const empty = get("catalogEmpty");
    const active = root.dataset.libraryFilter !== "tidak-berlaku";
    const query = root.dataset.libraryQuery.toLowerCase();
    tbody.querySelectorAll("[data-local-version]").forEach(row => row.remove());

    for (const item of localLibraryRecords(active)) {
      const status = libraryStatuses[item.status];
      const itemData = item.data;
      if (![itemData.title, itemData.number, itemData.unit].join(" ").toLowerCase().includes(query)) continue;
      const row = document.createElement("tr");
      row.dataset.localVersion = item.id;
      const badge = statusBadge(status, active ? "success" : item.status === sopStatus.revoked ? "danger" : "neutral");
      row.append(
        tableCell(documentTitle(itemData), "py-3"),
        tableCell(itemData.unit || "—"),
        tableCell(formatTimestamp(item.effectiveAt)),
        tableCell(badge)
      );
      if (!active) {
        const note = [item.statusNote, item.revisionNote?.note].filter(Boolean).join("\n");
        row.append(tableCell(note || "—", "sop-note"));
      }
      const actions = document.createElement("div");
      actions.className = "d-flex flex-wrap gap-2";
      actions.append(makeButton("Pratinjau PDF", () => openPdfModalForData(itemData), "default", "file-type-pdf"));
      if (item.parentId) {
        actions.append(makeButton("Versi sebelumnya", () => displayLineage(item), "default", "history"));
      }
      row.prepend(tableCell(actions, "ps-3"));
      tbody.insertBefore(row, empty);
    }
    empty.hidden = tbody.rows.length > 1;
  }

  // --- EVENT BINDINGS ---
  root.querySelectorAll("[data-step]").forEach((b) => {
    b.onclick = () => switchStep(+b.dataset.step);
  });

  const prevStepBtn = get("prevStep");
  if (prevStepBtn) {
    prevStepBtn.onclick = () => {
      if (step > 0) switchStep(step - 1, true);
    };
  }

  const nextBtn = get("next");
  if (nextBtn) {
    nextBtn.onclick = async () => {
      if (step === 0) {
        switchStep(1, true);
      } else if (canSaveLocalDraft) {
        trimEditorFields();
        const accountDraft = findRecord(activeRecordId)?.backup?.account;
        if (persistActiveEdit() && (!accountDraft || await flushAccountDraft())) {
          showDraftList();
          notify(accountDraft ? "Draf SOP tersimpan di akun." : "Draf SOP tersimpan di browser.", true);
        }
      }
    };
  }

  const formEl = get("fields");
  if (formEl) formEl.onsubmit = (e) => e.preventDefault();

  root.querySelectorAll("[data-page]").forEach((b) => {
    b.onclick = () => {
      pageIndex += +b.dataset.page;
      displayPage();
      const tray = root.querySelector(".sop-tray");
      if (tray) tray.scrollTop = 0;
    };
  });

  const newDraftBtn = get("newDraftBtn");
  if (newDraftBtn) {
    newDraftBtn.onclick = () => {
      get("draftSearchInput").value = searchQuery = "";
      startFreshDraft();
    };
    get("backToDrafts").onclick = async () => {
      const accountDraft = findRecord(activeRecordId)?.backup?.account;
      if (hasUnsavedDraftChanges && (!persistActiveEdit() || (accountDraft && !await flushAccountDraft()))) {
        if (!window.confirm(t("Buang perubahan SOP yang belum disimpan?"))) return;
        if (accountDraft) {
          records = records.filter(record => record.id !== activeRecordId);
          showDraftList();
          await loadAccountDrafts();
          return;
        }
      }
      showDraftList();
    };
  }

  const submitSopBtn = get("submitSopBtn");
  if (submitSopBtn) submitSopBtn.onclick = submitCurrentSop;

  if (revisionDraft) {
    const stored = JSON.parse(root.dataset.revisionDocument) || {};
    data = sanitizeData({ ...stored, procedure: stored.procedure ?? { ops: stored.ops },
      title: root.dataset.title, number: root.dataset.number, revision: root.dataset.revision });
    switchStep(0);
    updateActiveDocBadge();
    refreshPreview();
    let lockVersion = Number(root.dataset.lockVersion);
    const editor = get("editorCard");
    const status = get("save");
    const error = get("revisionError");
    status.textContent = "Revisi tersimpan";

    async function sendRevision(url, method, changes = {}) {
      const response = await fetch(url, {
        method, headers: { Accept: "application/json", "Content-Type": "application/json", "X-CSRF-TOKEN": root.dataset.csrf },
        body: JSON.stringify({ lock_version: lockVersion, ...changes }), signal: pageSignal
      });
      const result = await response.json().catch(() => null);
      if (!response.ok || !Number.isInteger(result?.lock_version)) {
        const validation = Object.values(result?.errors || {}).flat().join(" ");
        throw new Error(validation || (response.status === 409 ? "Revisi sudah berubah. Salin perubahan Anda lalu muat ulang." :
          "Revisi gagal diproses. Periksa koneksi dan coba kembali."));
      }
      lockVersion = result.lock_version;
    }

    async function saveRevision(submit) {
      if (editor.inert) return;
      if (trimEditorFields()) hasUnsavedDraftChanges = true;
      if (submit && !valid()) return;
      editor.inert = true;
      const button = submit ? submitSopBtn : get("saveRevisionBtn");
      button.classList.add("btn-loading");
      editor.setAttribute("aria-busy", "true");
      error.hidden = true;
      try {
        if (hasUnsavedDraftChanges) {
          const { title, unit, definition, purpose, policy, procedure, related } = data;
          await sendRevision(root.dataset.saveUrl, "PATCH", {
            document: JSON.stringify({ title, unit, definition, purpose, policy, procedure, related })
          });
          hasUnsavedDraftChanges = false;
          status.textContent = "Revisi tersimpan";
        }
        if (submit) {
          await sendRevision(root.dataset.submitUrl, "POST");
          const url = new URL(root.dataset.submissionsUrl);
          url.searchParams.set("q", data.number || data.title);
          if (window.appNavigate) await window.appNavigate(url);
          else window.location.assign(url);
        }
      } catch (failure) {
        if (!pageSignal?.aborted) {
          error.textContent = failure.message;
          error.hidden = false;
          error.scrollIntoView({ block: "nearest" });
        }
      } finally {
        editor.inert = false;
        editor.removeAttribute("aria-busy");
        button.classList.remove("btn-loading");
      }
    }

    get("saveRevisionBtn").onclick = () => saveRevision(false);
    submitSopBtn.onclick = () => saveRevision(true);
  }

  const searchInput = get("draftSearchInput");
  if (searchInput) {
    searchInput.addEventListener("input", () => {
      searchQuery = searchInput.value.trim().toLowerCase();
      renderDraftList();
    });
  }

  const reviewSearchInput = get("reviewSearchInput");
  if (reviewSearchInput && pageMode === "in_review") {
    reviewSearchInput.addEventListener("input", () => {
      searchQuery = reviewSearchInput.value.trim().toLowerCase();
      renderInReviewTable();
    });
  }

  const revisionSearchInput = get("revisionSearchInput");
  if (revisionSearchInput) {
    revisionSearchInput.addEventListener("input", () => {
      searchQuery = revisionSearchInput.value.trim().toLowerCase();
      renderNeedsRevisionTable();
    });
  }

  const revisionEditor = get("revisionEditor");
  if (revisionEditor) {
    const canClose = () => !editingRevision?.dirty || window.confirm("Keluar tanpa menyimpan perubahan revisi?");
    get("closeRevisionEditor").onclick = () => { if (canClose()) revisionEditor.close(); };
    revisionEditor.addEventListener("cancel", event => { if (!canClose()) event.preventDefault(); });
    revisionEditor.addEventListener("close", () => {
      if (!revisionEditor.open) {
        editingRevision = null;
        clearTimeout(timer);
      }
    });
  }

  get("decisionDialog")?.querySelectorAll("[data-review-decision]").forEach(button => {
    button.onclick = () => saveReviewDecision(Number(button.dataset.reviewDecision));
  });

  get("decisionDialog")?.querySelector("#reviewNote").addEventListener("input", (event) => {
    event.currentTarget.removeAttribute("aria-invalid");
    event.currentTarget.setAttribute("aria-describedby", "reviewNoteHint");
    get("reviewNoteError").hidden = true;
  });

  root.querySelectorAll("[data-catalog-parent]").forEach(button => {
    button.onclick = () => {
      const item = window.sopCatalog?.find(document => document.id === button.dataset.catalogParent);
      if (item) displayLineage(item);
    };
  });

  async function fetchPreview(url) {
    const response = await fetch(url, {
      cache: "no-store",
      headers: { Accept: "application/json" },
      signal: pageSignal
    });
    if (!response.ok) throw new Error();
    return response.json();
  }

  function previewSnapshot(content, published) {
    const snapshot = sanitizeData(content);
    snapshot.approvals = content.approvals;
    if (published) {
      snapshot.published = true;
      snapshot.approvalDate = content.approvalDate;
      snapshot.approverName = content.approverName;
      snapshot.approverTitle = content.approverTitle;
    }
    return snapshot;
  }

  window.SopForm = Object.freeze({
    getDraft: () => structuredClone({ ...data, organization: ORG_NAME, revision: normalizeRevision(data.revision) }),
    async createPdf(customData = null) {
      const snapshot = customData
        ? structuredClone({ ...customData, organization: ORG_NAME, revision: normalizeRevision(customData.revision) })
        : this.getDraft();
      return generatePDF(createLayout(snapshot), snapshot);
    },
    async createPublishedPdf(url) {
      return this.createPdf(previewSnapshot(await fetchPreview(url), true));
    }
  });

  let previewUrl = null;
  let previewRequest = 0;

  pageSignal?.addEventListener("abort", () => {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    delete window.SopForm;
  }, { once: true });

  async function openPdfModalForData(targetData = null, approval = null) {
    const snapshot = targetData
      ? structuredClone({ ...targetData, organization: ORG_NAME, revision: normalizeRevision(targetData.revision) })
      : structuredClone({ ...data, organization: ORG_NAME, revision: normalizeRevision(data.revision) });
    modalPreviewData = snapshot;

    const request = ++previewRequest;
    const dialog = get("large");
    if (!dialog) return;
    const modalTitle = get("pdfModalTitle");
    if (modalTitle) {
      modalTitle.textContent = snapshot.title?.trim()
        ? t("Pratinjau PDF · :title (Rev :revision)", { title: snapshot.title.trim(), revision: snapshot.revision })
        : t("Pratinjau Dokumen PDF");
    }
    if (!dialog.open) dialog.showModal();
    get("pdfStatus").hidden = false;
    get("pdfStatus").textContent = t("Menyiapkan dokumen PDF…");
    try {
      const blob = await window.SopForm.createPdf(snapshot);
      if (pageSignal?.aborted || request !== previewRequest || !dialog.open) return;
      previewUrl = URL.createObjectURL(blob);
      const pageNum = targetData ? 1 : pageIndex + 1;
      const target = previewUrl + "#page=" + pageNum;
      const viewer = get("pdfViewer");
      viewer.src = target;
      get("pdfTab").href = target;
      get("pdfTab").hidden = viewer.hidden = false;
      get("pdfStatus").hidden = true;
      if (approval) window.SopPreviewApproval?.show(approval, snapshot);
    } catch {
      if (!pageSignal?.aborted && request === previewRequest) {
        get("pdfStatus").textContent = t("PDF gagal dibuat. Tutup pratinjau dan coba kembali.");
      }
    }
  }

  root.querySelectorAll("[data-review-form]").forEach(button => {
    button.onclick = async () => {
      const dialog = get(button.dataset.reviewModal);
      const body = dialog.querySelector("[data-review-body]");
      const error = dialog.querySelector("[data-review-error]");
      const close = dialog.querySelector(".sop-dialog-close");
      const loading = document.createElement("p");
      loading.setAttribute("role", "status");
      loading.textContent = "Memuat formulir...";
      error.hidden = true;
      relatedUnits.destroy(body);
      body.replaceChildren(loading);
      if (!dialog.open) dialog.showModal();

      try {
        const url = new URL(button.dataset.reviewForm, window.location.href);
        if (url.origin !== window.location.origin) throw new Error("Alamat formulir tidak valid.");
        const response = await fetch(url, { headers: { Accept: "application/json" }, redirect: "error", signal: pageSignal });
        if (!response.ok) throw new Error("Formulir tidak bisa dibuka. Muat ulang daftar untuk memeriksa giliran.");
        const values = await response.json();
        if (!dialog.open || !body.contains(loading)) return;
        const form = dialog.querySelector("template").content.firstElementChild.cloneNode(true);
        url.searchParams.delete("panel");
        form.setAttribute("action", url.href);
        form.elements.namedItem("_token").value = values.csrf_token;
        form.elements.namedItem("event_id").value = values.event_id;

        const visibility = form.elements.namedItem("visibility");
        if (visibility) {
          const current = values.visibility?.toLowerCase();
          const shared = visibility.querySelector('option[value="Shared"]');
          shared.disabled = current !== "shared";
          visibility.value = Array.from(visibility.options).find(option => option.value.toLowerCase() === current)?.value || "Private";
          for (const field of form.querySelectorAll('[name^="fields["]')) {
            const value = values.fields?.[field.name.slice(7, -1)];
            field.value = typeof value === "string" ? value : "";
          }

          const related = form.querySelector("[data-related-units]");
          const saved = values.fields?.related;
          const selected = relatedUnits.fromText(typeof saved === "string" ? saved : "");
          const choices = new Set([relatedUnits.defaultValue, ...values.related_unit_options, ...selected]);
          related.replaceChildren(...Array.from(choices, unit => new Option(unit, unit, false, selected.includes(unit))));
        }
        body.replaceChildren(form);
        relatedUnits.mount(body);
        form.querySelector('input:not([type="hidden"]), textarea')?.focus();
        const submit = form.querySelector('button[type="submit"]');
        form.onsubmit = async event => {
          event.preventDefault();
          if (submit.disabled || !dialog.open) return;
          const payload = new FormData(form);
          close.disabled = submit.disabled = true;
          form.setAttribute("aria-busy", "true");
          submit.classList.add("btn-loading");
          error.hidden = true;
          try {
            const response = await fetch(url, {
              method: "POST",
              headers: { Accept: "application/json" },
              body: payload
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result?.redirect) {
              const validation = Object.values(result?.errors || {}).flat().join(" ");
              const messages = {
                401: "Sesi masuk sudah berakhir. Masuk kembali untuk melanjutkan.",
                403: "Akun ini tidak memiliki giliran untuk menindaklanjuti SOP. Muat ulang daftar pengajuan.",
                404: "SOP sudah tidak tersedia di tahap ini. Muat ulang daftar pengajuan.",
                409: result?.message || "Status SOP sudah berubah. Buka kembali formulir sebelum menyimpan.",
                419: "Sesi formulir sudah berakhir. Muat ulang halaman dan coba kembali."
              };
              throw new Error(validation || messages[response.status] ||
                "Perubahan belum tersimpan (HTTP " + response.status + "). Coba kembali.");
            }
            const target = new URL(result.redirect, window.location.href);
            if (target.origin !== window.location.origin) throw new Error("Alamat tujuan tidak valid.");
            if (pageSignal?.aborted) return;
            if (window.appNavigate) await window.appNavigate(target);
            else window.location.assign(target.href);
          } catch (failure) {
            error.textContent = failure.message;
            error.hidden = false;
          } finally {
            close.disabled = submit.disabled = false;
            form.removeAttribute("aria-busy");
            submit.classList.remove("btn-loading");
          }
        };
        dialog.oncancel = event => {
          if (close.disabled) event.preventDefault();
        };
      } catch (failure) {
        if (dialog.open && body.contains(loading)) body.replaceChildren();
        error.textContent = failure.message;
        error.hidden = false;
      }
    };
  });

  function bindPreviews(scope) {
    scope.querySelectorAll("[data-submission-preview], [data-published-preview]").forEach(button => {
      button.onclick = async () => {
        button.disabled = true;
        try {
          const published = button.dataset.publishedPreview;
          const content = await fetchPreview(published || button.dataset.submissionPreview);
          const snapshot = previewSnapshot(content, Boolean(published));
          if (!pageSignal?.aborted && !get("large").open) await openPdfModalForData(snapshot, content.approval);
        } catch {
          notify("Pratinjau SOP gagal dibuka. Coba kembali.");
        } finally {
          button.disabled = false;
        }
      };
    });
  }
  bindPreviews(root);

  const processDetailDialog = get("sopProcessDetailDialog");
  if (processDetailDialog) {
    const detailBody = processDetailDialog.querySelector("[data-process-detail-body]");
    const detailError = processDetailDialog.querySelector("[data-process-detail-error]");
    const detailClose = processDetailDialog.querySelector(".sop-dialog-close");
    let detailRequest;

    if (detailClose) detailClose.onclick = () => processDetailDialog.close();
    processDetailDialog.onclose = () => {
      detailRequest?.abort();
      detailBody?.replaceChildren();
      if (detailError) detailError.hidden = true;
    };

    root.querySelectorAll("[data-sop-process-detail]").forEach(button => {
      button.onclick = async () => {
        detailRequest?.abort();
        detailRequest = new AbortController();
        const { signal } = detailRequest;
        if (detailError) detailError.hidden = true;
        const loading = document.createElement("p");
        loading.className = "mb-0 text-secondary";
        loading.setAttribute("role", "status");
        loading.textContent = t("Memuat detail proses SOP…");
        detailBody?.replaceChildren(loading);
        if (!processDetailDialog.open) processDetailDialog.showModal();
        try {
          const response = await fetch(button.dataset.sopProcessDetail, {
            signal,
            headers: { "X-Requested-With": "XMLHttpRequest", Accept: "text/html" },
          });
          if (!response.ok) throw new Error(t("Detail proses SOP gagal dimuat."));
          const html = await response.text();
          if (signal.aborted || !processDetailDialog.open) return;
          const doc = new DOMParser().parseFromString(html, "text/html");
          detailBody?.replaceChildren(...doc.body.childNodes);
          if (detailBody) {
            detailBody.querySelectorAll("[data-published-preview]").forEach(previewBtn => {
              previewBtn.onclick = async () => {
                previewBtn.disabled = true;
                if (detailError) detailError.hidden = true;
                const pdfDialog = get("large");
                const viewer = get("pdfViewer");
                const tab = get("pdfTab");
                const status = get("pdfStatus");
                const modalTitle = get("pdfModalTitle");
                if (pdfDialog) {
                  if (viewer) viewer.hidden = true;
                  if (tab) tab.hidden = true;
                  if (status) {
                    status.hidden = false;
                    status.textContent = t("Menyiapkan dokumen PDF…");
                  }
                  if (modalTitle) modalTitle.textContent = t("Pratinjau Dokumen PDF");
                  if (!pdfDialog.open) pdfDialog.showModal();
                }
                try {
                  const content = await fetchPreview(previewBtn.dataset.publishedPreview);
                  const snapshot = previewSnapshot(content, true);
                  if (!pageSignal?.aborted && (!pdfDialog || pdfDialog.open)) {
                    await openPdfModalForData(snapshot, content.approval);
                  }
                } catch {
                  if (pdfDialog && status) {
                    status.hidden = false;
                    status.textContent = t("Pratinjau SOP gagal dibuka. Coba kembali.");
                  } else if (detailError) {
                    detailError.textContent = t("Pratinjau SOP gagal dibuka. Coba kembali.");
                    detailError.hidden = false;
                  }
                } finally {
                  previewBtn.disabled = false;
                }
              };
            });
          }
        } catch (failure) {
          if (signal.aborted) return;
          if (detailBody?.contains(loading)) detailBody.replaceChildren();
          if (detailError) {
            detailError.textContent = failure.message || t("Detail proses SOP gagal dimuat.");
            detailError.hidden = false;
          }
        }
      };
    });
  }

  const establisherRevisionDialog = get("establisherRevisionDialog");
  if (establisherRevisionDialog) {
    const reviseForm = get("establisherRevisionForm");
    const reviseNote = get("establisherRevisionNote");
    const reviseSummary = establisherRevisionDialog.querySelector("[data-revise-summary]");
    const reviseSubmit = establisherRevisionDialog.querySelector("[data-revise-submit]");
    establisherRevisionDialog.querySelectorAll(".sop-dialog-close").forEach(btn => {
      btn.onclick = () => establisherRevisionDialog.close();
    });
    root.querySelectorAll("[data-establisher-revise]").forEach(button => {
      button.onclick = () => {
        if (!reviseForm) return;
        reviseForm.action = button.dataset.reviseAction || "";
        const title = button.dataset.reviseTitle || "";
        const current = button.dataset.reviseCurrent || "1";
        const next = button.dataset.reviseNext || "2";
        if (reviseSummary) {
          reviseSummary.textContent = t("Buat cabang revisi Versi :next dari Versi :current untuk SOP \":title\". Catatan revisi akan dikirim ke Drafter.", {
            next,
            current,
            title,
          });
        }
        if (reviseSubmit) {
          reviseSubmit.dataset.confirmTitle = t("Buat Revisi SOP (Versi :next)?", { next });
          reviseSubmit.dataset.confirmDetail = t("SOP ini akan dibuatkan cabang revisi Versi :next yang terhubung ke Versi :current dan dikirim ke Drafter beserta catatan revisi.", { next, current });
        }
        if (reviseNote) reviseNote.value = "";
        if (!establisherRevisionDialog.open) establisherRevisionDialog.showModal();
        reviseNote?.focus();
      };
    });
  }

  const expansion = get("reviewExpansion");
  if (expansion) {
    const body = expansion.querySelector("[data-review-expansion-body]");
    const title = get("reviewExpansionTitle");
    let activeTrigger;
    let workspaceRequest;

    function hasPendingAction() {
      return body.querySelector('[data-approval-submit]:disabled, [aria-busy="true"]:is(form, [data-partinjau-editor])');
    }

    function clearExpansion() {
      workspaceRequest?.abort();
      clearReviewWorkspace(body);
    }

    function closeExpansion({ restoreFocus = false } = {}) {
      expansion.hidden = true;
      activeTrigger?.setAttribute("aria-expanded", "false");
      if (restoreFocus) activeTrigger?.focus();
      activeTrigger = null;
      clearExpansion();
    }

    async function loadExpansion(source) {
      clearExpansion();
      workspaceRequest = new AbortController();
      const { signal } = workspaceRequest;
      const version = activeTrigger.dataset.reviewVersion;
      const loading = document.createElement("p");
      loading.className = "mb-0";
      loading.setAttribute("role", "status");
      loading.textContent = t("Memuat detail SOP…");
      body.replaceChildren(loading);

      try {
        const fragment = await fetchReviewWorkspace(source, version, signal);
        if (signal.aborted) return;
        mountReviewWorkspace(body, fragment);
        bindPreviews(body);
      } catch {
        if (signal.aborted) return;
        loading.setAttribute("role", "alert");
        loading.textContent = t("Data SOP gagal dimuat. Tutup baris dan coba lagi.");
        body.replaceChildren(loading);
      }
    }

    root.addEventListener("click", event => {
      const trigger = event.target.closest("[data-review-workspace]");
      if (!trigger || hasPendingAction()) return;
      if (trigger === activeTrigger) {
        closeExpansion({ restoreFocus: true });
        return;
      }
      activeTrigger?.setAttribute("aria-expanded", "false");
      activeTrigger = trigger;
      activeTrigger.setAttribute("aria-expanded", "true");
      trigger.closest("tr").after(expansion);
      expansion.hidden = false;
      title.textContent = trigger.textContent.trim();
      loadExpansion(trigger.dataset.reviewWorkspace);
      title.focus({ preventScroll: true });
      title.scrollIntoView({ block: "nearest" });
    });
    expansion.querySelector("[data-review-expansion-close]").addEventListener("click", () => {
      if (!hasPendingAction()) closeExpansion({ restoreFocus: true });
    });
    body.addEventListener("click", event => {
      const page = event.target.closest("[data-review-tracking-page]");
      if (!page) return;
      event.preventDefault();
      loadExpansion(page.href);
    });
    pageSignal?.addEventListener("abort", clearExpansion, { once: true });
    const requestedWorkspace = new URLSearchParams(window.location.search).get("workspace");
    if (requestedWorkspace) {
      const button = [...root.querySelectorAll("[data-review-workspace]")]
        .find(item => item.dataset.reviewVersion === requestedWorkspace);
      button?.click();
    }
  }

  const expandBtn = get("expand");
  if (expandBtn) expandBtn.onclick = () => openPdfModalForData(null);

  const largeDialog = get("large");
  if (largeDialog) {
    largeDialog.addEventListener("close", () => {
      if (pageSignal?.aborted || largeDialog.open) return;
      ++previewRequest;
      modalPreviewData = null;
      const viewer = get("pdfViewer");
      viewer.hidden = get("pdfTab").hidden = true;
      viewer.removeAttribute("src");
      get("pdfTab").removeAttribute("href");
      if (previewUrl) URL.revokeObjectURL(previewUrl);
      previewUrl = null;
    });
  }

  document.querySelectorAll(".sop-dialog-close").forEach((b) => {
    b.onclick = () => b.closest("dialog").close();
  });

  document.querySelectorAll(".sop-dialog").forEach((dialog) => {
    dialog.addEventListener("click", (e) => {
      if (e.target === dialog && dialog !== revisionEditor && !dialog.hasAttribute("data-confirmation-dialog") && !dialog.querySelector(".sop-dialog-close:disabled")) {
        const r = dialog.getBoundingClientRect();
        if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) {
          dialog.close();
        }
      }
    });
  });

  let busy = false;
  async function downloadPDF(snapshot) {
    if (busy) return;
    busy = true;
    try {
      const blob = await window.SopForm.createPdf(snapshot);
      if (pageSignal?.aborted) return;
      const link = document.createElement("a");
      const url = URL.createObjectURL(blob);
      const base = [snapshot.number || "SOP", snapshot.title || "Dokumen", "Rev " + snapshot.revision]
        .join(" - ")
        .replace(/[<>:"/\\|?*\x00-\x1F]/g, "-")
        .slice(0, 170);
      link.download = base + ".pdf";
      link.href = url;
      document.body.append(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 60000);
      notify("Dokumen PDF siap diunduh.");
    } catch (err) {
      console.error(err);
      notify("Unduhan gagal. Silakan coba kembali.");
    } finally {
      busy = false;
    }
  }

  const modalDownloadPdfBtn = get("modalDownloadPdfBtn");
  if (modalDownloadPdfBtn) {
    modalDownloadPdfBtn.onclick = () => downloadPDF(modalPreviewData || data);
  }

  async function loadAccountDrafts() {
    const status = get("accountDraftStatus");
    const retry = get("retryAccountDrafts");
    status.hidden = false;
    status.textContent = t("Memuat draf…");
    retry.hidden = true;
    get("newDraftBtn").disabled = true;
    try {
      const response = await fetch(accountDraftsUrl, { headers: { Accept: "application/json" }, signal: pageSignal });
      if (!response.ok) throw Error();
      const incoming = await response.json();
      if (pageSignal?.aborted) return;
      const accountIds = new Set(incoming.map(record => record.id));
      records = [...records.filter(record => !record.backup?.account && !accountIds.has(record.id)), ...incoming.map(record => ({
        ...record, status: sopStatus.draft, backup: { account: true, version: record.version },
        updatedAt: new Date(record.updatedAt).toISOString(), data: sanitizeData(record.data)
      }))];
      status.hidden = true;
      openInitialDraft();
    } catch (error) {
      if (!pageSignal?.aborted) {
        status.textContent = t("Draf akun gagal dimuat. Coba lagi.");
        retry.hidden = false;
        renderDraftList();
      }
    } finally {
      if (!pageSignal?.aborted) get("newDraftBtn").disabled = false;
    }
  }

  function openInitialDraft() {
    const params = new URLSearchParams(window.location.search);
    const editId = params.get("edit");
    const targetFromUrl = editId ? findRecord(editId) : null;
    if (targetFromUrl?.status === sopStatus.draft && !isRevisionSource(findRecord(targetFromUrl.parentId))) {
      loadRecordIntoWorkspace(targetFromUrl, true);
    } else {
      if (editId) notify("Draf tidak ditemukan dalam daftar.");
      setDraftUrl(null);
      renderDraftList();
    }
  }

  if (pageMode === "draft") {
    if (accountDraftsUrl) {
      get("retryAccountDrafts").onclick = loadAccountDrafts;
      loadAccountDrafts();
    } else openInitialDraft();
  } else if (localSubmissions) {
    renderLocalSubmissions();
  } else if (pageMode === "in_review") {
    renderInReviewTable();
  } else if (pageMode === "needs_revision") {
    renderNeedsRevisionTable();
  } else if (pageMode === "library") {
    renderCatalog();
  }
  async function fetchReviewWorkspace(source, version, signal) {
    const url = new URL(source, window.location.href);
    if (url.origin !== window.location.origin) throw new Error();
    const response = await fetch(url, { cache: "no-store", redirect: "error", signal });
    if (!response.ok) throw new Error();
    const fragment = document.createElement("template");
    fragment.innerHTML = await response.text();
    const header = fragment.content.querySelector("[data-workspace-version]");
    if (header?.dataset.workspaceVersion !== version) throw new Error();
    return fragment.content;
  }

  function mountReviewWorkspace(body, fragment) {
    body.replaceChildren(fragment);
    window.sopRelatedUnits?.mount(body);
    window.SopUnitAccess?.mount(body);
    body.querySelectorAll('[role="tab"]').forEach(tab => window.tabler.Tab.getOrCreateInstance(tab));
    body.querySelector('[role="tab"][aria-selected="true"]')?.focus({ preventScroll: true });
  }

  function clearReviewWorkspace(body) {
    body.querySelectorAll('[role="tab"]').forEach(tab => window.tabler?.Tab.getInstance(tab)?.dispose());
    window.sopRelatedUnits?.destroy(body);
    body.replaceChildren();
  }

  function mountPartinjau(root, pageSignal) {
    const find = (name) => root.querySelector(`[data-partinjau-${name}]`);
    const search = find("search");
    const searchInput = search.elements.q;
    const list = find("list");
    const preview = find("preview");
    const previewPane = find("preview-pane");
    const detailsPane = find("details-pane");
    const detailsBody = find("details-body");
    const detailsTitle = find("details-title");
    const previewMessage = find("preview-message");
    const pdfLink = find("pdf-link");
    const timeline = find("timeline");
    const edit = find("edit");
    const editLabel = edit.querySelector("[data-action-label]");
    const editIcon = edit.querySelector("svg");
    const editor = find("editor");
    const save = find("save");
    const saveLabel = save.querySelector("[data-action-label]");
    const approve = find("approval");
    const approvalPanel = root.querySelector("[data-approval-inline]");
    let inlineApproval;
    const saveFeedback = find("save-feedback");
    const listFeedback = find("list-feedback");
    const reviewStatus = find("status");
    let selection;
    let listRequest;
    let documentRequest;
    let detailsRequest;
    let detailsTrigger;
    let searchTimer;
    let editForm;
    let initialEditValues;
    let approvalPreview;
    let pdfUrl;
    let saving = false;
    let visibleUrl = new URL(window.location.href);

    function feedback(element, message, isError = false) {
      element.textContent = t(message);
      element.hidden = !message;
      element.toggleAttribute("data-error", isError);
    }

    function markSelection() {
      for (const card of list.querySelectorAll("[data-partinjau-document]")) {
        card.setAttribute("aria-pressed", String(card.dataset.partinjauDocument === selection?.id));
      }
    }

    function updateTracking(stages = []) {
      for (const [index, step] of [...timeline.children].entries()) {
        const stage = stages[index];
        const current = stage?.state === "current";
        const label = step.querySelector("[data-stage-label]");
        step.dataset.stage = stage?.state ?? "pending";
        if (current || stage?.state === "needs-revision") step.setAttribute("aria-current", "step");
        else step.removeAttribute("aria-current");
        label.textContent = t(stage?.label ?? step.dataset.stageName) + (current ? ` (${t("berjalan")})` : "");
        step.querySelector("[data-stage-detail]").textContent = t(stage?.detail ?? "Menunggu");
      }
    }

    function clearPdf() {
      preview.querySelector("iframe")?.remove();
      if (pdfUrl) URL.revokeObjectURL(pdfUrl);
      pdfUrl = undefined;
      pdfLink.hidden = true;
      pdfLink.removeAttribute("href");
      approvalPreview = null;
      approve.hidden = true;
    }

    function editValues() {
      return JSON.stringify([...new FormData(editor.querySelector("form"))]);
    }

    function hasUnsavedEdits() {
      return initialEditValues !== undefined && editValues() !== initialEditValues;
    }

    function confirmDiscardEdits() {
      return !hasUnsavedEdits() || window.confirm(t("Buang perubahan SOP yang belum disimpan?"));
    }

    function warnBeforeUnload(event) {
      if (!hasUnsavedEdits()) return;
      event.preventDefault();
      event.returnValue = true;
    }

    root.closest("#app-main")?.addEventListener("app:before-tab-change", (event) => {
      if (inlineApproval?.isBusy() || !confirmDiscardEdits()) event.preventDefault();
    }, { signal: pageSignal });

    function closeEditor() {
      initialEditValues = undefined;
      window.removeEventListener("beforeunload", warnBeforeUnload);
      window.sopRelatedUnits?.destroy(editor);
      editor.replaceChildren();
      editor.hidden = true;
      edit.title = editLabel.textContent = t("Edit");
      editIcon.removeAttribute("hidden");
      save.disabled = true;
      edit.disabled = !editForm;
      approve.disabled = false;
      updatePreviewVisibility();
    }

    function updatePreviewVisibility() {
      preview.hidden = !editor.hidden || !approvalPanel.hidden;
    }

    function updateApprovalButton() {
      approve.hidden = !approvalPreview || previewPane.hidden;
    }

    function resetDocument() {
      editForm = null;
      inlineApproval?.close();
      closeEditor();
      clearPdf();
      updateTracking();
    }

    async function loadDocument() {
      documentRequest?.abort();
      documentRequest = new AbortController();
      const { signal } = documentRequest;
      resetDocument();
      feedback(previewMessage, "Memuat preview PDF…");
      try {
        const response = await fetch(selection.url, { headers: { Accept: "application/json" }, signal });
        if (!response.ok) throw new Error();
        const { pdf, tracking, edit_form, approval } = await response.json();
        if (signal.aborted) return;
        editForm = edit_form;
        edit.disabled = !editForm;
        updateTracking(tracking);
        const snapshot = {
          ...pdf,
          organization: typeof FIXED_ORGANIZATION === "string" ? FIXED_ORGANIZATION : "PT Krakatau Medika",
          revision: String(pdf.revision),
        };
        const blob = await generatePDF(createLayout(snapshot), snapshot);
        if (signal.aborted) return;
        pdfUrl = URL.createObjectURL(blob);
        pdfLink.href = pdfUrl;
        pdfLink.hidden = false;
        approvalPreview = approval ? { context: approval, snapshot } : null;
        updateApprovalButton();
        if (navigator.pdfViewerEnabled === false) {
          feedback(previewMessage, "Pratinjau tidak tersedia di browser ini. Buka PDF di tab baru.");
          return;
        }
        const frame = document.createElement("iframe");
        frame.title = `PDF ${pdf.title}`;
        frame.src = `${pdfUrl}#view=FitH&navpanes=0`;
        preview.append(frame);
        feedback(previewMessage, "");
      } catch {
        if (!signal.aborted) feedback(previewMessage, "PDF gagal dimuat. Pilih dokumen lagi untuk mencoba ulang.", true);
      }
    }

    function searchUrl() {
      const url = new URL(search.action);
      if (searchInput.value.trim()) url.searchParams.set("q", searchInput.value.trim());
      return url;
    }

    function withSelection(url) {
      const target = new URL(url);
      if (selection) target.searchParams.set("workspace", selection.id);
      else target.searchParams.delete("workspace");
      return target;
    }

    function updateVisibleUrl(url = visibleUrl) {
      visibleUrl = withSelection(url);
      if (visibleUrl.href !== window.location.href) history.replaceState(history.state, "", visibleUrl);
    }

    async function loadCards(url) {
      listRequest?.abort();
      listRequest = new AbortController();
      const { signal } = listRequest;
      const fragmentUrl = withSelection(url);
      fragmentUrl.searchParams.set("cards", "1");
      list.setAttribute("aria-busy", "true");
      feedback(listFeedback, "Mencari dokumen…");
      try {
        const response = await fetch(fragmentUrl, { headers: { Accept: "text/html" }, signal });
        if (!response.ok) throw new Error();
        const template = document.createElement("template");
        template.innerHTML = await response.text();
        if (signal.aborted) return;
        const results = template.content.querySelector("[data-partinjau-results]");
        if (!results) throw new Error();
        list.replaceChildren(results);
        markSelection();
        updateVisibleUrl(url);
        feedback(listFeedback, "");
      } catch {
        if (!signal.aborted) feedback(listFeedback, "Daftar dokumen gagal dimuat. Coba cari kembali.", true);
      } finally {
        if (!signal.aborted) list.removeAttribute("aria-busy");
      }
    }

    function refreshCards() {
      const freshSearch = searchUrl();
      loadCards(visibleUrl.searchParams.get("q") === freshSearch.searchParams.get("q") ? visibleUrl : freshSearch);
    }

    function selectDocument(id, url) {
      closeDetails();
      selection = { id, url };
      updateVisibleUrl();
      markSelection();
      feedback(saveFeedback, "");
      loadDocument();
    }

    function closeDetails(restoreFocus = false) {
      if (!detailsPane || detailsPane.hidden) return;
      detailsRequest?.abort();
      clearReviewWorkspace(detailsBody);
      detailsPane.hidden = true;
      previewPane.hidden = false;
      updateApprovalButton();
      if (restoreFocus) detailsTrigger?.focus();
      detailsTrigger = null;
    }

    async function loadDetails(url, id) {
      detailsRequest?.abort();
      detailsRequest = new AbortController();
      const { signal } = detailsRequest;
      clearReviewWorkspace(detailsBody);
      const status = document.createElement("p");
      status.className = "mb-0";
      status.setAttribute("role", "status");
      status.textContent = t("Memuat detail SOP…");
      detailsBody.append(status);
      try {
        const fragment = await fetchReviewWorkspace(url, id, signal);
        if (!signal.aborted) mountReviewWorkspace(detailsBody, fragment);
      } catch {
        if (!signal.aborted) feedback(status, "Detail SOP gagal dimuat. Coba buka kembali.", true);
      }
    }

    function openDetails(card, action) {
      const { partinjauDocument: id, workspaceUrl } = card.dataset;
      if (selection?.id !== id) selectDocument(id, workspaceUrl);
      detailsTrigger = action;
      detailsTitle.textContent = action.textContent.trim();
      inlineApproval?.close();
      closeEditor();
      previewPane.hidden = true;
      detailsPane.hidden = false;
      updateApprovalButton();
      loadDetails(action.dataset.partinjauDetails, id);
      detailsTitle.focus({ preventScroll: true });
      detailsTitle.scrollIntoView({ block: "nearest" });
    }

    function finishReview({ message }) {
      documentRequest?.abort();
      selection = null;
      updateVisibleUrl();
      markSelection();
      resetDocument();
      feedback(previewMessage, "Pilih dokumen dari daftar");
      feedback(saveFeedback, "");
      const statusMessage = message || "Persetujuan disimpan.";
      if (document.dispatchEvent(new CustomEvent("sop:feedback", { detail: t(statusMessage), cancelable: true }))) {
        feedback(reviewStatus, statusMessage);
      } else if (reviewStatus) {
        feedback(reviewStatus, "");
      }
      search.elements.workspace?.remove();
      refreshCards();
    }

    search.addEventListener("input", () => {
      listRequest?.abort();
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => loadCards(searchUrl()), 250);
    });
    search.addEventListener("submit", (event) => {
      event.preventDefault();
      clearTimeout(searchTimer);
      loadCards(searchUrl());
    });
    list.addEventListener("click", (event) => {
      const action = event.target.closest("[data-partinjau-review], [data-partinjau-details]");
      const card = action?.closest(".partinjau-document").querySelector("[data-partinjau-document]")
        ?? event.target.closest("[data-partinjau-document]");
      const link = event.target.closest("a[href]");
      if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
        event.preventDefault();
        loadCards(new URL(link.href));
      }
      if (!card || saving || inlineApproval?.isBusy() || detailsBody?.querySelector('form[aria-busy="true"]')) return;
      const showDetails = action?.hasAttribute("data-partinjau-details");
      if (!showDetails && !editor.hidden && selection?.id === card.dataset.partinjauDocument) return;
      if (!confirmDiscardEdits()) return;
      if (showDetails) {
        openDetails(card, action);
        return;
      }
      selectDocument(card.dataset.partinjauDocument, card.dataset.workspaceUrl);
      if (action) {
        const heading = previewPane.querySelector("h2");
        heading.focus({ preventScroll: true });
        heading.scrollIntoView({ block: "nearest" });
      }
    });
    find("details-close")?.addEventListener("click", () => {
      if (!detailsBody.querySelector('form[aria-busy="true"]')) closeDetails(true);
    });
    detailsBody?.addEventListener("click", (event) => {
      const page = event.target.closest("[data-review-tracking-page]");
      if (!page) return;
      event.preventDefault();
      loadDetails(page.href, selection.id);
    });
    detailsBody?.addEventListener("submit", async (event) => {
      const form = event.target;
      if (!form.matches("[data-partinjau-return]")) return;
      event.preventDefault();
      if (form.getAttribute("aria-busy") === "true") return;

      const errorMessage = form.querySelector("[data-partinjau-return-error]");
      const submit = event.submitter ?? form.querySelector('button[type="submit"]');
      const body = new FormData(form);
      form.setAttribute("aria-busy", "true");
      submit.disabled = true;
      submit.classList.add("btn-loading");
      feedback(errorMessage, "");

      try {
        const response = await fetch(form.getAttribute("action"), {
          method: "POST", body, headers: { Accept: "application/json" }, signal: pageSignal,
        });
        const result = await response.json().catch(() => null);
        if (pageSignal?.aborted) return;
        if (!response.ok || !result?.message) {
          throw new Error(Object.values(result?.errors ?? {}).flat()[0] || result?.message || "Catatan revisi gagal dikirim.");
        }
        closeDetails();
        finishReview(result);
        previewPane.querySelector("h2").focus({ preventScroll: true });
      } catch (error) {
        if (!pageSignal?.aborted) feedback(errorMessage, error instanceof TypeError ? "Catatan revisi gagal dikirim. Coba lagi." : error.message, true);
      } finally {
        form.removeAttribute("aria-busy");
        submit.disabled = false;
        submit.classList.remove("btn-loading");
      }
    });
    edit.addEventListener("click", () => {
      if (inlineApproval?.isBusy()) return;
      inlineApproval?.close();
      if (!editor.hidden) {
        if (confirmDiscardEdits()) closeEditor();
        return;
      }
      editor.innerHTML = editForm;
      editor.hidden = false;
      updatePreviewVisibility();
      window.sopRelatedUnits?.mount(editor);
      initialEditValues = editValues();
      window.addEventListener("beforeunload", warnBeforeUnload);
      editor.querySelector("input:not([type=hidden])")?.focus();
      feedback(saveFeedback, "");
      edit.title = editLabel.textContent = t("Batal");
      editIcon.setAttribute("hidden", "");
      save.disabled = false;
      approve.disabled = true;
    });
    approve.addEventListener("click", () => {
      inlineApproval ??= window.SopPreviewApproval?.mountInline(approvalPanel, reviewStatus ? finishReview : null);
      if (!approvalPreview || !inlineApproval) return;
      const { context, snapshot } = approvalPreview;
      inlineApproval.open(context, snapshot);
      approve.setAttribute("aria-expanded", "true");
      approve.disabled = true;
      updatePreviewVisibility();
    });
    approvalPanel.addEventListener("close", (event) => {
      approve.setAttribute("aria-expanded", "false");
      approve.disabled = !editor.hidden;
      updatePreviewVisibility();
      if (event.detail.returnFocus) approve.focus();
    });
    save.addEventListener("click", () => editor.querySelector("form")?.requestSubmit());
    editor.addEventListener("submit", async (event) => {
      event.preventDefault();
      if (saving) return;
      const form = event.target;
      saving = true;
      editor.inert = true;
      editor.setAttribute("aria-busy", "true");
      save.disabled = edit.disabled = true;
      save.classList.add("btn-loading");
      saveLabel.textContent = t("Menyimpan…");
      feedback(saveFeedback, "Menyimpan perubahan…");
      let saved = false;
      try {
        const response = await fetch(form.getAttribute("action"), {
          method: "POST", body: new FormData(form), headers: { Accept: "application/json" }, signal: pageSignal,
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result) {
          const validationError = Object.values(result?.errors ?? {}).flat()[0];
          throw new Error(validationError || result?.message || "Perubahan gagal disimpan.");
        }
        saved = true;
        const savedMessage = result.message || "Perubahan disimpan.";
        if (document.dispatchEvent(new CustomEvent("sop:feedback", { detail: t(savedMessage), cancelable: true }))) {
          feedback(saveFeedback, savedMessage);
        } else {
          feedback(saveFeedback, "");
        }
        loadDocument();
        refreshCards();
      } catch (error) {
        if (!pageSignal?.aborted) {
          feedback(saveFeedback, error instanceof TypeError ? "Perubahan gagal disimpan. Coba lagi." : error.message, true);
        }
      } finally {
        saving = false;
        editor.inert = false;
        editor.removeAttribute("aria-busy");
        saveLabel.textContent = t("Simpan");
        save.classList.remove("btn-loading");
        if (!saved) save.disabled = edit.disabled = false;
      }
    });
    pageSignal?.addEventListener("abort", () => {
      clearTimeout(searchTimer);
      listRequest?.abort();
      documentRequest?.abort();
      closeDetails();
      closeEditor();
      clearPdf();
    }, { once: true });
    if (root.dataset.partinjauInitialId) {
      const card = [...list.querySelectorAll("[data-partinjau-document]")]
        .find(item => item.dataset.partinjauDocument === root.dataset.partinjauInitialId);
      const revision = card?.closest(".partinjau-document").querySelector("[data-partinjau-revision]");
      if (revision) openDetails(card, revision);
      else selectDocument(root.dataset.partinjauInitialId, root.dataset.partinjauInitialUrl);
    }
  }
})();
