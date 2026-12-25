(function () {
  const form = document.getElementById("photoForm");
  const input = document.getElementById("profileImage");
  const preview = document.getElementById("avatarPreview");
  const selected = document.getElementById("photoSelected");
  const message = document.getElementById("photoMessage");
  const submit = document.getElementById("photoSubmit");

  if (!form || !input || !submit) return;

  const allowedTypes = ["image/jpeg", "image/png", "image/webp"];
  const maxBytes = 2 * 1024 * 1024;
  const originalPreviewSrc = preview ? preview.src : "";
  let objectUrl = null;

  submit.disabled = true;

  function showMessage(text) {
    if (!message) return;
    message.textContent = text;
    message.hidden = !text;
  }

  function resetSelection() {
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = null;
    }
    if (selected) {
      selected.hidden = true;
      selected.textContent = "";
    }
    if (preview && originalPreviewSrc) {
      preview.src = originalPreviewSrc;
    }
    submit.disabled = true;
  }

  function formatSize(bytes) {
    if (bytes < 1024) return bytes + " B";
    if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + " KB";
    return (bytes / (1024 * 1024)).toFixed(2) + " MB";
  }

  input.addEventListener("change", function () {
    showMessage("");
    const file = input.files && input.files[0];

    if (!file) {
      resetSelection();
      return;
    }

    if (!allowedTypes.includes(file.type)) {
      input.value = "";
      resetSelection();
      showMessage("Please choose a JPG, PNG or WebP image.");
      return;
    }

    if (file.size > maxBytes) {
      input.value = "";
      resetSelection();
      showMessage("Photo is too large. Please choose an image smaller than 2 MB.");
      return;
    }

    if (objectUrl) URL.revokeObjectURL(objectUrl);
    objectUrl = URL.createObjectURL(file);

    if (preview) {
      preview.src = objectUrl;
    }

    if (selected) {
      selected.textContent = "Selected: " + file.name + " (" + formatSize(file.size) + ")";
      selected.hidden = false;
    }

    submit.disabled = false;
  });

  form.addEventListener("submit", function (event) {
    const file = input.files && input.files[0];
    if (!file) {
      event.preventDefault();
      showMessage("Please choose a photo first.");
      return;
    }

    submit.disabled = true;
    submit.textContent = "Saving...";
  });
})();
