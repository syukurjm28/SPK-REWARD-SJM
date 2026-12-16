<?php
// Pustaka Analisis Hibrida: Entropi, TOPSIS, SAW, WP, VIKOR, konsensus Borda
function hy_norm($w){ $s = array_sum($w); $o = array(); foreach($w as $k => $v){ $o[$k] = $s > 0 ? $v / $s : 1 / count($w); } return $o; }
function hy_entropy($X, $ids, $kids){
	$n = count($ids); $d = array();
	foreach($kids as $k){
		$sum = 0; foreach($ids as $i){ $sum += $X[$i][$k]; }
		$e = 0;
		if($n > 1 && $sum > 0){ foreach($ids as $i){ $p = $X[$i][$k] / $sum; if($p > 0){ $e -= $p * log($p); } } $e /= log($n); }
		$d[$k] = ($n > 1) ? 1 - $e : 0;
	}
	return hy_norm($d);
}
function hy_rank($s){
	$r = array();
	foreach($s as $i => $v){ $c = 1; foreach($s as $u){ if($u > $v + 1e-12){ $c++; } } $r[$i] = $c; }
	return $r;
}
function hy_methods($X, $ids, $kids, $w){
	$piv = array(); $mx = array();
	foreach($kids as $k){
		$q = 0; $m = 0;
		foreach($ids as $i){ $q += $X[$i][$k] * $X[$i][$k]; if($X[$i][$k] > $m){ $m = $X[$i][$k]; } }
		$piv[$k] = $q > 0 ? sqrt($q) : 1; $mx[$k] = $m > 0 ? $m : 1;
	}
	$Y = array(); $saw = array(); $wp = array();
	foreach($ids as $i){
		$s = 0; $p = 1;
		foreach($kids as $k){ $x = $X[$i][$k]; $Y[$i][$k] = $x / $piv[$k] * $w[$k]; $s += $x / $mx[$k] * $w[$k]; $p *= pow(max($x, 0.0001), $w[$k]); }
		$saw[$i] = $s; $wp[$i] = $p;
	}
	$ps = array_sum($wp);
	foreach($wp as $i => $v){ $wp[$i] = $ps > 0 ? $v / $ps : 0; }
	$ap = array(); $am = array();
	foreach($kids as $k){ $col = array(); foreach($ids as $i){ $col[] = $Y[$i][$k]; } $ap[$k] = max($col); $am[$k] = min($col); }
	$top = array();
	foreach($ids as $i){
		$a = 0; $b = 0;
		foreach($kids as $k){ $a += pow($Y[$i][$k] - $ap[$k], 2); $b += pow($Y[$i][$k] - $am[$k], 2); }
		$a = sqrt($a); $b = sqrt($b);
		$top[$i] = ($a + $b) > 0 ? $b / ($a + $b) : 0;
	}
	// VIKOR (v = 0,5): makin kecil Q makin baik, dipakai sebagai skor 1 - Q
	$fp = array(); $fm = array();
	foreach($kids as $k){ $c = array(); foreach($ids as $i){ $c[] = $X[$i][$k]; } $fp[$k] = max($c); $fm[$k] = min($c); }
	$S = array(); $R = array();
	foreach($ids as $i){
		$sv = 0; $rv = 0;
		foreach($kids as $k){
			$den = $fp[$k] - $fm[$k];
			$d = $den > 0 ? $w[$k] * ($fp[$k] - $X[$i][$k]) / $den : 0;
			$sv += $d; if($d > $rv){ $rv = $d; }
		}
		$S[$i] = $sv; $R[$i] = $rv;
	}
	$sP = min($S); $sM = max($S); $rP = min($R); $rM = max($R); $vik = array();
	foreach($ids as $i){
		$qa = $sM > $sP ? ($S[$i] - $sP) / ($sM - $sP) : 0;
		$qb = $rM > $rP ? ($R[$i] - $rP) / ($rM - $rP) : 0;
		$Q[$i] = 0.5 * $qa + 0.5 * $qb;
		$vik[$i] = 1 - $Q[$i];
	}
	return array('t' => $top, 's' => $saw, 'w' => $wp, 'v' => $vik, 'S' => $S, 'R' => $R, 'Q' => $Q);
}
function hy_konsensus($m){
	$rt = hy_rank($m['t']); $rs = hy_rank($m['s']); $rw = hy_rank($m['w']); $rv = hy_rank($m['v']);
	$mean = array(); $sc = array();
	foreach($rt as $i => $v){ $mean[$i] = ($v + $rs[$i] + $rw[$i] + $rv[$i]) / 4; $sc[$i] = -$mean[$i] + $m['t'][$i] * 1e-6; }
	return array($mean, hy_rank($sc));
}
function hy_sp($a, $b){
	$n = count($a); if($n < 3){ return 1; }
	$d = 0; foreach($a as $i => $v){ $d += pow($v - $b[$i], 2); }
	return 1 - 6 * $d / ($n * ($n * $n - 1));
}


function hy_e($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// Uji kondisi VIKOR (Opricovic & Tzeng): C1 keunggulan yang dapat diterima, C2 stabilitas yang dapat diterima
function hy_uji_vikor($m, $ids){
	$Q = $m['Q']; $S = $m['S']; $R = $m['R']; $n = count($ids);
	$u = $ids;
	usort($u, function($a, $b) use ($Q){ return $Q[$a] == $Q[$b] ? 0 : ($Q[$a] < $Q[$b] ? -1 : 1); });
	$dq = 1 / ($n - 1);
	$a1 = $u[0]; $a2 = $u[1];
	$sel = $Q[$a2] - $Q[$a1];
	$c1 = ($sel >= $dq - 1e-12);
	$c2 = ($S[$a1] <= min($S) + 1e-12) || ($R[$a1] <= min($R) + 1e-12);
	$him = array($a1);
	if(!$c1){ foreach($u as $x){ if($x != $a1 && $Q[$x] - $Q[$a1] < $dq - 1e-12){ $him[] = $x; } } }
	else if(!$c2){ $him[] = $a2; }
	return array('dq' => $dq, 'a1' => $a1, 'a2' => $a2, 'sel' => $sel, 'c1' => $c1, 'c2' => $c2, 'him' => $him, 'urut' => $u);
}
// Catatan perbaikan: tabel di bawah ini awalnya bernama saw_hibrida/saw_hibrida_uji
// (prefix "saw_" peninggalan sebelum skema disusun ulang) - diganti menjadi
// hibrida_hasil/hibrida_uji_vikor supaya konsisten dengan konvensi penamaan
// proyek (nama tabel mengikuti metode: topsis_hasil, saw_hasil, hibrida_hasil).
// Juga ditingkatkan ke ENGINE=InnoDB + utf8mb4 + foreign key yang benar,
// konsisten dengan seluruh tabel lain di db/spk-reward.sql.
function hy_pastikan_tabel($db){
	$db->exec("CREATE TABLE IF NOT EXISTS hibrida_hasil (
		id_alternatif INT(11) NOT NULL PRIMARY KEY,
		peringkat INT NOT NULL,
		rata_peringkat DECIMAL(6,2) NOT NULL,
		r_topsis INT NOT NULL, r_saw INT NOT NULL, r_wp INT NOT NULL, r_vikor INT NOT NULL,
		stabilitas DECIMAL(5,2) NOT NULL,
		alpha INT NOT NULL,
		dihitung DATETIME NOT NULL,
		vik_s DECIMAL(10,6) NULL, vik_r DECIMAL(10,6) NULL, vik_q DECIMAL(10,6) NULL,
		CONSTRAINT fk_hibridahasil_alternatif FOREIGN KEY (id_alternatif) REFERENCES topsis_alternatif (id_alternatif) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	$db->exec("CREATE TABLE IF NOT EXISTS hibrida_uji_vikor (
		id TINYINT NOT NULL PRIMARY KEY,
		alpha INT NOT NULL, v DECIMAL(3,2) NOT NULL, n_sim INT NOT NULL, gangguan INT NOT NULL,
		dq DECIMAL(8,6) NOT NULL, selisih DECIMAL(8,6) NOT NULL, c1 TINYINT NOT NULL, c2 TINYINT NOT NULL,
		himpunan TEXT NOT NULL, bobot TEXT NOT NULL, dihitung DATETIME NOT NULL
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
function hy_simpan($db, $p){
	hy_pastikan_tabel($db);
	$m = $p['m']; $u = $p['uji'];
	$db->beginTransaction();
	try {
		$db->exec("delete from hibrida_hasil");
		$db->exec("delete from hibrida_uji_vikor");
		$st = $db->prepare("insert into hibrida_hasil(id_alternatif,peringkat,rata_peringkat,r_topsis,r_saw,r_wp,r_vikor,stabilitas,alpha,dihitung,vik_s,vik_r,vik_q) values(?,?,?,?,?,?,?,?,?,now(),?,?,?)");
		foreach($p['ids'] as $i){
			$st->execute(array($i, $p['kon'][$i], $p['mean'][$i], $p['r']['t'][$i], $p['r']['s'][$i], $p['r']['w'][$i], $p['r']['v'][$i], $p['pc'][$i], $p['alpha'], $m['S'][$i], $m['R'][$i], $m['Q'][$i]));
		}
		$nm = array(); foreach($u['him'] as $i){ $nm[] = $p['nama'][$i]; }
		$db->prepare("insert into hibrida_uji_vikor(id,alpha,v,n_sim,gangguan,dq,selisih,c1,c2,himpunan,bobot,dihitung) values(1,?,?,?,?,?,?,?,?,?,?,now())")
			->execute(array($p['alpha'], 0.5, $p['N'], 40, $u['dq'], $u['sel'], $u['c1'] ? 1 : 0, $u['c2'] ? 1 : 0, implode('; ', $nm), json_encode($p['bobot'])));
		$db->commit();
	} catch (Throwable $e) {
		// Tanpa rollback eksplisit, kegagalan di tengah jalan meninggalkan transaksi terbuka dan
		// konsensus lama sudah terhapus (delete di atas) sementara yang baru belum tersimpan utuh.
		if($db->inTransaction()){ $db->rollBack(); }
		throw $e;
	}
}
function lap_hibrida($db){
	hy_pastikan_tabel($db);
	$rows = $db->query("select h.*, a.nama_alternatif from hibrida_hasil h join topsis_alternatif a on a.id_alternatif=h.id_alternatif order by h.peringkat, a.nama_alternatif")->fetchAll(PDO::FETCH_ASSOC);
	echo '<h2>Konsensus Hibrida</h2>';
	if(count($rows) == 0){
		echo '<p class="muted">Konsensus hibrida belum disimpan. Buka menu Analisis Hibrida lalu klik Simpan Konsensus.</p>';
		return;
	}
	$u = $db->query("select * from hibrida_uji_vikor where id=1")->fetch(PDO::FETCH_ASSOC);
	$a = (int)$rows[0]['alpha'];
	echo '<p class="muted" style="margin-bottom:10px">Bobot hibrida: '.$a.'% pakar + '.(100 - $a).'% entropi. Metode: TOPSIS, SAW, WP, dan VIKOR digabung dengan konsensus Borda (rata-rata peringkat). Dihitung '.date('d-m-Y H:i', strtotime($rows[0]['dihitung'])).'.</p>';
	$bb = $u ? json_decode($u['bobot'], true) : null;
	if($bb){
		echo '<div class="tw"><table class="t" style="margin-bottom:14px"><thead><tr><th>Kriteria</th><th class="r">Bobot pakar</th><th class="r">Bobot entropi</th><th class="r">Bobot hibrida</th></tr></thead><tbody>';
		foreach($bb as $k){ echo '<tr><td>'.hy_e($k['n']).'</td><td class="r">'.number_format($k['p'] * 100, 2).'%</td><td class="r">'.number_format($k['e'] * 100, 2).'%</td><td class="r">'.number_format($k['h'] * 100, 2).'%</td></tr>'; }
		echo '</tbody></table></div>';
	}
	echo '<div class="tw"><table class="t"><thead><tr><th width="80" class="c">Peringkat</th><th>Nama Karyawan</th><th class="c">TOPSIS</th><th class="c">SAW</th><th class="c">WP</th><th class="c">VIKOR</th><th class="r">Rata-rata</th><th class="r">Stabilitas</th></tr></thead><tbody>';
	foreach($rows as $r){
		echo '<tr><td class="c"><b>'.(int)$r['peringkat'].'</b></td><td>'.hy_e($r['nama_alternatif']).'</td>'
			.'<td class="c">'.(int)$r['r_topsis'].'</td><td class="c">'.(int)$r['r_saw'].'</td><td class="c">'.(int)$r['r_wp'].'</td><td class="c">'.(int)$r['r_vikor'].'</td>'
			.'<td class="r">'.number_format($r['rata_peringkat'], 2).'</td><td class="r">'.number_format($r['stabilitas'], 0).'%</td></tr>';
	}
	echo '</tbody></table></div>';
	if(!$u || $rows[0]['vik_q'] === null){
		echo '<p class="muted" style="margin-top:8px">Simpan ulang konsensus dari menu Analisis Hibrida untuk menampilkan uji kondisi VIKOR.</p>';
		return;
	}
	usort($rows, function($x, $y){ return $x['vik_q'] == $y['vik_q'] ? 0 : ($x['vik_q'] < $y['vik_q'] ? -1 : 1); });
	$dq = (float)$u['dq']; $sel = (float)$u['selisih'];
	echo '<h2>Uji Kondisi VIKOR</h2>';
	echo '<p class="muted" style="margin-bottom:8px">Parameter v = '.number_format($u['v'], 2).' (strategi konsensus). Batas keunggulan DQ = 1/(m &minus; 1) = '.number_format($dq, 4).' dengan m = '.count($rows).' alternatif.</p>';
	echo '<ul style="margin:0 0 12px 18px;padding:0;line-height:1.7">'
		.'<li><b>C1 (keunggulan yang dapat diterima):</b> Q(A2) &minus; Q(A1) = '.number_format($sel, 4).($u['c1'] ? ' &ge; ' : ' &lt; ').number_format($dq, 4).', <b>'.($u['c1'] ? 'terpenuhi' : 'tidak terpenuhi').'</b>.</li>'
		.'<li><b>C2 (stabilitas yang dapat diterima):</b> A1 ('.hy_e($rows[0]['nama_alternatif']).') '.($u['c2'] ? 'juga terbaik' : 'bukan yang terbaik').' pada nilai S atau R, <b>'.($u['c2'] ? 'terpenuhi' : 'tidak terpenuhi').'</b>.</li>'
		.'<li><b>Himpunan solusi kompromi:</b> '.hy_e($u['himpunan']).'.</li></ul>';
	echo '<div class="tw"><table class="t"><thead><tr><th width="70" class="c">Urut Q</th><th>Nama Karyawan</th><th class="r">S</th><th class="r">R</th><th class="r">Q</th></tr></thead><tbody>';
	foreach($rows as $n => $r){
		echo '<tr><td class="c">'.($n + 1).'</td><td>'.hy_e($r['nama_alternatif']).'</td><td class="r">'.number_format($r['vik_s'], 4).'</td><td class="r">'.number_format($r['vik_r'], 4).'</td><td class="r">'.number_format($r['vik_q'], 4).'</td></tr>';
	}
	echo '</tbody></table></div>';
	echo '<p class="muted" style="margin-top:8px">Stabilitas: persentase '.(int)$u['n_sim'].' simulasi gangguan bobot acak &plusmn;'.(int)$u['gangguan'].'% (benih acak 2026) yang menjaga peringkat dalam selisih satu tingkat dari peringkat konsensus.</p>';
}
