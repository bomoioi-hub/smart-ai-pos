/* Pencari produk yang dapat dipakai ulang untuk form dokumen (penyesuaian, transfer, PO, retur).
 * new ItemPicker({ input: '#pick', url: '...', location: () => locId, onPick: product => {...} })
 * Mendukung barcode scanner: scan + Enter langsung menambahkan bila hasil tunggal.
 */
window.ItemPicker = function (opt) {
  const input = document.querySelector(opt.input);
  const box = document.createElement('div');
  box.className = 'list-group shadow position-absolute w-100'; box.style.zIndex = 60; box.style.maxHeight = '320px'; box.style.overflow = 'auto';
  input.parentElement.style.position = 'relative'; input.parentElement.appendChild(box);
  let timer, list = [], idx = -1;
  const esc = s => $('<div>').text(s == null ? '' : s).html();
  function fetch(auto) {
    const q = input.value.trim(); if (!q) { box.innerHTML = ''; return; }
    $.get(opt.url, { q, location: opt.location ? opt.location() : '' }).done(res => {
      list = res; idx = res.length ? 0 : -1;
      if (auto && res.length === 1) return pick(res[0]);
      box.innerHTML = res.length ? '' : '<div class="list-group-item small text-muted">Tidak ditemukan</div>';
      res.forEach((p, i) => {
        const a = document.createElement('a'); a.href = '#'; a.className = 'list-group-item list-group-item-action small' + (i === 0 ? ' active' : '');
        a.innerHTML = `<div class="d-flex justify-content-between"><b>${esc(p.name)}</b><span>${p.stock_at !== null && p.stock_at !== undefined ? 'stok lokasi ' + fmtQty(p.stock_at) : 'stok ' + fmtQty(p.stock)} ${esc(p.unit)}</span></div><div class="text-muted">${esc(p.barcode || p.code)}</div>`;
        a.onclick = e => { e.preventDefault(); pick(p); }; box.appendChild(a);
      });
    });
  }
  function pick(p) { box.innerHTML = ''; input.value = ''; opt.onPick(p); input.focus(); }
  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(fetch, 250); });
  input.addEventListener('keydown', e => {
    const items = box.querySelectorAll('.list-group-item-action');
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!items.length) return; idx = Math.max(0, Math.min(items.length - 1, idx + (e.key === 'ArrowDown' ? 1 : -1))); items.forEach((it, i) => it.classList.toggle('active', i === idx)); }
    if (e.key === 'Enter') { e.preventDefault(); if (items.length && idx >= 0 && list[idx]) pick(list[idx]); else fetch(true); }
    if (e.key === 'Escape') box.innerHTML = '';
  });
  document.addEventListener('click', e => { if (!input.parentElement.contains(e.target)) box.innerHTML = ''; });
};
