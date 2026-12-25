const signupForm = document.getElementById("signupForm");

if (signupForm) {
  const nameInput = document.getElementById("name");
  const emailInput = document.getElementById("email");
  const phoneInput = document.getElementById("phone");
  const passwordInput = document.getElementById("signupPassword");
  const confirmInput = document.getElementById("confirmPassword");
  const formAlert = document.getElementById("formAlert");
  const formAlertText = document.getElementById("formAlertText");

  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  const touched = new Set();

  function setError(input, errorId, message) {
    const field = input.closest(".field");
    const errorEl = document.getElementById(errorId);
    if (errorEl) errorEl.textContent = message || "";
    if (field) field.classList.toggle("invalid", Boolean(message));
    if (message) {
      input.setAttribute("aria-invalid", "true");
    } else {
      input.removeAttribute("aria-invalid");
    }
  }

  function validateName() {
    const value = nameInput.value.trim();
    if (!value) return "Full name is required.";
    if (value.length < 2) return "Please enter your full name.";
    return "";
  }

  function validateEmail() {
    const value = emailInput.value.trim();
    if (!value) return "Email address is required.";
    if (!emailPattern.test(value)) return "Enter a valid email address, like name@example.com.";
    return "";
  }

  function validatePhone() {
    const value = phoneInput.value.trim();
    if (!value) return "Phone number is required.";
    if (!/^\d{10}$/.test(value)) return "Phone number must be exactly 10 digits.";
    return "";
  }

  function validatePassword() {
    const value = passwordInput.value;
    if (!value) return "Create your password.";
    if (value.length < 6) return "Password must be at least 6 characters.";
    return "";
  }

  function validateConfirm() {
    const value = confirmInput.value;
    if (!value) return "Re-type your password to confirm it.";
    if (value !== passwordInput.value) return "Passwords do not match. Please re-type the same password.";
    return "";
  }

  function validateField(input) {
    if (input === nameInput) {
      setError(nameInput, "nameError", validateName());
    } else if (input === emailInput) {
      setError(emailInput, "emailError", validateEmail());
    } else if (input === phoneInput) {
      setError(phoneInput, "phoneError", validatePhone());
    } else if (input === passwordInput) {
      setError(passwordInput, "passwordError", validatePassword());
    } else if (input === confirmInput) {
      setError(confirmInput, "confirmPasswordError", validateConfirm());
    }
  }

  function validateAll() {
    const fields = [nameInput, emailInput, phoneInput, passwordInput, confirmInput];
    let firstInvalid = null;
    fields.forEach(input => {
      validateField(input);
      if (!firstInvalid && input.getAttribute("aria-invalid") === "true") {
        firstInvalid = input;
      }
    });
    return { valid: !firstInvalid, firstInvalid };
  }

  function showFormAlert(message) {
    if (!formAlert || !formAlertText) return;
    formAlertText.textContent = message;
    formAlert.hidden = false;
  }

  function hideFormAlert() {
    if (formAlert) formAlert.hidden = true;
  }

  [nameInput, emailInput, phoneInput, passwordInput, confirmInput].forEach(input => {
    input.addEventListener("blur", () => {
      touched.add(input);
      validateField(input);
    });

    input.addEventListener("input", () => {
      if (input === confirmInput) {
        validateField(confirmInput);
      } else if (touched.has(input)) {
        validateField(input);
      }

      if (input === passwordInput || input === confirmInput) {
        if (confirmInput.value || touched.has(confirmInput)) {
          setError(confirmInput, "confirmPasswordError", validateConfirm());
        }
        if (input === passwordInput && passwordInput.value !== confirmInput.value && confirmInput.value) {
          setError(confirmInput, "confirmPasswordError", "Passwords do not match. Please re-type the same password.");
        }
      }

      if (!formAlert?.hidden) hideFormAlert();
    });
  });

  emailInput.addEventListener("blur", () => {
    const normalized = emailInput.value.trim().toLowerCase();
    if (normalized !== emailInput.value) emailInput.value = normalized;
    validateField(emailInput);
  });

  document.querySelectorAll(".toggle-password").forEach(button => {
    button.addEventListener("click", () => {
      const input = document.getElementById(button.dataset.target);
      if (!input) return;
      const show = input.type === "password";
      input.type = show ? "text" : "password";
      button.textContent = show ? "Hide" : "Show";
      button.setAttribute("aria-label", (show ? "Hide " : "Show ") + (button.dataset.target === "confirmPassword" ? "confirm password" : "password"));
    });
  });

  signupForm.addEventListener("submit", event => {
    const result = validateAll();
    if (!result.valid) {
      event.preventDefault();
      showFormAlert("Please fix the highlighted fields and try again.");
      if (result.firstInvalid) result.firstInvalid.focus();
      return;
    }

    emailInput.value = emailInput.value.trim().toLowerCase();
    nameInput.value = nameInput.value.trim();
    phoneInput.value = phoneInput.value.trim();

    if (passwordInput.value !== confirmInput.value) {
      event.preventDefault();
      showFormAlert("Passwords do not match. Please re-type the same password.");
      confirmInput.focus();
      return;
    }

    hideFormAlert();
  });
}
