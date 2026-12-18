(() => {
  'use strict';

  const publicButton = document.querySelector('[data-public-menu]');
  const publicNav = document.querySelector('[data-public-nav]');
  if (publicButton && publicNav) {
    const closePublic = () => {
      publicNav.classList.remove('open');
      publicButton.setAttribute('aria-expanded', 'false');
    };
    publicButton.addEventListener('click', () => {
      const open = publicNav.classList.toggle('open');
      publicButton.setAttribute('aria-expanded', String(open));
    });
    publicNav.querySelectorAll('a').forEach(link => link.addEventListener('click', closePublic));
    document.addEventListener('click', event => {
      if (!publicNav.contains(event.target) && !publicButton.contains(event.target)) closePublic();
    });
  }

  const sidebarOpen = document.querySelector('[data-sidebar-open]');
  const sidebar = document.querySelector('#app-sidebar');
  const closeSidebar = () => {
    document.body.classList.remove('sidebar-open');
    if (sidebarOpen) sidebarOpen.setAttribute('aria-expanded', 'false');
  };
  if (sidebarOpen && sidebar) {
    sidebarOpen.setAttribute('aria-expanded', 'false');
    sidebarOpen.addEventListener('click', () => {
      document.body.classList.add('sidebar-open');
      sidebarOpen.setAttribute('aria-expanded', 'true');
      const close = sidebar.querySelector('[data-sidebar-close]');
      if (close) close.focus();
    });
  }
  document.querySelectorAll('[data-sidebar-close]').forEach(button => button.addEventListener('click', closeSidebar));
  if (sidebar) sidebar.querySelectorAll('.nav-link').forEach(link => link.addEventListener('click', closeSidebar));

  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    closeSidebar();
    if (publicNav) publicNav.classList.remove('open');
    if (publicButton) publicButton.setAttribute('aria-expanded', 'false');
  });

  document.querySelectorAll('[data-dismiss]').forEach(button => {
    button.addEventListener('click', () => {
      const alert = button.closest('.alert');
      if (alert) alert.remove();
    });
  });

  document.querySelectorAll('[data-demo-email]').forEach(button => {
    button.addEventListener('click', () => {
      const email = document.querySelector('#email');
      const password = document.querySelector('#password');
      if (email) email.value = button.dataset.demoEmail || '';
      if (password) password.value = button.dataset.demoPassword || '';
      if (email) email.focus();
    });
  });

  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const input = button.parentElement ? button.parentElement.querySelector('input') : null;
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
      if (form.dataset.confirmed === 'true') return;
      if (!window.confirm(form.dataset.confirm || 'Continue with this demo action?')) {
        event.preventDefault();
        return;
      }
      form.dataset.confirmed = 'true';
    });
  });

  document.querySelectorAll('[data-history-back]').forEach(button => {
    button.addEventListener('click', () => window.history.back());
  });

  document.querySelectorAll('[data-fill-reference]').forEach(button => {
    button.addEventListener('click', () => {
      const input = document.querySelector('#reference');
      if (!input) return;
      input.value = button.dataset.fillReference || '';
      if (input.form) input.form.requestSubmit();
    });
  });

  document.querySelectorAll('[data-date-input]').forEach(input => {
    input.addEventListener('change', () => {
      if (input.form) input.form.requestSubmit();
    });
  });

  const customerSelect = document.querySelector('[data-challan-customer]');
  const vehicleSelect = document.querySelector('[data-challan-vehicle]');
  if (customerSelect && vehicleSelect) {
    const filterVehicles = () => {
      const userId = customerSelect.value;
      let selectedVisible = false;
      Array.from(vehicleSelect.options).forEach(option => {
        if (!option.value) return;
        const visible = Boolean(userId) && option.dataset.userId === userId;
        option.hidden = !visible;
        option.disabled = !visible;
        if (option.selected && visible) selectedVisible = true;
        if (option.selected && !visible) option.selected = false;
      });
      if (!selectedVisible) vehicleSelect.value = '';
    };
    customerSelect.addEventListener('change', filterVehicles);
    filterVehicles();
  }
})();
