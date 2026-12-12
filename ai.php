<?php
// =====================================================================
// INOVASI: Integrasi Generative AI untuk menerjemahkan angka hasil
// perangkingan (TOPSIS & SAW) menjadi narasi analisis berbahasa Indonesia
// yang mudah dibaca Pimpinan, lengkap dengan rekomendasi tindak lanjut.
//
// Desain penting: fitur ini TIDAK PERNAH membuat halaman gagal tampil.
// - Jika AI_API_KEY kosong -> langsung pakai narasi template (tanpa panggil API).
// - Jika panggilan API gagal/timeout/format tak terduga -> fallback diam-diam
//   ke narasi template, dan error aslinya disimpan ke $GLOBALS['ai_last_error']
//   hanya untuk ditampilkan ke Admin (bukan error teknis yang membingungkan
//   Pimpinan).
// =====================================================================

function ai_ringkasanData($t, $s = null){
	$ringkas = array();
	foreach($t['data'] as $d){
		$ringkas[$d['id']] = array(
			'nama' => $d['nama'],
			'rank_topsis' => $d['rank'], 'v_topsis' => round($d['v'], 4), 'ket_topsis' => $d['ket']
		);
	}
	if($s !== null){
		foreach($s['data'] as $d){
			if(isset($ringkas[$d['id']])){
				$ringkas[$d['id']]['rank_saw'] = $d['rank'];
				$ringkas[$d['id']]['v_saw'] = round($d['v'], 4);
				$ringkas[$d['id']]['ket_saw'] = $d['ket'];
			}
		}
	}
	usort($ringkas, function($a, $b){ return $a['rank_topsis'] <=> $b['rank_topsis']; });
	return array_values($ringkas);
}

function ai_buatPrompt($ringkas, $belum){
	$baris = array();
	foreach($ringkas as $r){
		$extra = isset($r['rank_saw']) ? sprintf(" | SAW: peringkat %d, utility %.4f (%s)", $r['rank_saw'], $r['v_saw'], $r['ket_saw']) : "";
		$baris[] = sprintf("- %s: TOPSIS peringkat %d, nilai V %.4f, kategori \"%s\"%s",
			$r['nama'], $r['rank_topsis'], $r['v_topsis'], $r['ket_topsis'], $extra);
	}
	$teksBelum = count($belum) > 0
		? "Karyawan berikut belum dinilai lengkap sehingga tidak diikutkan: ".implode(', ', array_map(function($b){ return $b['nama_alternatif']; }, $belum)).".\n"
		: "";

	return "Kamu adalah asisten analis HR pada Pabrik Plastik \"Sukses Mandiri\". ".
		"Berikut hasil perangkingan karyawan calon penerima reward bonus memakai metode TOPSIS".
		(count($ringkas) > 0 && isset($ringkas[0]['rank_saw']) ? " dan SAW sebagai pembanding" : "").":\n\n".
		implode("\n", $baris)."\n\n".$teksBelum.
		"Tuliskan ringkasan analisis dalam Bahasa Indonesia (3-5 kalimat, bahasa formal namun ringkas) untuk Pimpinan, berisi: ".
		"(1) siapa yang paling layak dan mengapa secara umum, (2) catatan bila ada perbedaan hasil antar metode, ".
		"(3) satu saran tindak lanjut praktis. Jangan gunakan format markdown atau heading, cukup paragraf biasa.";
}

// Narasi cadangan berbasis aturan - tidak butuh internet/API sama sekali.
function ai_narasiTemplate($ringkas, $belum){
	if(count($ringkas) == 0){ return "Belum ada data penilaian yang bisa dianalisis."; }
	$top = $ringkas[0];
	$jmlSangatLayak = count(array_filter($ringkas, function($r){ return $r['ket_topsis'] === 'Sangat Layak'; }));
	$jmlTidakLayak  = count(array_filter($ringkas, function($r){ return $r['ket_topsis'] === 'Tidak Layak'; }));

	$beda = 0;
	foreach($ringkas as $r){ if(isset($r['rank_saw']) && $r['rank_saw'] != $r['rank_topsis']){ $beda++; } }

	$kalimat = array();
	$kalimat[] = sprintf("Berdasarkan metode TOPSIS, %s berada di peringkat pertama dengan nilai preferensi %.4f (%s), sehingga menjadi kandidat paling layak menerima reward bonus periode ini.",
		$top['nama'], $top['v_topsis'], strtolower($top['ket_topsis']));
	$kalimat[] = sprintf("Secara keseluruhan terdapat %d karyawan pada kategori Sangat Layak dan %d karyawan pada kategori Tidak Layak dari %d karyawan yang dinilai lengkap.",
		$jmlSangatLayak, $jmlTidakLayak, count($ringkas));
	if(isset($top['rank_saw'])){
		if($beda == 0){
			$kalimat[] = "Hasil ini konsisten dengan metode pembanding SAW yang menghasilkan urutan peringkat yang sama, sehingga rekomendasi dapat digunakan dengan tingkat keyakinan tinggi.";
		} else {
			$kalimat[] = sprintf("Perlu dicatat, metode pembanding SAW menghasilkan urutan peringkat yang berbeda untuk %d karyawan, sehingga disarankan meninjau ulang bobot kriteria sebelum keputusan final diambil.", $beda);
		}
	}
	if(count($belum) > 0){
		$kalimat[] = sprintf("Selain itu, %d karyawan belum memiliki penilaian lengkap dan perlu segera dilengkapi agar tidak tertinggal pada proses perangkingan berikutnya.", count($belum));
	}
	$kalimat[] = "Disarankan agar Pimpinan memprioritaskan pencairan bonus untuk kategori Sangat Layak dan Layak terlebih dahulu, sambil memantau perkembangan karyawan pada kategori Dipertimbangkan.";
	return implode(' ', $kalimat);
}

function ai_panggilAnthropic($prompt){

    $endpoint = AI_ENDPOINT !== ''
        ? AI_ENDPOINT
        : 'https://api.anthropic.com/v1/messages';

  $payload = json_encode(array(
    'model' => AI_MODEL,
    'messages' => array(
        array(
            'role' => 'system',
            'content' => 'Anda adalah analis SDM profesional.'
        ),
        array(
            'role' => 'user',
            'content' => $prompt
        )
    ),
    'max_tokens' => 500
));

    $ch = curl_init($endpoint);

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'x-api-key: ' . AI_API_KEY,
            'anthropic-version: 2023-06-01'
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30
    ));

    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);

    curl_close($ch);

    if($res === false){
        throw new Exception("Koneksi Anthropic gagal: " . $err);
    }

    if($code < 200 || $code >= 300){
        throw new Exception("Anthropic API Error {$code}: " . substr($res, 0, 500));
    }

    $data = json_decode($res, true);

    if(!isset($data['content'][0]['text'])){
        throw new Exception("Format respons Anthropic tidak dikenali.");
    }

    return trim($data['content'][0]['text']);
}

function ai_panggilOpenAI($prompt){

    $endpoint = AI_ENDPOINT !== ''
        ? AI_ENDPOINT
        : 'https://api.openai.com/v1/chat/completions';

    $payload = json_encode(array(
        'model' => AI_MODEL,
        'messages' => array(
            array(
                'role' => 'user',
                'content' => $prompt
            )
        ),
        'max_tokens' => 500,
        'temperature' => 0.7
    ));

    $ch = curl_init($endpoint);

    curl_setopt_array($ch, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . AI_API_KEY
        ),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30
    ));

    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);

    curl_close($ch);

    if($res === false){
        throw new Exception("Koneksi API gagal: " . $err);
    }

    if($code < 200 || $code >= 300){
        throw new Exception("API Error {$code}: " . substr($res, 0, 500));
    }

    $data = json_decode($res, true);

    if(!isset($data['choices'][0]['message']['content'])){
        throw new Exception("Format respons API tidak dikenali.");
    }

    return trim($data['choices'][0]['message']['content']);
}

function ai_buatInsight($db, $t, $s = null){

    $ringkas = ai_ringkasanData($t, $s);

    $konten = '';
    $sumber = 'template';

    $GLOBALS['ai_last_error'] = '';

    if(AI_API_KEY !== ''){

        try {

            $prompt = ai_buatPrompt(
                $ringkas,
                $t['belum']
            );

            if(AI_PROVIDER === 'openai'){
                $konten = ai_panggilOpenAI($prompt);
            } else {
                $konten = ai_panggilAnthropic($prompt);
            }

            $sumber = 'ai';

        } catch(Exception $e){

            $GLOBALS['ai_last_error'] = $e->getMessage();
        }
    }

    if($konten === ''){

        $konten = ai_narasiTemplate(
            $ringkas,
            $t['belum']
        );

        $sumber = 'template';
    }

    $stmt = $db->prepare("
        INSERT INTO ai_insight
        (
            metode,
            id_alternatif,
            konten,
            sumber,
            dibuat_pada
        )
        VALUES
        (
            'topsis',
            NULL,
            ?,
            ?,
            NOW()
        )
    ");

    $stmt->execute(array(
        $konten,
        $sumber
    ));

    return array(
        'konten' => $konten,
        'sumber' => $sumber,
        'error'  => $GLOBALS['ai_last_error']
    );
}

function ai_insightTerakhir($db){
    return $db->query("
        SELECT *
        FROM ai_insight
        WHERE id_alternatif IS NULL
        ORDER BY dibuat_pada DESC
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);
}

function ai_riwayatInsight($db, $limit = 10){

    $limit = (int)$limit;

    return $db->query("
        SELECT *
        FROM ai_insight
        WHERE id_alternatif IS NULL
        ORDER BY dibuat_pada DESC
        LIMIT $limit
    ")->fetchAll(PDO::FETCH_ASSOC);
}
?>