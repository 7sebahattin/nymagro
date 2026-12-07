<?php
/**
 * Regresyon testi: iç içe transaction'da sessiz kısmi kayıt (K2).
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/ic_ice_transaction_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Arka plan:
 *   Database::begin() bir derinlik sayacı tutuyordu ama rollBack() hangi
 *   seviyeden çağrılırsa çağrılsın sayacı 0'a çekip GERÇEK işlemi geri
 *   alıyordu. Urun::stokHareketiEkle() kendi begin()'ini açıp hata hâlinde
 *   rollBack() + "return false" yapıyor (istisnayı yutuyor), Fatura::ekle()/
 *   guncelle()/reverseStockAndBalance() bu dönüşü kontrol etmiyordu. Sonuç:
 *   fatura başlığı ve önceki kalemler geri alınıyor, sonraki kalemler
 *   autocommit ile yetim kalıyor, dış commit() sessizce false dönüyor ve
 *   kullanıcıya "Fatura kaydedildi" deniyordu.
 *
 * Bu testin koruduğu sözleşme:
 *   1) Database: iç seviyede begin → SAVEPOINT, iç rollBack → ROLLBACK TO
 *      SAVEPOINT (dış işlem açık kalır), iç commit → RELEASE SAVEPOINT; en dış
 *      seviye gerçek BEGIN/COMMIT/ROLLBACK. rollBack() sayacı asla topluca
 *      sıfırlamaz. commit() başarısızlığı istisnadır (sessiz false yok).
 *      Sunucuda işlem kaybolduysa (DDL örtük commit, deadlock) query()
 *      istisna fırlatır — dış kod autocommit'e düşüp yazmaya devam edemez.
 *   2) Urun::stokHareketiEkle(): hata yutulmaz — rollBack sonrası istisna
 *      yeniden fırlatılır; "stok takibi yok" kapısı aynen (true) kalır.
 *   3) Çağıranlar: Fatura akışları istisnayı tüm işlemi geri alarak yukarı
 *      taşır; Urun/Depo kontrolcüleri stok hatasında "başarılı" demez.
 *   4) db/teshis_yetim_kayitlar.sql yalnızca SELECT içerir.
 *
 * Veritabanı gerektirmez: kaynak denetimi. Gerçek MariaDB davranışı için
 * bkz. tests/integration/ic_ice_transaction_test.php.
 */

declare(strict_types=1);

$kok = dirname(__DIR__, 2);

/** @var array<int,array{ad:string,ok:bool,detay:string}> */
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

/** Yorumları ayıklar; kaynak denetimi yalnızca gerçek kodu görsün diye. */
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

/** Metot gövdesini süslü parantez sayarak çıkarır. */
function metotGovdesi(string $kod, string $metot): string
{
    $desen = '/function\s+' . preg_quote($metot, '/') . '\s*\([^)]*\)\s*(?::\s*\??[A-Za-z_\\\\|]+\s*)?\{/';
    if (!preg_match($desen, $kod, $m, PREG_OFFSET_CAPTURE)) {
        return '';
    }
    $baslangic = $m[0][1] + strlen($m[0][0]);
    $derinlik = 1;
    $i = $baslangic;
    $len = strlen($kod);
    while ($i < $len && $derinlik > 0) {
        if ($kod[$i] === '{') {
            $derinlik++;
        } elseif ($kod[$i] === '}') {
            $derinlik--;
        }
        $i++;
    }
    return substr($kod, $baslangic, $i - $baslangic - 1);
}

/**
 * $kod içinde $igne'nin her geçişinin bir try { ... } bloğunda olduğunu ve
 * o try'ın catch (Throwable ...) ile kapandığını kaba ama yeterli biçimde
 * doğrular: geçişten önceki en yakın "try {" ile geçiş arasında başka bir
 * "catch (" olmamalı, geçişten sonraki ilk "catch (" Throwable yakalamalı.
 */
function hepsiTryCatchIcinde(string $kod, string $igne): array
{
    $hatalar = [];
    $ofset = 0;
    $sayi = 0;
    while (($pos = strpos($kod, $igne, $ofset)) !== false) {
        $sayi++;
        $once = substr($kod, 0, $pos);
        $tryPos = strrpos($once, 'try {');
        $catchOnce = strrpos($once, 'catch (');
        $sonra = substr($kod, $pos);
        $ilkCatch = preg_match('/catch\s*\(\s*\\\\?(Throwable|Exception)\b/', $sonra, $m) ? $m[1] : '';
        if ($tryPos === false || ($catchOnce !== false && $catchOnce > $tryPos)) {
            $hatalar[] = "#{$sayi}: try bloğu içinde değil";
        } elseif ($ilkCatch !== 'Throwable') {
            $hatalar[] = "#{$sayi}: sonraki catch Throwable değil ({$ilkCatch})";
        }
        $ofset = $pos + strlen($igne);
    }
    return [$sayi, $hatalar];
}

$dbKod        = kodSadece(oku('app/core/Database.php'));
$urunKod      = kodSadece(oku('app/models/Urun.php'));
$faturaKod    = kodSadece(oku('app/models/Fatura.php'));
$aktarimKod   = kodSadece(oku('app/models/EBelgeAktarim.php'));
$urunCtrlKod  = kodSadece(oku('app/controllers/UrunController.php'));
$depoCtrlKod  = kodSadece(oku('app/controllers/DepoController.php'));
$teshisSql    = oku('db/teshis_yetim_kayitlar.sql');

// ═════════════════════════════════════════════════════════════════════
// 1) Database transaction semantiği
// ═════════════════════════════════════════════════════════════════════

$begin    = metotGovdesi($dbKod, 'begin');
$commit   = metotGovdesi($dbKod, 'commit');
$rollBack = metotGovdesi($dbKod, 'rollBack');
$query    = metotGovdesi($dbKod, 'query');
$alive    = metotGovdesi($dbKod, 'assertTransactionAlive');

kontrol('Database: begin/commit/rollBack gövdeleri bulundu',
    $begin !== '' && $commit !== '' && $rollBack !== '');
kontrol('Database::begin(): en dış seviye gerçek transaction başlatır',
    str_contains($begin, '$this->pdo->beginTransaction()'));
kontrol('Database::begin(): iç seviye SAVEPOINT açar',
    str_contains($begin, "'SAVEPOINT '"));
kontrol('Database::rollBack(): iç seviyede ROLLBACK TO SAVEPOINT kullanır',
    str_contains($rollBack, "'ROLLBACK TO SAVEPOINT '"));
kontrol('Database::rollBack(): derinlik sayacını topluca SIFIRLAMAZ (yalnızca bir seviye kapatır)',
    !preg_match('/transactionDepth\s*=\s*0\s*;/', $rollBack)
    && str_contains($rollBack, '$this->transactionDepth--'),
    'Eski hata: "$this->transactionDepth = 0" iç seviyeden dış işlemi de kapatıyordu.');
kontrol('Database::rollBack(): gerçek ROLLBACK yalnızca en dış seviyede (seviye 1)',
    (bool)preg_match('/if\s*\(\s*\$seviye\s*===\s*1\s*\)\s*\{\s*return\s+\$this->pdo->rollBack\(\)\s*;/', $rollBack));
kontrol('Database::rollBack(): açık işlem yokken istisna değil false döner (catch bloklarını maskelemez)',
    (bool)preg_match('/transactionDepth\s*<=\s*0\s*\)\s*\{\s*return\s+false\s*;/', $rollBack));
kontrol('Database::commit(): iç seviyede RELEASE SAVEPOINT',
    str_contains($commit, "'RELEASE SAVEPOINT '"));
kontrol('Database::commit(): açık işlem yokken sessiz false DÖNMEZ, istisna fırlatır',
    !preg_match('/return\s+false\s*;/', $commit)
    && (bool)preg_match('/transactionDepth\s*<=\s*0\s*\)\s*\{\s*throw\s+new\s+LogicException/', $commit));
kontrol('Database::commit(): gerçek COMMIT başarısızlığı yeniden fırlatılır',
    str_contains($commit, '$this->pdo->commit()') && (bool)preg_match('/catch\s*\(\s*Throwable\s+\$e\s*\)\s*\{.*throw\s+\$e\s*;/s', $commit));
kontrol('Database: sunucuda kaybolmuş işlem tespiti (pdo->inTransaction) istisna fırlatır',
    $alive !== '' && str_contains($alive, '!$this->pdo->inTransaction()') && str_contains($alive, 'throw new RuntimeException'));
kontrol('Database::query(): işlem kaybolduysa sorgu çalıştırılmaz (autocommit sızıntısı yok)',
    $query !== '' && strpos($query, 'assertTransactionAlive') !== false
    && strpos($query, 'assertTransactionAlive') < strpos($query, '->prepare('));
kontrol('Database::begin()/commit(): kaybolmuş işlemde savepoint açılmaz/commit edilmez',
    str_contains($begin, 'assertTransactionAlive') && str_contains($commit, 'assertTransactionAlive'));
kontrol('Database::inTransaction(): derinlik sayacına bakar (DDL korumaları için)',
    (bool)preg_match('/return\s+\$this->transactionDepth\s*>\s*0\s*;/', metotGovdesi($dbKod, 'inTransaction')));
kontrol('Database: DDL örtük commit uyarısı korunuyor',
    str_contains(oku('app/core/Database.php'), 'örtük')
    && str_contains(oku('app/core/Database.php'), 'DDL'));

// ═════════════════════════════════════════════════════════════════════
// 2) Urun::stokHareketiEkle()
// ═════════════════════════════════════════════════════════════════════

$stok = metotGovdesi($urunKod, 'stokHareketiEkle');
kontrol('stokHareketiEkle() gövdesi bulundu', $stok !== '');
kontrol('stokHareketiEkle(): hata hâlinde false DÖNMEZ (istisna yutulmaz)',
    !preg_match('/return\s+false\s*;/', $stok));
kontrol('stokHareketiEkle(): catch (Throwable) içinde rollBack() sonra throw $e',
    (bool)preg_match('/catch\s*\(\s*\\\\?Throwable\s+\$e\s*\)\s*\{\s*\$this->db->rollBack\(\)\s*;\s*throw\s+\$e\s*;\s*\}/', $stok));
kontrol('stokHareketiEkle(): begin() try bloğunun DIŞINDA (başarısız begin dış işlemi kapatmasın)',
    (bool)preg_match('/\$this->db->begin\(\)\s*;\s*try\s*\{/', $stok));
kontrol('stokHareketiEkle(): "stok takibi yok" kapısı aynen — true döner, begin()den önce',
    (bool)preg_match('/if\s*\(\s*!\s*\$this->stokTakipliMi\s*\(\s*\$urunId\s*\)\s*\)\s*\{\s*return\s+true\s*;/', $stok)
    && strpos($stok, 'stokTakipliMi') < strpos($stok, 'begin('));
kontrol('stokHareketiEkle(): Audit::log commit edilmiş seviyenin try bloğu DIŞINDA',
    strrpos($stok, 'Audit::log') > strrpos($stok, 'throw $e;'));

// ═════════════════════════════════════════════════════════════════════
// 3) Çağıranlar
// ═════════════════════════════════════════════════════════════════════

kontrol('Fatura: stokHareketiEkle dönüşüne dayalı sessiz akış yok (istisna ile ilerler)',
    !preg_match('/(if\s*\(\s*!?\s*\$uModel->stokHareketiEkle|=\s*\$uModel->stokHareketiEkle)/', $faturaKod));
foreach (['ekle', 'guncelle', 'iptalEt', 'onaylaEt', 'sil', 'fifoBakiyeleriYenidenHesapla'] as $m) {
    $g = metotGovdesi($faturaKod, $m);
    kontrol("Fatura::{$m}(): catch'te rollBack + throw (hata yukarı taşınır)",
        $g !== '' && (bool)preg_match('/catch\s*\(\s*\\\\?Throwable\s+\$e\s*\)\s*\{.*\$this->db->rollBack\(\)\s*;.*throw\s+\$e\s*;/s', $g));
}
kontrol('Fatura: catch korumaları Database derinliğine bakar (pdo()->inTransaction() değil)',
    !str_contains($faturaKod, 'pdo()->inTransaction()'),
    'Sunucu işlemi kendisi bitirmişse pdo()->inTransaction() false döner ve seviye kapatılmadan sayaç askıda kalırdı.');

[$n, $h] = hepsiTryCatchIcinde($urunCtrlKod, 'stokHareketiEkle(');
kontrol('UrunController: 3 stokHareketiEkle çağrısının hepsi try/catch (Throwable) içinde',
    $n === 3 && $h === [], "çağrı={$n} " . implode('; ', $h));
[$n, $h] = hepsiTryCatchIcinde($depoCtrlKod, 'stokHareketiEkle(');
kontrol('DepoController: sayım stokHareketiEkle çağrısı try/catch (Throwable) içinde',
    $n === 1 && $h === [], "çağrı={$n} " . implode('; ', $h));

$sayim = metotGovdesi($depoCtrlKod, 'sayimKaydet');
kontrol('DepoController::sayimKaydet(): sayım tek transaction (begin/commit/rollBack)',
    str_contains($sayim, '->begin()') && str_contains($sayim, '->commit()') && str_contains($sayim, '->rollBack()'));
kontrol('DepoController::sayimKaydet(): hata yolunda "başarılı" flash ÖNCE yönlendirme yapılır',
    (bool)preg_match("/catch\s*\(\s*Throwable[^)]*\)\s*\{[^}]*setFlash\('error'[^}]*redirect\(/s", $sayim));

$stokGiris = metotGovdesi($urunCtrlKod, 'stokGiris');
kontrol('UrunController::stokGiris(): başarı mesajı stokHareketiEkle ile aynı try içinde (hata → error flash)',
    (bool)preg_match("/try\s*\{\s*\\\$this->urun->stokHareketiEkle\([^;]*;\s*\\\$this->setFlash\('success'/", $stokGiris)
    && (bool)preg_match("/catch\s*\(\s*Throwable[^)]*\)\s*\{[^}]*setFlash\('error'/s", $stokGiris));
foreach (['kaydet', 'guncelle'] as $m) {
    $g = metotGovdesi($urunCtrlKod, $m);
    kontrol("UrunController::{$m}(): stok hatasında başarı mesajı verilmez (\$stokHatasi dalı)",
        str_contains($g, '$stokHatasi = true') && (bool)preg_match("/if\s*\(\s*\\\$stokHatasi\s*\)\s*\{[^}]*setFlash\('error'/s", $g));
}

$aktar = metotGovdesi($aktarimKod, 'aktar');
kontrol('EBelgeAktarim::aktar(): ek emniyet (derinlik 0 → hata) korunuyor',
    str_contains($aktar, '!$this->db->inTransaction()'));
kontrol('EBelgeAktarim::aktar(): catch\'te rollBack + throw',
    (bool)preg_match('/catch\s*\(\s*Throwable\s+\$e\s*\)\s*\{\s*\$this->db->rollBack\(\)\s*;.*throw\s+\$e\s*;/s', $aktar));

// ═════════════════════════════════════════════════════════════════════
// 4) Teşhis betiği: yalnızca okuma
// ═════════════════════════════════════════════════════════════════════

// Yorumlar ve string sabitleri ayıklanır ('CREATE' gibi değerler anahtar kelime sayılmasın).
$sqlKod = preg_replace(["/'(?:[^'\\\\]|\\\\.)*'/", '/--[^\n]*/'], ["''", ''], $teshisSql);
kontrol('db/teshis_yetim_kayitlar.sql mevcut ve SELECT içeriyor',
    $teshisSql !== '' && (bool)preg_match('/\bSELECT\b/i', (string)$sqlKod));
kontrol('db/teshis_yetim_kayitlar.sql yalnızca okur (DELETE/UPDATE/INSERT/DDL yok)',
    !preg_match('/\b(DELETE|UPDATE|INSERT|REPLACE|DROP|ALTER|TRUNCATE|CREATE|RENAME|GRANT)\b/i', (string)$sqlKod));
kontrol('db/teshis_yetim_kayitlar.sql faturası olmayan kalemleri ve fatura açıklamalı stok hareketlerini arar',
    str_contains((string)$sqlKod, 'FROM fatura_kalemleri') && str_contains((string)$sqlKod, 'FROM stok_hareketleri'));

// ═════════════════════════════════════════════════════════════════════
// Rapor
// ═════════════════════════════════════════════════════════════════════

$basarili = 0;
$basarisiz = [];
echo "=== İç içe transaction (K2) regresyon testi ===\n\n";
foreach ($sonuclar as $s) {
    if ($s['ok']) {
        $basarili++;
        continue;
    }
    $basarisiz[] = $s;
}

echo "Toplam kontrol: " . count($sonuclar) . "\n";
echo "Başarılı:       {$basarili}\n";
echo "Başarısız:      " . count($basarisiz) . "\n\n";

if (empty($basarisiz)) {
    echo "PASSED - Tüm kontroller geçti.\n";
    exit(0);
}

echo "FAILED - Aşağıdaki kontroller başarısız:\n\n";
foreach ($basarisiz as $s) {
    echo "  - {$s['ad']}\n";
    if ($s['detay'] !== '') {
        echo "      {$s['detay']}\n";
    }
}
exit(1);
