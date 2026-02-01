(function () {
  function qs(root, sel) { return root.querySelector(sel); }
  function qsa(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }

  function fmtBytes(n) {
    if (!n && n !== 0) return "";
    const units = ["B","KB","MB","GB","TB"];
    let i = 0;
    let x = Number(n);
    while (x >= 1024 && i < units.length-1) { x /= 1024; i++; }
    return (i === 0 ? x.toFixed(0) : x.toFixed(1)) + " " + units[i];
  }

  async function uploadFiles(box, files) {
    const mode = box.getAttribute("data-wpdrive-upload-mode") || "logged_in";
    const path = box.getAttribute("data-wpdrive-upload-path") || "";
    const token = box.getAttribute("data-wpdrive-upload-token") || "";

    const progress = qs(box, ".wpdrive-upload-progress");
    progress.style.display = "block";
    progress.textContent = "Preparing upload…";

    const form = new FormData();
    form.append("nonce", (window.WPDriveWebUploads && WPDriveWebUploads.nonce) ? WPDriveWebUploads.nonce : "");
    form.append("path", path);
    if (mode === "share") {
      form.append("action", "wpdrive_share_upload");
      form.append("token", token);
    } else {
      form.append("action", "wpdrive_web_upload");
    }
    for (const f of files) {
      form.append("files[]", f, f.name);
    }

    const url = (window.WPDriveWebUploads && WPDriveWebUploads.ajaxUrl) ? WPDriveWebUploads.ajaxUrl : "/wp-admin/admin-ajax.php";

    try {
      progress.textContent = "Uploading…";
      const resp = await fetch(url, { method: "POST", body: form, credentials: "same-origin" });
      const data = await resp.json();
      if (!resp.ok || !data || !data.success) {
        const msg = data && data.data && data.data.message ? data.data.message : ("Upload failed (HTTP " + resp.status + ")");
        progress.textContent = msg;
        return;
      }

      const results = (data.data && data.data.results) ? data.data.results : [];
      let okCount = 0;
      let lines = [];
      for (const r of results) {
        if (r.ok) {
          okCount++;
          lines.push("✓ " + r.name + " → " + r.saved_as);
        } else {
          lines.push("✗ " + r.name + " — " + (r.error || "error"));
          if (r.max_bytes) lines.push("  limit: " + fmtBytes(r.max_bytes));
        }
      }
      const limits = data.data && data.data.php_limits ? data.data.php_limits : null;
      if (limits) {
        lines.push("");
        lines.push("Server limits: upload_max_filesize=" + limits.upload_max_filesize + ", post_max_size=" + limits.post_max_size + ", memory_limit=" + limits.memory_limit);
      }
      progress.textContent = lines.join("\n");

      if (okCount > 0) {
        setTimeout(function () { window.location.reload(); }, 900);
      }
    } catch (e) {
      progress.textContent = "Upload error: " + (e && e.message ? e.message : String(e));
    }
  }

  function wireBox(box) {
    const input = qs(box, ".wpdrive-upload-input");
    const btn = qs(box, ".wpdrive-upload-btn");
    const drop = qs(box, ".wpdrive-upload-drop");

    function getFilesFromInput() {
      return input && input.files ? Array.prototype.slice.call(input.files) : [];
    }

    if (btn) {
      btn.addEventListener("click", function () {
        const files = getFilesFromInput();
        if (!files.length) return;
        uploadFiles(box, files);
      });
    }

    if (drop) {
      drop.addEventListener("dragover", function (e) {
        e.preventDefault();
        drop.classList.add("is-dragover");
      });
      drop.addEventListener("dragleave", function () {
        drop.classList.remove("is-dragover");
      });
      drop.addEventListener("drop", function (e) {
        e.preventDefault();
        drop.classList.remove("is-dragover");
        const files = e.dataTransfer && e.dataTransfer.files ? Array.prototype.slice.call(e.dataTransfer.files) : [];
        if (!files.length) return;
        uploadFiles(box, files);
      });
    }
  }

  function init() {
    qsa(document, ".wpdrive-upload-box").forEach(wireBox);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();