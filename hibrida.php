<?php
include "header.php";
include_once "topsis.php";
include_once "hibrida_lib.php";
include_once "entropy.php";

// ===== Analisis Hibrida: Bobot Pakar + Entropi -> TOPSIS, SAW, WP -> Konsensus Borda -> Uji Ketahanan Monte Carlo =====
// Catatan perbaikan: file ini awalnya memakai nama tabel lama (saw_kriteria,
// saw_alternatif_kriteria, saw_alternatif) peninggalan sebelum seluruh skema
// database disusun ulang ke prefix topsis_* - sudah disesuaikan di bawah ini.
$krit = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
$kids = array(); $w0 = array(); $knama = array();
// Bobot "pakar" = bobot subjektif DASAR, bukan bobot resmi saat ini: bobot resmi bisa sudah berisi hasil
// Entropy/Fair-TOPSIS yang diterapkan, sehingga memakainya akan menghitung Entropy dua kali.
$dasar = bobotSubjektifDasar($db, $krit);
foreach($krit as $k){ $kids[] = $k['id_kriteria']; $w0[$k['id_kriteria']] = $dasar[$k['id_kriteria']]; $knama[$k['id_kriteria']] = $k['nama_kriteria']; }
$X = array();
foreach($db->query("select * from topsis_penilaian")->fetchAll(PDO::FETCH_ASSOC) as $r){ $X[$r['id_alternatif']][$r['id_kriteria']] = (float)$r['nilai_penilaian']; }
$nama = array(); $ids = array();
foreach($db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC) as $a){
	$ok = count($kids) > 0;
	foreach($kids as $k){ if(!isset($X[$a['id_alternatif']][$k])){ $ok = false; break; } }
	if($ok){ $ids[] = $a['id_alternatif']; $nama[$a['id_alternatif']] = $a['nama_alternatif']; }
}
$alpha = isset($_GET['a']) ? max(0, min(100, (int)$_GET['a'])) : 50;
$al = $alpha / 100;

spk_head('lab', 'Analisis Hibrida', 'Bobot pakar + Entropi, empat metode, satu konsensus, diuji ketahanannya.');
?>
<div class="flow">
	<div><b>1</b>Bobot pakar &times; Entropi Shannon</div>
	<div><b>2</b>TOPSIS &middot; SAW &middot; WP &middot; VIKOR</div>
	<div><b>3</b>Konsensus peringkat (Borda)</div>
	<div><b>4</b>Uji ketahanan Monte Carlo</div>
</div>
<?php
if(count($ids) < 3){
	?><div class="panel empty">Butuh minimal 3 karyawan dengan nilai lengkap. <?php echo $spk_admin ? 'Lengkapi dulu di menu Perangkingan.' : 'Hubungi Admin untuk melengkapinya.' ?></div><?php
} else {
	$ws = hy_norm($w0); $we = hy_entropy($X, $ids, $kids); $wh = array();
	foreach($kids as $k){ $wh[$k] = $al * $ws[$k] + (1 - $al) * $we[$k]; }
	$m = hy_methods($X, $ids, $kids, $wh);
	list($mean, $kon) = hy_konsensus($m);
	$uji = hy_uji_vikor($m, $ids);
	$rt = hy_rank($m['t']); $rs = hy_rank($m['s']); $rw = hy_rank($m['w']); $rv = hy_rank($m['v']);
	list($mean0, $kon0) = hy_konsensus(hy_methods($X, $ids, $kids, $ws));
	$rho = (hy_sp($rt, $rs) + hy_sp($rt, $rw) + hy_sp($rt, $rv) + hy_sp($rs, $rw) + hy_sp($rs, $rv) + hy_sp($rw, $rv)) / 6;
	$rhoTxt = $rho >= 0.9 ? 'Sangat selaras' : ($rho >= 0.7 ? 'Selaras' : 'Beragam');
	$berubah = 0; foreach($ids as $i){ if($kon[$i] != $kon0[$i]){ $berubah++; } }

	// Uji ketahanan: bobot diganggu acak +-40%, hitung ulang konsensus
	mt_srand(2026);
	$N = count($ids) > 150 ? 100 : 300;
	$stab = array(); foreach($ids as $i){ $stab[$i] = 0; }
	for($it = 0; $it < $N; $it++){
		$wr = array();
		foreach($kids as $k){ $wr[$k] = $wh[$k] * (0.6 + 0.8 * mt_rand() / mt_getrandmax()); }
		list($xx, $kr2) = hy_konsensus(hy_methods($X, $ids, $kids, hy_norm($wr)));
		foreach($ids as $i){ if(abs($kr2[$i] - $kon[$i]) <= 1){ $stab[$i]++; } }
	}
	$urut = $ids;
	usort($urut, function($a, $b) use ($kon){ return $kon[$a] == $kon[$b] ? 0 : ($kon[$a] < $kon[$b] ? -1 : 1); });
	$juara = $urut[0]; $sj = round($stab[$juara] / $N * 100);
	$mxw = max(max($ws), max($we), max($wh));
	$pcs = array(); foreach($ids as $i){ $pcs[$i] = round($stab[$i] / $N * 100, 2); }
	$info = '';
	if($spk_admin && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan']) && !spk_csrf_valid()){
		$info = 'csrf';
	} else if($spk_admin && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simpan'])){
		try {
			$bb = array(); foreach($kids as $k){ $bb[] = array('n' => $knama[$k], 'p' => $ws[$k], 'e' => $we[$k], 'h' => $wh[$k]); }
			hy_simpan($db, array('ids' => $ids, 'kon' => $kon, 'mean' => $mean, 'r' => array('t' => $rt, 's' => $rs, 'w' => $rw, 'v' => $rv), 'pc' => $pcs, 'alpha' => $alpha, 'm' => $m, 'uji' => $uji, 'nama' => $nama, 'bobot' => $bb, 'N' => $N));
			$info = 'ok';
		}
		catch(Exception $e){ $info = 'gagal'; }
	}
	hy_pastikan_tabel($db);
	$sv = $db->query("select count(*) c, max(dihitung) t, max(alpha) a from hibrida_hasil")->fetch(PDO::FETCH_ASSOC);
	?>
	<form method="get" class="panel hy-ctl">
		<div><h4>Komposisi bobot hibrida</h4><p class="muted">Gabungkan bobot kriteria dari pakar dengan bobot objektif hasil Entropi Shannon.</p></div>
		<div class="hy-s"><span>Pakar <b id="lp"><?php echo $alpha ?></b>%</span><input type="range" name="a" id="rg" min="0" max="100" step="5" value="<?php echo $alpha ?>"><span>Entropi <b id="le"><?php echo 100 - $alpha ?></b>%</span></div>
		<button type="submit" class="btn btn-p">Hitung ulang</button>
	</form>
	<script>(function(){var r=document.getElementById('rg');r.addEventListener('input',function(){document.getElementById('lp').textContent=r.value;document.getElementById('le').textContent=100-r.value;});})();</script>

	<div class="kp">
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['rank']) ?></span><div><b class="sm"><?php echo h($nama[$juara]) ?></b><span class="l">Juara konsensus</span></div></div>
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['op']) ?></span><div><b><?php echo $sj ?>%</b><span class="l">Stabil di <?php echo $N ?> simulasi</span></div></div>
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['sub']) ?></span><div><b><?php echo number_format($rho, 2) ?></b><span class="l">Kesepakatan metode: <?php echo $rhoTxt ?></span></div></div>
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['lab']) ?></span><div><b><?php echo $berubah ?></b><span class="l">Peringkat bergeser oleh Entropi</span></div></div>
	</div>

	<?php if($info == 'ok'){ ?><div class="alert al-g">Konsensus hibrida berhasil disimpan dan akan tampil di laporan cetak.</div><?php } ?>
	<?php if($info == 'gagal'){ ?><div class="alert al-r">Gagal menyimpan konsensus hibrida.</div><?php } ?>
	<?php if($info == 'csrf'){ ?><div class="alert al-r">Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.</div><?php } ?>
	<div class="panel hy-ctl">
		<div><h4>Simpan ke laporan</h4><p class="muted"><?php echo (int)$sv['c'] > 0 ? 'Tersimpan: '.(int)$sv['c'].' karyawan, bobot '.(int)$sv['a'].'% pakar, '.h(date('d-m-Y H:i', strtotime($sv['t']))).'.' : 'Belum ada konsensus tersimpan.' ?></p></div>
		<div class="act">
			<a class="btn" target="_blank" href="laporan.php?kategori=hibrida">Lihat laporan</a>
			<?php if($spk_admin){ ?><form method="post" action="?a=<?php echo $alpha ?>" style="margin:0"><?php echo spk_csrf_field() ?><button type="submit" name="simpan" value="1" class="btn btn-d">Simpan Konsensus</button></form><?php } ?>
		</div>
	</div>

	<div class="tcard" style="margin-bottom:20px"><div class="tw">
	<table class="t">
		<thead><tr><th>Kriteria</th><th>Pakar</th><th>Entropi</th><th>Hibrida</th></tr></thead>
		<tbody>
		<?php foreach($kids as $k){ ?>
		<tr><td><b><?php echo h($knama[$k]) ?></b></td>
			<?php foreach(array($ws, $we, $wh) as $n => $arr){ ?>
			<td><div class="wm" style="min-width:150px"><span class="trk"><span class="bar <?php echo $n == 2 ? '' : 'b-ok' ?>" style="width:<?php echo round($arr[$k] / $mxw * 100) ?>%"></span></span><b><?php echo round($arr[$k] * 100, 1) ?>%</b></div></td>
			<?php } ?>
		</tr>
		<?php } ?>
		</tbody>
	</table></div></div>

	<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr><th width="80">Konsensus</th><th>Karyawan</th><th class="c">TOPSIS</th><th class="c">SAW</th><th class="c">WP</th><th class="c">VIKOR</th><th class="c">Rata-rata</th><th width="190">Stabilitas</th><th class="c">vs pakar</th></tr></thead>
		<tbody>
		<?php foreach($urut as $i){
			$pc = round($stab[$i] / $N * 100); $dl = $kon0[$i] - $kon[$i];
			$sk = $pc >= 80 ? 'b-top' : ($pc >= 50 ? 'b-mid' : 'b-low'); ?>
		<tr>
			<td><span class="rn <?php echo $kon[$i] <= 3 ? 'g'.$kon[$i] : '' ?>"><?php echo $kon[$i] ?></span></td>
			<td><span class="nm"><?php echo spk_av($nama[$i]) ?><?php echo h($nama[$i]) ?></span></td>
			<?php foreach(array(array($rt, 't'), array($rs, 's'), array($rw, 'w'), array($rv, 'v')) as $mt){ ?>
			<td class="c"><span class="rk"><span class="sc <?php echo $mt[0][$i] == 1 ? 'h5' : ($mt[0][$i] <= 3 ? 'h4' : '') ?>"><?php echo $mt[0][$i] ?></span><small><?php echo number_format($m[$mt[1]][$i], 3) ?></small></span></td>
			<?php } ?>
			<td class="c"><b><?php echo number_format($mean[$i], 2) ?></b></td>
			<td><div class="wm" style="min-width:0"><span class="trk"><span class="bar <?php echo $sk ?>" style="width:<?php echo max(2, $pc) ?>%"></span></span><b><?php echo $pc ?>%</b></div></td>
			<td class="c"><?php echo $dl > 0 ? '<span class="badge b-top">&#9650; '.$dl.'</span>' : ($dl < 0 ? '<span class="badge b-low">&#9660; '.abs($dl).'</span>' : '<span class="badge b-none">&ndash;</span>') ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div></div>
	<h2 class="sec-t">Uji kondisi VIKOR</h2>
	<div class="kp kp3">
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['sub']) ?></span><div><b class="sm">DQ = <?php echo number_format($uji['dq'], 4) ?></b><span class="l">Batas keunggulan 1/(m&minus;1)</span></div></div>
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['rank']) ?></span><div><b class="sm"><?php echo $uji['c1'] ? 'C1 terpenuhi' : 'C1 tidak terpenuhi' ?></b><span class="l">Q(A2)&minus;Q(A1) = <?php echo number_format($uji['sel'], 4) ?></span></div></div>
		<div class="k"><span class="pi"><?php echo spk_ico($ICO['op']) ?></span><div><b class="sm"><?php echo $uji['c2'] ? 'C2 terpenuhi' : 'C2 tidak terpenuhi' ?></b><span class="l">A1 terbaik juga pada S atau R</span></div></div>
	</div>
	<?php $hn = array(); foreach($uji['him'] as $x){ $hn[] = h($nama[$x]); } ?>
	<div class="alert <?php echo count($hn) == 1 ? 'al-g' : 'al-y' ?>">
		<?php if(count($hn) == 1){ ?>Solusi kompromi tunggal: <b><?php echo $hn[0] ?></b>. Kedua kondisi terpenuhi.
		<?php } else { ?>Himpunan solusi kompromi (<?php echo count($hn) ?> alternatif): <b><?php echo implode(', ', $hn) ?></b>.
		<?php echo !$uji['c1'] ? 'C1 tidak terpenuhi: selisih Q kurang dari DQ, sehingga alternatif yang selisihnya masih di bawah DQ ikut masuk.' : 'C2 tidak terpenuhi: A1 bukan yang terbaik pada S maupun R, sehingga A1 dan A2 sama-sama diusulkan.' ?>
		<?php } ?>
	</div>
	<?php $nS = array(); $nR = array(); foreach($ids as $x){ $nS[$x] = -$m['S'][$x]; $nR[$x] = -$m['R'][$x]; } $rS = hy_rank($nS); $rR = hy_rank($nR); ?>
	<div class="tcard"><div class="tw">
	<table class="t">
		<thead><tr><th class="c">Urut Q</th><th>Karyawan</th><th class="r">S</th><th class="r">R</th><th class="r">Q</th><th class="c">Rank S</th><th class="c">Rank R</th></tr></thead>
		<tbody>
		<?php foreach($uji['urut'] as $n => $x){ ?>
		<tr><td class="c"><b><?php echo $n + 1 ?></b></td><td><span class="nm"><?php echo spk_av($nama[$x]) ?><?php echo h($nama[$x]) ?></span></td>
			<td class="r"><?php echo number_format($m['S'][$x], 4) ?></td><td class="r"><?php echo number_format($m['R'][$x], 4) ?></td><td class="r"><b><?php echo number_format($m['Q'][$x], 4) ?></b></td>
			<td class="c"><?php echo $rS[$x] ?></td><td class="c"><?php echo $rR[$x] ?></td></tr>
		<?php } ?>
		</tbody>
	</table></div></div>
	<p class="muted" style="margin-top:14px">Stabilitas = persentase simulasi (bobot diganggu acak &plusmn;40%) yang menjaga peringkat karyawan tetap dalam selisih satu tingkat dari peringkat konsensus. Kolom &ldquo;vs pakar&rdquo; membandingkan dengan konsensus yang memakai bobot pakar saja. Halaman ini hanya membaca data, tidak mengubah hasil perangkingan tersimpan.</p>
<?php
}
include "footer.php";
?>
