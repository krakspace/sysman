(() => {
  const get = id => document.getElementById(id);
  const preview = get("large");
  const trigger = get("previewApproveBtn");
  const status = get("previewApprovalStatus");
  const dialog = get("approvalConfirmDialog");
  const confirmation = dialog ? mountConfirmation(dialog) : null;

  function mountConfirmation(panel, onApproved = null) {
    const form = panel.querySelector("form");
    const cancel = panel.querySelector("[data-approval-cancel]");
    const submit = panel.querySelector("[data-approval-submit]");
    const error = panel.querySelector("[data-approval-error]");
    const documentName = panel.querySelector("[data-approval-document]");
    const isDialog = panel instanceof HTMLDialogElement;
    let approval;

    function open(context, snapshot) {
      if (isDialog ? panel.open : !panel.hidden) return;
      approval = context;
      form.reset();
      error.hidden = true;
      documentName.textContent = snapshot.title + " (Rev " + snapshot.revision + ")";
      if (isDialog) panel.showModal();
      else {
        panel.hidden = false;
        cancel.focus();
      }
    }

    function close() {
      if (isDialog) panel.close();
      else if (!panel.hidden) {
        const returnFocus = panel.contains(document.activeElement);
        panel.hidden = true;
        panel.dispatchEvent(new CustomEvent("close", { detail: { returnFocus } }));
      }
    }

    cancel.onclick = close;
    panel.addEventListener("cancel", event => {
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
      form.setAttribute("aria-busy", "true");
      submit.classList.add("btn-loading");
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
        if (!form.isConnected) return;
        if (onApproved) {
          close();
          await onApproved(result);
          return;
        }
        const target = new URL(result.redirect, window.location.href);
        if (target.origin !== window.location.origin) throw new Error("Alamat tujuan tidak valid.");
        if (window.appNavigate) await window.appNavigate(target);
        else window.location.assign(target.href);
      } catch (failure) {
        error.textContent = window.appText(failure.message);
        error.hidden = false;
      } finally {
        cancel.disabled = submit.disabled = false;
        form.removeAttribute("aria-busy");
        submit.classList.remove("btn-loading");
      }
    };

    return { open, close, isBusy: () => submit.disabled };
  }

  window.SopPreviewApproval = {
    show(context, snapshot) {
      trigger.onclick = () => confirmation.open(context, snapshot);
      trigger.textContent = window.appText(context.stage === "establisher" ? "Setujui penetapan" : "Setujui dan beri paraf");
      trigger.hidden = false;
      status.textContent = window.appText("Baca SOP pada pratinjau sebelum menyetujui.");
      status.hidden = false;
    },
    mountInline: mountConfirmation,
  };
  window.appPageSignal?.addEventListener("abort", () => delete window.SopPreviewApproval, { once: true });

  preview?.addEventListener("close", () => {
    if (preview.open) return;
    trigger.onclick = null;
    trigger.hidden = status.hidden = true;
  });

})();
