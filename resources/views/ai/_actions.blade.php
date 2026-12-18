@if(config('smartmart.ai.enabled') && auth()->user()->hasPermission('ai.manage'))
<div class="d-flex flex-wrap gap-2" id="aiActions">
    <button class="btn btn-primary ai-run" data-type="train" title="Latih model untuk produk yang belum punya model (atau semua bila semuanya sudah)"><i class="bi bi-cpu me-1"></i>Train Model</button>
    <button class="btn btn-outline-primary ai-run" data-type="retrain" title="Latih ulang semua produk dengan data terbaru"><i class="bi bi-arrow-repeat me-1"></i>Retrain Model</button>
    <button class="btn btn-outline-primary ai-run" data-type="predict" title="Perbarui prediksi memakai model terlatih"><i class="bi bi-graph-up-arrow me-1"></i>Generate Prediction</button>
    <button class="btn btn-outline-primary ai-run" data-type="compare" title="Bandingkan performa semua model tanpa mengubah model terpilih"><i class="bi bi-bar-chart-steps me-1"></i>Compare Models</button>
    <a href="{{ route('ai.export') }}" class="btn btn-light border"><i class="bi bi-file-earmark-excel me-1"></i>Export Prediction</a>
</div>
@else
<a href="{{ route('ai.export') }}" class="btn btn-light border"><i class="bi bi-file-earmark-excel me-1"></i>Export Prediction</a>
@endif
<div class="alert alert-info mt-3 mb-0 d-none" id="jobBox"><div class="d-flex justify-content-between"><b id="jobTitle">Proses AI</b><span id="jobPct"></span></div>
    <div class="progress my-2" style="height:8px"><div class="progress-bar progress-bar-striped progress-bar-animated" id="jobBar" style="width:0%"></div></div><div class="small" id="jobMsg"></div></div>
@if(config('smartmart.ai.enabled'))
@push('scripts')
<script>
(function () {
  const names = { train: 'Train Model', retrain: 'Retrain Model', predict: 'Generate Prediction', compare: 'Compare Models' };
  const runUrl = @json(url('ai/run')), statusUrl = @json(route('ai.job-status'));
  let timer = null;
  $('.ai-run').on('click', function () {
    const type = this.dataset.type;
    Swal.fire({ icon: 'question', title: names[type] + '?', html: type === 'retrain' || type === 'train' ? 'Pelatihan berjalan di latar belakang dan dapat memakan waktu beberapa menit (LSTM paling lama). Anda tetap dapat memakai aplikasi.' : 'Proses berjalan di latar belakang.',
      showCancelButton: true, confirmButtonText: 'Jalankan', cancelButtonText: 'Batal', confirmButtonColor: '#0f766e' })
      .then(r => { if (!r.isConfirmed) return; $.post(runUrl + '/' + type).done(() => { toast('success', names[type] + ' dimulai'); poll(); }).fail(apiError); });
  });
  function poll() {
    clearTimeout(timer);
    $.get(statusUrl).done(j => {
      if (!j) return;
      const active = j.status === 'queued' || j.status === 'running';
      const recent = j.finished_at && (Date.now() - new Date(j.finished_at.replace(' ', 'T')).getTime() < 120000);
      if (!active && !recent) { $('#jobBox').addClass('d-none'); return; }
      const pct = j.total_products ? Math.round(j.processed_products / j.total_products * 100) : 0;
      $('#jobBox').removeClass('d-none alert-info alert-success alert-danger').addClass(active ? 'alert-info' : (j.status === 'success' ? 'alert-success' : 'alert-danger'));
      $('#jobTitle').text((names[j.type] || j.type) + ' — ' + ({ queued: 'antre', running: 'berjalan', success: 'selesai', failed: 'gagal' }[j.status]));
      $('#jobPct').text(j.total_products ? `${j.processed_products}/${j.total_products} produk` : '');
      $('#jobBar').css('width', (active ? pct : 100) + '%').toggleClass('progress-bar-animated', active);
      $('#jobMsg').text(j.message || '');
      $('.ai-run').prop('disabled', active);
      if (active) timer = setTimeout(poll, 3000);
      else if (j.status === 'success' && sessionStorage.getItem('aiReloaded') !== String(j.id)) { sessionStorage.setItem('aiReloaded', j.id); setTimeout(() => location.reload(), 1500); }
    });
  }
  poll();
})();
</script>
@endpush
@endif
