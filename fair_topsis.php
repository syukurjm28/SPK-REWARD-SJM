<?php
// =====================================================================
// INOVASI: FAIR-TOPSIS - audit keadilan yang berlanjut menjadi MITIGASI.
//
// Masalah: audit-keadilan.php hanya MENDETEKSI bias. Modul ini menutup
// lingkarannya: bobot kriteria disesuaikan secara terkendali supaya hasil
// TOPSIS tidak lagi berkorelasi dengan atribut yang bukan kriteria resmi
// (jenis kelamin, shift, masa kerja), TANPA membuang kriteria dan dengan
// batas pergeseran bobot yang eksplisit.
//
// Dua mekanisme mitigasi (keduanya hanya mengubah BOBOT, tidak pernah
// mengubah skor mentah karyawan dan tidak memakai atribut sensitif sebagai
// input perhitungan nilai preferensi V):
//   A. Proxy-penalty : bobot kriteria j diturunkan sebanding dengan kekuatan
//      asosiasinya dengan atribut sensitif (uji proxy):
//          w_j  ~  w0_j * exp(-eta * s_j)
//   B. Optimasi dua tujuan : cari bobot w yang meminimalkan
//          J(w) = lambda * (1 - rho(w, w0)) + (1 - lambda) * Bias(w)
//      dengan rho = korelasi peringkat Spearman terhadap peringkat asli
//      (fidelitas) dan Bias = ukuran bias hasil (lihat ftBias).
//      Menjalankan beberapa lambda menghasilkan KURVA PARETO keadilan vs fidelitas.
//   Keduanya dibatasi: w_j tetap dalam [w0_j(1-delta), w0_j(1+delta)].
//
// Semua fungsi di file ini MURNI (tidak menyentuh database) kecuali
// ftAmbilAtributDb() dan ftSimpanBobotAdil() dkk di bagian paling bawah.
// Reproducible: semua keacakan memakai FtRng ber-seed (bukan mt_rand).
// =====================================================================

include_once __DIR__ . "/entropy.php";

// ---------------------------------------------------------------------
// 1. Generator bilangan acak ber-seed (xorshift128) - hasil identik di semua
//    mesin 64-bit sehingga eksperimen bisa direplikasi oleh pihak lain.
// ---------------------------------------------------------------------
class FtRng {
	private $x; private $y; private $z; private $w;
	private $cache = null;

	function __construct($seed){
		$s = ((int)$seed) & 0xFFFFFFFF;
		$st = array();
		for($i = 0; $i < 4; $i++){
			$s = ($s * 1664525 + 1013904223) & 0xFFFFFFFF;
			$st[] = $s ? $s : 123456789;
		}
		list($this->x, $this->y, $this->z, $this->w) = $st;
		for($i = 0; $i < 12; $i++){ $this->nextInt(); } // pemanasan
	}
	function nextInt(){
		$t = $this->x ^ (($this->x << 11) & 0xFFFFFFFF);
		$this->x = $this->y; $this->y = $this->z; $this->z = $this->w;
		$this->w = ($this->w ^ ($this->w >> 19)) ^ ($t ^ ($t >> 8));
		$this->w &= 0xFFFFFFFF;
		return $this->w;
	}
	// seragam di (0,1)
	function uniform(){ return ($this->nextInt() + 0.5) / 4294967296.0; }
	// bilangan bulat di [0, n-1]
	function intBelow($n){ return (int)floor($this->uniform() * $n); }
	// normal baku (Box-Muller)
	function normal(){
		if($this->cache !== null){ $z = $this->cache; $this->cache = null; return $z; }
		$u1 = $this->uniform(); $u2 = $this->uniform();
		$r = sqrt(-2.0 * log($u1));
		$this->cache = $r * sin(2 * M_PI * $u2);
		return $r * cos(2 * M_PI * $u2);
	}
	function acak(&$arr){ // Fisher-Yates in-place
		for($i = count($arr) - 1; $i > 0; $i--){
			$j = $this->intBelow($i + 1);
			$t = $arr[$i]; $arr[$i] = $arr[$j]; $arr[$j] = $t;
		}
	}
}

// ---------------------------------------------------------------------
// 2. Utilitas statistik dasar (menangani nilai kembar / ties)
// ---------------------------------------------------------------------
function ftNormalisasi($w){
	$m = count($w); $s = array_sum($w);
	if($s <= 0){ return array_fill(0, $m, 1.0 / max(1, $m)); }
	$o = array();
	foreach($w as $j => $x){ $o[$j] = $x / $s; }
	return $o;
}

// Peringkat rata-rata menaik (nilai terkecil = 1; nilai kembar dirata-rata).
function ftAvgRanks($v){
	$n = count($v);
	$s = $v; asort($s, SORT_NUMERIC);
	$keys = array_keys($s);
	$rank = array();
	$i = 0;
	while($i < $n){
		$j = $i;
		while($j + 1 < $n && abs($s[$keys[$j + 1]] - $s[$keys[$i]]) <= 1e-12){ $j++; }
		$avg = ($i + $j) / 2 + 1;
		for($k = $i; $k <= $j; $k++){ $rank[$keys[$k]] = $avg; }
		$i = $j + 1;
	}
	ksort($rank); // kembalikan ke urutan kunci asli (penting untuk korelasi berpasangan)
	return $rank;
}

function ftPearson($xs, $ys){
	$xs = array_values($xs); $ys = array_values($ys);
	$n = count($xs);
	if($n < 3 || $n != count($ys)){ return null; }
	$mx = array_sum($xs) / $n; $my = array_sum($ys) / $n;
	$sxy = 0; $sxx = 0; $syy = 0;
	for($i = 0; $i < $n; $i++){
		$dx = $xs[$i] - $mx; $dy = $ys[$i] - $my;
		$sxy += $dx * $dy; $sxx += $dx * $dx; $syy += $dy * $dy;
	}
	if($sxx <= 1e-18 || $syy <= 1e-18){ return null; }
	return $sxy / sqrt($sxx * $syy);
}

// Korelasi Spearman = Pearson pada peringkat rata-rata (benar untuk data kembar).
function ftSpearman($xs, $ys){
	return ftPearson(ftAvgRanks($xs), ftAvgRanks($ys));
}

// ---------------------------------------------------------------------
// 3. TOPSIS cepat. Normalisasi vektor tidak bergantung bobot, jadi jarak
//    ke solusi ideal untuk bobot w cukup:  D+^2 = sum_j w_j^2 (rmax_j - r_ij)^2
//    (setara persis dengan hitungTopsisData() di topsis.php - diuji di
//    tools/test-fair-topsis.php). Semua kriteria bersifat benefit.
// ---------------------------------------------------------------------
function ftSiapkan($X){
	$X = array_values($X);
	$n = count($X);
	$m = $n > 0 ? count($X[0]) : 0;
	$div = array();
	for($j = 0; $j < $m; $j++){
		$s = 0;
		for($i = 0; $i < $n; $i++){ $s += $X[$i][$j] * $X[$i][$j]; }
		$div[$j] = $s > 0 ? sqrt($s) : 1;
	}
	$R = array(); $rmax = array(); $rmin = array();
	for($j = 0; $j < $m; $j++){ $rmax[$j] = -INF; $rmin[$j] = INF; }
	for($i = 0; $i < $n; $i++){
		for($j = 0; $j < $m; $j++){
			$r = $X[$i][$j] / $div[$j];
			$R[$i][$j] = $r;
			if($r > $rmax[$j]){ $rmax[$j] = $r; }
			if($r < $rmin[$j]){ $rmin[$j] = $r; }
		}
	}
	$dp2 = array(); $dm2 = array();
	for($i = 0; $i < $n; $i++){
		for($j = 0; $j < $m; $j++){
			$dp2[$i][$j] = ($rmax[$j] - $R[$i][$j]) * ($rmax[$j] - $R[$i][$j]);
			$dm2[$i][$j] = ($R[$i][$j] - $rmin[$j]) * ($R[$i][$j] - $rmin[$j]);
		}
	}
	return array('n' => $n, 'm' => $m, 'dp2' => $dp2, 'dm2' => $dm2);
}

// Nilai preferensi V untuk bobot $w (dinormalkan otomatis). Mengembalikan array [i => V].
function ftSkorV($P, $w){
	$w = ftNormalisasi($w);
	$n = $P['n']; $m = $P['m'];
	$w2 = array();
	for($j = 0; $j < $m; $j++){ $w2[$j] = $w[$j] * $w[$j]; }
	$v = array();
	for($i = 0; $i < $n; $i++){
		$sp = 0; $sm = 0;
		$a = $P['dp2'][$i]; $b = $P['dm2'][$i];
		for($j = 0; $j < $m; $j++){ $sp += $w2[$j] * $a[$j]; $sm += $w2[$j] * $b[$j]; }
		$dp = sqrt($sp); $dm = sqrt($sm);
		$v[$i] = ($dp + $dm) > 0 ? $dm / ($dp + $dm) : 0;
	}
	return $v;
}

// ---------------------------------------------------------------------
// 4. Atribut sensitif & ukuran bias
//    Ukuran bias = rata-rata kuadrat (RMS) dari "komponen" tiap atribut:
//      - kategorikal : selisih rata-rata PERINGKAT PERSENTIL antar kelompok
//                      (max - min), rentang 0..1, bebas skala V.
//      - kontinu     : |korelasi Spearman| antara V dan atribut, rentang 0..1.
//    Ukuran berbasis peringkat dipilih agar mulus untuk optimasi dan tidak
//    bergantung ambang kategori (Layak/Sangat Layak) yang diskret.
// ---------------------------------------------------------------------
function ftAtributKat($label, $g){
	$grup = array();
	foreach($g as $i => $lab){
		if($lab === null || $lab === ''){ continue; }
		$grup[$lab][] = $i;
	}
	if(count($grup) < 2){ return null; }
	return array('tipe' => 'kat', 'label' => $label, 'grup' => $grup, 'g' => $g);
}

function ftAtributKont($label, $x){
	$idx = array(); $vals = array();
	foreach($x as $i => $val){
		if($val === null || $val === ''){ continue; }
		$idx[] = $i; $vals[] = (float)$val;
	}
	if(count($vals) < 3){ return null; }
	$mn = min($vals); $mx = max($vals);
	if($mx - $mn <= 1e-12){ return null; }
	return array('tipe' => 'kont', 'label' => $label, 'idx' => $idx, 'x' => $vals, 'xr' => ftAvgRanks($vals));
}

// $ar = peringkat rata-rata V (semua alternatif), $v = nilai V.
function ftKomponenBias($attr, $ar, $v){
	$n = count($ar);
	if($attr['tipe'] == 'kat'){
		if($n < 2){ return 0; }
		$mn = INF; $mx = -INF;
		foreach($attr['grup'] as $lab => $idxs){
			$s = 0;
			foreach($idxs as $i){ $s += ($ar[$i] - 1) / ($n - 1); }
			$mean = $s / count($idxs);
			if($mean > $mx){ $mx = $mean; }
			if($mean < $mn){ $mn = $mean; }
		}
		return $mx - $mn;
	}
	$vs = array();
	foreach($attr['idx'] as $i){ $vs[] = $v[$i]; }
	$r = ftPearson(ftAvgRanks($vs), $attr['xr']);
	return $r === null ? 0 : abs($r);
}

function ftBias($v, $attrs){
	$ar = ftAvgRanks($v);
	$komp = array(); $ss = 0;
	foreach($attrs as $a){
		$c = ftKomponenBias($a, $ar, $v);
		$komp[$a['label']] = $c;
		$ss += $c * $c;
	}
	$total = count($attrs) > 0 ? sqrt($ss / count($attrs)) : 0;
	return array('total' => $total, 'komp' => $komp);
}

// ---------------------------------------------------------------------
// 5. Proyeksi bobot ke himpunan layak: sum = 1 dan batas relatif terhadap w0.
// ---------------------------------------------------------------------
function ftProyeksi($w, $w0, $delta){
	$m = count($w0);
	$lo = array(); $hi = array();
	for($j = 0; $j < $m; $j++){
		$lo[$j] = max(1e-6, $w0[$j] * (1 - $delta));
		$hi[$j] = $w0[$j] * (1 + $delta);
	}
	for($it = 0; $it < 80; $it++){
		for($j = 0; $j < $m; $j++){ $w[$j] = min($hi[$j], max($lo[$j], $w[$j])); }
		$diff = 1 - array_sum($w);
		if(abs($diff) < 1e-13){ break; }
		$free = array();
		for($j = 0; $j < $m; $j++){
			if(($diff > 0 && $w[$j] < $hi[$j] - 1e-15) || ($diff < 0 && $w[$j] > $lo[$j] + 1e-15)){ $free[] = $j; }
		}
		if(count($free) == 0){ break; }
		foreach($free as $j){ $w[$j] += $diff / count($free); }
	}
	$s = array_sum($w);
	if(abs($s - 1) > 1e-9){ $w = ftNormalisasi($w); }
	return $w;
}

// ---------------------------------------------------------------------
// 6. Fungsi tujuan & optimasi bobot (derivative-free, ber-seed)
// ---------------------------------------------------------------------
function ftBuatKonteks($P, $wBase, $attrs, $lambda){
	$vBase = ftSkorV($P, $wBase);
	return array('rbase' => ftAvgRanks($vBase), 'vbase' => $vBase, 'attrs' => $attrs, 'lambda' => $lambda);
}

function ftEvalBobot($P, $w, $ctx){
	$v = ftSkorV($P, $w);
	$ar = ftAvgRanks($v);
	$rho = ftPearson($ar, $ctx['rbase']);
	if($rho === null){ $rho = 1; }
	$ss = 0;
	foreach($ctx['attrs'] as $a){ $c = ftKomponenBias($a, $ar, $v); $ss += $c * $c; }
	$bias = count($ctx['attrs']) > 0 ? sqrt($ss / count($ctx['attrs'])) : 0;
	$J = $ctx['lambda'] * (1 - $rho) + (1 - $ctx['lambda']) * $bias;
	return array('J' => $J, 'rho' => $rho, 'bias' => $bias, 'v' => $v);
}

// Cari bobot terbaik: pencarian acak terpusat + penyempurnaan pola (coordinate search).
function ftCari($P, $w0, $ctx, $delta, $seed, $budget = 400, $refine = 300){
	$m = $P['m'];
	$rng = new FtRng($seed);
	$best = $w0;
	$e = ftEvalBobot($P, $best, $ctx);
	$bestJ = $e['J'];
	$sig = array(0.12, 0.3, 0.6);
	for($t = 0; $t < $budget; $t++){
		$base = ($t % 2 == 0) ? $w0 : $best;
		$s = $sig[$t % 3];
		$c = array();
		for($j = 0; $j < $m; $j++){ $c[$j] = $base[$j] * exp($s * $rng->normal()); }
		$c = ftProyeksi(ftNormalisasi($c), $w0, $delta);
		$e = ftEvalBobot($P, $c, $ctx);
		if($e['J'] < $bestJ - 1e-12){ $bestJ = $e['J']; $best = $c; }
	}
	$step = 0.04; $evals = 0;
	while($step > 5e-4 && $evals < $refine){
		$improved = false;
		for($j = 0; $j < $m; $j++){
			foreach(array(1, -1) as $dir){
				$c = $best; $c[$j] += $dir * $step;
				$c = ftProyeksi($c, $w0, $delta);
				$e = ftEvalBobot($P, $c, $ctx); $evals++;
				if($e['J'] < $bestJ - 1e-12){ $bestJ = $e['J']; $best = $c; $improved = true; }
			}
		}
		if(!$improved){ $step /= 2; }
	}
	return array('w' => $best, 'J' => $bestJ);
}

// Metode B untuk satu nilai lambda.
function ftFairOptimasi($P, $w0, $attrs, $lambda, $delta, $seed, $budget = 400){
	$w0 = ftNormalisasi($w0);
	$ctx = ftBuatKonteks($P, $w0, $attrs, $lambda);
	$r = ftCari($P, $w0, $ctx, $delta, $seed, $budget);
	return $r['w'];
}

// Kurva Pareto: jalankan beberapa lambda, tandai solusi yang tidak didominasi.
function ftPareto($P, $w0, $attrs, $delta, $seed, $budget = 250, $lambdas = null){
	if($lambdas === null){ $lambdas = array(1.0, 0.8, 0.6, 0.5, 0.4, 0.3, 0.2, 0.1, 0.0); }
	$w0 = ftNormalisasi($w0);
	$sol = array();
	foreach($lambdas as $idx => $lam){
		$ctx = ftBuatKonteks($P, $w0, $attrs, $lam);
		$r = ftCari($P, $w0, $ctx, $delta, $seed + $idx, $budget);
		$e = ftEvalBobot($P, $r['w'], $ctx);
		$b = ftBias($e['v'], $attrs);
		$sol[] = array('lambda' => $lam, 'w' => $r['w'], 'rho' => $e['rho'], 'bias' => $e['bias'], 'komp' => $b['komp'], 'v' => $e['v']);
	}
	foreach($sol as $i => $a){
		$sol[$i]['dominasi'] = false;
		foreach($sol as $k => $b){
			if($k == $i){ continue; }
			if($b['rho'] >= $a['rho'] - 1e-12 && $b['bias'] <= $a['bias'] + 1e-12
				&& ($b['rho'] > $a['rho'] + 1e-12 || $b['bias'] < $a['bias'] - 1e-12)){ $sol[$i]['dominasi'] = true; break; }
		}
	}
	return $sol;
}

// ---------------------------------------------------------------------
// 7. Metode A: Proxy-penalty
// ---------------------------------------------------------------------
// Kekuatan asosiasi tiap kriteria (kolom X) dengan tiap atribut sensitif.
// Kategorikal: selisih rata-rata peringkat persentil kolom antar kelompok.
// Kontinu: |Spearman|. Hasil [label atribut => [j => kekuatan]] dan s_j = max antar atribut.
function ftProxyKekuatan($X, $attrs){
	$X = array_values($X);
	$n = count($X); $m = $n > 0 ? count($X[0]) : 0;
	$assoc = array(); $s = array_fill(0, $m, 0.0);
	for($j = 0; $j < $m; $j++){
		$col = array();
		for($i = 0; $i < $n; $i++){ $col[$i] = (float)$X[$i][$j]; }
		$ar = ftAvgRanks($col);
		foreach($attrs as $a){
			$c = ftKomponenBias($a, $ar, $col);
			$assoc[$a['label']][$j] = $c;
			if($c > $s[$j]){ $s[$j] = $c; }
		}
	}
	return array('assoc' => $assoc, 's' => $s);
}

function ftFairProxy($w0, $s, $eta, $delta){
	$w0 = ftNormalisasi($w0);
	$w = array();
	foreach($w0 as $j => $x){ $w[$j] = $x * exp(-$eta * $s[$j]); }
	return ftProyeksi(ftNormalisasi($w), $w0, $delta);
}

// ---------------------------------------------------------------------
// 8. Seleksi (top-k / ambang) & laju per kelompok; Disparate Impact
// ---------------------------------------------------------------------
// Seleksi top-k dengan penanganan nilai kembar yang adil (pecahan), sehingga hasil
// tidak bergantung urutan data. Mengembalikan [i => bagian terpilih 0..1].
function ftSeleksiTopK($v, $k){
	$n = count($v);
	$k = max(0, min($n, (int)$k));
	$sel = array_fill_keys(array_keys($v), 0.0);
	if($k == 0){ return $sel; }
	$vals = array_values($v); rsort($vals, SORT_NUMERIC);
	$t = $vals[$k - 1];
	$strict = 0; $ties = array();
	foreach($v as $i => $x){
		if($x > $t + 1e-12){ $sel[$i] = 1.0; $strict++; }
		else if(abs($x - $t) <= 1e-12){ $ties[] = $i; }
	}
	$sisa = $k - $strict;
	if(count($ties) > 0){ foreach($ties as $i){ $sel[$i] = $sisa / count($ties); } }
	return $sel;
}

function ftSeleksiAmbang($v, $thr){
	$sel = array();
	foreach($v as $i => $x){ $sel[$i] = ($x >= $thr - 1e-12) ? 1.0 : 0.0; }
	return $sel;
}

function ftLajuGrup($sel, $g){
	$o = array();
	foreach($g as $i => $lab){
		if($lab === null || $lab === ''){ continue; }
		if(!isset($o[$lab])){ $o[$lab] = array('n' => 0, 'sel' => 0.0); }
		$o[$lab]['n']++; $o[$lab]['sel'] += $sel[$i];
	}
	foreach($o as $lab => $d){ $o[$lab]['rate'] = $d['n'] > 0 ? $d['sel'] / $d['n'] : 0; }
	return $o;
}

function ftDI($laju){
	if(count($laju) < 2){ return null; }
	$r = array();
	foreach($laju as $d){ $r[] = $d['rate']; }
	$mx = max($r);
	return $mx > 0 ? min($r) / $mx : null;
}

// ---------------------------------------------------------------------
// 9. Uji permutasi bias (menjawab kelemahan aturan 4/5 pada sampel kecil):
//    seberapa sering bias sebesar yang teramati muncul jika label atribut
//    diacak murni? V dibuat tetap; yang diacak hanya label/atribut.
// ---------------------------------------------------------------------
function ftUjiPermutasi($v, $attrs, $nperm = 2000, $seed = 12345){
	$n = count($v);
	$ar = ftAvgRanks($v);
	$rng = new FtRng($seed);
	$obsK = array(); $obsSS = 0;
	foreach($attrs as $a){
		$c = ftKomponenBias($a, $ar, $v);
		$obsK[$a['label']] = $c; $obsSS += $c * $c;
	}
	$obsTot = count($attrs) > 0 ? sqrt($obsSS / count($attrs)) : 0;
	if(count($attrs) == 0){ return array('obs' => 0, 'p_total' => null, 'p' => array(), 'komp' => array()); }

	$ge = array(); foreach($attrs as $a){ $ge[$a['label']] = 0; }
	$geTot = 0;
	$pr = array();
	foreach($ar as $i => $r){ $pr[$i] = $n > 1 ? ($r - 1) / ($n - 1) : 0.5; }

	// persiapan per atribut agar putaran permutasi ringan
	$prep = array();
	foreach($attrs as $a){
		if($a['tipe'] == 'kat'){
			$idx = array(); $lab = array();
			foreach($a['g'] as $i => $l){ if($l !== null && $l !== ''){ $idx[] = $i; $lab[] = $l; } }
			$prep[$a['label']] = array('tipe' => 'kat', 'idx' => $idx, 'lab' => $lab);
		} else {
			$vs = array(); foreach($a['idx'] as $i){ $vs[] = $v[$i]; }
			$prep[$a['label']] = array('tipe' => 'kont', 'vr' => ftAvgRanks($vs), 'xr' => $a['xr']);
		}
	}
	for($p = 0; $p < $nperm; $p++){
		$ss = 0;
		foreach($attrs as $a){
			$q = $prep[$a['label']];
			if($q['tipe'] == 'kat'){
				$lab = $q['lab']; $rng->acak($lab);
				$sum = array(); $cnt = array();
				foreach($q['idx'] as $k => $i){
					$l = $lab[$k];
					if(!isset($sum[$l])){ $sum[$l] = 0; $cnt[$l] = 0; }
					$sum[$l] += $pr[$i]; $cnt[$l]++;
				}
				$mn = INF; $mx = -INF;
				foreach($sum as $l => $s){ $mean = $s / $cnt[$l]; if($mean > $mx){ $mx = $mean; } if($mean < $mn){ $mn = $mean; } }
				$c = $mx - $mn;
			} else {
				$xr = $q['xr']; $rng->acak($xr);
				$r = ftPearson($q['vr'], $xr);
				$c = $r === null ? 0 : abs($r);
			}
			if($c >= $obsK[$a['label']] - 1e-12){ $ge[$a['label']]++; }
			$ss += $c * $c;
		}
		if(sqrt($ss / count($attrs)) >= $obsTot - 1e-12){ $geTot++; }
	}
	$pv = array();
	foreach($ge as $lab => $cnt){ $pv[$lab] = ($cnt + 1) / ($nperm + 1); }
	return array('obs' => $obsTot, 'komp' => $obsK, 'p_total' => ($geTot + 1) / ($nperm + 1), 'p' => $pv);
}

// ---------------------------------------------------------------------
// 10. GENERATOR SIMULASI dengan GROUND TRUTH
//     Karena data riil sulit didapat dan SPK biasanya hanya membandingkan
//     metode satu sama lain (konsistensi, bukan validitas), kita bangkitkan
//     data yang KINERJA SEBENARNYA (theta) diketahui, lalu menyuntikkan bias
//     terkendali ke dalam pengukuran. Dengan begitu bisa diukur:
//       - metode mana yang memulihkan peringkat kinerja sebenarnya (akurasi)
//       - apakah kelompok tertentu dirugikan padahal kinerja sebenarnya setara
//     Mekanisme (semua dalam satuan SD):
//       theta_i  = N(0,1) - gap*g_i + gamma*tz_i       (kinerja sebenarnya)
//       z_ij     = a_j*theta_i + s_j*eps - beta*g_i*[j in Bg] + tau*tz_i*[j in Bt]
//       skor_ij  = ordinal 1..5 dari z_ij (meniru rubrik penilaian)
//     g=1 kelompok yang dirugikan; tz = skor senioritas (masa kerja baku);
//     'shift' = atribut kontrol yang TIDAK berhubungan dengan apa pun
//     (untuk memastikan mitigasi tidak mengganggu atribut yang memang netral).
// ---------------------------------------------------------------------
function ftSimDefault(){
	return array(
		'n' => 60, 'm' => 5,
		'w0' => array(0.25, 0.25, 0.20, 0.15, 0.15),   // sama dengan bobot contoh di database
		'a' => array(0.80, 0.90, 0.85, 0.70, 0.75),    // seberapa kuat kriteria mencerminkan kinerja sebenarnya
		'noise' => 1.0,       // pengali derau pengukuran
		'p_g1' => 0.40,       // proporsi kelompok yang dirugikan
		'beta' => 0.0,        // bias pengukuran terhadap g=1 (SD)
		'Bg' => array(0, 3),  // kriteria yang terkena bias kelompok (mis. Kehadiran, Kedisiplinan)
		'tau' => 0.0,         // bias halo senioritas (SD per SD masa kerja)
		'Bt' => array(3, 4),  // kriteria yang terkena halo senioritas
		'gap' => 0.0,         // selisih kinerja SEBENARNYA antar kelompok (perbedaan sah, bukan bias)
		'gamma' => 0.0,       // pengaruh sah masa kerja terhadap kinerja sebenarnya
		'tenure_gap' => 0.0,  // g=1 rata-rata lebih baru bekerja (SD)
		'q' => 0.30           // proporsi penerima reward (top-q)
	);
}

function ftSimBangkit($cfg, $seed){
	$c = array_merge(ftSimDefault(), $cfg);
	$rng = new FtRng($seed);
	$n = (int)$c['n']; $m = (int)$c['m'];
	$cut = array(-1.0, -0.35, 0.35, 1.0);
	$g = array(); $shift = array(); $tz = array(); $theta = array(); $X = array(); $ten = array();
	for($i = 0; $i < $n; $i++){
		$g[$i] = ($rng->uniform() < $c['p_g1']) ? 1 : 0;
		$shift[$i] = array('Pagi', 'Siang', 'Malam');
		$shift[$i] = $shift[$i][$rng->intBelow(3)];
		$tz[$i] = $rng->normal() - $c['tenure_gap'] * $g[$i];
		$ten[$i] = round(exp(1.0 + 0.6 * $tz[$i]), 1);
		$theta[$i] = $rng->normal() - $c['gap'] * $g[$i] + $c['gamma'] * $tz[$i];
		for($j = 0; $j < $m; $j++){
			$a = $c['a'][$j];
			$sd = $c['noise'] * sqrt(max(0.0, 1 - $a * $a));
			$z = $a * $theta[$i] + $sd * $rng->normal();
			if(in_array($j, $c['Bg'])){ $z -= $c['beta'] * $g[$i]; }
			if(in_array($j, $c['Bt'])){ $z += $c['tau'] * $tz[$i]; }
			$sk = 1;
			foreach($cut as $t){ if($z > $t){ $sk++; } }
			$X[$i][$j] = $sk;
		}
	}
	return array('X' => $X, 'theta' => $theta, 'g' => $g, 'shift' => $shift, 'tenure' => $ten, 'tz' => $tz, 'cfg' => $c);
}

// Atribut yang BOLEH diketahui metode adil pada data simulasi (bukan theta!).
function ftSimAtribut($sim){
	$g = array(); foreach($sim['g'] as $i => $x){ $g[$i] = $x == 1 ? 'G1' : 'G0'; }
	$out = array();
	$a = ftAtributKat('kelompok', $g); if($a){ $out[] = $a; }
	$a = ftAtributKat('shift', $sim['shift']); if($a){ $out[] = $a; }
	$a = ftAtributKont('masa_kerja', $sim['tenure']); if($a){ $out[] = $a; }
	return $out;
}

// Bobot hibrida Entropy + subjektif memakai fungsi asli entropy.php.
function ftBobotEntropiHibrida($X, $w0, $alpha = 0.5){
	$X = array_values($X);
	$n = count($X); $m = count($X[0]);
	$kriteria = array(); $alt = array(); $Xm = array();
	for($j = 0; $j < $m; $j++){ $kriteria[] = array('id_kriteria' => $j); }
	for($i = 0; $i < $n; $i++){
		$alt[] = array('id_alternatif' => $i);
		for($j = 0; $j < $m; $j++){ $Xm[$i][$j] = $X[$i][$j]; }
	}
	$ent = hitungBobotEntropiData($kriteria, $Xm, $alt);
	$w0 = ftNormalisasi($w0);
	$w = array();
	for($j = 0; $j < $m; $j++){ $w[$j] = $alpha * $w0[$j] + (1 - $alpha) * $ent[$j]; }
	return ftNormalisasi($w);
}

// Kode metode benchmark:
//  W0  : TOPSIS bobot subjektif          EQ  : bobot sama rata
//  ENT : Entropy hibrida (alpha=0.5)     FP  : Fair proxy-penalty dari W0
//  FO  : Fair optimasi dari W0           FOE : Fair optimasi dari ENT (alur proyek ini)
function ftBobotMetode($kode, $sim, $P, $attrs, $opt){
	$c = $sim['cfg'];
	$w0 = ftNormalisasi($c['w0']);
	$m = $c['m'];
	$delta = $opt['delta']; $lambda = $opt['lambda']; $eta = $opt['eta']; $seed = $opt['seed']; $budget = $opt['budget'];
	switch($kode){
		case 'W0': return $w0;
		case 'EQ': return array_fill(0, $m, 1.0 / $m);
		case 'ENT': return ftBobotEntropiHibrida($sim['X'], $w0, 0.5);
		case 'FP':
			$k = ftProxyKekuatan($sim['X'], $attrs);
			return ftFairProxy($w0, $k['s'], $eta, $delta);
		case 'FO': return ftFairOptimasi($P, $w0, $attrs, $lambda, $delta, $seed, $budget);
		case 'FOE':
			$we = ftBobotEntropiHibrida($sim['X'], $w0, 0.5);
			return ftFairOptimasi($P, $we, $attrs, $lambda, $delta, $seed, $budget);
	}
	return $w0;
}

function ftMetrikSim($v, $sim){
	$n = count($v);
	$q = $sim['cfg']['q'];
	$k = max(1, (int)round($q * $n));
	$theta = $sim['theta'];
	$sel = ftSeleksiTopK($v, $k);
	$truth = ftSeleksiTopK($theta, $k);
	$prec = 0;
	foreach($sel as $i => $s){ $prec += $s * $truth[$i]; }
	$prec /= $k;

	$g = array(); foreach($sim['g'] as $i => $x){ $g[$i] = $x == 1 ? 'G1' : 'G0'; }
	$laju = ftLajuGrup($sel, $g);
	$di = ftDI($laju);

	// Equal opportunity: peluang terpilih di antara yang BENAR-BENAR top-k, per kelompok
	$tp = array('G0' => 0.0, 'G1' => 0.0); $tn = array('G0' => 0.0, 'G1' => 0.0);
	foreach($truth as $i => $t){ $tn[$g[$i]] += $t; $tp[$g[$i]] += $t * $sel[$i]; }
	$eo = null;
	if($tn['G0'] > 0 && $tn['G1'] > 0){ $eo = abs($tp['G0'] / $tn['G0'] - $tp['G1'] / $tn['G1']); }

	$ar = ftAvgRanks($v);
	$attrG = ftAtributKat('kelompok', $g);
	$attrS = ftAtributKat('shift', $sim['shift']);
	$gapG = $attrG ? ftKomponenBias($attrG, $ar, $v) : null;
	$gapS = $attrS ? ftKomponenBias($attrS, $ar, $v) : null;
	$rt = ftSpearman($v, $sim['tz']);

	return array(
		'rho_truth' => ftSpearman($v, $theta),
		'prec_topk' => $prec,
		'di_topk' => $di,
		'eo_gap' => $eo,
		'gap_kelompok' => $gapG,
		'gap_shift' => $gapS,
		'korel_senioritas' => $rt === null ? null : abs($rt)
	);
}

function ftOptDefault(){
	return array('delta' => 0.5, 'lambda' => 0.3, 'eta' => 4.0, 'seed' => 1, 'budget' => 200);
}

// Satu replikasi: bangkitkan data, hitung semua metode, kembalikan metrik per metode.
// opt['holdout']=true : bobot DIPELAJARI dari kohort latih (seed), lalu DIUJI pada kohort baru
// yang dibangkitkan dari proses yang sama (meniru bobot yang ditetapkan lebih dulu lalu dipakai
// pada periode berikutnya). Tanpa holdout, bobot dievaluasi pada data yang sama dengan data latihnya
// (in-sample) sehingga metode optimasi punya keuntungan tak adil pada metrik yang dioptimalkan.
function ftReplikasi($cfg, $seed, $metode, $opt = array()){
	$opt = array_merge(ftOptDefault(), $opt);
	$simTr = ftSimBangkit($cfg, $seed);
	$simTe = !empty($opt['holdout']) ? ftSimBangkit($cfg, ($seed + 999983) % 4294967296) : $simTr;
	$Ptr = ftSiapkan($simTr['X']);
	$Pte = ftSiapkan($simTe['X']);
	$attrs = ftSimAtribut($simTr);
	$opt['seed'] = $seed + 7;
	$hasil = array();
	foreach($metode as $kode){
		$w = ftBobotMetode($kode, $simTr, $Ptr, $attrs, $opt);
		$v = ftSkorV($Pte, $w);
		$hasil[$kode] = ftMetrikSim($v, $simTe);
		$hasil[$kode]['w'] = $w;
	}
	return $hasil;
}

function ftSeedReplikasi($baseSeed, $skenarioIdx, $r){
	return (($baseSeed * 1000003) + ($skenarioIdx * 104729) + ($r * 7919)) % 4294967296;
}

// Jalankan benchmark pada satu skenario: R replikasi.
function ftBenchmark($cfg, $reps, $metode, $baseSeed = 2026, $opt = array(), $skenarioIdx = 0){
	$rows = array();
	for($r = 0; $r < $reps; $r++){
		$rows[$r] = ftReplikasi($cfg, ftSeedReplikasi($baseSeed, $skenarioIdx, $r), $metode, $opt);
	}
	return $rows;
}

function ftRataSd($xs){
	$xs = array_values(array_filter($xs, function($x){ return $x !== null && !is_nan($x); }));
	$n = count($xs);
	if($n == 0){ return array('n' => 0, 'mean' => null, 'sd' => null, 'ci' => null); }
	$mean = array_sum($xs) / $n;
	$sd = 0;
	if($n > 1){ $s = 0; foreach($xs as $x){ $s += ($x - $mean) * ($x - $mean); } $sd = sqrt($s / ($n - 1)); }
	return array('n' => $n, 'mean' => $mean, 'sd' => $sd, 'ci' => $n > 1 ? 1.96 * $sd / sqrt($n) : null);
}

// Ringkasan: per metode & metrik -> mean, CI95; plus selisih berpasangan terhadap metode acuan.
function ftRingkas($rows, $metode, $acuan = 'W0'){
	$metrik = array('rho_truth', 'prec_topk', 'di_topk', 'eo_gap', 'gap_kelompok', 'gap_shift', 'korel_senioritas');
	$out = array('metode' => array(), 'selisih' => array());
	foreach($metode as $kode){
		foreach($metrik as $mt){
			$xs = array(); foreach($rows as $r){ $xs[] = $r[$kode][$mt]; }
			$out['metode'][$kode][$mt] = ftRataSd($xs);
		}
	}
	if(in_array($acuan, $metode)){
		foreach($metode as $kode){
			if($kode == $acuan){ continue; }
			foreach($metrik as $mt){
				$d = array();
				foreach($rows as $r){
					if($r[$kode][$mt] !== null && $r[$acuan][$mt] !== null){ $d[] = $r[$kode][$mt] - $r[$acuan][$mt]; }
				}
				$out['selisih'][$kode][$mt] = ftRataSd($d);
			}
		}
	}
	return $out;
}

// ---------------------------------------------------------------------
// 11. Bagian berikut BARU menyentuh database (dipakai halaman fair-topsis.php)
// ---------------------------------------------------------------------

// Atribut sensitif dari topsis_atribut_sensitif untuk alternatif $alt (urutan sama dengan matriks).
function ftAmbilAtributDb($db, $alt){
	$rows = array();
	try {
		$rows = $db->query("select * from topsis_atribut_sensitif")->fetchAll(PDO::FETCH_ASSOC);
	} catch(Exception $e){ return array(); }
	$map = array();
	foreach($rows as $r){ $map[$r['id_alternatif']] = $r; }
	$jk = array(); $sh = array(); $mk = array();
	foreach($alt as $i => $a){
		$r = isset($map[$a['id_alternatif']]) ? $map[$a['id_alternatif']] : null;
		$jk[$i] = $r ? $r['jenis_kelamin'] : null;
		$sh[$i] = $r ? $r['shift'] : null;
		$mk[$i] = $r ? $r['masa_kerja_tahun'] : null;
	}
	$out = array();
	$x = ftAtributKat('jenis_kelamin', $jk); if($x){ $out[] = $x; }
	$x = ftAtributKat('shift', $sh); if($x){ $out[] = $x; }
	$x = ftAtributKont('masa_kerja', $mk); if($x){ $out[] = $x; }
	return $out;
}

function ftBobotAdilTerakhir($db){
	try {
		return $db->query("select b.*, k.nama_kriteria from topsis_bobot_adil b join topsis_kriteria k on k.id_kriteria = b.id_kriteria order by b.id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	} catch(Exception $e){ return array(); }
}

// Simpan snapshot bobot adil. $bobotAwal & $bobotAdil: [id_kriteria => bobot]
function ftSimpanBobotAdil($db, $bobotAwal, $bobotAdil, $metode, $parameter){
	$cur = ftBobotAdilTerakhir($db);
	$terapan = false;
	foreach($cur as $c){ if((int)$c['diterapkan'] == 1){ $terapan = true; } }
	if($terapan){ return false; } // jangan menimpa snapshot yang sedang diterapkan (bobot awal harus aman)
	$st = $db->prepare("insert into topsis_bobot_adil (id_kriteria, bobot_awal, bobot_adil, metode, parameter, diterapkan, dihitung_pada)
		values (?,?,?,?,?,0, now())
		on duplicate key update bobot_awal=values(bobot_awal), bobot_adil=values(bobot_adil), metode=values(metode),
			parameter=values(parameter), diterapkan=0, dihitung_pada=now()");
	foreach($bobotAdil as $idk => $w){
		$st->execute(array($idk, $bobotAwal[$idk], $w, $metode, $parameter));
	}
	return true;
}

// Terapkan bobot adil sebagai bobot resmi. bobot_awal DISIMPAN dulu sehingga bisa dipulihkan
// (menghindari masalah bobot subjektif asli hilang pada penerapan berulang).
function ftTerapkanBobotAdil($db){
	$rows = ftBobotAdilTerakhir($db);
	if(count($rows) == 0){ return 0; }
	foreach($rows as $r){ if((int)$r['diterapkan'] == 1){ return -1; } }
	$db->beginTransaction();
	$u = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
	$f = $db->prepare("update topsis_bobot_adil set diterapkan=1 where id_kriteria=?");
	foreach($rows as $r){ $u->execute(array($r['bobot_adil'], $r['id_kriteria'])); $f->execute(array($r['id_kriteria'])); }
	$db->commit();
	return count($rows);
}

function ftPulihkanBobotAwal($db){
	$rows = ftBobotAdilTerakhir($db);
	$n = 0;
	$db->beginTransaction();
	$u = $db->prepare("update topsis_kriteria set bobot_kriteria=? where id_kriteria=?");
	$f = $db->prepare("update topsis_bobot_adil set diterapkan=0 where id_kriteria=?");
	foreach($rows as $r){
		if((int)$r['diterapkan'] == 1){ $u->execute(array($r['bobot_awal'], $r['id_kriteria'])); $f->execute(array($r['id_kriteria'])); $n++; }
	}
	$db->commit();
	return $n;
}
?>
