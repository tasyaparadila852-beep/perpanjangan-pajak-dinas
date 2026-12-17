// Skrip kecil aplikasi (tanpa pustaka luar).
document.addEventListener('click', function (ev) {
  var t = ev.target.closest('[data-toggle-pass]');
  if (t) {
    var p = document.getElementById(t.getAttribute('data-toggle-pass'));
    if (p) { p.type = p.type === 'password' ? 'text' : 'password'; t.textContent = p.type === 'password' ? 'Lihat' : 'Sembunyikan'; }
  }
  if (ev.target.closest('[data-print]')) window.print();
});
document.addEventListener('submit', function (ev) {
  var f = ev.target;
  var pesan = (ev.submitter && ev.submitter.getAttribute('data-konfirm')) || f.getAttribute('data-konfirm');
  if (pesan && !window.confirm(pesan)) ev.preventDefault();
});
// Pilih kendaraan dari master: isi otomatis merk, tahun, nomor rangka, dan nomor mesin.
document.addEventListener('change', function (ev) {
  var s = ev.target;
  if (!s || s.id !== 'id_kendaraan') return;
  var o = s.options[s.selectedIndex];
  var isi = { merk: 'merk', tahun: 'tahun', no_rangka: 'no_rangka', no_mesin: 'no_mesin' };
  Object.keys(isi).forEach(function (k) {
    var el = document.getElementById(isi[k]);
    if (el) el.value = o && o.value ? (o.getAttribute('data-' + k) || '') : '';
  });
});
