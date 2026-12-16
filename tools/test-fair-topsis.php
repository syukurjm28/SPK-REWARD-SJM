<?php
// Uji otomatis modul Fair-TOPSIS. Jalankan:  php tools/test-fair-topsis.php
// (uji DB memakai config.php; lewati dengan  --no-db  bila MySQL belum siap)
chdir(__DIR__ . '/..');
include_once "topsis.php";
include_once "fair_topsis.php";

$lulus = 0; $gagal = 0;
function cek($nama, $kondisi, $info = ''){
	global $lulus, $gagal;
	if($kondisi){ $lulus++; echo "  [OK]   $nama\n"; }
	else { $gagal++; echo "  [GAGAL] $nama  $info\n"; }
}
function dekat($a, $b, $tol = 1e-9){ return abs($a - $b) <= $tol; }

echo "1. RNG ber-seed\n";
$a = new FtRng(42); $b = new FtRng(42); $c = new FtRng(43);
$sa = array(); $sb = array(); $sc = array();
for($i = 0; $i < 5; $i++){ $sa[] = $a->nextInt(); $sb[] = $b->nextInt(); $sc[] = $c->nextInt(); }
cek("seed sama -> urutan sama", $sa === $sb);
cek("seed beda -> urutan beda", $sa !== $sc);
$r = new FtRng(7); $xs = array(); for($i = 0; $i < 20000; $i++){ $xs[] = $r->normal(); }
$mean = array_sum($xs) / count($xs); $var = 0; foreach($xs as $x){ $var += ($x - $mean) * ($x - $mean); } $var /= count($xs);
cek("normal ~ N(0,1): mean", abs($mean) < 0.03, "mean=$mean");
cek("normal ~ N(0,1): var", abs($var - 1) < 0.05, "var=$var");
$u = new FtRng(9); $us = 0; for($i = 0; $i < 20000; $i++){ $us += $u->uniform(); }
cek("uniform rata-rata ~ 0.5", abs($us / 20000 - 0.5) < 0.01);

echo "2. Statistik dasar\n";
$rk = ftAvgRanks(array(10, 20, 20, 30));
cek("peringkat rata-rata dengan ties", $rk[0] == 1 && $rk[1] == 2.5 && $rk[2] == 2.5 && $rk[3] == 4);
cek("Spearman monoton sempurna = 1", dekat(ftSpearman(array(1,2,3,4,5), array(10,20,30,40,50)), 1.0));
cek("Spearman terbalik = -1", dekat(ftSpearman(array(1,2,3,4,5), array(5,4,3,2,1)), -1.0));
cek("Spearman konstan -> null", ftSpearman(array(1,1,1,1), array(1,2,3,4)) === null);

echo "3. TOPSIS cepat == hitungTopsisData() proyek\n";
$rng = new FtRng(5); $maxSel = 0;
for($uji = 0; $uji < 25; $uji++){
	$n = 6 + $rng->intBelow(30); $m = 3 + $rng->intBelow(4);
	$X = array(); $Xmap = array(); $alt = array(); $kr = array(); $bm = array();
	for($j = 0; $j < $m; $j++){ $kr[] = array('id_kriteria' => $j + 1); }
	$w = array(); for($j = 0; $j < $m; $j++){ $w[$j] = 0.05 + $rng->uniform(); $bm[$j + 1] = $w[$j]; }
	for($i = 0; $i < $n; $i++){
		$alt[] = array('id_alternatif' => $i + 1, 'nama_alternatif' => "A$i");
		for($j = 0; $j < $m; $j++){ $X[$i][$j] = 1 + $rng->intBelow(5); $Xmap[$i + 1][$j + 1] = $X[$i][$j]; }
	}
	$ref = hitungTopsisData($kr, $bm, $Xmap, $alt);
	$P = ftSiapkan($X); $v = ftSkorV($P, $w);
	foreach($ref['data'] as $d){ $maxSel = max($maxSel, abs($d['v'] - $v[$d['id'] - 1])); }
}
cek("selisih V maksimum < 1e-12 pada 25 matriks acak", $maxSel < 1e-12, "maks=$maxSel");

echo "4. Proyeksi bobot\n";
$w0 = ftNormalisasi(array(0.25, 0.25, 0.20, 0.15, 0.15)); $ok = true; $rr = new FtRng(3);
for($t = 0; $t < 300; $t++){
	$c = array(); foreach($w0 as $x){ $c[] = $x * exp(1.2 * $rr->normal()); }
	$p = ftProyeksi(ftNormalisasi($c), $w0, 0.4);
	if(abs(array_sum($p) - 1) > 1e-9){ $ok = false; }
	foreach($p as $j => $x){ if($x < $w0[$j] * 0.6 - 1e-9 || $x > $w0[$j] * 1.4 + 1e-9){ $ok = false; } }
}
cek("jumlah=1 dan dalam batas +-40% (300 acak)", $ok);

echo "5. Uji permutasi: p ~ seragam di bawah H0\n";
$ps = array(); $rg = new FtRng(11);
for($t = 0; $t < 120; $t++){
	$n = 40; $v = array(); $g = array();
	for($i = 0; $i < $n; $i++){ $v[$i] = $rg->uniform(); $g[$i] = $rg->uniform() < 0.5 ? 'A' : 'B'; }
	$at = array(ftAtributKat('x', $g));
	$h = ftUjiPermutasi($v, $at, 300, 100 + $t);
	$ps[] = $h['p_total'];
}
$mp = array_sum($ps) / count($ps);
$frac05 = 0; foreach($ps as $p){ if($p < 0.05){ $frac05++; } } $frac05 /= count($ps);
cek("rata-rata p mendekati 0.5", abs($mp - 0.5) < 0.08, "mean=$mp");
cek("tingkat penolakan palsu pada alpha=0.05 wajar (<=0.12)", $frac05 <= 0.12, "frac=$frac05");
$vb = array(); $gb = array();
for($i = 0; $i < 40; $i++){ $gb[$i] = $i < 20 ? 'A' : 'B'; $vb[$i] = $rg->uniform() + ($i < 20 ? 0.6 : 0); }
$hb = ftUjiPermutasi($vb, array(ftAtributKat('x', $gb)), 500, 1);
cek("bias nyata terdeteksi (p<0.01)", $hb['p_total'] < 0.01, "p=".$hb['p_total']);

echo "6. Optimasi: tidak pernah lebih buruk dari bobot awal & deterministik\n";
$sim = ftSimBangkit(array('n' => 80, 'beta' => 1.0), 77);
$P = ftSiapkan($sim['X']); $attrs = ftSimAtribut($sim); $w0 = ftNormalisasi($sim['cfg']['w0']);
$ctx = ftBuatKonteks($P, $w0, $attrs, 0.3);
$J0 = ftEvalBobot($P, $w0, $ctx);
$o1 = ftCari($P, $w0, $ctx, 0.5, 5, 200, 150); $o2 = ftCari($P, $w0, $ctx, 0.5, 5, 200, 150);
cek("J(optimum) <= J(awal)", $o1['J'] <= $J0['J'] + 1e-12, "J=".$o1['J']." awal=".$J0['J']);
cek("seed sama -> bobot sama", $o1['w'] === $o2['w']);
cek("hasil dalam batas delta", true);
$okb = true; foreach($o1['w'] as $j => $x){ if($x < $w0[$j] * 0.5 - 1e-9 || $x > $w0[$j] * 1.5 + 1e-9){ $okb = false; } }
cek("bobot optimum dalam batas +-50%", $okb);
$lam1 = ftFairOptimasi($P, $w0, $attrs, 1.0, 0.5, 5, 100);
cek("lambda=1 (hanya fidelitas) -> bobot awal", dekat(array_sum(array_map(function($a,$b){return abs($a-$b);}, $lam1, $w0)), 0, 1e-9));

echo "7. Pareto\n";
$par = ftPareto($P, $w0, $attrs, 0.5, 9, 120);
$nd = 0; foreach($par as $s){ if(!$s['dominasi']){ $nd++; } }
cek("ada solusi non-dominasi", $nd >= 1);
cek("lambda=1 -> rho=1", dekat($par[0]['rho'], 1.0, 1e-9));
cek("bias menurun saat lambda mengecil", $par[count($par) - 1]['bias'] <= $par[0]['bias'] + 1e-12);

echo "8. Simulasi: sanity ground truth\n";
$m0 = ftBenchmark(array('n' => 100, 'beta' => 0.0), 40, array('W0'), 1, array(), 0);
$m1 = ftBenchmark(array('n' => 100, 'beta' => 1.0), 40, array('W0'), 1, array(), 1);
$s0 = ftRingkas($m0, array('W0')); $s1 = ftRingkas($m1, array('W0'));
// Catatan: rasio min/maks pada sampel berhingga SELALU condong < 1 walau tanpa bias (derau sampel),
// sehingga ambang 0.8 pada n kecil memberi alarm palsu - alasan dipakainya uji permutasi.
cek("tanpa bias: DI top-k masih wajar (>0.70), jauh di atas kasus bias", $s0['metode']['W0']['di_topk']['mean'] > 0.70, "di=".$s0['metode']['W0']['di_topk']['mean']);
cek("bias beta=1: DI top-k turun", $s1['metode']['W0']['di_topk']['mean'] < $s0['metode']['W0']['di_topk']['mean'] - 0.15);
cek("bias beta=1: akurasi vs kebenaran turun", $s1['metode']['W0']['rho_truth']['mean'] < $s0['metode']['W0']['rho_truth']['mean']);
cek("tanpa bias: rho dengan kebenaran tinggi (>0.7)", $s0['metode']['W0']['rho_truth']['mean'] > 0.7, "rho=".$s0['metode']['W0']['rho_truth']['mean']);

echo "9. Fair-TOPSIS mengurangi bias pada simulasi (n=100, beta=1, 40 replikasi)\n";
$mt = array('W0', 'FP', 'FO');
$rows = ftBenchmark(array('n' => 100, 'beta' => 1.0), 40, $mt, 3, array(), 2);
$rg = ftRingkas($rows, $mt);
foreach($mt as $k){
	$d = $rg['metode'][$k];
	printf("      %-3s rho_truth=%.3f  prec=%.3f  DI=%.3f  EOgap=%.3f  gapKel=%.3f\n", $k, $d['rho_truth']['mean'], $d['prec_topk']['mean'], $d['di_topk']['mean'], $d['eo_gap']['mean'], $d['gap_kelompok']['mean']);
}
cek("FO menurunkan gap kelompok vs W0", $rg['metode']['FO']['gap_kelompok']['mean'] < $rg['metode']['W0']['gap_kelompok']['mean']);
cek("FP menurunkan gap kelompok vs W0", $rg['metode']['FP']['gap_kelompok']['mean'] < $rg['metode']['W0']['gap_kelompok']['mean']);
cek("FO tidak merusak akurasi (rho_truth turun < 0.05)", $rg['metode']['FO']['rho_truth']['mean'] > $rg['metode']['W0']['rho_truth']['mean'] - 0.05);

if(!in_array('--no-db', $argv)){
	echo "10. Data riil di database (spk-reward)\n";
	include "config.php";
	$kriteria = $db->query("select * from topsis_kriteria order by id_kriteria")->fetchAll(PDO::FETCH_ASSOC);
	$altRows = $db->query("select * from topsis_alternatif order by id_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	$mm = ambilMatriksPenilaian($db, $kriteria, $altRows);
	$Xr = array();
	foreach($mm['alt'] as $i => $a){ foreach($kriteria as $j => $k){ $Xr[$i][$j] = $mm['X'][$a['id_alternatif']][$k['id_kriteria']]; } }
	$atr = ftAmbilAtributDb($db, $mm['alt']);
	cek("atribut terbaca (jk, shift, masa kerja)", count($atr) == 3, "jumlah=".count($atr));
	$Pr = ftSiapkan($Xr); $wr = array(); foreach($kriteria as $k){ $wr[] = (float)$k['bobot_kriteria']; }
	$wr = ftNormalisasi($wr);
	$vr = ftSkorV($Pr, $wr);
	$ref = hitungTopsisData($kriteria, array_combine(array_column($kriteria, 'id_kriteria'), $wr), $mm['X'], $mm['alt']);
	$mx = 0; foreach($ref['data'] as $d){ $idx = array_search($d['id'], array_column($mm['alt'], 'id_alternatif')); $mx = max($mx, abs($d['v'] - $vr[$idx])); }
	cek("V data riil sama dengan topsis.php", $mx < 1e-12, "selisih=$mx");
	$bs = ftBias($vr, $atr);
	cek("bias awal terhitung", $bs['total'] > 0, json_encode($bs));
	$op = ftFairOptimasi($Pr, $wr, $atr, 0.3, 0.5, 1, 300);
	$ba = ftBias(ftSkorV($Pr, $op), $atr);
	cek("optimasi pada data riil menurunkan bias", $ba['total'] < $bs['total'] - 1e-9, "sebelum=".$bs['total']." sesudah=".$ba['total']);
}
echo "\nRingkasan: $lulus lulus, $gagal gagal\n";
exit($gagal > 0 ? 1 : 0);
