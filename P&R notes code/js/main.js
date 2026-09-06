// main.js - shared front-end behaviour for P&R Notes

// Toggle password visibility on auth forms
function togglePw(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  input.type = input.type === 'password' ? 'text' : 'password';
}

// Client-side validation for the register form (no layout change)
function validateRegisterForm(form) {
  const name = form.querySelector('[name="full_name"]');
  const email = form.querySelector('[name="email"]');
  const username = form.querySelector('[name="username"]');
  const pw = form.querySelector('[name="password"]');
  const confirm = form.querySelector('[name="confirm_password"]');
  const errors = [];

  // Full Name: letters, spaces, hyphens, apostrophes only (no numbers).
  if (name && !/^[A-Za-z][A-Za-z\s'\-]{1,149}$/.test(name.value.trim())) {
    errors.push('Full name must contain only letters (no numbers or special characters).');
  }
  // Email: valid format.
  if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
    errors.push('Please enter a valid email address.');
  }
  // Username: 3-20 chars, starts with a letter, letters/numbers/underscores.
  if (username && !/^[A-Za-z][A-Za-z0-9_]{2,19}$/.test(username.value.trim())) {
    errors.push('Username must be 3-20 characters (letters, numbers, underscores, starting with a letter).');
  }
  // Password: at least 8 chars with a letter and a number.
  if (pw) {
    if (pw.value.length < 8) {
      errors.push('Password must be at least 8 characters long.');
    } else if (!/[A-Za-z]/.test(pw.value) || !/[0-9]/.test(pw.value)) {
      errors.push('Password must contain at least one letter and one number.');
    }
  }
  // Confirm password match.
  if (pw && confirm && pw.value !== confirm.value) {
    errors.push('Passwords do not match.');
  }

  if (errors.length) {
    // Show a small inline alert above the form without changing the layout.
    let alertBox = form.querySelector('.client-validate-alert');
    if (!alertBox) {
      alertBox = document.createElement('div');
      alertBox.className = 'alert alert-error client-validate-alert';
      form.parentNode.insertBefore(alertBox, form);
    }
    alertBox.innerHTML = errors.map(e => e + '<br>').join('');
    return false;
  }
  return true;
}

document.addEventListener('DOMContentLoaded', function () {
  // ---- Avatar account menu (Profile / My Uploads / Admin / Logout) ----
  // Toggle the dropdown on click so the links are reliably clickable on
  // both desktop and touch devices (the CSS :hover alone could close the
  // menu before the user can click a link).
  const avatarMenu = document.querySelector('.avatar-menu');
  const avatarCircle = document.querySelector('.avatar-circle');
  if (avatarMenu && avatarCircle) {
    avatarCircle.addEventListener('click', function (e) {
      e.stopPropagation();
      avatarMenu.classList.toggle('open');
    });
  }
  // Close the dropdown when clicking anywhere else on the page.
  document.addEventListener('click', function (e) {
    if (avatarMenu && !avatarMenu.contains(e.target)) {
      avatarMenu.classList.remove('open');
    }
  });

  // Hook up register form validation
  const registerForm = document.querySelector('.auth-card form[action="register.php"]');
  if (registerForm) {
    registerForm.addEventListener('submit', function (e) {
      if (!validateRegisterForm(registerForm)) {
        e.preventDefault();
      }
    });
  }

  // Auto-select the matching semester when a subject is chosen
  const subjectSelect = document.getElementById('subject_id');
  const semesterSelect = document.getElementById('semester');
  if (subjectSelect && semesterSelect) {
    subjectSelect.addEventListener('change', function () {
      const opt = subjectSelect.options[subjectSelect.selectedIndex];
      const sem = opt ? opt.getAttribute('data-semester') : null;
      if (sem) semesterSelect.value = sem;
    });
  }

  // Drag & drop file upload on the Upload Notes page
  const dropzone = document.getElementById('dropzone');
  const fileInput = document.getElementById('document');
  const dzText = document.getElementById('dz-text');

  if (dropzone && fileInput) {
    ['dragenter', 'dragover'].forEach(evt => {
      dropzone.addEventListener(evt, function (e) {
        e.preventDefault();
        dropzone.classList.add('dragover');
      });
    });
    ['dragleave', 'drop'].forEach(evt => {
      dropzone.addEventListener(evt, function (e) {
        e.preventDefault();
        dropzone.classList.remove('dragover');
      });
    });
    dropzone.addEventListener('drop', function (e) {
      if (e.dataTransfer.files.length) {
        fileInput.files = e.dataTransfer.files;
        updateFileName();
      }
    });
    fileInput.addEventListener('change', updateFileName);

    function updateFileName() {
      if (fileInput.files.length && dzText) {
        dzText.innerHTML = 'Selected: <strong>' + fileInput.files[0].name + '</strong>';
      }
    }
  }

  // ---- Client-side validation for the Sign Up form (no layout change) ----
  const signupForm = document.querySelector('form[action="register.php"]');
  if (signupForm) {
    const nameInput = signupForm.querySelector('input[name="full_name"]');
    const emailInput = signupForm.querySelector('input[name="email"]');
    const usernameInput = signupForm.querySelector('input[name="username"]');
    const pwInput = signupForm.querySelector('input[name="password"]');
    const confirmInput = signupForm.querySelector('input[name="confirm_password"]');

    function setInvalid(input, isInvalid, msg) {
      if (!input) return;
      if (isInvalid) {
        input.setCustomValidity(msg || ' ');
      } else {
        input.setCustomValidity('');
      }
    }

    if (nameInput) {
      const nameCheck = function () {
        const v = nameInput.value.trim();
        if (v === '') { setInvalid(nameInput, false); return; }
        setInvalid(nameInput, !/^[A-Za-z][A-Za-z\s'\-]{1,149}$/.test(v),
          'Full name must contain only letters (no numbers or special characters).');
      };
      nameInput.addEventListener('input', nameCheck);
      nameInput.addEventListener('blur', nameCheck);
    }

    if (emailInput) {
      const emailCheck = function () {
        const v = emailInput.value.trim();
        if (v === '') { setInvalid(emailInput, false); return; }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) {
          setInvalid(emailInput, true, 'Please enter a valid email address.');
        } else {
          setInvalid(emailInput, false);
        }
      };
      emailInput.addEventListener('input', emailCheck);
      emailInput.addEventListener('blur', emailCheck);
    }

    if (usernameInput) {
      const userCheck = function () {
        const v = usernameInput.value.trim();
if (v === '') { setInvalid(usernameInput, false); return; }
        setInvalid(usernameInput, !/^[A-Za-z][A-Za-z0-9_]{2,19}$/.test(v),
          'Username must be 3-20 characters, letters/numbers/underscores only, starting with a letter.');
      };
      usernameInput.addEventListener('input', userCheck);
      usernameInput.addEventListener('blur', userCheck);
    }

    if (pwInput && confirmInput) {
      const pwCheck = function () {
        const v = pwInput.value;
        if (v === '') { setInvalid(pwInput, false); return; }
        if (v.length < 8) {
          setInvalid(pwInput, true, 'Password must be at least 8 characters long.');
        } else if (!/[A-Za-z]/.test(v) || !/[0-9]/.test(v)) {
          setInvalid(pwInput, true, 'Password must contain at least one letter and one number.');
        } else {
          setInvalid(pwInput, false);
        }
        if (confirmInput.value !== '' && confirmInput.value !== v) {
          setInvalid(confirmInput, true, 'Passwords do not match.');
        } else {
          setInvalid(confirmInput, false);
        }
      };
      const confirmCheck = function () {
        if (confirmInput.value !== pwInput.value) {
          setInvalid(confirmInput, true, 'Passwords do not match.');
        } else {
          setInvalid(confirmInput, false);
        }
      };
      pwInput.addEventListener('input', pwCheck);
      pwInput.addEventListener('blur', pwCheck);
      confirmInput.addEventListener('input', confirmCheck);
      confirmInput.addEventListener('blur', confirmCheck);
    }

    // Because the form uses `novalidate`, run the validation again on submit
    // and block submission if any field is invalid so the user sees the error
    // immediately and can correct it (e.g. numbers in the Full Name field).
    signupForm.addEventListener('submit', function (e) {
      // Re-run each field's check so validity is up to date.
      if (nameInput) nameInput.dispatchEvent(new Event('blur'));
      if (emailInput) emailInput.dispatchEvent(new Event('blur'));
      if (usernameInput) usernameInput.dispatchEvent(new Event('blur'));
      if (pwInput) pwInput.dispatchEvent(new Event('blur'));
      if (confirmInput) confirmInput.dispatchEvent(new Event('blur'));

      const invalidFields = signupForm.querySelectorAll(':invalid');
      if (invalidFields.length > 0) {
        e.preventDefault();
        e.stopPropagation();
        // Show the first invalid field's message and focus it so the user can correct it.
        if (invalidFields[0].reportValidity) {
          invalidFields[0].reportValidity();
        }
        invalidFields[0].focus();
      }
    });
  }
});
