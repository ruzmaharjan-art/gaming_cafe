const password = document.querySelector("#password");
const togglePassword = document.querySelector(".toggle-password");

if (togglePassword && password) {
  togglePassword.addEventListener("click", () => {
    const isHidden = password.type === "password";
    password.type = isHidden ? "text" : "password";
    togglePassword.textContent = isHidden ? "Hide" : "Show";
    togglePassword.setAttribute("aria-label", isHidden ? "Hide password" : "Show password");
  });
}