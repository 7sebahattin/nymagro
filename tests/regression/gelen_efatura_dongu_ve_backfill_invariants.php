<?php
/**
 * Regresyon testi: gelen e-fatura yönlendirme döngüsü (K4) ve kurucudaki
 * her-istek DDL/geri-doldurma (Y3).
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/gelen_efatura_dongu_ve_backfill_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Koruduğu sözleşme:
 *   K4) NakitController::gelen_e_faturalar() catch bloğu, liste (varsayılan dal)
 *       ve export GET dallarında 'nakit/gelen-e-faturalar'a yönlendirmez
 *       (liste hata verirse sonsuz döngü olurdu); liste hata sayfası render eder,
 *       export merkezi yakalayıcıya bırakır; flash mesajı kullaniciHataMesaji ile
 *       üretilir (ham getMessage() gösterilmez).
 *   Y3) GelenEFatura kurucusu ensureTables()'ı koşulsuz çağırmaz (Schema bayrağı
 *       kapısı); ensureTables() açık transaction'da DDL çalıştırmaz;
 *       `SET company_id = :cid WHERE company_id IS NULL` gibi aktif şirkete
 *       körlemesine atama yoktur; TenantContext gelen_efatura* tablolarını
 *       körlemesine doldurmaz.
 *
 * Veritabanı gerektirmez: kaynak denetimi.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);
$sonuclar = [];

function kontrol(string $ad, bool $gecti, string $detay = ''): void
{
    global $sonuclar;
    $sonuclar[] = ['ad' => $ad, 'ok' => $gecti, 'detay' => $detay];
}

function oku(string $goreliYol): string
{
    global $kok;
    return (string)@file_get_contents($kok . '/' . $goreliYol);
}

function kodSadece(string $kaynak): string
{
    $cikti = '';
    foreach (token_get_all($kaynak) as $token) {
        if (is_array($token)) {
            if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                continue;
            }
            $cikti .= $token[1];
            continue;
        }
        $cikti .= $token;
    }
    return $cikti;
}

function metotGovdesi(string $kod, string $metot): string
{
    $desen = '/function\s+' . preg_quote($metot, '/') . '\s*\([^)]*\)\s*(?::\s*\??[A-Za-z_\\\\|]+\s*)?\{/';
    if (!preg_match($desen, $kod, $m, PREG_OFFSET_CAPTURE)) {
        return '';
    }
    $i = $m[0][1] + strlen($m[0][0]);
    $baslangic = $i;
    $derinlik = 1;
    $n = strlen($kod);
    for (; $i < $n && $derinlik > 0; $i++) {
        if ($kod[$i] === '{') {
            $derinlik++;
        } elseif ($kod[$i] === '}') {
            $derinlik--;
        }
    }
    return substr($kod, $baslangic, $i - $baslangic - 1);
}

// ── K4 ──────────────────────────────────────────────────────────────────────
$ctrl = kodSadece(oku('app/controllers/NakitController.php'));
$govde = metotGovdesi($ctrl, 'gelen_e_faturalar');
kontrol('K4: gelen_e_faturalar() bulundu', $govde !== '');

$catchPos = strpos($govde, 'catch (Throwable');
$catch = $catchPos === false ? '' : substr($govde, $catchPos);
kontrol('K4: catch bloğu bulundu', $catch !== '');

kontrol(
    'K4: catch içinde koşulsuz (dal ayrımsız) kendine yönlendirme yok',
    // redirect('nakit/gelen-e-faturalar') yalnızca alt aksiyon kontrolünden SONRA gelmeli
    $catch !== '' && strpos($catch, "redirect('nakit/gelen-e-faturalar')") !== false
        && strpos($catch, "redirect('nakit/gelen-e-faturalar')") > strpos($catch, 'GELEN_EFATURA_ALT_AKSIYONLAR')
);
kontrol(
    'K4: export dalında yeniden fırlatma (merkezi yakalayıcı) var',
    (bool)preg_match("/\\\$action\s*===\s*'export'\s*\)\s*\{\s*throw\s+\\\$e;/", $catch)
);
kontrol(
    'K4: liste dalı hata sayfası render eder ve return eder (yönlendirmez)',
    (bool)preg_match('/!in_array\(\$action,\s*self::GELEN_EFATURA_ALT_AKSIYONLAR,\s*true\)\)\s*\{\s*\$this->gelenEFaturaIndexHataSayfasi\(\$mesaj\);\s*return;/', $catch)
);
kontrol('K4: flash mesajı kullaniciHataMesaji ile üretilir', strpos($catch, 'kullaniciHataMesaji($e') !== false);
kontrol('K4: catch içinde ham $e->getMessage() flash/ekrana verilmez', !preg_match('/setFlash\([^;]*getMessage\(\)/', $catch));

$hataSayfa = metotGovdesi($ctrl, 'gelenEFaturaIndexHataSayfasi');
kontrol('K4: hata sayfası HTTP 500 verir', strpos($hataSayfa, 'http_response_code(500)') !== false);
kontrol('K4: hata sayfası redirect içermez', $hataSayfa !== '' && strpos($hataSayfa, 'redirect(') === false);
kontrol(
    'K4: hata sayfası veri sorgusu yapmaz (aynı hata tekrar etmesin)',
    $hataSayfa !== '' && strpos($hataSayfa, '$this->gelenEFatura->') === false && strpos($hataSayfa, 'new KasaHesap') === false
);
kontrol(
    'K4: alt aksiyon listesi dispatcher dallarını kapsar',
    (bool)preg_match("/GELEN_EFATURA_ALT_AKSIYONLAR\s*=\s*\[[^\]]*'detay'[^\]]*'odeme-ekle'[^\]]*'not-ekle'[^\]]*'iptal'/s", $ctrl)
);

// ── Y3 ──────────────────────────────────────────────────────────────────────
$model = kodSadece(oku('app/models/GelenEFatura.php'));
$kurucu = metotGovdesi($model, '__construct');
kontrol('Y3: kurucu bulundu', $kurucu !== '');
kontrol(
    'Y3: kurucu ensureTables()\'ı koşulsuz çağırmaz (Schema bayrağı kapısı)',
    strpos($kurucu, 'Schema::bayrakGuncelMi') !== false
        && (bool)preg_match('/if\s*\([^{]*bayrakGuncelMi[^{]*\{\s*\$this->ensureTables\(\);/s', $kurucu)
);
kontrol('Y3: kurucuda kapı dışında ALTER/UPDATE/CREATE yok', !preg_match('/ALTER\s+TABLE|UPDATE\s|CREATE\s+TABLE/i', $kurucu));

$ensure = metotGovdesi($model, 'ensureTables');
kontrol(
    'Y3: ensureTables() açık transaction varken DDL çalıştırmaz',
    (bool)preg_match('/^\s*if\s*\(\$this->db->inTransaction\(\)\)\s*\{\s*return;\s*\}/', $ensure)
);
kontrol('Y3: ensureTables() sonunda bayrak işaretlenir', strpos($ensure, 'Schema::bayrakIsaretle') !== false);

kontrol(
    'Y3: aktif şirkete körlemesine atama yok (SET company_id = :cid WHERE company_id IS NULL, tek-şirket kapısı dışında)',
    // tek kullanım izinli: count($sirketler) === 1 kapısı içindeki tablo döngüsü
    substr_count($model, 'SET company_id = :cid WHERE company_id IS NULL') <= 1
        && !preg_match('/activeCompanyId\(\)[^;]*;\s*\$periodId[^;]*activePeriodId\(\)[^;]*;\s*\$this->db->query\("UPDATE gelen_efaturalar SET company_id/s', $model)
);
$tenantKolon = metotGovdesi($model, 'ensureTenantColumns');
kontrol(
    'Y3: ensureTenantColumns() artık aktif şirket/dönem okumaz ve UPDATE yapmaz',
    $tenantKolon !== '' && strpos($tenantKolon, 'TenantContext::active') === false && stripos($tenantKolon, 'UPDATE') === false
);
$geriDoldur = metotGovdesi($model, 'kiraciGeriDoldur');
kontrol('Y3: geri-doldurma aktif şirket/döneme başvurmaz', $geriDoldur !== '' && strpos($geriDoldur, 'TenantContext::active') === false);
kontrol('Y3: tek-şirket kapısı (count === 1) var', (bool)preg_match('/count\(\$sirketler\)\s*===\s*1/', $geriDoldur));
kontrol('Y3: batch / kullanıcı tek şirketi / tarih-dönem eşlemesi kullanılır',
    strpos($geriDoldur, 'import_batch_id') !== false
    && strpos($geriDoldur, 'user_companies') !== false
    && strpos($geriDoldur, 'accounting_periods') !== false
    && strpos($geriDoldur, 'BETWEEN ap.start_date AND ap.end_date') !== false
);
kontrol('Y3: atanamayan kayıt sayısı error_log\'a yazılır', strpos($geriDoldur, 'error_log(') !== false && strpos($geriDoldur, 'atanamadı') !== false);

$tenant = kodSadece(oku('app/core/TenantContext.php'));
kontrol(
    'Y3: TenantContext genel geri-doldurması gelen_efatura* tablolarını atlar (company + period)',
    substr_count($tenant, "str_starts_with(\$table, 'gelen_efatura')") >= 2
);

$basarisiz = array_values(array_filter($sonuclar, fn($s) => !$s['ok']));
foreach ($sonuclar as $s) {
    echo ($s['ok'] ? '[PASS] ' : '[FAIL] ') . $s['ad'] . "\n";
}
echo "\nToplam kontrol: " . count($sonuclar) . "\nBaşarısız:      " . count($basarisiz) . "\n\n";
if (empty($basarisiz)) {
    echo "PASSED - Tüm kontroller geçti.\n";
    exit(0);
}
echo "FAILED - Aşağıdaki kontroller başarısız:\n";
foreach ($basarisiz as $s) {
    echo "  - {$s['ad']}\n";
}
exit(1);
