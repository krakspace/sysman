(() => {
  if (typeof window.appConfirm === "function") {
    return;
  }

  const dialog = document.getElementById("sopActionConfirmation");
  const title = document.getElementById("sopActionQuestion");
  const detail = document.getElementById("sopActionDetail");
  const confirm = document.getElementById("sopConfirmAction");
  let pending = null;
  let replaying = null;

  document.addEventListener("submit", event => {
    const form = event.target;
    const submitter = event.submitter;
    if (!(form instanceof HTMLFormElement) || form === replaying) return;

    const options = submitter?.dataset.confirmTitle ? submitter.dataset : form.dataset;
    if (!options.confirmTitle) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    if (dialog.open) return;

    pending = { form, submitter };
    title.textContent = options.confirmTitle;
    detail.textContent = options.confirmDetail || "";
    detail.hidden = !options.confirmDetail;
    confirm.textContent = options.confirmLabel || "Ya, lanjutkan";
    confirm.classList.toggle("btn-danger", options.confirmVariant === "danger");
    confirm.classList.toggle("btn-primary", options.confirmVariant !== "danger");
    dialog.showModal();
  }, { capture: true, signal: window.appPageSignal });

  dialog?.addEventListener("close", () => {
    if (!dialog.open) pending = null;
  });

  dialog?.querySelector("form")?.addEventListener("submit", event => {
    event.preventDefault();
    const action = pending;
    pending = null;
    dialog.close();
    if (event.submitter !== confirm || !action?.form.isConnected) return;

    const { form, submitter } = action;
    if (submitter && (submitter.form !== form || submitter.disabled)) return;

    replaying = form;
    try {
      form.requestSubmit(submitter || undefined);
    } finally {
      replaying = null;
    }
  });
})();
