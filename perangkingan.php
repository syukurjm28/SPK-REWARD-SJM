<?php
include "header.php";
$page = isset($_GET['page']) ? $_GET['page'] : "";
$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);

function spk_heat($v){ return 'h'.min(5, max(1, (int)round((float)$v))); }

if($page == 'hapus'){
	if(isset($_GET['alt'])){
		$stmt = $db->prepare("delete from topsis_penilaian where id_alternatif=?");
		$stmt->execute(array((int)$_GET['alt']));
	}
	?><script>location.href='perangkingan.php'</script><?php
} else if($page == 'form'){
	$alt = isset($_GET['alt']) ? (int)$_GET['alt'] : 0;
	$edit = $alt > 0;
	$err = ''; $done = false;
	$nilai = array();
	if($edit){
		$s = $db->prepare("select id_kriteria, nilai_penilaian from topsis_penilaian where id_alternatif=?");
		$s->execute(array($alt));
		foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r){ $nilai[$r['id_kriteria']] = $r['nilai_penilaian']; }
	}
	if($_SERVER['REQUEST_METHOD'] == 'POST'){
		$alt = (int)$_POST['alt'];
		$pilih = isset($_POST['altkri']) && is_array($_POST['altkri']) ? $_POST['altkri'] : array();
		foreach($kriteria as $k){ if(isset($pilih[$k['id_kriteria']])){ $nilai[$k['id_kriteria']] = $pilih[$k['id_kriteria']]; } }
		$lengkap = true;
		foreach($kriteria as $k){ if(!isset($pilih[$k['id_kriteria']]) || $pilih[$k['id_kriteria']] === ''){ $lengkap = false; } }
		if($alt <= 0){
			$err = 'Pilih karyawan terlebih dahulu.';
		} else if(!$lengkap){
			$err = 'Lengkapi penilaian untuk semua kriteria.';
		} else {
			$cek = $db->prepare("select count(*) from topsis_penilaian where id_alternatif=? and id_kriteria=?");
			$upd = $db->prepare("update topsis_penilaian set nilai_penilaian=? where id_alternatif=? and id_kriteria=?");
			$ins = $db->prepare("insert into topsis_penilaian(id_alternatif,id_kriteria,nilai_penilaian) values(?,?,?)");
			foreach($kriteria as $k){
				$idk = $k['id_kriteria']; $v = $pilih[$idk];
				$cek->execute(array($alt, $idk));
				if($cek->fetchColumn() > 0){ $upd->execute(array($v, $alt, $idk)); } else { $ins->execute(array($alt, $idk, $v)); }
			}
			$done = true;
		}
	}
	spk_head('rank', $edit ? 'Edit Penilaian' : 'Tambah Penilaian', 'Pilih tingkat penilaian untuk setiap kriteria.', spk_btn('perangkingan.php', 'Kembali', 'back'));
	if($done){ ?><script>location.href='perangkingan.php'</script><?php }
	$karyawan = $db->query("select * from topsis_alternatif order by nama_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	$sub = $db->prepare("select * from topsis_sub_kriteria where id_kriteria=? order by nilai_sub_kriteria desc");
	?>
	<form method="post" class="fcard">
		<?php if($err != ''){ ?><div class="alert al-r"><?php echo h($err) ?></div><?php } ?>
		<div class="fld">
			<label for="alt">Nama karyawan</label>
			<?php if($edit){ foreach($karyawan as $a){ if($a['id_alternatif'] == $alt){ ?>
				<input type="text" value="<?php echo h($a['nama_alternatif']) ?>" disabled>
				<input type="hidden" name="alt" value="<?php echo $alt ?>">
			<?php } } } else { ?>
				<select id="alt" name="alt" required>
					<option value="" disabled <?php echo $alt ? '' : 'selected' ?>>Pilih karyawan</option>
					<?php foreach($karyawan as $a){ ?>
					<option value="<?php echo (int)$a['id_alternatif'] ?>" <?php echo $alt == $a['id_alternatif'] ? 'selected' : '' ?>><?php echo h($a['nama_alternatif']) ?></option>
					<?php } ?>
				</select>
				<small>Jika karyawan sudah pernah dinilai, nilainya akan diperbarui.</small>
			<?php } ?>
		</div>
		<?php foreach($kriteria as $k){ $idk = $k['id_kriteria']; $sub->execute(array($idk)); $listSub = $sub->fetchAll(PDO::FETCH_ASSOC); ?>
		<div class="crit">
			<h4><?php echo h($k['nama_kriteria']) ?></h4>
			<input type="hidden" name="kri[<?php echo (int)$idk ?>]" value="<?php echo (int)$idk ?>">
			<details class="dt" style="margin-bottom:10px">
				<summary>Lihat panduan penilaian / indikator</summary>
				<div class="tw"><table class="t">
					<thead><tr><th width="60">Skor</th><th width="130">Label</th><th>Indikator / keterangan penilaian</th></tr></thead>
					<tbody>
					<?php foreach($listSub as $s){ ?>
					<tr>
						<td class="c"><?php echo h($s['nilai_sub_kriteria'] + 0) ?></td>
						<td><?php echo h($s['nama_sub_kriteria']) ?></td>
						<td class="muted"><?php echo trim((string)$s['indikator']) != '' ? h($s['indikator']) : '<span style="font-style:italic">Belum ada indikator.</span>' ?></td>
					</tr>
					<?php } ?>
					</tbody>
				</table></div>
			</details>
			<div class="pills">
				<?php foreach($listSub as $s){
					$cek = isset($nilai[$idk]) && (float)$nilai[$idk] == (float)$s['nilai_sub_kriteria']; ?>
				<label class="pill"><input type="radio" name="altkri[<?php echo (int)$idk ?>]" value="<?php echo h($s['nilai_sub_kriteria']) ?>" <?php echo $cek ? 'checked' : '' ?> required><span><b><?php echo h($s['nilai_sub_kriteria']) ?></b><?php echo h($s['nama_sub_kriteria']) ?></span></label>
				<?php } ?>
			</div>
		</div>
		<?php } ?>
		<div class="fa">
			<button type="submit" name="<?php echo $edit ? 'update' : 'simpan' ?>" class="btn btn-p">Simpan Penilaian</button>
			<a href="perangkingan.php" class="btn">Batal</a>
		</div>
	</form>
<?php
} else {
	$N = array();
	foreach($db->query("select * from topsis_penilaian")->fetchAll(PDO::FETCH_ASSOC) as $r){
		$N[$r['id_alternatif']][$r['id_kriteria']] = $r['nilai_penilaian'];
	}
	$rows = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	spk_head('rank', 'Perangkingan', 'Nilai setiap karyawan pada masing-masing kriteria.',
		spk_btn('execute-rangking.php', 'Eksekusi Perangkingan', 'play', 'btn-d').spk_btn('?page=form', 'Tambah Penilaian', 'plus', 'btn-p'));
	?>
	<div class="tcard">
		<div class="tbar">
			<div class="search"><?php echo spk_ico($ICO['search']) ?><input type="search" placeholder="Cari karyawan..." data-filter="tbl"></div>
			<span class="cnt"><?php echo count($rows) ?> karyawan</span>
		</div>
		<div class="tw">
		<table class="t" id="tbl">
			<thead><tr>
				<th>Karyawan</th>
				<?php foreach($kriteria as $k){ ?><th class="c"><?php echo h($k['nama_kriteria']) ?></th><?php } ?>
				<th>Status</th><th class="r" width="110">Aksi</th>
			</tr></thead>
			<tbody>
			<?php if(count($rows) == 0){ ?><tr><td colspan="<?php echo count($kriteria) + 3 ?>" class="empty">Belum ada karyawan. Tambahkan dulu di menu Karyawan.</td></tr><?php } ?>
			<?php foreach($rows as $r){
				$ida = $r['id_alternatif']; $lengkap = count($kriteria) > 0;
				foreach($kriteria as $k){ if(!isset($N[$ida][$k['id_kriteria']])){ $lengkap = false; } } ?>
			<tr data-row>
				<td><span class="nm"><?php echo spk_av($r['nama_alternatif']) ?><?php echo h($r['nama_alternatif']) ?></span></td>
				<?php foreach($kriteria as $k){ ?>
				<td class="c"><?php if(isset($N[$ida][$k['id_kriteria']])){ $v = $N[$ida][$k['id_kriteria']]; ?><span class="sc <?php echo spk_heat($v) ?>"><?php echo h($v + 0) ?></span><?php } else { ?><span class="muted">-</span><?php } ?></td>
				<?php } ?>
				<td><span class="badge <?php echo $lengkap ? 'b-top' : 'b-mid' ?>"><?php echo $lengkap ? 'Lengkap' : 'Belum lengkap' ?></span></td>
				<td class="r"><span class="acts">
					<?php echo spk_icbtn('?page=form&alt='.(int)$ida, 'Edit penilaian', 'edit', 'btn-w'); ?>
					<?php echo spk_icbtn('?page=hapus&alt='.(int)$ida, 'Hapus penilaian', 'trash', 'btn-r', 'Hapus semua nilai karyawan ini?'); ?>
				</span></td>
			</tr>
			<?php } ?>
			</tbody>
		</table></div>
	</div>
<?php
}
include "footer.php";
?>
