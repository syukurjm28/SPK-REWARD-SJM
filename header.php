<?php
include "config.php";
include_once "auth_lib.php";
session_start();
if(!isset($_SESSION['username'])){
	header("Location: login.php");
	exit;
}
$spk_cur      = basename($_SERVER['PHP_SELF']);
$spk_admin    = ($_SESSION['hak_akses'] == 'Admin');
$spk_karyawan = ($_SESSION['hak_akses'] == 'Karyawan');
$spk_id_alt   = isset($_SESSION['id_alternatif']) ? (int)$_SESSION['id_alternatif'] : 0;
$spk_nama     = isset($_SESSION['nama']) ? $_SESSION['nama'] : $_SESSION['username'];
$spk_home     = $spk_karyawan ? 'profil-saya.php' : 'index.php';

// INOVASI: akun berhak-akses 'Karyawan' HANYA boleh membuka halamannya sendiri (profil-saya.php)
// dan mengubah password - dijaga daftar putih (whitelist) di server, bukan hanya disembunyikan
// dari menu, supaya tidak bisa melihat data penilaian karyawan lain lewat mengetik URL langsung.
$spk_karyawan_allowed = array('profil-saya.php', 'ubahpassword.php');
if($spk_karyawan && !in_array($spk_cur, $spk_karyawan_allowed)){
	header("Location: profil-saya.php");
	exit;
}

// Halaman yang hanya boleh dibuka Admin (dijaga di server, bukan hanya disembunyikan dari menu)
$spk_admin_only = array('kriteria.php','subkriteria.php','alternatif.php','perangkingan.php','execute-rangking.php','operator.php');
if(!$spk_admin && in_array($spk_cur, $spk_admin_only)){
	header("Location: " . $spk_home);
	exit;
}

function spk_ico($p){
	return '<svg class="i" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>';
}
function spk_link($file, $label, $ico){
	global $spk_cur;
	$on = ($spk_cur == $file) ? ' class="active"' : '';
	return '<a href="'.$file.'"'.$on.'>'.spk_ico($ico).$label.'</a>';
}
$ICO = array(
	'home'  => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
	'krit'  => '<path d="M4 6h8M18 6h2M4 12h2M12 12h8M4 18h10M20 18h0"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>',
	'sub'   => '<path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>',
	'user'  => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-5.5 6.5-5.5s6.5 2 6.5 5.5"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.8c2 .7 3.5 2.3 3.5 5.2"/>',
	'rank'  => '<path d="M3 20h18M4 20v-9h5v9M9.5 20V4h5v16M15 20v-6h5v6"/>',
	'print' => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
	'op'    => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6l8-3z"/>',
	'key'   => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3"/>',
	'out'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>',
	'plus'  => '<path d="M12 5v14M5 12h14"/>',
	'edit'  => '<path d="M4 20h4L19 9l-4-4L4 16v4z"/><path d="M13.5 6.5l4 4"/>',
	'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/>',
	'back'  => '<path d="M15 6l-6 6 6 6"/>',
	'search'=> '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4-4"/>',
	'play'  => '<path d="M7 4l13 8-13 8V4z"/>',
	'ai'    => '<path d="M12 2v4M12 18v4M4.2 4.2l2.8 2.8M17 17l2.8 2.8M2 12h4M18 12h4M4.2 19.8 7 17M17 7l2.8-2.8"/><circle cx="12" cy="12" r="3.5"/>',
	'lab'   => '<path d="M9 2v6.5L4.5 17a2 2 0 0 0 1.8 3h11.4a2 2 0 0 0 1.8-3L15 8.5V2"/><path d="M7 2h10"/><path d="M8.5 13h7"/>'
);

function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// Potong teks maksimal $len karakter dengan aman untuk UTF-8 dan tanpa ekstensi mbstring;
// elipsis hanya ditambahkan bila teks memang terpotong. (substr() biasa bisa memotong di
// tengah karakter multibyte -> h() lalu mengembalikan string kosong.)
function spk_potong($s, $len = 130){
	$s = trim((string)$s);
	if(preg_match('/^.{0,'.(int)$len.'}/us', $s, $m) && strlen($m[0]) < strlen($s)){
		return rtrim($m[0]).'…';
	}
	return $s;
}
function spk_av($n){
	$h = crc32($n) % 360;
	preg_match('/./u', $n, $m);
	$c = isset($m[0]) ? $m[0] : '?';
	// strtoupper biasa saja agar tidak bergantung pada ekstensi mbstring (tidak selalu aktif di semua hosting)
	$c = (strlen($c) === 1) ? strtoupper($c) : $c;
	return '<span class="av" style="background:hsl('.$h.',45%,90%);color:hsl('.$h.',45%,28%)">'.h($c).'</span>';
}
function spk_head($ico, $title, $sub = '', $act = ''){
	global $ICO;
	echo '<div class="ph"><div class="pt"><span class="pi">'.spk_ico($ICO[$ico]).'</span><div><h1>'.h($title).'</h1>'
		.($sub != '' ? '<p>'.h($sub).'</p>' : '').'</div></div>'.($act != '' ? '<div class="act">'.$act.'</div>' : '').'</div>';
}
function spk_btn($href, $label, $ico, $cls = ''){
	global $ICO;
	return '<a href="'.$href.'" class="btn '.$cls.'">'.spk_ico($ICO[$ico]).$label.'</a>';
}
function spk_icbtn($href, $title, $ico, $cls, $confirm = ''){
	global $ICO;
	$c = $confirm != '' ? ' onclick="return confirm(\''.$confirm.'\')"' : '';
	return '<a href="'.$href.'" class="btn btn-s btn-i '.$cls.'" title="'.$title.'" aria-label="'.$title.'"'.$c.'>'.spk_ico($ICO[$ico]).'</a>';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="utf-8"/>
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>SPK TOPSIS | Sukses Mandiri</title>
	<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
	<link href="css/modern.css" rel="stylesheet">
</head>
<body>
	<div class="topbar">
		<button type="button" id="navBtn" aria-label="Buka menu"><svg viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button>
		<b>SPK Sukses Mandiri</b>
	</div>
	<div class="scrim" id="scrim"></div>

	<aside class="side">
		<a class="brand" href="<?php echo $spk_home ?>">
			<span class="logo"><svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V10l5 3V10l5 3V6h4v15"/></svg></span>
			<span><b>Sukses Mandiri</b><small>SPK Reward Bonus-TOPSIS</small></span>
		</a>
		<nav>
			<?php if($spk_karyawan){ ?>
			<?php echo spk_link('profil-saya.php', 'Hasil Saya', $ICO['home']); ?>
			<a target="_blank" href="panduan.php"><?php echo spk_ico($ICO['print']); ?>Panduan Penilaian</a>
			<?php } else { ?>
			<?php echo spk_link('index.php', 'Beranda', $ICO['home']); ?>
			<?php if($spk_admin){ ?>
			<div class="grp">Data penilaian</div>
			<?php echo spk_link('kriteria.php', 'Data Kriteria', $ICO['krit']); ?>
			<?php echo spk_link('subkriteria.php', 'Sub Kriteria', $ICO['sub']); ?>
			<?php echo spk_link('alternatif.php', 'Karyawan', $ICO['user']); ?>
			<?php echo spk_link('perangkingan.php', 'Perangkingan', $ICO['rank']); ?>
			<?php } ?>
			<div class="grp">Analisis</div>
			<?php echo spk_link('perbandingan.php', 'Perbandingan Metode', $ICO['rank']); ?>
			<?php echo spk_link('hibrida.php', 'Analisis Hibrida', $ICO['lab']); ?>
			<?php echo spk_link('sensitivitas.php', 'Analisis Sensitivitas', $ICO['rank']); ?>
			<?php echo spk_link('pembobotan.php', 'Pembobotan Kriteria', $ICO['ai']); ?>
			<?php echo spk_link('simulasi.php', 'Simulasi What-If', $ICO['play']); ?>
			<?php echo spk_link('audit-keadilan.php', 'Audit Keadilan', $ICO['user']); ?>
			<?php echo spk_link('fair-topsis.php', 'Fair-TOPSIS', $ICO['user']); ?>
			<?php echo spk_link('benchmark-fair.php', 'Benchmark Fair', $ICO['rank']); ?>
			<?php echo spk_link('analisis-ai.php', 'Analisis AI', $ICO['ai']); ?>
			<div class="grp">Laporan</div>
			<a target="_blank" href="panduan.php"><?php echo spk_ico($ICO['print']); ?>Panduan Penilaian</a>
			<details>
				<summary><?php echo spk_ico($ICO['print']); ?>Laporan SPK<svg class="chev i" viewBox="0 0 24 24"><path d="m9 6 6 6-6 6"/></svg></summary>
				<a target="_blank" href="laporan.php?kategori=gabungan">Laporan Gabungan</a>
				<a target="_blank" href="laporan.php?kategori=sangatlayak">Sangat Layak</a>
				<a target="_blank" href="laporan.php?kategori=layak">Layak</a>
				<a target="_blank" href="laporan.php?kategori=dipertimbangkan">Dipertimbangkan</a>
				<a target="_blank" href="laporan.php?kategori=tidaklayak">Tidak Layak</a>
				<a target="_blank" href="laporan.php?kategori=hibrida">Konsensus Hibrida</a>
			</details>
			<?php } ?>
		</nav>
		<div class="me">
			<div class="who">
				<span class="av"><?php echo htmlspecialchars(strtoupper(substr($spk_nama, 0, 1))); ?></span>
				<span><b><?php echo htmlspecialchars($spk_nama); ?></b><small><?php echo htmlspecialchars($_SESSION['hak_akses']); ?></small></span>
			</div>
			<nav>
				<?php if($spk_admin){ echo spk_link('operator.php', 'Operator', $ICO['op']); } ?>
				<?php echo spk_link('ubahpassword.php', 'Ubah Password', $ICO['key']); ?>
				<?php echo spk_link('logout.php', 'Keluar', $ICO['out']); ?>
			</nav>
		</div>
	</aside>

	<main class="main">
		<div class="content">
