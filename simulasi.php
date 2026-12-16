<?php
include "header.php";
include_once "topsis.php";

$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
$karyawan = $db->query("select * from topsis_alternatif order by nama_alternatif")->fetchAll(PDO::FETCH_ASSOC);
$sub = $db->prepare("select * from topsis_sub_kriteria where id_kriteria=? order by nilai_sub_kriteria desc");

$mode = isset($_POST['mode']) ? $_POST['mode'] : (isset($_GET['mode']) ? $_GET['mode'] : 'existing');
if(!in_array($mode, array('existing','baru'))){ $mode = 'existing'; }
$targetId = isset($_POST['alt']) ? (int)$_POST['alt'] : (isset($_GET['alt']) ? (int)$_GET['alt'] : 0);
$namaBaru = isset($_POST['nama_baru']) ? trim($_POST['nama_baru']) : '';
$sudahSubmit = ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['simulasikan']));

// Nilai yang ditampilkan di pills: hasil input terakhir kalau sudah submit,
// atau nilai ASLI karyawan terpilih sebagai titik awal (supaya gampang "coba ubah sedikit").
$nilaiSim = array();
// Skor yang dikirim form dipakai HANYA saat tombol "Simulasikan" ditekan. Pada ganti pilihan
// karyawan/mode (submit otomatis lewat onchange), skor lama jangan ikut terbawa - kalau terbawa,
// skor "titik awal" malah milik karyawan sebelumnya, bukan karyawan yang baru dipilih.
if($sudahSubmit){
	$pilih = isset($_POST['altkri']) && is_array($_POST['altkri']) ? $_POST['altkri'] : array();
	foreach($kriteria as $k){ if(isset($pilih[$k['id_kriteria']]) && $pilih[$k['id_kriteria']] !== ''){ $nilaiSim[$k['id_kriteria']] = (float)$pilih[$k['id_kriteria']]; } }
}
if(empty($nilaiSim) && $mode == 'existing' && $targetId > 0){
	$s2 = $db->prepare("select id_kriteria, nilai_penilaian from topsis_penilaian where id_alternatif=?");
	$s2->execute(array($targetId));
	foreach($s2->fetchAll(PDO::FETCH_ASSOC) as $r){ $nilaiSim[$r['id_kriteria']] = (float)$r['nilai_penilaian']; }
}

$errSim = ''; $hasilSimulasi = null;
if($sudahSubmit){
	$lengkap = true;
	foreach($kriteria as $k){ if(!isset($nilaiSim[$k['id_kriteria']])){ $lengkap = false; } }
	if($mode == 'existing' && $targetId <= 0){
		$errSim = 'Pilih karyawan terlebih dahulu.';
	} else if($mode == 'baru' && $namaBaru === ''){
		$errSim = 'Isi nama untuk karyawan simulasi.';
	} else if(!$lengkap){
		$errSim = 'Lengkapi skor simulasi untuk semua kriteria.';
	} else {
		$altRows = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
		$m = ambilMatriksPenilaian($db, $kriteria, $altRows);
		$X = $m['X']; $alt = $m['alt'];

		if($mode == 'existing'){
			$simId = $targetId;
			$adaDiAlt = false;
			foreach($alt as $a){ if($a['id_alternatif'] == $simId){ $adaDiAlt = true; break; } }
			if(!$adaDiAlt){
				foreach($altRows as $a){ if($a['id_alternatif'] == $simId){ $alt[] = $a; break; } }
			}
			$namaSim = '';
			foreach($altRows as $a){ if($a['id_alternatif'] == $simId){ $namaSim = $a['nama_alternatif']; break; } }
		} else {
			$simId = -1; // id virtual (negatif), tidak pernah bentrok dengan id asli (auto_increment selalu positif)
			$namaSim = $namaBaru;
			$alt[] = array('id_alternatif' => $simId, 'nama_alternatif' => $namaSim);
		}
		$X[$simId] = $nilaiSim;

		$bobotMap = array();
		foreach($kriteria as $k){ $bobotMap[$k['id_kriteria']] = (float)$k['bobot_kriteria']; }
		$hasil = hitungTopsisData($kriteria, $bobotMap, $X, $alt);

		$rankAsli = null;
		if($mode == 'existing'){
			$a0 = $db->prepare("select peringkat, nilai_preferensi, keterangan from topsis_hasil where id_alternatif=? and peringkat > 0");
			$a0->execute(array($simId));
			$rankAsli = $a0->fetch(PDO::FETCH_ASSOC);
		}
		$hasilSimulasi = array('data' => $hasil['data'], 'simId' => $simId, 'namaSim' => $namaSim, 'rankAsli' => $rankAsli);
	}
}

spk_head('rank', 'Simulasi What-If', 'Coba ubah skor karyawan (atau karyawan hipotetis baru) dan lihat dampaknya pada peringkat, TANPA menyimpan ke data resmi.',
	spk_btn('perbandingan.php', 'Kembali', 'back'));
?>

<div class="alert al-y" style="margin-bottom:18px">
	Halaman ini murni simulasi di memori - <b>tidak pernah menulis ke database</b>. Aman dipakai untuk latihan "bagaimana
	jika" tanpa mengubah data penilaian resmi.
</div>
<?php if($errSim != ''){ ?><div class="alert al-r"><?php echo h($errSim) ?></div><?php } ?>

<form method="post" class="fcard">
	<div class="fg">
		<div class="fld">
			<label for="mode">Simulasikan untuk</label>
			<select id="mode" name="mode" onchange="this.form.submit()">
				<option value="existing" <?php echo $mode == 'existing' ? 'selected' : '' ?>>Karyawan yang sudah ada</option>
				<option value="baru" <?php echo $mode == 'baru' ? 'selected' : '' ?>>Karyawan baru (hipotetis)</option>
			</select>
		</div>
		<?php if($mode == 'existing'){ ?>
		<div class="fld">
			<label for="alt">Pilih karyawan</label>
			<select id="alt" name="alt" onchange="this.form.submit()">
				<option value="">Pilih karyawan</option>
				<?php foreach($karyawan as $a){ ?>
				<option value="<?php echo (int)$a['id_alternatif'] ?>" <?php echo $targetId == $a['id_alternatif'] ? 'selected' : '' ?>><?php echo h($a['nama_alternatif']) ?></option>
				<?php } ?>
			</select>
			<small>Skor di bawah otomatis diisi dari nilai asli karyawan ini sebagai titik awal.</small>
		</div>
		<?php } else { ?>
		<div class="fld">
			<label for="nama_baru">Nama karyawan simulasi</label>
			<input type="text" id="nama_baru" name="nama_baru" placeholder="Contoh: Karyawan Simulasi" value="<?php echo h($namaBaru) ?>">
		</div>
		<?php } ?>
	</div>

	<?php foreach($kriteria as $k){ $idk = $k['id_kriteria']; $sub->execute(array($idk)); $listSub = $sub->fetchAll(PDO::FETCH_ASSOC); ?>
	<div class="crit">
		<h4><?php echo h($k['nama_kriteria']) ?></h4>
		<details class="dt" style="margin-bottom:10px">
			<summary>Lihat panduan penilaian / indikator</summary>
			<div class="tw"><table class="t">
				<thead><tr><th width="60">Skor</th><th width="130">Label</th><th>Indikator / keterangan penilaian</th></tr></thead>
				<tbody>
				<?php foreach($listSub as $s){ ?>
				<tr>
					<td class="c"><?php echo h($s['nilai_sub_kriteria'] + 0) ?></td>
					<td><?php echo h($s['nama_sub_kriteria']) ?></td>
					<td class="muted"><?php echo trim((string)$s['indikator']) != '' ? h($s['indikator']) : '-' ?></td>
				</tr>
				<?php } ?>
				</tbody>
			</table></div>
		</details>
		<div class="pills">
			<?php foreach($listSub as $s){
				$cek = isset($nilaiSim[$idk]) && (float)$nilaiSim[$idk] == (float)$s['nilai_sub_kriteria']; ?>
			<label class="pill"><input type="radio" name="altkri[<?php echo (int)$idk ?>]" value="<?php echo h($s['nilai_sub_kriteria']) ?>" <?php echo $cek ? 'checked' : '' ?> required><span><b><?php echo h($s['nilai_sub_kriteria']) ?></b><?php echo h($s['nama_sub_kriteria']) ?></span></label>
			<?php } ?>
		</div>
	</div>
	<?php } ?>

	<div class="fa">
		<button type="submit" name="simulasikan" value="1" class="btn btn-d">Simulasikan</button>
	</div>
</form>

<?php if($hasilSimulasi !== null){
	$rankSim = null;
	foreach($hasilSimulasi['data'] as $d){ if($d['id'] == $hasilSimulasi['simId']){ $rankSim = $d; break; } }
?>
<div class="panel" style="margin-top:22px">
	<h4>Hasil Simulasi: <?php echo h($hasilSimulasi['namaSim']) ?></h4>
	<?php if($rankSim){ ?>
	<div class="stats">
		<div><b>#<?php echo $rankSim['rank'] ?></b><span>Peringkat hasil simulasi (dari <?php echo count($hasilSimulasi['data']) ?> karyawan)</span></div>
		<div><b><?php echo number_format($rankSim['v'], 4) ?></b><span>Nilai preferensi V (simulasi)</span></div>
		<div><?php echo badgeKet($rankSim['ket']) ?><span>Keputusan hasil simulasi</span></div>
		<div>
			<?php if($hasilSimulasi['rankAsli']){
				$naik = $rankSim['rank'] < (int)$hasilSimulasi['rankAsli']['peringkat'];
				$sama = $rankSim['rank'] == (int)$hasilSimulasi['rankAsli']['peringkat']; ?>
			<b>#<?php echo (int)$hasilSimulasi['rankAsli']['peringkat'] ?> &rarr; #<?php echo $rankSim['rank'] ?></b>
			<span><?php echo $sama ? 'Peringkat tidak berubah' : ($naik ? 'Naik dari peringkat sebelumnya' : 'Turun dari peringkat sebelumnya') ?> (data resmi saat ini)</span>
			<?php } else { ?>
			<b>-</b><span>Karyawan baru, tidak ada data resmi sebelumnya untuk dibandingkan</span>
			<?php } ?>
		</div>
	</div>
	<?php } ?>

	<div class="tw"><table class="t">
		<thead><tr><th width="80">Peringkat</th><th>Karyawan</th><th class="r">Nilai V</th><th>Keputusan</th></tr></thead>
		<tbody>
		<?php foreach($hasilSimulasi['data'] as $d){ $iniSim = ($d['id'] == $hasilSimulasi['simId']); ?>
		<tr <?php echo $iniSim ? 'style="background:var(--teal-l)"' : '' ?>>
			<td><span class="rn <?php echo $d['rank'] == 1 ? 'g1' : '' ?>"><?php echo $d['rank'] ?></span></td>
			<td><span class="nm"><?php echo spk_av($d['nama']) ?><?php echo h($d['nama']) ?><?php echo $iniSim ? ' <span class="badge b-mid">Simulasi</span>' : '' ?></span></td>
			<td class="r"><?php echo number_format($d['v'], 4) ?></td>
			<td><?php echo badgeKet($d['ket']) ?></td>
		</tr>
		<?php } ?>
		</tbody>
	</table></div>
	<p class="muted" style="margin-top:12px">Tabel ini hanya simulasi sesaat dan tidak disimpan - muat ulang halaman untuk kembali ke data resmi.</p>
</div>
<?php } ?>

<?php include "footer.php"; ?>
