/* SMARTMART AI POS — skrip umum */
(function () {
  'use strict';
  $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': window.APP.csrf, 'Accept': 'application/json' } });

  window.rupiah = function (v) {
    v = Math.round(Number(v || 0));
    return (v < 0 ? '-' : '') + 'Rp ' + Math.abs(v).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  };
  window.fmtQty = function (v) {
    v = Number(v || 0);
    return Math.abs(v - Math.round(v)) < 0.0005 ? v.toLocaleString('id-ID') : v.toLocaleString('id-ID', { maximumFractionDigits: 3 });
  };
  window.loading = function (on) { const el = document.getElementById('loading'); if (el) el.classList.toggle('show', !!on); };
  window.toast = function (icon, title) {
    Swal.fire({ toast: true, position: 'top-end', icon: icon, title: title, showConfirmButton: false, timer: 2600, timerProgressBar: true });
  };
  window.apiError = function (xhr) {
    var msg = 'Terjadi kesalahan. Silakan coba lagi.';
    if (xhr && xhr.responseJSON) {
      msg = xhr.responseJSON.message || msg;
      if (xhr.responseJSON.errors) { msg = Object.values(xhr.responseJSON.errors).flat().join('\n'); }
    } else if (xhr && xhr.status === 0) { msg = 'Tidak dapat terhubung ke server. Periksa jaringan.'; }
    Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
  };

  // Konfirmasi form berbahaya: <form data-confirm="Pesan">
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.dataset.confirm && !f.dataset.confirmed) {
      e.preventDefault();
      Swal.fire({ icon: 'warning', title: 'Konfirmasi', text: f.dataset.confirm, showCancelButton: true, confirmButtonText: 'Ya, lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: '#0f766e' })
        .then(function (r) { if (r.isConfirmed) { f.dataset.confirmed = '1'; window.loading(true); f.submit(); } });
      return;
    }
    if (!f.dataset.noLoading && f.method.toLowerCase() === 'post') { window.loading(true); }
  });
  window.addEventListener('pageshow', function () { window.loading(false); });

  // DataTables untuk tabel kecil (client-side): <table class="datatable">
  $(function () {
    $('table.datatable').each(function () {
      $(this).DataTable({ pageLength: 25, order: [], language: {
        search: 'Cari:', lengthMenu: 'Tampil _MENU_', info: '_START_–_END_ dari _TOTAL_', infoEmpty: 'Tidak ada data', zeroRecords: 'Data tidak ditemukan',
        paginate: { previous: '‹', next: '›' } } });
    });
    loadNotifications();
  });

  function loadNotifications() {
    if (!window.APP.notifUrl) return;
    $.get(window.APP.notifUrl).done(function (res) {
      var list = $('#notif-list').empty();
      if (!res.items.length) { list.html('<div class="p-3 text-muted small">Tidak ada notifikasi.</div>'); return; }
      $('#notif-count').text(res.count).toggleClass('d-none', res.count === 0);
      res.items.forEach(function (n) {
        list.append($('<a class="dropdown-item py-2 border-bottom small text-wrap">').attr('href', n.url)
          .append($('<i class="me-2">').addClass('bi bi-' + n.icon + ' text-' + n.color))
          .append($('<span>').text(n.text)));
      });
    });
  }
})();
