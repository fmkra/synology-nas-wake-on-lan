const reveal = document.querySelector('.reveal');
const eye = reveal?.querySelector('use');

if (eye) {
  reveal.hidden = false;
  reveal.addEventListener('click', () => {
    // Autofill extensions may wrap or replace the input after the page loads.
    const password = document.getElementById('password');
    if (!password) return;
    const visible = password.type === 'password';
    password.type = visible ? 'text' : 'password';
    eye.setAttribute('href', visible ? 'assets/icons.svg#eye-off' : 'assets/icons.svg#eye');
    reveal.setAttribute('aria-label', visible ? 'Ukryj hasło' : 'Pokaż hasło');
    password.focus({ preventScroll: true });
  });
}

for (const form of document.querySelectorAll('.wake, .signin')) {
  form.addEventListener('submit', () => {
    const button = form.querySelector('[type=submit]');
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
  });
}

window.addEventListener('pageshow', () => {
  for (const button of document.querySelectorAll('button[aria-busy]')) {
    button.disabled = false;
    button.removeAttribute('aria-busy');
  }
});
