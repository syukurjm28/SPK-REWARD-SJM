<?php
include "header.php";
include_once "fair_topsis.php";

function bf_param($k, $def, $min, $max){
	$v = isset($_GET[$k]) ? (float)$_GET[$k] : $def;
	return max($min, min($max, $v));
}
$semuaMetode = array(
	'W0'  => 'TOPSIS bobot subjektif (acuan)',
	'EQ'  => 'TOPSIS bobot sama rata',
	'ENT' => 'Entropy hibrida (alpha 0,5)',
	'FP'  => 'Fair-TOPSIS proxy-penalty',
	'FO'  => 'Fair-TOPSIS optimasi',
	'FOE' => 'Fair-TOPSIS optimasi dari Entropy'
);
$jalan = isset($_GET['jalankan']);

$n    = (int)bf_param('n', 60, 20, 300);
$reps = (int)bf_param('reps', 20, 5, 60);
$beta = bf_param('beta', 0.8, 0, 2);
$tau  = bf_param('tau', 0, 0, 2);
$gap  = bf_param('gap', 0, 0, 1.5);
$tgap = bf_param('tenure_gap', 0, 0, 1.5);
$noise = bf_param('noise', 1.0, 0.3, 2);
$delta = bf_param('delta', 50, 5, 90) / 100;
$prio  = bf_param('prio', 0.7, 0, 1);
$eta   = bf_param('eta', 4, 0, 12);
$seed  = (int)bf_param('seed', 2026, 0, 999999);
$holdout = !$jalan || isset($_GET['holdout']);
$metodePilih = array();
if(isset($_GET['metode']) && is_array($_GET['metode'])){
	foreach($_GET['metode'] as $k){ if(isset($semuaMetode[$k])){ $metodePilih[] = $k; } }
}
if(!$jalan || count($metodePilih) == 0){ $metodePilih = array('W0', 'ENT', 'FP', 'FO'); }
if(!in_array('W0', $metodePilih)){ array_unshift($metodePilih, 'W0'); }

spk_head('rank', 'Benchmark Simulasi Fair-TOPSIS', 'Menguji mitigasi bias pada data sintetis yang kinerja sebenarnya diketahui (ground truth).',
	spk_btn('fair-topsis.php', 'Fair-TOPSIS', 'user').' '.spk_btn('audit-keadilan.php', 'Kembali', 'back'));

function bf_pm($r, $d = 3){
	if($r['mean'] === null){ return '-'; }
	return number_format($r['mean'], $d) . ($r['ci'] === null ? '' : ' <span class="muted">&plusmn;' . number_format($r['ci'], $d) . '</span>');
}
function bf_dpm($r, $baikJikaNegatif, $d = 3){
	if($r['mean'] === null){ return '-'; }
	$ci = $r['ci'];
	$sig = ($ci !== null && abs($r['mean']) > $ci);
	$bagus = $baikJikaNegatif ? ($r['mean'] < 0) : ($r['mean'] > 0);
	$kelas = !$sig ? 'b-none' : ($bagus ? 'b-top' : 'b-low');
	return '<span class="badge '.$kelas.'">' . ($r['mean'] >= 0 ? '+' : '') . number_format($r['mean'], $d) . ($ci !== null ? ' &plusmn;' . number_format($ci, $d) : '') . '</span>';
}
?>

<div class="alert al-y" style="line-height:1.7">
	<b>Mengapa simulasi?</b> Membandingkan TOPSIS dengan SAW (korelasi Spearman antarmetode) hanya mengukur <i>konsistensi</i>, bukan <i>kebenaran</i>. Di sini data dibangkitkan dari
	kinerja sebenarnya (&theta;) yang diketahui, lalu bias disuntikkan terkendali ke dalam penilaian. Maka bisa diukur apakah suatu metode benar-benar memulihkan peringkat
	yang benar dan apakah kelompok yang kinerjanya setara diperlakukan setara. Hasil memakai <b>seed</b> tetap sehingga dapat direplikasi persis; untuk eksperimen skala besar
	pakai <code>php tools/benchmark-fair-topsis.php</code> (menyimpan CSV).
</div>

<div class="panel">
	<h4>Skenario cepat</h4>
	<div class="pills" style="display:flex;gap:8px;flex-wrap:wrap">
		<a class="btn btn-s" href="?jalankan=1&holdout=1&n=100&beta=0&tau=0&gap=0&metode[]=W0&metode[]=ENT&metode[]=FP&metode[]=FO">Tanpa bias (cek tak merusak)</a>
		<a class="btn btn-s" href="?jalankan=1&holdout=1&n=100&beta=1&metode[]=W0&metode[]=ENT&metode[]=FP&metode[]=FO">Bias pengukuran kelompok</a>
		<a class="btn btn-s" href="?jalankan=1&holdout=1&n=100&tau=0.8&tenure_gap=0.5&metode[]=W0&metode[]=ENT&metode[]=FP&metode[]=FO">Halo senioritas</a>
		<a class="btn btn-s" href="?jalankan=1&holdout=1&n=100&beta=0&gap=0.5&metode[]=W0&metode[]=ENT&metode[]=FP&metode[]=FO">Beda kinerja sah (risiko over-koreksi)</a>
	</div>
</div>

<div class="panel">
	<h4>Pengaturan simulasi</h4>
	<form method="get">
		<input type="hidden" name="jalankan" value="1">
		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:14px">
			<label>Jumlah karyawan (n)<br><input type="number" name="n" value="<?php echo $n ?>" min="20" max="300" style="width:100%"></label>
			<label>Replikasi (maks 60)<br><input type="number" name="reps" value="<?php echo $reps ?>" min="5" max="60" style="width:100%"></label>
			<label>Bias kelompok &beta; (SD)<br><input type="number" step="0.1" name="beta" value="<?php echo $beta ?>" min="0" max="2" style="width:100%"></label>
			<label>Halo senioritas &tau; (SD)<br><input type="number" step="0.1" name="tau" value="<?php echo $tau ?>" min="0" max="2" style="width:100%"></label>
			<label>Selisih kinerja SAH antar kelompok (SD)<br><input type="number" step="0.1" name="gap" value="<?php echo $gap ?>" min="0" max="1.5" style="width:100%"></label>
			<label>Kelompok rugi lebih baru bekerja (SD)<br><input type="number" step="0.1" name="tenure_gap" value="<?php echo $tgap ?>" min="0" max="1.5" style="width:100%"></label>
			<label>Derau pengukuran (&times;)<br><input type="number" step="0.1" name="noise" value="<?php echo $noise ?>" min="0.3" max="2" style="width:100%"></label>
			<label>Batas pergeseran bobot (&plusmn;%)<br><input type="number" step="5" name="delta" value="<?php echo round($delta * 100) ?>" min="5" max="90" style="width:100%"></label>
			<label>Prioritas keadilan (0-1)<br><input type="number" step="0.1" name="prio" value="<?php echo $prio ?>" min="0" max="1" style="width:100%"></label>
			<label>Eta proxy-penalty<br><input type="number" step="0.5" name="eta" value="<?php echo $eta ?>" min="0" max="12" style="width:100%"></label>
			<label>Seed<br><input type="number" name="seed" value="<?php echo $seed ?>" min="0" max="999999" style="width:100%"></label>
		</div>
		<div style="margin:14px 0">
			<b>Metode dibandingkan:</b><br>
			<?php foreach($semuaMetode as $k => $nama){ ?>
			<label style="display:inline-block;margin:6px 16px 0 0"><input type="checkbox" name="metode[]" value="<?php echo $k ?>" <?php echo in_array($k, $metodePilih) ? 'checked' : '' ?> <?php echo $k == 'W0' ? 'onclick="return false" title="acuan, selalu ikut"' : '' ?>> <b><?php echo $k ?></b> <span class="muted"><?php echo h($nama) ?></span></label>
			<?php } ?>
		</div>
		<label style="display:block;margin-bottom:14px"><input type="checkbox" name="holdout" value="1" <?php echo $holdout ? 'checked' : '' ?>> <b>Evaluasi hold-out</b> <span class="muted">(bobot dilatih di kohort A, diuji di kohort baru B - lebih jujur; tanpa ini, metode optimasi dinilai pada data yang sama dengan data latihnya)</span></label>
		<button type="submit" class="btn btn-p">Jalankan Simulasi</button>
	</form>
</div>

<?php
if($jalan){
	@set_time_limit(180);
	$cfg = array('n' => $n, 'beta' => $beta, 'tau' => $tau, 'gap' => $gap, 'tenure_gap' => $tgap, 'noise' => $noise);
	$opt = array('delta' => $delta, 'lambda' => 1 - $prio, 'eta' => $eta, 'budget' => 150, 'holdout' => $holdout);
	$t0 = microtime(true);
	$rows = ftBenchmark($cfg, $reps, $metodePilih, $seed, $opt, 0);
	$rg = ftRingkas($rows, $metodePilih, 'W0');
	$dt = microtime(true) - $t0;
	?>
	<div class="panel">
		<h4>Hasil (<?php echo $reps ?> replikasi, n=<?php echo $n ?>, <?php echo $holdout ? 'hold-out' : 'in-sample' ?>, <?php echo number_format($dt, 1) ?> detik)</h4>
		<p class="muted" style="margin-bottom:12px;line-height:1.7">
			Rata-rata &plusmn; interval kepercayaan 95%. <b>&rho; vs kebenaran</b> &amp; <b>presisi top-k</b>: makin tinggi makin baik (akurasi memulihkan kinerja sebenarnya).
			<b>DI top-k</b>: rasio laju terpilih antar kelompok, makin dekat 1 makin setara (condong &lt; 1 pada sampel kecil walau tanpa bias).
			<b>Gap EO</b>: selisih peluang terpilih di antara yang <i>benar-benar</i> berkinerja top-k, antar kelompok &mdash; makin kecil makin adil.
			<b>Gap kelompok</b> dan <b>|&rho;| senioritas</b>: makin kecil makin baik.
		</p>
		<div class="tw"><table class="t">
			<thead><tr><th>Metode</th><th class="c">&rho; vs kebenaran</th><th class="c">Presisi top-k</th><th class="c">DI top-k</th><th class="c">Gap EO</th><th class="c">Gap kelompok</th><th class="c">Gap shift (kontrol)</th><th class="c">|&rho;| senioritas</th></tr></thead>
			<tbody>
			<?php foreach($metodePilih as $k){ $d = $rg['metode'][$k]; ?>
			<tr>
				<td><b><?php echo $k ?></b> <span class="muted"><?php echo h($semuaMetode[$k]) ?></span></td>
				<td class="c"><?php echo bf_pm($d['rho_truth']) ?></td>
				<td class="c"><?php echo bf_pm($d['prec_topk']) ?></td>
				<td class="c"><?php echo bf_pm($d['di_topk']) ?></td>
				<td class="c"><?php echo bf_pm($d['eo_gap']) ?></td>
				<td class="c"><?php echo bf_pm($d['gap_kelompok']) ?></td>
				<td class="c"><?php echo bf_pm($d['gap_shift']) ?></td>
				<td class="c"><?php echo bf_pm($d['korel_senioritas']) ?></td>
			</tr>
			<?php } ?>
			</tbody>
		</table></div>
	</div>

	<div class="panel">
		<h4>Selisih berpasangan terhadap W0</h4>
		<p class="muted" style="margin-bottom:12px">Tiap replikasi membandingkan metode dengan W0 pada data yang sama (uji berpasangan). Lencana <span class="badge b-top">hijau</span> = perbaikan yang selang kepercayaannya tidak mencakup 0; <span class="badge b-low">merah</span> = pemburukan yang signifikan; <span class="badge b-none">abu</span> = tidak berbeda nyata.</p>
		<div class="tw"><table class="t">
			<thead><tr><th>Metode</th><th class="c">&Delta; &rho; vs kebenaran</th><th class="c">&Delta; presisi top-k</th><th class="c">&Delta; gap EO</th><th class="c">&Delta; gap kelompok</th><th class="c">&Delta; |&rho;| senioritas</th></tr></thead>
			<tbody>
			<?php foreach($metodePilih as $k){ if($k == 'W0'){ continue; } $d = $rg['selisih'][$k]; ?>
			<tr>
				<td><b><?php echo $k ?></b></td>
				<td class="c"><?php echo bf_dpm($d['rho_truth'], false) ?></td>
				<td class="c"><?php echo bf_dpm($d['prec_topk'], false) ?></td>
				<td class="c"><?php echo bf_dpm($d['eo_gap'], true) ?></td>
				<td class="c"><?php echo bf_dpm($d['gap_kelompok'], true) ?></td>
				<td class="c"><?php echo bf_dpm($d['korel_senioritas'], true) ?></td>
			</tr>
			<?php } ?>
			</tbody>
		</table></div>
	</div>

	<?php
	// Grafik: akurasi (y) vs gap kelompok (x). Kiri-atas = akurat dan adil.
	$pts = array();
	foreach($metodePilih as $k){
		$d = $rg['metode'][$k];
		if($d['gap_kelompok']['mean'] === null || $d['rho_truth']['mean'] === null){ continue; }
		$pts[$k] = array('x' => $d['gap_kelompok']['mean'], 'y' => $d['rho_truth']['mean'], 'cx' => (float)$d['gap_kelompok']['ci'], 'cy' => (float)$d['rho_truth']['ci']);
	}
	if(count($pts) > 0){
		$xs = array(); $ys = array();
		foreach($pts as $p){ $xs[] = $p['x'] - $p['cx']; $xs[] = $p['x'] + $p['cx']; $ys[] = $p['y'] - $p['cy']; $ys[] = $p['y'] + $p['cy']; }
		$x0 = max(0, min($xs) - 0.01); $x1 = max($xs) + 0.01; $y0 = min($ys) - 0.005; $y1 = min(1, max($ys) + 0.005);
		if($x1 - $x0 < 0.02){ $x1 = $x0 + 0.02; } if($y1 - $y0 < 0.02){ $y1 = $y0 + 0.02; }
		$W = 600; $H = 320; $L = 60; $R = 20; $T = 16; $B = 48;
		$sx = function($x) use ($x0, $x1, $W, $L, $R){ return $L + ($x - $x0) / ($x1 - $x0) * ($W - $L - $R); };
		$sy = function($y) use ($y0, $y1, $H, $T, $B){ return $H - $B - ($y - $y0) / ($y1 - $y0) * ($H - $T - $B); };
		$warna = array('W0' => '#64748b', 'EQ' => '#a78bfa', 'ENT' => '#f59e0b', 'FP' => '#10b981', 'FO' => '#0ea5e9', 'FOE' => '#ec4899');
	?>
	<div class="panel">
		<h4>Akurasi vs bias</h4>
		<p class="muted" style="margin-bottom:8px">Pojok <b>kiri-atas</b> = paling akurat sekaligus paling setara. Garis silang = interval kepercayaan 95%.</p>
		<div style="overflow-x:auto">
		<svg viewBox="0 0 <?php echo $W ?> <?php echo $H ?>" style="width:100%;max-width:640px;height:auto;font-family:inherit" role="img" aria-label="Akurasi terhadap bias tiap metode">
			<line x1="<?php echo $L ?>" y1="<?php echo $H - $B ?>" x2="<?php echo $W - $R ?>" y2="<?php echo $H - $B ?>" stroke="#94a3b8"/>
			<line x1="<?php echo $L ?>" y1="<?php echo $T ?>" x2="<?php echo $L ?>" y2="<?php echo $H - $B ?>" stroke="#94a3b8"/>
			<?php for($t = 0; $t <= 4; $t++){
				$vx = $x0 + ($x1 - $x0) * $t / 4; $vy = $y0 + ($y1 - $y0) * $t / 4; ?>
			<text x="<?php echo round($sx($vx), 1) ?>" y="<?php echo $H - $B + 16 ?>" font-size="11" text-anchor="middle" fill="#64748b"><?php echo number_format($vx, 2) ?></text>
			<text x="<?php echo $L - 8 ?>" y="<?php echo round($sy($vy) + 4, 1) ?>" font-size="11" text-anchor="end" fill="#64748b"><?php echo number_format($vy, 3) ?></text>
			<?php } ?>
			<text x="<?php echo ($L + $W - $R) / 2 ?>" y="<?php echo $H - 8 ?>" font-size="12" text-anchor="middle" fill="#475569">Gap kelompok (bias) - makin kiri makin adil</text>
			<text x="14" y="<?php echo ($T + $H - $B) / 2 ?>" font-size="12" text-anchor="middle" fill="#475569" transform="rotate(-90 14 <?php echo ($T + $H - $B) / 2 ?>)">&rho; vs kebenaran</text>
			<?php foreach($pts as $k => $p){ $cx = $sx($p['x']); $cy = $sy($p['y']); $c = isset($warna[$k]) ? $warna[$k] : '#334155'; ?>
			<line x1="<?php echo round($sx($p['x'] - $p['cx']), 1) ?>" y1="<?php echo round($cy, 1) ?>" x2="<?php echo round($sx($p['x'] + $p['cx']), 1) ?>" y2="<?php echo round($cy, 1) ?>" stroke="<?php echo $c ?>" stroke-width="1.5" opacity=".6"/>
			<line x1="<?php echo round($cx, 1) ?>" y1="<?php echo round($sy($p['y'] - $p['cy']), 1) ?>" x2="<?php echo round($cx, 1) ?>" y2="<?php echo round($sy($p['y'] + $p['cy']), 1) ?>" stroke="<?php echo $c ?>" stroke-width="1.5" opacity=".6"/>
			<circle cx="<?php echo round($cx, 1) ?>" cy="<?php echo round($cy, 1) ?>" r="6" fill="<?php echo $c ?>"/>
			<text x="<?php echo round($cx + 9, 1) ?>" y="<?php echo round($cy - 8, 1) ?>" font-size="12" font-weight="600" fill="<?php echo $c ?>"><?php echo h($k) ?></text>
			<?php } ?>
		</svg>
		</div>
	</div>
	<?php } ?>

	<div class="panel">
		<h4>Catatan interpretasi</h4>
		<ul class="muted" style="line-height:1.8;padding-left:18px">
			<li>Jika <b>tanpa bias</b>, metode adil seharusnya hampir tidak berbeda dari W0 (selisih kecil). Penurunan akurasi kecil di sini adalah <i>harga</i> mitigasi.</li>
			<li>Pada skenario <b>beda kinerja sah</b>, selisih antar kelompok <b>tidak berubah</b> (metode hanya menambah sedikit biaya akurasi). Batas pendekatan: pembobotan ulang hanya bisa mengoreksi bias yang <i>terkonsentrasi pada kriteria tertentu</i>; ia tidak dapat menghapus perbedaan yang tercermin merata di semua kriteria, dan tidak dapat membedakan bias dari perbedaan sah. Keputusan memakai mitigasi harus disertai pembenaran substantif.</li>
			<li>Efek mengecil pada sampel kecil: pada n=30 perbaikannya sekitar separuh dari n=100 dan sering tidak signifikan; pada n&le;10 hasil didominasi kebetulan.</li>
			<li>Gap EO dan akurasi memakai <b>kebenaran dasar</b> yang tidak pernah dilihat metode; gap kelompok adalah metrik yang juga dioptimalkan metode adil, jadi gunakan mode <b>hold-out</b> agar tidak sekadar overfitting pada sampel.</li>
			<li>Hasil simulasi bergantung pada asumsi pembangkit data (lihat README-FAIR-TOPSIS.md). Ini bukti perilaku metode, bukan bukti bahwa sebuah perusahaan tertentu bias.</li>
		</ul>
	</div>
<?php } ?>

<?php include "footer.php"; ?>
