/* SMARTMART AI POS — logika layar kasir.
 * Server adalah sumber kebenaran: setiap perubahan keranjang dihitung ulang via /pos/calculate.
 * Setiap keranjang memiliki client_uuid sehingga klik ganda / jaringan putus tidak membuat transaksi ganda.
 */
(function () {
  'use strict';
  const U = window.POS.urls;
  const state = { items: [], customer: null, trxDiscount: 0, voucher: null, redeemPoints: 0, heldId: null, calc: null, uuid: newUuid(), selected: -1, auth: null, busy: false };
  const $scan = $('#scan'), $results = $('#searchResults');
  let searchIndex = -1, calcTimer = null;

  // crypto.randomUUID hanya ada di "secure context"; akses LAN via http://IP tidak termasuk, jadi pakai getRandomValues.
  function newUuid() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map(x => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
  }
  const esc = s => $('<div>').text(s == null ? '' : String(s)).html();
  const focusScan = () => setTimeout(() => $scan.trigger('focus'), 30);

  // ---------- Scan & pencarian ----------
  $scan.on('keydown', function (e) {
    const items = $results.children('.list-group-item');
    if (e.key === 'ArrowDown' && items.length) { e.preventDefault(); searchIndex = Math.min(items.length - 1, searchIndex + 1); highlight(items); return; }
    if (e.key === 'ArrowUp' && items.length) { e.preventDefault(); searchIndex = Math.max(0, searchIndex - 1); highlight(items); return; }
    if (e.key === 'Enter') {
      e.preventDefault();
      if (items.length && searchIndex >= 0) { items.eq(searchIndex).trigger('click'); return; }
      const v = $scan.val().trim();
      if (!v) { if (state.items.length) openPay(); return; }
      lookup(v);
    }
  });
  let typing;
  $scan.on('input', function () {
    clearTimeout(typing);
    const v = this.value.trim();
    if (v.length < 2 || /^\d{6,}$/.test(v)) { $results.addClass('d-none'); return; } // angka panjang = kemungkinan barcode, tunggu Enter
    typing = setTimeout(() => search(v), 220);
  });
  function highlight(items) { items.removeClass('active').eq(searchIndex).addClass('active')[0]?.scrollIntoView({ block: 'nearest' }); }

  function lookup(code) {
    $.get(U.scan, { code }).done(p => { addItem(p, qtyInput()); $scan.val(''); $results.addClass('d-none'); })
      .fail(xhr => { if (xhr.status === 404) { search(code, true); } else { apiError(xhr); } });
  }
  function search(q, fromEnter) {
    $.get(U.search, { q }).done(list => {
      $results.empty(); searchIndex = list.length ? 0 : -1;
      if (!list.length) { $results.html('<div class="list-group-item text-muted">Produk tidak ditemukan</div>').removeClass('d-none'); if (fromEnter) beep(); return; }
      if (fromEnter && list.length === 1) { addItem(list[0], qtyInput()); $scan.val(''); $results.addClass('d-none'); return; }
      list.forEach(p => {
        $('<a href="#" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">')
          .html(`<div><div class="fw-semibold">${esc(p.name)}</div><div class="small text-muted">${esc(p.barcode || p.code)} · stok ${fmtQty(p.stock)} ${esc(p.unit)}</div></div><div class="fw-bold">${rupiah(p.price)}</div>`)
          .on('click', e => { e.preventDefault(); addItem(p, qtyInput()); $scan.val(''); $results.addClass('d-none'); focusScan(); })
          .appendTo($results);
      });
      highlight($results.children()); $results.removeClass('d-none');
    });
  }
  function qtyInput() { const q = parseFloat($('#scanQty').val()) || 1; $('#scanQty').val(1); return q; }
  $(document).on('click', e => { if (!$(e.target).closest('.pos-scan').length) $results.addClass('d-none'); });

  // ---------- Keranjang ----------
  function addItem(p, qty) {
    const ex = state.items.findIndex(i => i.product_id === p.product_id);
    if (ex >= 0) { state.items[ex].qty = round3(state.items[ex].qty + qty); state.selected = ex; }
    else { state.items.push({ ...p, qty: qty, discount_amount: 0 }); state.selected = state.items.length - 1; }
    const it = state.items[state.selected];
    if (it.qty > it.stock) toast('warning', `Stok ${it.name} tinggal ${fmtQty(it.stock)} ${it.unit}`);
    render(); recalc();
  }
  const round3 = v => Math.round(v * 1000) / 1000;
  function setQty(i, q) {
    q = round3(Math.max(0, q));
    if (!state.items[i].decimal) q = Math.round(q);
    if (q <= 0) { state.items.splice(i, 1); state.selected = Math.min(state.selected, state.items.length - 1); }
    else state.items[i].qty = q;
    render(); recalc();
  }
  function render() {
    const $b = $('#cartBody').empty();
    $('#cartEmpty').toggleClass('d-none', state.items.length > 0);
    const lines = state.calc ? state.calc.lines : [];
    state.items.forEach((it, i) => {
      const line = lines.find(l => l.product_id === it.product_id) || {};
      const tr = $(`<tr class="${i === state.selected ? 'selected' : ''}">
        <td class="text-muted">${i + 1}</td>
        <td><div class="fw-semibold">${esc(it.name)}</div><div class="small text-muted">${esc(it.barcode || it.code)}${line.price_type === 'wholesale' ? ' · <span class="text-primary">harga grosir</span>' : ''}</div>${line.promo_label ? `<div class="promo"><i class="bi bi-tag-fill"></i> ${esc(line.promo_label)} −${rupiah(line.promo_discount)}</div>` : ''}</td>
        <td class="num">${rupiah(line.unit_price ?? it.price)}</td>
        <td><div class="qty-box"><button class="btn btn-sm btn-light border minus" tabindex="-1">−</button><input class="form-control form-control-sm qty" type="number" step="${it.decimal ? '0.001' : '1'}" min="0" value="${it.qty}"><button class="btn btn-sm btn-light border plus" tabindex="-1">+</button></div><div class="text-center small text-muted">${esc(it.unit)}</div></td>
        <td class="num"><a href="#" class="disc small">${it.discount_amount ? '−' + rupiah(it.discount_amount) : '<i class="bi bi-plus-circle"></i>'}</a></td>
        <td class="num fw-semibold">${rupiah(line.line_total ?? it.qty * it.price)}</td>
        <td><button class="btn btn-sm btn-link text-danger del" tabindex="-1"><i class="bi bi-trash"></i></button></td></tr>`);
      tr.on('click', () => { state.selected = i; tr.addClass('selected').siblings().removeClass('selected'); });
      tr.find('.minus').on('click', () => setQty(i, it.qty - 1));
      tr.find('.plus').on('click', () => setQty(i, it.qty + 1));
      tr.find('.qty').on('change', function () { setQty(i, parseFloat(this.value) || 0); focusScan(); }).on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); this.blur(); } });
      tr.find('.del').on('click', () => { state.items.splice(i, 1); state.selected = -1; render(); recalc(); focusScan(); });
      tr.find('.disc').on('click', e => { e.preventDefault(); itemDiscount(i); });
      $b.append(tr);
    });
    $('#itemCount').text(state.items.reduce((s, i) => s + i.qty, 0).toLocaleString('id-ID'));
    $('#btnPay').prop('disabled', !state.items.length);
    const sel = $b.children().eq(state.selected)[0]; if (sel) sel.scrollIntoView({ block: 'nearest' });
  }

  function payload() {
    return {
      customer_id: state.customer ? state.customer.id : null,
      items: state.items.map(i => ({ product_id: i.product_id, qty: i.qty, discount_amount: i.discount_amount || 0 })),
      transaction_discount: state.trxDiscount || 0, voucher_code: state.voucher, redeem_points: state.redeemPoints || 0,
      held_id: state.heldId, authorization: state.auth,
    };
  }
  function recalc() {
    clearTimeout(calcTimer);
    if (!state.items.length) { state.calc = null; summary(); return; }
    calcTimer = setTimeout(() => {
      $.ajax({ url: U.calculate, method: 'POST', contentType: 'application/json', data: JSON.stringify(payload()) })
        .done(c => { state.calc = c; summary(); render(); })
        .fail(xhr => {
          const msg = xhr.responseJSON?.message || '';
          if (/voucher/i.test(msg)) { state.voucher = null; }
          if (/poin/i.test(msg)) { state.redeemPoints = 0; }
          apiError(xhr); if (/voucher|poin/i.test(msg)) recalc();
        });
    }, 120);
  }
  function summary() {
    const c = state.calc || { subtotal: 0, promo_discount: 0, item_discount: 0, transaction_discount: 0, voucher_discount: 0, points_discount: 0, tax_amount: 0, total: 0 };
    $('#sSubtotal').text(rupiah(c.subtotal));
    const row = (id, val, sel) => { $(id).toggleClass('d-none', !(val > 0)); $(sel).text('−' + rupiah(val)); };
    row('#rowPromo', c.promo_discount, '#sPromo'); row('#rowItemDisc', c.item_discount, '#sItemDisc'); row('#rowTrxDisc', c.transaction_discount, '#sTrxDisc');
    row('#rowVoucher', c.voucher_discount, '#sVoucher'); row('#rowPoints', c.points_discount, '#sPoints');
    $('#sVoucherCode').text(state.voucher || '');
    $('#rowTax').toggleClass('d-none', !(c.tax_amount > 0)); $('#sTax').text(rupiah(c.tax_amount)); if (c.tax_label) $('#sTaxLabel').text(c.tax_label);
    $('#sTotal').text(rupiah(c.total));
  }

  // ---------- Diskon / voucher / poin ----------
  async function askAuthIfNeeded(extraDiscount) {
    if (window.POS.canDiscount) return true;
    const c = state.calc; if (!c) return true;
    const base = Math.max(1, c.subtotal - c.promo_discount);
    const manual = (c.manual_discount_total || 0) + extraDiscount;
    if (manual / base * 100 <= window.POS.discountLimit + 0.0001) return true;
    return await authorize(`Diskon melebihi batas ${window.POS.discountLimit}% — butuh otorisasi supervisor.`);
  }
  async function authorize(text) {
    const r = await Swal.fire({ title: 'Otorisasi Supervisor', text, html: `<p class="small">${esc(text)}</p><input id="au" class="swal2-input" placeholder="Username supervisor"><input id="ap" type="password" class="swal2-input" placeholder="PIN / kata sandi">`,
      focusConfirm: false, showCancelButton: true, confirmButtonText: 'Setujui', cancelButtonText: 'Batal',
      preConfirm: () => ({ username: document.getElementById('au').value, pin: document.getElementById('ap').value }) });
    if (!r.isConfirmed) return false;
    state.auth = r.value; return true;
  }
  async function itemDiscount(i) {
    const it = state.items[i];
    const r = await Swal.fire({ title: 'Diskon item', text: it.name, input: 'text', inputLabel: 'Nominal (Rp) atau persen (mis. 10%)', inputValue: it.discount_amount || '', showCancelButton: true, confirmButtonText: 'Terapkan' });
    if (!r.isConfirmed) return focusScan();
    const line = state.calc?.lines.find(l => l.product_id === it.product_id);
    const gross = line ? line.gross - line.promo_discount : it.qty * it.price;
    let v = String(r.value).trim(); let amt = v.endsWith('%') ? Math.round(gross * parseFloat(v) / 100) : Math.round(parseFloat(v.replace(/\D/g, '')) || 0);
    amt = Math.min(Math.max(0, amt), gross);
    if (!(await askAuthIfNeeded(amt - (it.discount_amount || 0)))) return focusScan();
    it.discount_amount = amt; render(); recalc(); focusScan();
  }
  $('#btnTrxDisc').on('click', trxDiscount);
  async function trxDiscount() {
    if (!state.items.length) return;
    const r = await Swal.fire({ title: 'Diskon transaksi', input: 'text', inputLabel: 'Nominal (Rp) atau persen (mis. 5%)', inputValue: state.trxDiscount || '', showCancelButton: true, confirmButtonText: 'Terapkan' });
    if (!r.isConfirmed) return focusScan();
    const base = state.calc ? state.calc.subtotal - state.calc.promo_discount - state.calc.item_discount : 0;
    let v = String(r.value).trim(); let amt = v.endsWith('%') ? Math.round(base * parseFloat(v) / 100) : Math.round(parseFloat(v.replace(/\D/g, '')) || 0);
    amt = Math.min(Math.max(0, amt), base);
    if (!(await askAuthIfNeeded(amt - state.trxDiscount))) return focusScan();
    state.trxDiscount = amt; recalc(); focusScan();
  }
  $('#btnVoucher').on('click', async () => {
    const r = await Swal.fire({ title: 'Kode voucher', input: 'text', inputValue: state.voucher || '', showCancelButton: true, confirmButtonText: 'Gunakan', showDenyButton: !!state.voucher, denyButtonText: 'Hapus voucher' });
    if (r.isDenied) state.voucher = null; else if (r.isConfirmed) state.voucher = String(r.value).trim().toUpperCase() || null;
    recalc(); focusScan();
  });
  $('#btnPoints').on('click', async () => {
    if (!state.customer || !state.customer.is_member) return toast('info', 'Pilih pelanggan member terlebih dahulu');
    const r = await Swal.fire({ title: 'Tukar poin', html: `Saldo poin: <b>${state.customer.points}</b> (1 poin = ${rupiah(window.POS.pointValue)})`, input: 'number', inputValue: state.redeemPoints || '', inputAttributes: { min: 0, max: state.customer.points }, showCancelButton: true });
    if (r.isConfirmed) { state.redeemPoints = Math.min(state.customer.points, parseInt(r.value) || 0); recalc(); }
    focusScan();
  });

  // ---------- Pelanggan ----------
  const custModal = new bootstrap.Modal('#custModal');
  $('#btnCustomer').on('click', () => { custModal.show(); setTimeout(() => $('#custSearch').val('').trigger('focus').trigger('input'), 300); });
  $('#btnCustClear').on('click', () => { setCustomer(null); });
  let ct; $('#custSearch').on('input', function () { clearTimeout(ct); ct = setTimeout(() => $.get(U.customers, { q: this.value }).done(listCustomers), 200); })
    .on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $('#custResults .list-group-item').first().trigger('click'); } });
  function listCustomers(list) {
    const $r = $('#custResults').empty();
    list.forEach(c => $('<a href="#" class="list-group-item list-group-item-action">').html(`<div class="d-flex justify-content-between"><b>${esc(c.name)}</b>${c.is_member ? '<span class="badge text-bg-primary">Member</span>' : ''}</div><div class="small text-muted">${esc(c.phone || '')} ${esc(c.member_no || '')} ${c.is_member ? '· ' + c.points + ' poin' : ''}</div>`)
      .on('click', e => { e.preventDefault(); setCustomer(c); custModal.hide(); }).appendTo($r));
  }
  $('#newCustForm').on('submit', function (e) {
    e.preventDefault();
    $.post(U.customerStore, $(this).serialize()).done(c => { setCustomer(c); custModal.hide(); this.reset(); toast('success', 'Member baru terdaftar'); }).fail(apiError);
  });
  function setCustomer(c) {
    state.customer = c; state.redeemPoints = 0;
    $('#custName').text(c ? c.name : 'Umum'); $('#custInfo').text(c && c.is_member ? `${c.member_no || 'Member'} · ${c.points} poin` : '');
    $('#btnCustClear').toggleClass('d-none', !c); recalc(); focusScan();
  }

  // ---------- Hold / resume ----------
  $('#btnHold').on('click', hold);
  async function hold() {
    if (!state.items.length) return;
    const r = await Swal.fire({ title: 'Tahan transaksi', input: 'text', inputLabel: 'Label (mis. nama pelanggan)', inputValue: state.customer ? state.customer.name : '', showCancelButton: true, confirmButtonText: 'Tahan' });
    if (!r.isConfirmed) return focusScan();
    const p = payload(); p.label = r.value;
    $.ajax({ url: U.hold, method: 'POST', contentType: 'application/json', data: JSON.stringify(p) })
      .done(res => { toast('success', res.message); $('#heldCount').text(res.count).toggleClass('d-none', !res.count); reset(); }).fail(apiError);
  }
  const heldModal = new bootstrap.Modal('#heldModal');
  $('#btnHeld').on('click', showHeld);
  function showHeld() {
    $.get(U.held).done(list => {
      const $l = $('#heldList').empty();
      if (!list.length) $l.html('<div class="p-4 text-center text-muted">Tidak ada transaksi ditahan.</div>');
      list.forEach(h => {
        const row = $(`<div class="list-group-item d-flex justify-content-between align-items-center"><div><b>${esc(h.label)}</b><div class="small text-muted">${h.items} produk · ${esc(h.customer || 'Umum')} · ${esc(h.created_at)}</div></div><div class="d-flex gap-1"><button class="btn btn-sm btn-primary res">Lanjutkan</button><button class="btn btn-sm btn-light del"><i class="bi bi-trash"></i></button></div></div>`);
        row.find('.res').on('click', () => {
          if (state.items.length && !confirm('Keranjang saat ini akan diganti. Lanjutkan?')) return;
          $.post(`${U.resume}/${h.id}/resume`).done(d => {
            reset(true); state.items = d.items; state.heldId = d.held_id; state.trxDiscount = d.transaction_discount; state.voucher = d.voucher_code;
            if (d.customer) setCustomer(d.customer); render(); recalc(); heldModal.hide();
          }).fail(apiError);
        });
        row.find('.del').on('click', () => { if (!confirm('Hapus transaksi tertahan ini?')) return; $.ajax({ url: `${U.resume}/${h.id}`, method: 'DELETE' }).done(() => { showHeld(); refreshHeldCount(); }); });
        $l.append(row);
      });
      heldModal.show();
    });
  }
  function refreshHeldCount() { $.get(U.held).done(l => $('#heldCount').text(l.length).toggleClass('d-none', !l.length)); }

  // ---------- Pembayaran ----------
  const payModal = new bootstrap.Modal('#payModal');
  $('#btnPay').on('click', openPay);
  function openPay() {
    if (!state.items.length || !state.calc) return;
    const t = state.calc.total;
    $('#payTotal').text(rupiah(t));
    $('#payRows').empty(); addPayRow('cash', '');
    const quick = [t, ...[10000, 20000, 50000, 100000].map(d => Math.ceil(t / d) * d)].filter((v, i, a) => v >= t && a.indexOf(v) === i).slice(0, 6);
    $('#quickCash').empty();
    quick.forEach((v, i) => $(`<button class="btn ${i ? 'btn-outline-primary' : 'btn-primary'}">${i ? rupiah(v) : 'Uang pas'}</button>`).on('click', () => { $('#payRows tr').first().find('.amt').val(v); updatePay(); $('#confirmPay').trigger('focus'); }).appendTo('#quickCash'));
    payModal.show(); setTimeout(() => $('#payRows .amt').first().trigger('focus'), 350); updatePay();
  }
  $('#addPayRow').on('click', () => { const rem = Math.max(0, state.calc.total - paidSum()); addPayRow('qris', rem || ''); });
  function addPayRow(method, amount) {
    const opts = { cash: 'Tunai', qris: 'QRIS', debit: 'Kartu Debit', credit: 'Kartu Kredit', transfer: 'Transfer', ewallet: 'E-Wallet' };
    const tr = $(`<tr><td><select class="form-select form-select-sm m">${Object.entries(opts).map(([k, v]) => `<option value="${k}" ${k === method ? 'selected' : ''}>${v}</option>`).join('')}</select></td>
      <td><input type="number" min="0" step="100" class="form-control form-control-sm amt" value="${amount}"></td><td><input class="form-control form-control-sm ref" placeholder="no. ref"></td><td><button class="btn btn-sm btn-link text-danger rm"><i class="bi bi-x"></i></button></td></tr>`);
    tr.find('input,select').on('input change', updatePay); tr.find('.rm').on('click', () => { tr.remove(); updatePay(); });
    tr.find('.amt').on('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); if (!$('#confirmPay').prop('disabled')) $('#confirmPay').trigger('click'); } });
    $('#payRows').append(tr);
  }
  const paidSum = () => $('#payRows .amt').toArray().reduce((s, el) => s + (parseFloat(el.value) || 0), 0);
  function updatePay() {
    if (!state.calc) return;
    const t = state.calc.total, paid = paidSum();
    const nonCash = $('#payRows tr').toArray().filter(tr => $(tr).find('.m').val() !== 'cash').reduce((s, tr) => s + (parseFloat($(tr).find('.amt').val()) || 0), 0);
    $('#payPaid').text(rupiah(paid)); $('#payRemain').text(rupiah(Math.max(0, t - paid))); $('#payChange').text(rupiah(Math.max(0, paid - t)));
    $('#payRemainRow').toggleClass('d-none', paid >= t); $('#payChangeRow').toggleClass('d-none', paid < t);
    $('#confirmPay').prop('disabled', paid < t || nonCash > t);
  }
  $('#confirmPay').on('click', checkout);
  function checkout() {
    if (state.busy) return;
    state.busy = true; $('#confirmPay').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Menyimpan…');
    const p = payload(); p.client_uuid = state.uuid;
    p.payments = $('#payRows tr').toArray().map(tr => ({ method: $(tr).find('.m').val(), amount: parseFloat($(tr).find('.amt').val()) || 0, reference: $(tr).find('.ref').val() || null })).filter(x => x.amount > 0);
    $.ajax({ url: U.checkout, method: 'POST', contentType: 'application/json', data: JSON.stringify(p), timeout: 30000 })
      .done(res => {
        payModal.hide(); printReceipt(res.receipt_url);
        $('#lastSale').html(`Terakhir: <b>${esc(res.sale.invoice_no)}</b> · kembali <b>${rupiah(res.sale.change)}</b> · <a href="#" id="reprintLast">cetak ulang</a>`);
        $('#reprintLast').on('click', e => { e.preventDefault(); printReceipt(res.receipt_url.replace('autoprint=1', 'autoprint=1&reprint=1')); });
        Swal.fire({ icon: 'success', title: 'Transaksi berhasil', html: `${esc(res.sale.invoice_no)}<div class="fs-2 fw-bold text-success mt-2">Kembali ${rupiah(res.sale.change)}</div>`, timer: 3500, showConfirmButton: false });
        reset(); refreshHeldCount();
      })
      .fail(async xhr => {
        const msg = xhr.responseJSON?.message || '';
        if (/otorisasi/i.test(msg) && !state.auth) { if (await authorize(msg)) { state.busy = false; return checkout(); } }
        if (xhr.status === 0 || xhr.statusText === 'timeout') {
          // Koneksi terputus: UUID dipertahankan, kirim ulang aman (server tidak membuat transaksi ganda).
          Swal.fire({ icon: 'warning', title: 'Koneksi terputus', text: 'Status transaksi belum pasti. Tekan Selesaikan lagi — sistem tidak akan mencatat transaksi ganda.' });
        } else { apiError(xhr); if (/otorisasi/i.test(msg)) state.auth = null; }
      })
      .always(() => { state.busy = false; $('#confirmPay').html('Selesaikan <kbd class="bg-white text-primary">Enter</kbd>'); updatePay(); });
  }
  function printReceipt(url) { document.getElementById('printFrame').src = url; }

  function reset(keepUuid) {
    state.items = []; state.customer = null; state.trxDiscount = 0; state.voucher = null; state.redeemPoints = 0; state.heldId = null; state.calc = null; state.selected = -1; state.auth = null;
    if (!keepUuid) state.uuid = newUuid();
    $('#custName').text('Umum'); $('#custInfo').text(''); $('#btnCustClear').addClass('d-none');
    render(); summary(); focusScan();
  }
  $('#btnCancel').on('click', () => { if (!state.items.length) return; Swal.fire({ icon: 'question', title: 'Batalkan keranjang?', showCancelButton: true, confirmButtonText: 'Ya, kosongkan', cancelButtonText: 'Tidak' }).then(r => r.isConfirmed && reset()); });

  // ---------- Kas / tutup kasir ----------
  const shiftModal = new bootstrap.Modal('#shiftModal');
  $('#btnShift').on('click', () => { $('#shiftBody').load(U.shift, () => shiftModal.show()); });

  // ---------- Pintasan keyboard ----------
  document.addEventListener('keydown', e => {
    if (Swal.isVisible()) return;
    const open = document.querySelector('.modal.show');
    const map = { F2: () => focusScan(), F3: () => $('#scanQty').trigger('select'), F4: () => $('#btnCustomer').trigger('click'), F6: trxDiscount, F7: showHeld, F8: hold, F9: openPay };
    if (map[e.key] && !open) { e.preventDefault(); map[e.key](); return; }
    if (e.key === 'Escape' && !open) { $results.addClass('d-none'); if (document.activeElement === $scan[0] && !$scan.val()) $('#btnCancel').trigger('click'); else $scan.val(''); }
    if (!open && state.selected >= 0 && document.activeElement === $scan[0] && !$scan.val()) {
      if (e.key === '+' ) { e.preventDefault(); setQty(state.selected, state.items[state.selected].qty + 1); }
      if (e.key === '-') { e.preventDefault(); setQty(state.selected, state.items[state.selected].qty - 1); }
      if (e.key === 'Delete') { e.preventDefault(); state.items.splice(state.selected, 1); state.selected = -1; render(); recalc(); }
    }
  });
  $('.modal').on('hidden.bs.modal', focusScan);
  function beep() { try { const a = new AudioContext(), o = a.createOscillator(); o.frequency.value = 520; o.connect(a.destination); o.start(); setTimeout(() => { o.stop(); a.close(); }, 140); } catch (e) {} }
  window.addEventListener('beforeunload', e => { if (state.items.length) { e.preventDefault(); e.returnValue = ''; } });
  render(); summary();
})();
