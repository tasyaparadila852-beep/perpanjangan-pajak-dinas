<?php
require 'koneksi.php'; wajib('admin');
$q = trim($_GET['q'] ?? '');
$where = '1=1'; $par = []; $tp = '';
if ($q !== '') { $where = '(nama LIKE ? OR aksi LIKE ? OR detail LIKE ? OR role LIKE ?)'; $par = ["%$q%", "%$q%", "%$q%", "%$q%"]; $tp = 'ssss'; }
$tot = q1("SELECT COUNT(*) AS n FROM log_aktivitas WHERE $where", $tp, ...$par)['n'] ?? 0;
[$h, $off, $per, $maks] = hal_info($tot, 20);
$rows = qa("SELECT waktu,role,nama,aksi,detail,ip FROM log_aktivitas WHERE $where ORDER BY id_log DESC LIMIT $per OFFSET $off", $tp, ...$par);
awal('Log Aktivitas');
?>
<div class="panel">
  <h3>Riwayat Aktivitas Pengguna</h3>
  <form method="get" class="filter"><input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari nama / aksi / detail"><button class="btn secondary" type="submit">Cari</button></form>
  <table>
    <tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Detail</th><th>IP</th></tr>
    <?php if (!$rows) echo '<tr><td colspan="5"><i>Belum ada aktivitas.</i></td></tr>';
    foreach ($rows as $r) echo '<tr><td>' . e(tgl_waktu($r['waktu'])) . '</td><td>' . e($r['nama']) . '<br><small class="muted">' . e($r['role']) . '</small></td><td>' . e($r['aksi']) . '</td><td class="wrap">' . e($r['detail']) . '</td><td>' . e($r['ip']) . '</td></tr>'; ?>
  </table>
  <?= nav_hal($h, $maks) ?>
</div>
<?php akhir(); ?>
