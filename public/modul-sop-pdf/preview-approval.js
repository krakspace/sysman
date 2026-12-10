(() => {
  const get = id => document.getElementById(id);
  const preview = get("large");
  const trigger = get("previewApproveBtn");
  const status = get("previewApprovalStatus");
  const dialog = get("approvalConfirmDialog");
  const form = get("approvalConfirmForm");
  const cancel = get("cancelPreviewApproval");
  const submit = get("submitPreviewApproval");
  const error = get("approvalConfirmError");
  let approval = null;
  let documentLabel = "";

  window.SopPreviewApproval = {
    show(context, snapshot) {
      approval = context;
      documentLabel = snapshot.title + " (Rev " + snapshot.revision + ")";
      trigger.textContent = context.stage === "establisher" ? "Setujui penetapan" : "Setujui dan beri paraf";
      trigger.hidden = false;
      status.textContent = "Baca SOP pada pratinjau sebelum menyetujui.";
      status.hidden = false;
    }
  };
  window.appPageSignal?.addEventListener("abort", () => delete window.SopPreviewApproval, { once: true });

  preview.addEventListener("close", () => {
    if (preview.open) return;
    approval = null;
    trigger.hidden = status.hidden = true;
  });

  trigger.onclick = () => {
    if (!approval) return;
    form.reset();
    error.hidden = true;
    get("approvalConfirmDocument").textContent = documentLabel;
    dialog.showModal();
  };

  cancel.onclick = () => dialog.close();
  dialog.addEventListener("cancel", event => {
    if (submit.disabled) event.preventDefault();
  });

  form.onsubmit = async event => {
    event.preventDefault();
    if (!approval || submit.disabled) return;
    const { url, stage, event_id, preview_token } = approval;
    const payload = new FormData(form);
    payload.set("event_id", event_id);
    payload.set("preview_token", preview_token);
    if (stage === "reviewer") payload.set("action", "initial");

    cancel.disabled = submit.disabled = true;
    error.hidden = true;
    try {
      const endpoint = new URL(url, window.location.href);
      if (endpoint.origin !== window.location.origin) throw new Error("Alamat persetujuan tidak valid.");
      const response = await fetch(endpoint, {
        method: "POST",
        headers: { Accept: "application/json" },
        body: payload
      });
      const result = await response.json();
      if (!response.ok || !result.redirect) {
        throw new Error(Object.values(result.errors || {}).flat().join(" ") ||
          result.message || "Persetujuan gagal disimpan. Coba kembali.");
      }
      const target = new URL(result.redirect, window.location.href);
      if (target.origin !== window.location.origin) throw new Error("Alamat tujuan tidak valid.");
      if (!form.isConnected) return;
      if (window.appNavigate) await window.appNavigate(target);
      else window.location.assign(target.href);
    } catch (failure) {
      error.textContent = failure.message;
      error.hidden = false;
    } finally {
      cancel.disabled = submit.disabled = false;
    }
  };
})();
