/* ═══════════════════════════════════════════════════════════
   LABSAY PDF 2.0 — Core Utilities
   ═══════════════════════════════════════════════════════════ */

const API_BASE = window.location.origin + window.location.pathname.replace(/\/[^/]*$/, '') + '/index.php';

// ── Auth helpers ──────────────────────────────────────────────────────────────

const Auth = {
  getToken()    { return localStorage.getItem('lp_token'); },
  setToken(t)   { localStorage.setItem('lp_token', t); },
  removeToken() { localStorage.removeItem('lp_token'); },

  getUser()     { try { return JSON.parse(localStorage.getItem('lp_user') || 'null'); } catch { return null; } },
  setUser(u)    { localStorage.setItem('lp_user', JSON.stringify(u)); },
  removeUser()  { localStorage.removeItem('lp_user'); },

  isLoggedIn()  { return !!this.getToken(); },

  logout() {
    this.removeToken();
    this.removeUser();
    window.location.href = 'login.html';
  },

  requireLogin() {
    if (!this.isLoggedIn()) {
      window.location.href = 'login.html';
    }
  },

  requireGuest() {
    if (this.isLoggedIn()) {
      window.location.href = 'dashboard.html';
    }
  },
};

// ── API wrapper ───────────────────────────────────────────────────────────────

const API = {
  async request(path, options = {}) {
    const token = Auth.getToken();

    const headers = {
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(options.headers || {}),
    };

    // Don't override Content-Type for FormData
    if (options.body instanceof FormData) {
      delete headers['Content-Type'];
    }

    try {
      const res = await fetch(API_BASE + path, { ...options, headers });
      const data = await res.json().catch(() => ({ success: false, message: 'Invalid server response' }));
      return { ok: res.ok, status: res.status, data };
    } catch (err) {
      return { ok: false, status: 0, data: { success: false, message: 'Network error' } };
    }
  },

  get(path)          { return this.request(path, { method: 'GET' }); },
  post(path, body)   { return this.request(path, { method: 'POST', body: JSON.stringify(body) }); },
  delete(path)       { return this.request(path, { method: 'DELETE' }); },
  upload(path, form) { return this.request(path, { method: 'POST', body: form, headers: {} }); },
};

// ── Toast notifications ───────────────────────────────────────────────────────

const Toast = {
  _container: null,

  _ensure() {
    if (!this._container) {
      this._container = document.createElement('div');
      this._container.id = 'toast-container';
      document.body.appendChild(this._container);
    }
    return this._container;
  },

  show(message, type = 'info', duration = 3500) {
    const icons = { success: 'fa-circle-check', error: 'fa-circle-xmark', info: 'fa-circle-info', warning: 'fa-triangle-exclamation' };
    const container = this._ensure();

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `
      <i class="fa-solid ${icons[type] || icons.info} toast-icon"></i>
      <span>${message}</span>
    `;

    container.appendChild(toast);

    setTimeout(() => {
      toast.classList.add('removing');
      setTimeout(() => toast.remove(), 300);
    }, duration);
  },

  success(msg) { this.show(msg, 'success'); },
  error(msg)   { this.show(msg, 'error', 4500); },
  info(msg)    { this.show(msg, 'info'); },
  warning(msg) { this.show(msg, 'warning'); },
};

// ── Formatters ────────────────────────────────────────────────────────────────

function formatBytes(bytes, decimals = 1) {
  if (!bytes || bytes === 0) return '0 B';
  const k = 1024;
  const sizes = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(k));
  return parseFloat((bytes / Math.pow(k, i)).toFixed(decimals)) + ' ' + sizes[i];
}

function formatDate(dateStr) {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function formatDateTime(dateStr) {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  return d.toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function toolBadge(tool) {
  const map = {
    upload:   { label: 'Upload',   cls: 'badge-primary' },
    merge:    { label: 'Merge',    cls: 'badge-success' },
    split:    { label: 'Split',    cls: 'badge-warning' },
    compress: { label: 'Compress', cls: 'badge-muted' },
    rotate:   { label: 'Rotate',   cls: 'badge-muted' },
    convert:  { label: 'Convert',  cls: 'badge-muted' },
  };
  const t = map[tool] || { label: tool, cls: 'badge-muted' };
  return `<span class="badge ${t.cls}">${t.label}</span>`;
}

// ── Drag & Drop helper ────────────────────────────────────────────────────────

function initDropZone(zoneEl, inputEl, onFiles) {
  zoneEl.addEventListener('dragover', (e) => {
    e.preventDefault();
    zoneEl.classList.add('drag-over');
  });

  zoneEl.addEventListener('dragleave', () => {
    zoneEl.classList.remove('drag-over');
  });

  zoneEl.addEventListener('drop', (e) => {
    e.preventDefault();
    zoneEl.classList.remove('drag-over');
    onFiles(Array.from(e.dataTransfer.files));
  });

  if (inputEl) {
    inputEl.addEventListener('change', () => {
      onFiles(Array.from(inputEl.files));
    });
  }
}

// ── Modal helper ──────────────────────────────────────────────────────────────

function openModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.add('open');
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}

// ── Sidebar toggle ────────────────────────────────────────────────────────────

function initSidebar() {
  const sidebar   = document.getElementById('sidebar');
  const backdrop  = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('sidebarToggle');

  if (!sidebar) return;

  function open() {
    sidebar.classList.add('open');
    if (backdrop) backdrop.classList.add('open');
  }

  function close() {
    sidebar.classList.remove('open');
    if (backdrop) backdrop.classList.remove('open');
  }

  if (toggleBtn) toggleBtn.addEventListener('click', open);
  if (backdrop)  backdrop.addEventListener('click', close);
}

// Export for module use
window.Auth  = Auth;
window.API   = API;
window.Toast = Toast;
window.formatBytes    = formatBytes;
window.formatDate     = formatDate;
window.formatDateTime = formatDateTime;
window.toolBadge      = toolBadge;
window.initDropZone   = initDropZone;
window.openModal      = openModal;
window.closeModal     = closeModal;
window.initSidebar    = initSidebar;
