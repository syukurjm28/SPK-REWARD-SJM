<?php
// =====================================================================
// Benchmark simulasi Fair-TOPSIS dengan GROUND TRUTH (untuk artikel/penelitian).
//
// Contoh:
//   php tools/benchmark-fair-topsis.php --preset=paper --reps=100 --out=hasil-benchmark.csv
//   php tools/benchmark-fair-topsis.php --n=100 --beta=0.8 --tau=0.4 --reps=50
//   php tools/benchmark-fair-topsis.php --preset=cepat
//
// Opsi skenario : --n --beta --tau --gap --gamma --tenure_gap --noise --q
// Opsi metode   : --methods=W0,EQ,ENT,FP,FO,FOE  --delta=0.5 --lambda=0.3 --eta=4 --budget=200
// Lainnya       : --reps=50 --seed=2026 --out=berkas.csv
// Hasil bisa DIREPLIKASI persis: seed + parameter yang sama -> angka yang sama (mesin 64-bit).
// =====================================================================
if(PHP_SAPI !== 'cli'){ die("Jalankan dari command line.\n"); }
if(PHP_INT_SIZE < 8){ die("Butuh PHP 64-bit agar hasil dapat direplikasi.\n"); }
chdir(__DIR__ . '/..');
include_once "fair_topsis.php";
set_time_limit(0);

$opt = array();
foreach(array_slice($argv, 1) as $a){
	if(preg_match('/^--([a-z_]+)=(.*)$/', $a, $mm)){ $opt[$mm[1]] = $mm[2]; }
}
function opsi($k, $def){ global $opt; return isset($opt[$k]) ? $opt[$k] : $def; }

$reps = (int)opsi('reps', 50);
$seed = (int)opsi('seed', 2026);
$metode = explode(',', opsi('methods', 'W0,EQ,ENT,FP,FO,FOE'));
$optFair = array('delta' => (float)opsi('delta', 0.5), 'lambda' => (float)opsi('lambda', 0.3),
	'eta' => (float)opsi('eta', 4.0), 'budget' => (int)opsi('budget', 200), 'holdout' => (opsi('holdout', '0') == '1'));

$preset = opsi('preset', '');
$skenario = array();
if($preset == 'paper' || $preset == 'cepat'){
	$ns = $preset == 'paper' ? array(30, 100) : array(60);
	foreach($ns as $n){
		$skenario[] = array("S0 tanpa bias (n=$n)",                     array('n' => $n));
		$skenario[] = array("S1 bias kelompok beta=0.5 (n=$n)",         array('n' => $n, 'beta' => 0.5));
		$skenario[] = array("S2 bias kelompok beta=1.0 (n=$n)",         array('n' => $n, 'beta' => 1.0));
		$skenario[] = array("S3 halo senioritas tau=0.5 (n=$n)",        array('n' => $n, 'tau' => 0.5, 'tenure_gap' => 0.5));
		$skenario[] = array("S4 gabungan beta=0.5+tau=0.5 (n=$n)",      array('n' => $n, 'beta' => 0.5, 'tau' => 0.5, 'tenure_gap' => 0.5));
		$skenario[] = array("S5 beda kinerja SAH gap=0.5, tanpa bias (n=$n)", array('n' => $n, 'gap' => 0.5));
	}
} else {
	$cfg = array();
	foreach(array('n','beta','tau','gap','gamma','tenure_gap','noise','q') as $k){
		if(isset($opt[$k])){ $cfg[$k] = ($k == 'n') ? (int)$opt[$k] : (float)$opt[$k]; }
	}
	$skenario[] = array('kustom', $cfg);
}

$out = opsi('out', '');
$fh = null;
if($out != ''){
	$fh = fopen($out, 'w');
	fputcsv($fh, array('skenario','replikasi','seed','metode','rho_truth','prec_topk','di_topk','eo_gap','gap_kelompok','gap_shift','korel_senioritas','w'));
}

function f($x, $d = 3){ return $x === null ? '  -  ' : number_format($x, $d); }
function pm($r, $d = 3){ return $r['mean'] === null ? '-' : number_format($r['mean'], $d) . ($r['ci'] === null ? '' : ' +-' . number_format($r['ci'], $d)); }

echo "# Benchmark Fair-TOPSIS (evaluasi=".($optFair['holdout'] ? 'HOLD-OUT (latih di kohort A, uji di kohort B)' : 'in-sample')."; seed=$seed, replikasi=$reps/skenario, delta={$optFair['delta']}, lambda={$optFair['lambda']}, eta={$optFair['eta']})\n";
echo "Metode: " . implode(', ', $metode) . "\n\n";
$t0 = microtime(true);
foreach($skenario as $si => $sk){
	list($nama, $cfg) = $sk;
	$rows = ftBenchmark($cfg, $reps, $metode, $seed, $optFair, $si);
	$rg = ftRingkas($rows, $metode, 'W0');
	echo "## $nama\n";
	printf("%-5s | %-15s | %-15s | %-15s | %-15s | %-15s | %-15s\n", 'metode', 'rho vs kebenaran', 'presisi top-k', 'DI top-k', 'gap EO', 'gap kelompok', '|rho| senioritas');
	foreach($metode as $k){
		$d = $rg['metode'][$k];
		printf("%-5s | %-15s | %-15s | %-15s | %-15s | %-15s | %-15s\n", $k, pm($d['rho_truth']), pm($d['prec_topk']), pm($d['di_topk']), pm($d['eo_gap']), pm($d['gap_kelompok']), pm($d['korel_senioritas']));
	}
	echo "Selisih berpasangan terhadap W0 (mean +-CI95):\n";
	foreach($metode as $k){
		if($k == 'W0'){ continue; }
		$d = $rg['selisih'][$k];
		printf("  %-4s d_rho=%s  d_presisi=%s  d_gapEO=%s  d_gapKel=%s  d_senioritas=%s\n", $k, pm($d['rho_truth']), pm($d['prec_topk']), pm($d['eo_gap']), pm($d['gap_kelompok']), pm($d['korel_senioritas']));
	}
	echo "\n";
	if($fh){
		foreach($rows as $r => $per){
			foreach($metode as $k){
				$x = $per[$k];
				fputcsv($fh, array($nama, $r, ftSeedReplikasi($seed, $si, $r), $k, $x['rho_truth'], $x['prec_topk'], $x['di_topk'], $x['eo_gap'], $x['gap_kelompok'], $x['gap_shift'], $x['korel_senioritas'], implode(' ', array_map(function($w){ return round($w, 4); }, $x['w']))));
			}
		}
	}
}
if($fh){ fclose($fh); echo "CSV ditulis ke $out\n"; }
printf("Selesai dalam %.1f detik.\n", microtime(true) - $t0);
