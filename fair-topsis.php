<?php
include "header.php";
include_once "topsis.php";
include_once "fair_topsis.php";

// ---------------------------------------------------------------------
// Parameter (GET/POST) - semua dihitung ulang di server, tidak ada angka yang dipercaya dari klien
// ---------------------------------------------------------------------
function ft_param($k, $def, $min, $max){
	$v = isset($_REQUEST[$k]) ? (float)$_REQUEST[$k] : $def;
	return max($min, min($max, $v));
}
// Bawaan = proxy-penalty: pada simulasi (README-FAIR-TOPSIS.md) hasilnya setara/lebih stabil daripada optimasi dan tidak overfit pada sampel kecil.
$mode   = (isset($_REQUEST['mode']) && $_REQUEST['mode'] == 'optimasi') ? 'optimasi' : 'proxy';
$eta    = ft_param('eta', 4, 0, 12);
$prio   = ft_param('prio', 0.7, 0, 1);       // prioritas keadilan; lambda (bobot fidelitas) = 1 - prio
$lambda = 1 - $prio;
$delta  = ft_param('delta', 50, 5, 90) / 100;
$seed   = (int)ft_param('seed', 1, 0, 999999);


$err = ''; $info = '';

// ---------------------------------------------------------------------
// Data
// ---------------------------------------------------------------------
$tabelAda = true;
try { $db->query("select 1 from topsis_bobot_adil limit 1"); } catch(Exception $e){ $tabelAda = false; }

$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
$altRows  = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
$mm = ambilMatriksPenilaian($db, $kriteria, $altRows);
$alt = $mm['alt'];
$n = count($alt); $m = count($kriteria);

$snapshot = $tabelAda ? ftBobotAdilTerakhir($db) : array();
$diterapkan = false;
foreach($snapshot as $s){ if((int)$s['diterapkan'] == 1){ $diterapkan = true; } }

// Bobot dasar: kalau bobot adil sedang diterapkan, dasarnya adalah bobot_awal (bukan bobot resmi saat ini)
$w0raw = array(); $idKrit = array();
foreach($kriteria as $j => $k){
	$idKrit[$j] = $k['id_kriteria'];
	$w0raw[$j] = (float)$k['bobot_kriteria'];
}
if($diterapkan){
	$awal = array(); foreach($snapshot as $s){ $awal[$s['id_kriteria']] = (float)$s['bobot_awal']; }
	foreach($kriteria as $j => $k){ if(isset($awal[$k['id_kriteria']])){ $w0raw[$j] = $awal[$k['id_kriteria']]; } }
}

$siap = ($n >= 3 && $m >= 2);
$attrs = array();
if($siap){
	$X = array();
	foreach($alt as $i => $a){ foreach($kriteria as $j => $k){ $X[$i][$j] = $mm['X'][$a['id_alternatif']][$k['id_kriteria']]; } }
	$attrs = ftAmbilAtributDb($db, $alt);
}

$hasil = null;
if($siap && count($attrs) > 0){
	$w0 = ftNormalisasi($w0raw);
	$P = ftSiapkan($X);
	$v0 = ftSkorV($P, $w0);
	$bias0 = ftBias($v0, $attrs);
	$perm0 = ftUjiPermutasi($v0, $attrs, 2000, $seed + 11);
	$kek = ftProxyKekuatan($X, $attrs);

	if($mode == 'proxy'){
		$w1 = ftFairProxy($w0, $kek['s'], $eta, $delta);
		$pareto = null;
	} else {
		$w1 = ftFairOptimasi($P, $w0, $attrs, $lambda, $delta, $seed, 400);
		$pareto = ftPareto($P, $w0, $attrs, $delta, $seed, 200);
	}
	$v1 = ftSkorV($P, $w1);
	$bias1 = ftBias($v1, $attrs);
	$perm1 = ftUjiPermutasi($v1, $attrs, 2000, $seed + 11);
	$fid = ftSpearman($v0, $v1);

	// Disparate impact versi proyek ini (kategori Layak/Sangat Layak = V >= 0,5), sebelum vs sesudah
	$di = array();
	foreach($attrs as $a){
		if($a['tipe'] != 'kat'){ continue; }
		$l0 = ftLajuGrup(ftSeleksiAmbang($v0, 0.5), $a['g']);
		$l1 = ftLajuGrup(ftSeleksiAmbang($v1, 0.5), $a['g']);
		$di[$a['label']] = array('sebelum' => ftDI($l0), 'sesudah' => ftDI($l1), 'l0' => $l0, 'l1' => $l1);
	}
	$hasil = true;
}

// ---------------------------------------------------------------------
// Aksi admin (POST): simpan snapshot / terapkan / pulihkan
// ---------------------------------------------------------------------
if($_SERVER['REQUEST_METHOD'] == 'POST' && (isset($_POST['simpan']) || isset($_POST['terapkan']) || isset($_POST['pulihkan']))){
	if(!$spk_admin){
		$err = 'Hanya Admin yang dapat menyimpan atau menerapkan bobot.';
	} else if(!spk_csrf_valid()){
		$err = 'Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.';
	} else if(!$tabelAda){
		$err = 'Tabel topsis_bobot_adil belum ada. Jalankan db/migrasi-fair-topsis.sql terlebih dahulu.';
	} else if(isset($_POST['simpan'])){
		if(!$hasil){ $err = 'Belum ada hasil yang bisa disimpan (butuh data atribut dan minimal 3 karyawan lengkap).'; }
		else {
			$bAwal = array(); $bAdil = array();
			foreach($idKrit as $j => $idk){ $bAwal[$idk] = $w0raw[$j]; $bAdil[$idk] = $w1[$j]; }
			$param = ($mode == 'proxy') ? "eta=$eta;delta=$delta" : "prio=$prio;delta=$delta;seed=$seed";
			if(ftSimpanBobotAdil($db, $bAwal, $bAdil, $mode, $param)){ $info = 'Snapshot bobot adil disimpan. Bobot resmi belum berubah sampai Anda menekan "Terapkan".'; }
			else { $err = 'Bobot adil sedang diterapkan. Pulihkan bobot awal dulu sebelum menyimpan snapshot baru.'; }
		}
	} else if(isset($_POST['terapkan'])){
		$r = ftTerapkanBobotAdil($db);
		if($r == 0){ $err = 'Belum ada snapshot untuk diterapkan. Simpan snapshot dulu.'; }
		else if($r < 0){ $err = 'Bobot adil sudah sedang diterapkan.'; }
		else { $info = "Bobot adil diterapkan ke $r kriteria. Bobot awal tersimpan dan bisa dipulihkan. Jalankan Eksekusi Perangkingan untuk melihat dampaknya."; }
	} else if(isset($_POST['pulihkan'])){
		$r = ftPulihkanBobotAwal($db);
		$info = $r > 0 ? "Bobot awal dipulihkan untuk $r kriteria. Jalankan Eksekusi Perangkingan lagi." : 'Tidak ada bobot yang sedang diterapkan.';
	}
	// muat ulang status snapshot setelah aksi
	$snapshot = $tabelAda ? ftBobotAdilTerakhir($db) : array();
	$diterapkan = false;
	foreach($snapshot as $s){ if((int)$s['diterapkan'] == 1){ $diterapkan = true; } }
}

function ft_pBadge($p){
	if($p === null){ return '<span class="badge b-none">-</span>'; }
	$t = 'p=' . number_format($p, 3);
	if($p < 0.01){ return '<span class="badge b-low">'.$t.' - bias nyata</span>'; }
	if($p < 0.05){ return '<span class="badge b-low">'.$t.' - bias signifikan</span>'; }
	if($p < 0.10){ return '<span class="badge b-mid">'.$t.' - perlu dicermati</span>'; }
	return '<span class="badge b-top">'.$t.' - tak signifikan</span>';
}
function ft_label($kolom){
	$map = array('jenis_kelamin' => 'Jenis kelamin', 'shift' => 'Shift kerja', 'masa_kerja' => 'Masa kerja (kontinu)');
	return isset($map[$kolom]) ? $map[$kolom] : $kolom;
}
function ft_ranks($v){
	$ids = array_keys($v);
	usort($ids, function($a, $b) use ($v){
		if(abs($v[$a] - $v[$b]) <= 1e-12){ return $a - $b; }
		return ($v[$a] < $v[$b]) ? 1 : -1;
	});
	$r = array(); foreach($ids as $pos => $i){ $r[$i] = $pos + 1; }
	return $r;
}

spk_head('user', 'Fair-TOPSIS', 'Dari audit menjadi mitigasi: bobot kriteria disesuaikan secara terkendali agar hasil tidak berkorelasi dengan atribut yang bukan kriteria resmi.',
	spk_btn('audit-keadilan.php', 'Audit Keadilan', 'user').' '.spk_btn('benchmark-fair.php', 'Benchmark Simulasi', 'rank'));

if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php }
if($info != ''){ ?><div class="alert al-g"><?php echo h($info) ?></div><?php }
if(!$tabelAda){ ?><div class="alert al-y">Tabel <code>topsis_bobot_adil</code> belum ada - fitur simpan/terapkan nonaktif. Jalankan <code>db/migrasi-fair-topsis.sql</code> sekali di database Anda.</div><?php }
?>

<div class="alert al-y" style="line-height:1.7">
	<b>Baca dulu:</b> modul ini <b>hanya mengubah bobot kriteria</b> (dengan batas pergeseran), tidak pernah mengubah skor mentah karyawan dan
	tidak memakai jenis kelamin/shift/masa kerja sebagai input nilai V. Kriteria yang berkorelasi dengan suatu atribut <b>belum tentu bias</b> -
	bisa jadi memang mencerminkan perbedaan kinerja yang sah, sehingga menurunkan bobotnya ada harganya (fidelitas peringkat turun). Karena itu hasil
	selalu ditampilkan sebagai <b>pertukaran (trade-off)</b>, dan keputusan akhir tetap pada HR/pimpinan. Dengan sampel kecil, andalkan <b>uji permutasi</b>
	di bawah (bukan sekadar aturan 4/5), dan untuk klaim ilmiah (artikel) andalkan hasil <a href="benchmark-fair.php">Benchmark Simulasi</a> yang punya kebenaran dasar, bukan hasil pada data riil yang kecil.
</div>

<?php if(!$siap){ ?>
<div class="panel empty">Butuh minimal 3 karyawan dengan penilaian lengkap dan 2 kriteria.</div>
<?php } else if(count($attrs) == 0){ ?>
<div class="panel empty">Belum ada atribut (jenis kelamin / shift / masa kerja) yang terisi dengan variasi cukup. Isi lewat menu <a href="alternatif.php">Karyawan</a>.</div>
<?php } else { ?>

<?php if($n < 30){ ?>
<div class="alert al-y">Hanya <b><?php echo $n ?></b> karyawan dinilai lengkap. Pada sampel sekecil ini, selisih antar kelompok mudah terjadi karena kebetulan; baca p-value permutasi, jangan hanya besarnya selisih.</div>
<?php } ?>
<?php if(!$diterapkan && count(entropiDiterapkan($db)) > 0){ ?>
<div class="alert al-g">Bobot gabungan <b>Entropy</b> sedang diterapkan sebagai bobot resmi, jadi <b>bobot dasar</b> halaman ini adalah bobot gabungan tersebut. Urutan pelepasan: Fair-TOPSIS dulu, baru Entropy.</div>
<?php } ?>
<?php if($diterapkan){ ?>
<div class="alert al-g">Bobot adil <b>sedang diterapkan</b> sebagai bobot resmi. Perhitungan di halaman ini memakai <b>bobot awal</b> yang tersimpan sebagai dasar, jadi hasilnya tidak bergeser setiap kali dibuka.</div>
<?php } ?>

<div class="panel">
	<h4>Pengaturan</h4>
	<form method="get">
		<div style="display:flex;gap:22px;flex-wrap:wrap;margin-bottom:14px">
			<label><input type="radio" name="mode" value="proxy" <?php echo $mode == 'proxy' ? 'checked' : '' ?>> <b>Proxy-penalty</b> (disarankan; turunkan bobot kriteria yang menjadi proxy atribut)</label>
			<label><input type="radio" name="mode" value="optimasi" <?php echo $mode == 'optimasi' ? 'checked' : '' ?>> <b>Optimasi dua tujuan</b> (menampilkan kurva Pareto; rawan overfit pada sampel kecil)</label>
		</div>
		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:18px">
			<div>
				<label style="display:block;margin-bottom:6px;font-weight:600">Prioritas keadilan: <span id="vPrio"><?php echo number_format($prio, 2) ?></span></label>
				<input type="range" name="prio" min="0" max="1" step="0.05" value="<?php echo $prio ?>" style="width:100%" oninput="document.getElementById('vPrio').textContent=parseFloat(this.value).toFixed(2)">
				<p class="muted" style="margin-top:4px">Mode optimasi. 0 = pertahankan peringkat asli; 1 = minimalkan bias sebisanya.</p>
			</div>
			<div>
				<label style="display:block;margin-bottom:6px;font-weight:600">Kekuatan penalti proxy (eta): <span id="vEta"><?php echo number_format($eta, 1) ?></span></label>
				<input type="range" name="eta" min="0" max="12" step="0.5" value="<?php echo $eta ?>" style="width:100%" oninput="document.getElementById('vEta').textContent=parseFloat(this.value).toFixed(1)">
				<p class="muted" style="margin-top:4px">Mode proxy. Makin besar, makin keras bobot kriteria proxy diturunkan.</p>
			</div>
			<div>
				<label style="display:block;margin-bottom:6px;font-weight:600">Batas pergeseran bobot: &plusmn;<span id="vDel"><?php echo round($delta * 100) ?></span>%</label>
				<input type="range" name="delta" min="5" max="90" step="5" value="<?php echo round($delta * 100) ?>" style="width:100%" oninput="document.getElementById('vDel').textContent=this.value">
				<p class="muted" style="margin-top:4px">Pagar pengaman: tiap bobot hanya boleh bergeser sejauh ini dari bobot dasar.</p>
			</div>
			<div>
				<label style="display:block;margin-bottom:6px;font-weight:600">Seed (replikasi)</label>
				<input type="number" name="seed" value="<?php echo $seed ?>" min="0" max="999999" style="width:120px">
				<p class="muted" style="margin-top:4px">Seed sama + data sama = hasil sama persis.</p>
			</div>
		</div>
		<div style="margin-top:16px"><button type="submit" class="btn btn-p">Hitung Fair-TOPSIS</button></div>
	</form>
</div>

<div class="panel">
	<h4>1. Diagnosis bias pada bobot dasar</h4>
	<p class="muted" style="margin-bottom:14px;line-height:1.7">
		Komponen bias: untuk atribut kategorikal = selisih rata-rata <i>peringkat persentil</i> antar kelompok (0 = setara; 1 = satu kelompok selalu di atas);
		untuk atribut kontinu = |korelasi Spearman| dengan nilai V. <b>p-value permutasi</b> = seberapa sering selisih sebesar itu muncul bila label atribut diacak murni
		(2.000 kali), sehingga valid pada sampel kecil.
	</p>
	<div class="tw"><table class="t">
		<thead><tr><th>Atribut</th><th class="c">Komponen bias (sebelum)</th><th class="c">p-value (sebelum)</th><th class="c">Komponen bias (sesudah)</th><th class="c">p-value (sesudah)</th></tr></thead>
		<tbody>
		<?php foreach($attrs as $a){ $lb = $a['label']; ?>
		<tr>
			<td><?php echo h(ft_label($lb)) ?></td>
			<td class="c"><?php echo number_format($bias0['komp'][$lb], 3) ?></td>
			<td class="c"><?php echo ft_pBadge($perm0['p'][$lb]) ?></td>
			<td class="c"><b><?php echo number_format($bias1['komp'][$lb], 3) ?></b></td>
			<td class="c"><?php echo ft_pBadge($perm1['p'][$lb]) ?></td>
		</tr>
		<?php } ?>
		<tr>
			<td><b>Gabungan (RMS)</b></td>
			<td class="c"><b><?php echo number_format($bias0['total'], 3) ?></b></td>
			<td class="c"><?php echo ft_pBadge($perm0['p_total']) ?></td>
			<td class="c"><b><?php echo number_format($bias1['total'], 3) ?></b></td>
			<td class="c"><?php echo ft_pBadge($perm1['p_total']) ?></td>
		</tr>
		</tbody>
	</table></div>
</div>

<div class="panel">
	<h4>2. Uji proxy: kriteria mana yang "mewakili" atribut?</h4>
	<p class="muted" style="margin-bottom:14px">Kekuatan asosiasi tiap kriteria dengan tiap atribut (skala sama dengan komponen bias). Kolom terakhir adalah s<sub>j</sub> = nilai terbesar, dipakai mode proxy-penalty.</p>
	<div class="tw"><table class="t">
		<thead><tr><th>Kriteria</th><?php foreach($attrs as $a){ ?><th class="c"><?php echo h(ft_label($a['label'])) ?></th><?php } ?><th class="c">s<sub>j</sub></th></tr></thead>
		<tbody>
		<?php foreach($kriteria as $j => $k){ ?>
		<tr>
			<td><?php echo h($k['nama_kriteria']) ?></td>
			<?php foreach($attrs as $a){ $c = $kek['assoc'][$a['label']][$j];
				$kelas = $c >= 0.30 ? 'b-low' : ($c >= 0.15 ? 'b-mid' : 'b-top'); ?>
			<td class="c"><span class="badge <?php echo $kelas ?>"><?php echo number_format($c, 3) ?></span></td>
			<?php } ?>
			<td class="c"><b><?php echo number_format($kek['s'][$j], 3) ?></b></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>

<div class="panel">
	<h4>3. Bobot: dasar vs Fair-TOPSIS (<?php echo $mode == 'proxy' ? 'proxy-penalty' : 'optimasi dua tujuan' ?>)</h4>
	<div class="tw"><table class="t">
		<thead><tr><th>Kriteria</th><th class="r">Bobot dasar</th><th class="r">Bobot adil</th><th class="r">Perubahan</th><th width="200">Visual</th></tr></thead>
		<tbody>
		<?php foreach($kriteria as $j => $k){ $ch = ($w1[$j] - $w0[$j]) / max(1e-12, $w0[$j]) * 100; ?>
		<tr>
			<td><?php echo h($k['nama_kriteria']) ?></td>
			<td class="r"><?php echo number_format($w0[$j], 4) ?></td>
			<td class="r"><b><?php echo number_format($w1[$j], 4) ?></b></td>
			<td class="r"><?php echo ($ch >= 0 ? '+' : '') . number_format($ch, 1) ?>%</td>
			<td><div class="wm" style="min-width:0"><span class="trk"><span class="bar <?php echo $ch < -0.5 ? 'b-mid' : ($ch > 0.5 ? 'b-ok' : 'b-none') ?>" style="width:<?php echo max(2, round($w1[$j] * 100 / max($w1) * 100)) ?>%"></span></span></div></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>

<div class="panel">
	<h4>4. Dampak: keadilan vs fidelitas</h4>
	<div class="tw"><table class="t">
		<thead><tr><th>Ukuran</th><th class="c">Sebelum</th><th class="c">Sesudah</th><th>Catatan</th></tr></thead>
		<tbody>
			<tr><td>Fidelitas peringkat (Spearman terhadap peringkat dasar)</td><td class="c">1,000</td><td class="c"><b><?php echo $fid === null ? '-' : number_format($fid, 3) ?></b></td><td class="muted">Makin dekat 1, makin kecil peringkat berubah.</td></tr>
			<tr><td>Bias gabungan (RMS)</td><td class="c"><?php echo number_format($bias0['total'], 3) ?></td><td class="c"><b><?php echo number_format($bias1['total'], 3) ?></b></td><td class="muted">Makin kecil makin setara.</td></tr>
			<?php foreach($di as $lb => $d){ ?>
			<tr>
				<td>Disparate impact (V &ge; 0,5) - <?php echo h(ft_label($lb)) ?></td>
				<td class="c"><?php echo $d['sebelum'] === null ? '-' : number_format($d['sebelum'], 2) ?></td>
				<td class="c"><b><?php echo $d['sesudah'] === null ? '-' : number_format($d['sesudah'], 2) ?></b></td>
				<td class="muted">Definisi sama dengan menu Audit Keadilan. Rasio &lt; 0,80 = berpotensi bias; pada sampel kecil rasio condong &lt; 1 walau tanpa bias.</td>
			</tr>
			<?php } ?>
		</tbody>
	</table></div>
</div>

<?php if($mode == 'optimasi' && $pareto){ ?>
<div class="panel">
	<h4>5. Kurva Pareto: berapa "harga" keadilan?</h4>
	<p class="muted" style="margin-bottom:14px">Tiap baris = satu nilai prioritas keadilan (1 &minus; &lambda;). Solusi bertanda <span class="badge b-top">Pareto</span> tidak didominasi solusi lain (tak ada yang lebih adil <i>dan</i> lebih setia sekaligus). Pilih titik yang bisa Anda pertanggungjawabkan, lalu atur slider "Prioritas keadilan" ke nilai itu.</p>
	<div class="tw"><table class="t">
		<thead><tr><th class="c">Prioritas keadilan</th><th class="c">Fidelitas &rho;</th><th class="c">Bias RMS</th><?php foreach($kriteria as $k){ ?><th class="r"><?php echo h($k['nama_kriteria']) ?></th><?php } ?><th class="c">Status</th></tr></thead>
		<tbody>
		<?php foreach($pareto as $s){ ?>
		<tr>
			<td class="c"><?php echo number_format(1 - $s['lambda'], 2) ?></td>
			<td class="c"><?php echo number_format($s['rho'], 3) ?></td>
			<td class="c"><?php echo number_format($s['bias'], 3) ?></td>
			<?php foreach($kriteria as $j => $k){ ?><td class="r"><?php echo number_format($s['w'][$j], 3) ?></td><?php } ?>
			<td class="c"><?php echo $s['dominasi'] ? '<span class="badge b-none">didominasi</span>' : '<span class="badge b-top">Pareto</span>' ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>
<?php } ?>

<div class="panel">
	<h4><?php echo ($mode == 'optimasi' ? '6' : '5') ?>. Peringkat karyawan: dasar vs Fair-TOPSIS</h4>
	<?php $r0 = ft_ranks($v0); $r1 = ft_ranks($v1); ?>
	<div class="tw"><table class="t">
		<thead><tr><th>Karyawan</th><th class="c">V dasar</th><th class="c">Peringkat dasar</th><th class="c">V adil</th><th class="c">Peringkat adil</th><th class="c">Perubahan</th><th>Keputusan (adil)</th></tr></thead>
		<tbody>
		<?php
		$urut = array_keys($v1); usort($urut, function($a, $b) use ($r1){ return $r1[$a] - $r1[$b]; });
		foreach($urut as $i){ $dr = $r0[$i] - $r1[$i]; ?>
		<tr>
			<td><span class="nm"><?php echo spk_av($alt[$i]['nama_alternatif']) ?><?php echo h($alt[$i]['nama_alternatif']) ?></span></td>
			<td class="c"><?php echo number_format($v0[$i], 4) ?></td>
			<td class="c"><?php echo $r0[$i] ?></td>
			<td class="c"><b><?php echo number_format($v1[$i], 4) ?></b></td>
			<td class="c"><b><?php echo $r1[$i] ?></b></td>
			<td class="c"><?php echo $dr > 0 ? '<span class="badge b-top">naik '.$dr.'</span>' : ($dr < 0 ? '<span class="badge b-low">turun '.abs($dr).'</span>' : '<span class="badge b-none">tetap</span>') ?></td>
			<td><?php echo badgeKet(keteranganTopsis($v1[$i])) ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
</div>

<div class="panel">
	<h4>Simpan &amp; terapkan</h4>
	<p class="muted" style="margin-bottom:14px;line-height:1.7">
		<b>Simpan snapshot</b> menyimpan bobot adil di atas beserta bobot dasar. <b>Terapkan</b> menjadikannya bobot resmi di menu Kriteria (bobot dasar disimpan dulu, jadi
		<b>bisa dipulihkan</b> kapan saja). Hasil perangkingan resmi baru berubah setelah Anda menjalankan <b>Eksekusi Perangkingan</b> lagi.
	</p>
	<?php if($snapshot){ ?>
	<p class="muted" style="margin-bottom:12px">Snapshot tersimpan: metode <b><?php echo h($snapshot[0]['metode']) ?></b> (<?php echo h($snapshot[0]['parameter']) ?>), dihitung <?php echo date('d-m-Y H:i', strtotime($snapshot[0]['dihitung_pada'])) ?> - status:
		<?php echo $diterapkan ? '<span class="badge b-top">sedang diterapkan</span>' : '<span class="badge b-none">belum diterapkan</span>' ?></p>
	<?php } ?>
	<?php if($spk_admin && $tabelAda){ ?>
	<form method="post" style="display:flex;gap:10px;flex-wrap:wrap">
		<?php echo spk_csrf_field() ?>
		<input type="hidden" name="mode" value="<?php echo h($mode) ?>">
		<input type="hidden" name="eta" value="<?php echo h($eta) ?>">
		<input type="hidden" name="prio" value="<?php echo h($prio) ?>">
		<input type="hidden" name="delta" value="<?php echo h(round($delta * 100)) ?>">
		<input type="hidden" name="seed" value="<?php echo h($seed) ?>">
		<?php if(!$diterapkan){ ?>
		<button type="submit" name="simpan" value="1" class="btn btn-p">Simpan Snapshot</button>
		<?php if($snapshot){ ?><button type="submit" name="terapkan" value="1" class="btn btn-d" onclick="return confirm('Jadikan bobot adil sebagai bobot resmi? Bobot awal tetap tersimpan dan bisa dipulihkan.')">Terapkan Bobot Adil</button><?php } ?>
		<?php } else { ?>
		<button type="submit" name="pulihkan" value="1" class="btn btn-d" onclick="return confirm('Kembalikan bobot resmi ke bobot awal?')">Pulihkan Bobot Awal</button>
		<?php } ?>
	</form>
	<?php } else { ?>
	<p class="muted">Hanya Admin yang dapat menyimpan atau menerapkan bobot.</p>
	<?php } ?>
</div>

<?php } ?>

<?php include "footer.php"; ?>
