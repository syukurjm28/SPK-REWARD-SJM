<?php
include "header.php";
$page = isset($_GET['page']) ? $_GET['page'] : "";

function spk_heat($v){ return 'h'.min(5, max(1, (int)round((float)$v))); }

// Potong teks indikator untuk pratinjau di daftar, tanpa bergantung ekstensi mbstring.
function spk_ringkas($s, $len = 130){
	$s = trim((string)$s);
	if($s === ''){ return ''; }
	return (strlen($s) > $len) ? substr($s, 0, $len - 1) . '…' : $s;
}

if($page == 'hapus'){
	if(isset($_GET['id'])){
		$stmt = $db->prepare("delete from topsis_sub_kriteria where id_sub_kriteria=?");
		$stmt->execute(array((int)$_GET['id']));
	}
	?><script>location.href='subkriteria.php'</script><?php
} else if($page == 'form'){
	$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
	$nama = ''; $nilai = ''; $kid = isset($_GET['kriteria']) ? (int)$_GET['kriteria'] : 0; $indikator = '';
	if($id){
		$s = $db->prepare("select * from topsis_sub_kriteria where id_sub_kriteria=?");
		$s->execute(array($id));
		$r = $s->fetch(PDO::FETCH_ASSOC);
		if($r){ $nama = $r['nama_sub_kriteria']; $nilai = $r['nilai_sub_kriteria']; $kid = (int)$r['id_kriteria']; $indikator = $r['indikator']; } else { $id = 0; }
	}
	$err = ''; $done = false;
	if($_SERVER['REQUEST_METHOD'] == 'POST'){
		$nama = trim($_POST['nama']);
		$nilai = trim(str_replace(',', '.', $_POST['nilai']));
		$kid = (int)$_POST['kriteria'];
		$indikator = trim($_POST['indikator']);
		if($nama === '' || $nilai === '' || !is_numeric($nilai) || $kid <= 0){
			$err = 'Lengkapi nama, nilai (angka), dan kriteria.';
		} else {
			if($id){
				$st = $db->prepare("update topsis_sub_kriteria set nama_sub_kriteria=?, nilai_sub_kriteria=?, id_kriteria=?, indikator=? where id_sub_kriteria=?");
				$ok = $st->execute(array($nama, $nilai, $kid, $indikator, $id));
			} else {
				$st = $db->prepare("insert into topsis_sub_kriteria (nama_sub_kriteria,nilai_sub_kriteria,id_kriteria,indikator) values(?,?,?,?)");
				$ok = $st->execute(array($nama, $nilai, $kid, $indikator));
			}
			if($ok){ $done = true; } else { $err = 'Gagal menyimpan data.'; }
		}
	}
	spk_head('sub', $id ? 'Edit Sub Kriteria' : 'Tambah Sub Kriteria', 'Tingkat penilaian beserta nilai angkanya.', spk_btn('subkriteria.php', 'Kembali', 'back'));
	if($done){ ?><script>location.href='subkriteria.php'</script><?php }
	$kr = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	?>
	<form method="post" class="fcard">
		<?php if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php } ?>
		<div class="fg">
			<div class="fld full">
				<label for="kriteria">Kriteria</label>
				<select id="kriteria" name="kriteria" required>
					<option value="" disabled <?php echo $kid ? '' : 'selected' ?>>Pilih kriteria</option>
					<?php foreach($kr as $k){ ?>
					<option value="<?php echo (int)$k['id_kriteria'] ?>" <?php echo $kid == $k['id_kriteria'] ? 'selected' : '' ?>><?php echo h($k['nama_kriteria']) ?></option>
					<?php } ?>
				</select>
			</div>
			<div class="fld">
				<label for="nama">Nama sub kriteria</label>
				<input type="text" id="nama" name="nama" placeholder="Contoh: Sangat Baik" value="<?php echo h($nama) ?>" required>
			</div>
			<div class="fld">
				<label for="nilai">Nilai</label>
				<input type="text" id="nilai" name="nilai" inputmode="decimal" placeholder="5" value="<?php echo h($nilai) ?>" required>
				<small>Skala 1 (terendah) sampai 5 (tertinggi).</small>
			</div>
			<div class="fld full">
				<label for="indikator">Indikator / keterangan penilaian</label>
				<textarea id="indikator" name="indikator" rows="3" placeholder="Contoh: Tingkat kehadiran 100% dalam periode penilaian; tidak pernah terlambat maupun pulang lebih awal tanpa izin."><?php echo h($indikator) ?></textarea>
				<small>Tulis acuan konkret &amp; terukur (angka/persentase/jumlah kejadian bila memungkinkan) supaya memudahkan pengisian data di lapangan.</small>
			</div>
		</div>
		<div class="fa">
			<button type="submit" name="<?php echo $id ? 'update' : 'simpan' ?>" class="btn btn-p"><?php echo $id ? 'Simpan Perubahan' : 'Simpan' ?></button>
			<a href="subkriteria.php" class="btn">Batal</a>
		</div>
	</form>
<?php
} else {
	$kr = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$sub = $db->prepare("select * from topsis_sub_kriteria where id_kriteria=? order by nilai_sub_kriteria desc");
	spk_head('sub', 'Sub Kriteria', 'Tingkat penilaian dan nilai angka untuk tiap kriteria.', spk_btn('?page=form', 'Tambah Sub Kriteria', 'plus', 'btn-p'));
	if(count($kr) == 0){ ?><div class="panel empty">Belum ada kriteria. Tambahkan kriteria lebih dulu di menu Data Kriteria.</div><?php }
	?>
	<div class="cg">
	<?php foreach($kr as $k){ $sub->execute(array($k['id_kriteria'])); $list = $sub->fetchAll(PDO::FETCH_ASSOC); ?>
		<section class="cc">
			<header><h4><?php echo h($k['nama_kriteria']) ?></h4><span class="badge b-none"><?php echo count($list) ?> tingkat</span></header>
			<ul>
				<?php if(count($list) == 0){ ?><li class="muted">Belum ada sub kriteria.</li><?php } ?>
				<?php foreach($list as $s){ ?>
				<li>
					<span class="sc <?php echo spk_heat($s['nilai_sub_kriteria']) ?>"><?php echo h($s['nilai_sub_kriteria']) ?></span>
					<div class="t">
						<?php echo h($s['nama_sub_kriteria']) ?>
						<?php if(trim((string)$s['indikator']) != ''){ ?>
						<small class="muted" style="display:block;font-weight:400;margin-top:2px;line-height:1.4"><?php echo h(spk_ringkas($s['indikator'])) ?></small>
						<?php } else { ?>
						<small class="muted" style="display:block;font-weight:400;margin-top:2px;font-style:italic">Belum ada indikator.</small>
						<?php } ?>
					</div>
					<span class="acts">
						<?php echo spk_icbtn('?page=form&id='.(int)$s['id_sub_kriteria'], 'Edit', 'edit', 'btn-w'); ?>
						<?php echo spk_icbtn('?page=hapus&id='.(int)$s['id_sub_kriteria'], 'Hapus', 'trash', 'btn-r', 'Hapus sub kriteria ini?'); ?>
					</span>
				</li>
				<?php } ?>
			</ul>
			<footer><a class="btn btn-s" href="?page=form&kriteria=<?php echo (int)$k['id_kriteria'] ?>">Tambah tingkat</a></footer>
		</section>
	<?php } ?>
	</div>
<?php
}
include "footer.php";
?>
