(() => {
  'use strict';

  for (const form of document.querySelectorAll('[data-account], .customer-profile form')) {
    const rules = form.querySelector('[data-password-rules]');
    const password = form.elements.new_password || form.elements.password;
    const confirm = form.elements.password_confirm;
    function strength() {
      const value = password.value;
      const checks = [Array.from(value).length >= 8, /[a-z]/.test(value) && /[A-Z]/.test(value), /\d/.test(value)];
      rules.querySelector('meter').value = checks.filter(Boolean).length;
      rules.querySelectorAll('span').forEach((item,i) => item.classList.toggle('met', checks[i]));
      return checks.every(Boolean);
    }
    if (rules) strength();
    const fields = [...form.querySelectorAll('input[name]:not([type=hidden]):not([hidden]), select, textarea')];
    function validate(input) {
      if (input.disabled) return true;
      const profile = form.id === 'data-profil';
      const value = profile ? input.value.trim() : input.value;
      let message = '';
      if (input.validity.valueMissing || (input.required && !value.trim() && input.autocomplete !== 'current-password')) {
        const messages = {
          name:'Nama lengkap wajib diisi.', email:'Email wajib diisi.', job_title:'Jabatan atau bagian wajib diisi.',
          phone:'Nomor kontak wajib diisi.', company_name:'Nama perusahaan wajib diisi.',
          company_established_date:'Tanggal berdiri perusahaan wajib diisi.', gender:'Jenis kelamin wajib dipilih.',
          address_detail:'Detail alamat wajib diisi.'
        };
        message = profile && input.dataset.level ? 'Silakan pilih ' + input.dataset.placeholder.slice(6) + '.'
          : (profile && messages[input.name]) || 'Bagian ini wajib diisi.';
      }
      else if (profile && input.name === 'email' && (input.validity.typeMismatch || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)))
        message = 'Masukkan alamat email yang valid.';
      else if (profile && ['name','company_name','job_title','province_name','regency_name','district_name','village_name'].includes(input.name) && !/\p{L}/u.test(value))
        message = 'Masukkan data yang mengandung huruf.';
      else if (profile && input.name === 'address_detail' && !/[\p{L}\p{N}]/u.test(value)) message = 'Masukkan detail alamat yang jelas.';
      else if (profile && input.name === 'phone' && !/[1-9]/.test(value)) message = 'Masukkan nomor kontak yang valid.';
      else if (rules && input === password && (!strength() || new TextEncoder().encode(value).length > 72))
        message = 'Penuhi ketiga syarat password, maksimal 72 byte.';
      else if (rules && input === password && value === form.elements.old_password?.value) message = 'Gunakan password yang berbeda.';
      else if (input === confirm && value !== password.value) message = 'Konfirmasi password belum sesuai.';
      else if (['npwp','nik_npwp'].includes(input.name) && (/[^0-9.\s-]/.test(value) || !/^\d{15,16}$/.test(value.replace(/\D/g,''))))
        message = 'Masukkan 15 atau 16 digit tanpa huruf.';
      else if (input.name === 'phone' && (!/^\+?[0-9 ()-]+$/.test(value.trim()) || !/^\d{8,15}$/.test(value.replace(/\D/g,''))))
        message = 'Masukkan nomor HP 8–15 digit.';
      else if (!input.validity.valid) message = input.validationMessage;
      const field = input.closest('.field');
      if (!field) return !message;
      let error = field.querySelector('.employee-error');
      if (!error && message) {
        error = document.createElement('p');
        error.className = 'employee-error';
        error.id = 'error-' + document.querySelectorAll('.employee-error').length;
        error.setAttribute('aria-live','polite');
        field.append(error);
        field.querySelectorAll('input,select,textarea').forEach(el =>
          el.setAttribute('aria-describedby', [el.getAttribute('aria-describedby'),error.id].filter(Boolean).join(' ')));
      }
      if (error) error.textContent = message;
      if (input.type === 'radio') field.querySelectorAll('input').forEach(el => el.setAttribute('aria-invalid',String(!!message)));
      else input.setAttribute('aria-invalid',String(!!message));
      return !message;
    }
    let firstError;
    for (const input of fields) {
      const serverError = input.closest('.field')?.querySelector('.employee-error:not(:empty)');
      if (serverError) {
        input.setAttribute('aria-invalid','true');
        input.setAttribute('aria-describedby',serverError.id);
        firstError ||= input;
      }
      input.addEventListener('blur', event => {
        if (event.relatedTarget?.closest('[data-auth-type], [data-auth-switch]')) return;
        if (input.value && !form.hidden && !form.closest('[inert]')) validate(input);
      });
      input.addEventListener('input', () => {
        if (rules && input === password) {
          strength();
          if (confirm.value) validate(confirm);
        }
        if (input.type === 'radio' || input.hasAttribute('aria-invalid')) validate(input);
      });
    }
    if (firstError) {
      const focusError = () => window.AntrianControls?.focus(firstError);
      if (!firstError.disabled) focusError();
      else firstError.closest('[data-regions]')?.addEventListener('regions-ready',focusError,{once:true});
    }
    form.noValidate = true;
    form.addEventListener('submit', event => {
      const invalid = fields.filter(input => !validate(input));
      if (!invalid.length) return;
      event.preventDefault();
      if (window.AntrianControls) window.AntrianControls.focus(invalid[0]);
      else invalid[0].focus();
    });
  }
})();
