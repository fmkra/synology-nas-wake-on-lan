const password = document.querySelector('#password');
const reveal = document.querySelector('.reveal');

if (password && reveal) {
  reveal.hidden = false;
  reveal.addEventListener('click', () => {
    const visible = password.type === 'password';
    password.type = visible ? 'text' : 'password';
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
