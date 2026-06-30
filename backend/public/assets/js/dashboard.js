/* ═══════════════════════════════════════════════════════════
   LABSAY PDF 2.0 — Dashboard Logic
   ═══════════════════════════════════════════════════════════ */

let allFiles   = [];
let filterTool = 'all';
let sortBy     = 'newest';
let searchQ    = '';

// ── Boot ──────────────────────────────────────────────────────────────────────

document.addEventListener('DOMContentLoaded', () => {
  Auth.requireLogin();
  initSidebar();
  loadUser();
  loadFiles();
  bindSearch();
  bindUploadZone();
});

// ── User info ─────────────────────────────────────────────────────────────────

async function loadUser() {
  const { ok, data } = await API.get('/me');

  if (!ok || !data.success) {
    Auth.logout();
    return;
  }

  const u = data.user;
  Auth.setUser(u);

  setEl('userName',    u.name);
  setEl('userEmail',   u.email);
  setEl('userRole',    u.role);

  // Avatar initial
  const avatarEls = document.querySelectorAll('.sidebar-avatar');
  avatarEls.forEach(el => {
    if (u.avatar) {
      el.innerHTML = `<img src="assets/images/avatars/${u.avatar}" alt="avatar" style="width:100%;height:100%;object-fit:cover;border-radius:50%">`;
    } else {
      el.textContent = u.name.charAt(0).toUpperCase();
    }
  });

  // Storage bar
  const used  = parseInt(u.storage_used)  || 0;
  const limit = parseInt(u.storage_limit) || 536870912;
  const pct   = Math.min(100, Math.round((used / limit) * 100));

  setEl('storageUsed',  formatBytes(used));
  setEl('storageLimit', formatBytes(limit));
  setEl('storagePct',   pct + '%');

  const bar = document.getElementById('storageBar');
  if (bar) {
    bar.style.width = pct + '%';
    if (pct > 80) bar.style.background = 'var(--danger)';
    else if (pct > 60) bar.style.background = 'var(--warning)';
  }
}

// ── Files ─────────────────────────────────────────────────────────────────────

async function loadFiles() {
  showSkeleton();

  const { ok, data } = await API.get('/files');

  if (!ok || !data.success) {
    Toast.error('Failed to load files');
    return;
  }

  allFiles = data.files || [];
  updateStats();
  renderFiles();
}

function updateStats() {
  setEl('statTotal',  allFiles.length);
  setEl('statMerges', allFiles.filter(f => f.tool_used === 'merge').length);
  setEl('statSplits', allFiles.filter(f => f.tool_used === 'split').length);

  const totalSize = allFiles.reduce((s, f) => s + parseInt(f.file_size || 0), 0);
  setEl('statSize', formatBytes(totalSize));
}

function renderFiles() {
  const tbody = document.getElementById('filesBody');
  if (!tbody) return;

  let list = [...allFiles];

  // Filter
  if (filterTool !== 'all') {
    list = list.filter(f => f.tool_used === filterTool);
  }

  // Search
  if (searchQ) {
    const q = searchQ.toLowerCase();
    list = list.filter(f => f.original_name.toLowerCase().includes(q));
  }

  // Sort
  list.sort((a, b) => {
    if (sortBy === 'newest')  return new Date(b.created_at) - new Date(a.created_at);
    if (sortBy === 'oldest')  return new Date(a.created_at) - new Date(b.created_at);
    if (sortBy === 'name')    return a.original_name.localeCompare(b.original_name);
    if (sortBy === 'size')    return parseInt(b.file_size) - parseInt(a.file_size);
    return 0;
  });

  if (list.length === 0) {
    tbody.innerHTML = `
      <tr>
        <td colspan="6">
          <div class="empty-state">
            <i class="fa-solid fa-folder-open"></i>
            <h3>No files found</h3>
            <p>${searchQ ? 'Try a different search term' : 'Upload your first PDF to get started'}</p>
          </div>
        </td>
      </tr>`;
    return;
  }

  tbody.innerHTML = list.map(f => `
    <tr data-id="${f.id}">
      <td>
        <div class="file-name-cell">
          <div class="file-icon"><i class="fa-solid fa-file-pdf"></i></div>
          <div>
            <div class="file-title" title="${esc(f.original_name)}">${esc(f.original_name)}</div>
            <div class="file-size">${formatBytes(f.file_size)}${f.page_count > 0 ? ' · ' + f.page_count + ' pages' : ''}</div>
          </div>
        </div>
      </td>
      <td>${toolBadge(f.tool_used)}</td>
      <td style="color:var(--text-muted);font-size:0.8rem">${formatDateTime(f.created_at)}</td>
      <td style="color:var(--text-muted);font-size:0.8rem">${formatBytes(f.file_size)}</td>
      <td>
        <div class="action-btns">
          <button class="btn btn-secondary btn-sm btn-icon" title="Download" onclick="downloadFile(${f.id})">
            <i class="fa-solid fa-download"></i>
          </button>
          <button class="btn btn-secondary btn-sm btn-icon" title="Rename" onclick="openRename(${f.id}, '${esc(f.original_name)}')">
            <i class="fa-solid fa-pen"></i>
          </button>
          <button class="btn btn-secondary btn-sm btn-icon" title="Duplicate" onclick="duplicateFile(${f.id})">
            <i class="fa-solid fa-copy"></i>
          </button>
          <button class="btn btn-danger btn-sm btn-icon" title="Delete" onclick="deleteFile(${f.id})">
            <i class="fa-solid fa-trash"></i>
          </button>
        </div>
      </td>
    </tr>
  `).join('');
}

// ── Actions ───────────────────────────────────────────────────────────────────

async function downloadFile(id) {
  const token = Auth.getToken();
  window.location.href = `${API_BASE}/download?id=${id}&token=${token}`;
  Toast.info('Starting download…');
}

async function deleteFile(id) {
  if (!confirm('Delete this file permanently?')) return;

  const { ok, data } = await API.get(`/delete?id=${id}`);

  if (ok && data.success) {
    Toast.success('File deleted');
    allFiles = allFiles.filter(f => f.id != id);
    updateStats();
    renderFiles();
  } else {
    Toast.error(data.message || 'Delete failed');
  }
}

async function duplicateFile(id) {
  const { ok, data } = await API.post('/duplicate', { id });

  if (ok && data.success) {
    Toast.success('File duplicated');
    loadFiles();
  } else {
    Toast.error(data.message || 'Duplicate failed');
  }
}

// ── Rename Modal ──────────────────────────────────────────────────────────────

let renameId = null;

function openRename(id, currentName) {
  renameId = id;
  const inp = document.getElementById('renameInput');
  if (inp) inp.value = currentName.replace(/\.pdf$/i, '');
  openModal('renameModal');
  setTimeout(() => inp && inp.focus(), 100);
}

async function submitRename() {
  const inp  = document.getElementById('renameInput');
  const name = inp ? inp.value.trim() : '';

  if (!name) { Toast.warning('Enter a file name'); return; }

  const { ok, data } = await API.post('/rename', { id: renameId, name });

  if (ok && data.success) {
    Toast.success('File renamed');
    closeModal('renameModal');
    const file = allFiles.find(f => f.id == renameId);
    if (file) file.original_name = data.name || name + '.pdf';
    renderFiles();
  } else {
    Toast.error(data.message || 'Rename failed');
  }
}

// ── Upload ────────────────────────────────────────────────────────────────────

function bindUploadZone() {
  const zone = document.getElementById('uploadZone');
  const inp  = document.getElementById('uploadInput');
  if (!zone || !inp) return;

  initDropZone(zone, inp, handleUploadFiles);
}

async function handleUploadFiles(files) {
  const pdfs = files.filter(f => f.name.toLowerCase().endsWith('.pdf'));

  if (pdfs.length === 0) {
    Toast.warning('Please select PDF files only');
    return;
  }

  for (const file of pdfs) {
    await uploadSingle(file);
  }

  loadFiles();
}

async function uploadSingle(file) {
  const form = new FormData();
  form.append('file', file);

  Toast.info(`Uploading ${file.name}…`);

  const { ok, data } = await API.upload('/upload', form);

  if (ok && data.success) {
    Toast.success(`${file.name} uploaded`);
  } else {
    Toast.error(data.message || `Failed to upload ${file.name}`);
  }
}

// ── Search / Filter / Sort ────────────────────────────────────────────────────

function bindSearch() {
  const inp = document.getElementById('searchInput');
  if (!inp) return;

  let timer;
  inp.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
      searchQ = inp.value.trim();
      renderFiles();
    }, 250);
  });
}

function setFilter(val) {
  filterTool = val;
  document.querySelectorAll('.filter-btn').forEach(b => {
    b.classList.toggle('active', b.dataset.filter === val);
  });
  renderFiles();
}

function setSort(val) {
  sortBy = val;
  renderFiles();
}

// ── Helpers ───────────────────────────────────────────────────────────────────

function showSkeleton() {
  const tbody = document.getElementById('filesBody');
  if (!tbody) return;
  tbody.innerHTML = Array(5).fill(`
    <tr>
      <td><div class="skeleton" style="height:36px;border-radius:8px">&nbsp;</div></td>
      <td><div class="skeleton" style="height:24px;width:60px;border-radius:6px">&nbsp;</div></td>
      <td><div class="skeleton" style="height:20px;width:100px;border-radius:6px">&nbsp;</div></td>
      <td><div class="skeleton" style="height:20px;width:60px;border-radius:6px">&nbsp;</div></td>
      <td><div class="skeleton" style="height:32px;width:120px;border-radius:8px">&nbsp;</div></td>
    </tr>
  `).join('');
}

function setEl(id, val) {
  const el = document.getElementById(id);
  if (el) el.textContent = val;
}

function esc(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}
