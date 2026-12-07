<?php
/**
 * Regresyon testi: çekirdek tabloların şeması (K1) + şema sürümü kapısı (O3).
 * --------------------------------------------------------------------------
 * Çalıştırma:  php tests/regression/cekirdek_sema_invariants.php
 * Çıkış kodu:  0 = tüm kontroller PASSED, 1 = en az bir FAILED.
 *
 * Arka plan: 16 çekirdek tablo (cariler, faturalar, stok, kasa, masraf,
 * personel, varyant …) hiçbir kod yolunda oluşturulmuyordu; boş bir
 * veritabanında panel sayfalarının yarısı çöküyordu. Tanımlar artık
 * app/core/Schema.php içinde; db/schema.sql ondan üretilir.
 *
 * KORUNAN İLKELER
 *  1) db/schema.sql 16 çekirdek tabloyu + marka betiklerinin ihtiyaç duyduğu
 *     site_settings/site_urunler/site_galeri/users tablolarını içerir ve
 *     Schema::sqlDosyasi() çıktısıyla BİREBİR aynıdır (tek kaynak).
 *  2) schema.sql yalnızca CREATE TABLE IF NOT EXISTS içerir (eski şemaya zararsız).
 *  3) Kodda bu tablolara INSERT/UPDATE edilen her kolon ($db->insert/update
 *     veri dizileri, modellerin $fillable listeleri, ham INSERT INTO (…)) ve
 *     modellerin çalışma anında eklediği her kolon (ALTER TABLE … ADD COLUMN,
 *     addColumnIfMissing) şemada tanımlıdır.
 *  4) TenantContext'in company_id/period_id kolonları ve idx_{tablo}_company /
 *     idx_{tablo}_period indeksleri ile tekil anahtarları şemada aynı adla var.
 *  5) ON DUPLICATE KEY kullanan urun_stok_depo için (urun_id, depo_id) tekil.
 *  6) Router, Schema::bootstrap()'i AuthGuard/Rbac/TenantContext'ten ÖNCE çağırır;
 *     bu üçü ağır kontrollerini Schema::guncelMi() kapısının arkasına alır.
 *
 * Veritabanı gerektirmez: kaynak denetimidir.
 */

$kok = dirname(__DIR__, 2);
require_once $kok . '/app/core/Schema.php';

/** @var array<int,array{ad:string,ok:bool,detay:string}> */
$sonuclar = [];

function kontrol(string $ad, bool $gecti, string $detay = ''): void
{
    global $sonuclar;
    $sonuclar[] = ['ad' => $ad, 'ok' => $gecti, 'detay' => $detay];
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

/** "[ ... ]" bloğunu (iç içe köşeli parantezleri sayarak) döndürür. */
function koseliBlok(string $metin, int $acilis): string
{
    $derinlik = 0;
    $n = strlen($metin);
    for ($i = $acilis; $i < $n; $i++) {
        if ($metin[$i] === '[') {
            $derinlik++;
        } elseif ($metin[$i] === ']') {
            $derinlik--;
            if ($derinlik === 0) {
                return substr($metin, $acilis, $i - $acilis + 1);
            }
        }
    }
    return '';
}

/** Dizi bloğundaki 'anahtar' => kalıplarından anahtarları çıkarır. */
function diziAnahtarlari(string $blok): array
{
    preg_match_all('/[\'"]([A-Za-z_][A-Za-z0-9_]*)[\'"]\s*=>/', $blok, $m);
    return $m[1];
}

$cekirdek = [
    'cariler', 'faturalar', 'fatura_kalemleri', 'urunler_hizmetler', 'kasa_banka',
    'kasa_hareketleri', 'masraflar', 'masraf_kategoriler', 'depolar', 'urun_stok_depo',
    'stok_hareketleri', 'personeller', 'personel_hareketleri', 'varyantlar',
    'varyant_degerleri', 'urun_varyant_degerleri',
];

// ═════════════════════════════════════════════════════════════════════
// 1) db/schema.sql — varlık, tek kaynak, idempotensi
// ═════════════════════════════════════════════════════════════════════

$sqlYolu = $kok . '/db/schema.sql';
$sql = is_file($sqlYolu) ? (string)file_get_contents($sqlYolu) : '';
kontrol('db/schema.sql var', $sql !== '');

$tablolar = Schema::tablolar();
foreach (array_merge($cekirdek, ['site_settings', 'site_urunler', 'site_galeri', 'users']) as $t) {
    kontrol("schema.sql '{$t}' tablosunu CREATE TABLE IF NOT EXISTS ile tanımlıyor",
        (bool)preg_match('/CREATE TABLE IF NOT EXISTS\s+`?' . $t . '`?\s*\(/', $sql) && isset($tablolar[$t]));
}

$normalize = static fn(string $s): string => trim(preg_replace('/\s+/', ' ', str_replace("\r\n", "\n", $s)));
kontrol('db/schema.sql, Schema::sqlDosyasi() çıktısıyla birebir aynı (yeniden üretilmemiş değişiklik yok)',
    $normalize($sql) === $normalize(Schema::sqlDosyasi()),
    "Yeniden üretin: php -r 'require \"app/core/Schema.php\"; echo Schema::sqlDosyasi();' > db/schema.sql");

$sqlKod = preg_replace('/^\s*--.*$/m', '', $sql);
$ifadeler = array_values(array_filter(array_map('trim', preg_split('/;\s*(\n|$)/', (string)$sqlKod))));
$zararsiz = true;
$kotu = '';
foreach ($ifadeler as $ifade) {
    if (!preg_match('/^(CREATE TABLE IF NOT EXISTS|SET NAMES)\b/i', $ifade)) {
        $zararsiz = false;
        $kotu = substr($ifade, 0, 80);
        break;
    }
}
kontrol('schema.sql yalnızca CREATE TABLE IF NOT EXISTS / SET NAMES içeriyor (eski şemaya zararsız)', $zararsiz, $kotu);
foreach ($tablolar as $ad => $ddl) {
    if (!str_starts_with(ltrim($ddl), 'CREATE TABLE IF NOT EXISTS')) {
        kontrol("Schema::tablolar()['{$ad}'] CREATE TABLE IF NOT EXISTS ile başlıyor", false);
    }
}

// Tablo → kolon kümesi (Schema tanımlarından)
$kolonlar = [];
$indeksler = [];
foreach ($tablolar as $ad => $ddl) {
    $govde = substr($ddl, strpos($ddl, '(') + 1);
    foreach (preg_split('/\n/', $govde) as $satir) {
        $satir = trim($satir);
        if (preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|CONSTRAINT|\))/i', $satir)) {
            if (preg_match('/^(UNIQUE KEY|KEY|INDEX)\s+`?(\w+)`?\s*\(([^)]*)\)/i', $satir, $m)) {
                $indeksler[$ad][$m[2]] = [
                    'unique' => stripos($m[1], 'UNIQUE') === 0,
                    'kolonlar' => array_map('trim', explode(',', str_replace('`', '', $m[3]))),
                ];
            }
            continue;
        }
        if (preg_match('/^`?([a-z_][a-z0-9_]*)`?\s+[A-Z]/', $satir, $m)) {
            $kolonlar[$ad][$m[1]] = $satir;
        }
    }
}

// ═════════════════════════════════════════════════════════════════════
// 2) Kodda yazılan her kolon şemada var mı?
// ═════════════════════════════════════════════════════════════════════

$dosyalar = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($kok . '/app', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
        $dosyalar[] = $f->getPathname();
    }
}
sort($dosyalar);

$tabloDeseni = implode('|', $cekirdek);
$yazilan = [];   // tablo => [kolon => [kaynak, ...]]
$ekle = static function (string $t, string $k, string $kaynak) use (&$yazilan): void {
    $yazilan[$t][$k][] = $kaynak;
};

foreach ($dosyalar as $dosya) {
    $rel = substr($dosya, strlen($kok) + 1);
    $kod = kodSadece((string)file_get_contents($dosya));
    // Fonksiyon gövdelerine böl (değişken veri dizileri aynı fonksiyonda aranır)
    $parcalar = preg_split('/\bfunction\s+\w+\s*\(/', $kod);
    foreach ($parcalar as $govde) {
        // a) $db->insert/update('tablo', [ ... ]) veya ('tablo', $degisken)
        if (preg_match_all('/->(insert|update)\(\s*[\'"](' . $tabloDeseni . ')[\'"]\s*,\s*(\[|\$\w+)/', $govde, $mm, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $t = $m[2][0];
                if ($m[3][0] === '[') {
                    foreach (diziAnahtarlari(koseliBlok($govde, $m[3][1])) as $k) {
                        $ekle($t, $k, $rel);
                    }
                    continue;
                }
                $degisken = $m[3][0];
                if (preg_match_all('/' . preg_quote($degisken, '/') . '\s*=\s*\[/', $govde, $vm, PREG_OFFSET_CAPTURE)) {
                    foreach ($vm[0] as $v) {
                        foreach (diziAnahtarlari(koseliBlok($govde, $v[1] + strlen($v[0]) - 1)) as $k) {
                            $ekle($t, $k, $rel . ' (' . $degisken . ')');
                        }
                    }
                }
                if (preg_match_all('/' . preg_quote($degisken, '/') . '\[[\'"]([A-Za-z_]\w*)[\'"]\]\s*=(?!=)/', $govde, $vm)) {
                    foreach ($vm[1] as $k) {
                        $ekle($t, $k, $rel . ' (' . $degisken . '[])');
                    }
                }
            }
        }
        // b) Ham INSERT INTO tablo (kolonlar)
        if (preg_match_all('/INSERT\s+(?:IGNORE\s+)?INTO\s+`?(' . $tabloDeseni . ')`?\s*\(([^)]*)\)/i', $govde, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                foreach (array_map('trim', explode(',', str_replace('`', '', $m[2]))) as $k) {
                    if ($k !== '') {
                        $ekle($m[1], $k, $rel . ' (INSERT INTO)');
                    }
                }
            }
        }
        // c) Çalışma anı kolon eklemeleri: ALTER TABLE t ADD COLUMN c / addColumnIfMissing('t','c'
        if (preg_match_all('/ALTER TABLE\s+`?(' . $tabloDeseni . ')`?\s+ADD COLUMN\s+([a-z_][a-z0-9_]*)/i', $govde, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $ekle($m[1], $m[2], $rel . ' (ALTER)');
            }
        }
        if (preg_match_all('/addColumnIfMissing\(\s*[\'"](' . $tabloDeseni . ')[\'"]\s*,\s*[\'"](\w+)[\'"]/', $govde, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $ekle($m[1], $m[2], $rel . ' (addColumnIfMissing)');
            }
        }
        // d) ALTER TABLE t ADD COLUMN {$degisken}: aynı gövdedeki kolon listesi
        if (preg_match_all('/ALTER TABLE\s+`?(' . $tabloDeseni . ')`?\s+ADD COLUMN\s+\{?\$/', $govde, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                foreach (diziAnahtarlari($govde) as $k) {
                    $ekle($m[1], $k, $rel . ' (ALTER {$…})');
                }
                if (preg_match_all('/foreach\s*\(\s*(\[[^\]]*\])\s+as\s+\$\w+\s*\)/', $govde, $fm)) {
                    foreach ($fm[1] as $liste) {
                        preg_match_all('/[\'"](\w+)[\'"]/', $liste, $lm);
                        foreach ($lm[1] as $k) {
                            $ekle($m[1], $k, $rel . ' (ALTER foreach)');
                        }
                    }
                }
            }
        }
    }
}

// e) Modellerin $fillable listeleri (insert/update'e array_intersect_key ile giden kolonlar)
$fillableHaritasi = [
    'Cari.php'      => ['fillable' => 'cariler'],
    'Urun.php'      => ['fillable' => 'urunler_hizmetler'],
    'KasaHesap.php' => ['fillable' => 'kasa_banka'],
    'Masraf.php'    => ['fillable' => 'masraflar', 'katFillable' => 'masraf_kategoriler'],
    'Fatura.php'    => ['fillable' => 'faturalar', 'kalemFillable' => 'fatura_kalemleri'],
];
foreach ($fillableHaritasi as $dosya => $harita) {
    $kod = kodSadece((string)file_get_contents($kok . '/app/models/' . $dosya));
    foreach ($harita as $ozellik => $t) {
        if (!preg_match('/private\s+array\s+\$' . $ozellik . '\s*=\s*\[/', $kod, $m, PREG_OFFSET_CAPTURE)) {
            kontrol("{$dosya} \${$ozellik} bulunabildi", false);
            continue;
        }
        $blok = koseliBlok($kod, $m[0][1] + strlen($m[0][0]) - 1);
        preg_match_all('/[\'"](\w+)[\'"]/', $blok, $lm);
        foreach ($lm[1] as $k) {
            $ekle($t, $k, "app/models/{$dosya} (\${$ozellik})");
        }
    }
}

// f) Veriyi süzmeden insert/update'e geçiren model (Depo::ekle/guncelle): denetleyicideki diziler
$depoKod = kodSadece((string)file_get_contents($kok . '/app/controllers/DepoController.php'));
if (preg_match_all('/->depo->(?:ekle|guncelle)\(\s*(?:\$\w+\s*,\s*)?\[/', $depoKod, $mm, PREG_OFFSET_CAPTURE)) {
    foreach ($mm[0] as $m) {
        foreach (diziAnahtarlari(koseliBlok($depoKod, $m[1] + strlen($m[0]) - 1)) as $k) {
            $ekle('depolar', $k, 'app/controllers/DepoController.php (Depo::ekle/guncelle)');
        }
    }
}

// Bilinçli olarak şemada OLMAYAN, kodun varlığını kontrol ederek kullandığı kolonlar.
$istisnalar = [
    // GelenEFatura columnExists() ile korunuyor ama yine de şemada var — istisna yok.
];

$eksikToplam = 0;
foreach ($cekirdek as $t) {
    kontrol("kodda '{$t}' için yazılan kolonlar bulundu (çıkarıcı çalışıyor)", !empty($yazilan[$t]));
    foreach (($yazilan[$t] ?? []) as $k => $kaynaklar) {
        if (isset($kolonlar[$t][$k]) || in_array("{$t}.{$k}", $istisnalar, true)) {
            continue;
        }
        $eksikToplam++;
        kontrol("{$t}.{$k} şemada tanımlı", false, 'Kullanan: ' . implode(', ', array_unique($kaynaklar)));
    }
}
kontrol('kodda yazılan tüm çekirdek kolonlar şemada tanımlı', $eksikToplam === 0, "{$eksikToplam} eksik kolon");

// ═════════════════════════════════════════════════════════════════════
// 3) TenantContext ile uyum (kolon/indeks adları)
// ═════════════════════════════════════════════════════════════════════

$tcKod = kodSadece((string)file_get_contents($kok . '/app/core/TenantContext.php'));
$sabit = static function (string $ad) use ($tcKod): array {
    if (!preg_match('/const\s+' . $ad . '\s*=\s*\[/', $tcKod, $m, PREG_OFFSET_CAPTURE)) {
        return [];
    }
    preg_match_all('/[\'"](\w+)[\'"]/', koseliBlok($tcKod, $m[0][1] + strlen($m[0][0]) - 1), $lm);
    return $lm[1];
};
$sirketTablolari = $sabit('COMPANY_TABLES');
$donemTablolari = $sabit('PERIOD_TABLES');
kontrol('TenantContext::COMPANY_TABLES okunabildi', count($sirketTablolari) > 10);
foreach (array_intersect($cekirdek, $sirketTablolari) as $t) {
    kontrol("{$t}: company_id + idx_{$t}_company", isset($kolonlar[$t]['company_id']) && isset($indeksler[$t]["idx_{$t}_company"]));
}
foreach (array_intersect($cekirdek, $donemTablolari) as $t) {
    kontrol("{$t}: period_id + idx_{$t}_period", isset($kolonlar[$t]['period_id']) && isset($indeksler[$t]["idx_{$t}_period"]));
}
// TenantContext'in eklediği tekil anahtarlar aynı adla/kolonlarla var
if (preg_match_all("/addUniqueIndex\('(\w+)',\s*'(\w+)',\s*'([^']+)'\)/", $tcKod, $mm, PREG_SET_ORDER)) {
    foreach ($mm as $m) {
        if (!in_array($m[1], $cekirdek, true)) {
            continue;
        }
        $beklenen = array_map('trim', explode(',', $m[3]));
        $var = $indeksler[$m[1]][$m[2]] ?? null;
        kontrol("{$m[1]}.{$m[2]} tekil anahtarı TenantContext ile aynı",
            $var !== null && $var['unique'] && $var['kolonlar'] === $beklenen);
    }
}

// ═════════════════════════════════════════════════════════════════════
// 4) Modellerin dayandığı özel yapılar
// ═════════════════════════════════════════════════════════════════════

$tekilUsd = false;
foreach (($indeksler['urun_stok_depo'] ?? []) as $ix) {
    if ($ix['unique'] && array_slice($ix['kolonlar'], 0, 2) === ['urun_id', 'depo_id']) {
        $tekilUsd = true;
    }
}
kontrol('urun_stok_depo (urun_id, depo_id) tekil — Urun::stokHareketiEkle ON DUPLICATE KEY UPDATE', $tekilUsd);

kontrol("personel_hareketleri.tip ENUM 'sgk' içeriyor (yoksa Personel/Masraf her istekte MODIFY atar)",
    str_contains($kolonlar['personel_hareketleri']['tip'] ?? '', "'sgk'"));
foreach (['belge_tipi', 'durum'] as $k) {
    kontrol("faturalar.{$k} VARCHAR (ENUM değil — bkz. faturalar_enum_esnek)",
        stripos($kolonlar['faturalar'][$k] ?? '', 'VARCHAR') !== false);
}
kontrol('faturalar.fatura_no_aktif sanal kolonu + uq_faturalar_no_aktif (Fatura::ensureFaturaNoTekilligi ile aynı)',
    isset($kolonlar['faturalar']['fatura_no_aktif'], $indeksler['faturalar']['uq_faturalar_no_aktif'])
    && $indeksler['faturalar']['uq_faturalar_no_aktif']['unique']);
foreach (['idx_fk_fatura' => 'fatura_kalemleri', 'idx_fk_urun' => 'fatura_kalemleri', 'idx_faturalar_cari' => 'faturalar',
          'idx_kh_cari' => 'kasa_hareketleri', 'idx_kh_kasa' => 'kasa_hareketleri', 'idx_sh_urun' => 'stok_hareketleri'] as $ix => $t) {
    kontrol("{$t}.{$ix} modellerin ensure* indeksiyle aynı adla var", isset($indeksler[$t][$ix]));
}
foreach ($kolonlar as $t => $kl) {
    foreach ($kl as $k => $tanim) {
        if (stripos($tanim, 'NOT NULL') !== false && stripos($tanim, 'DEFAULT') === false
            && stripos($tanim, 'AUTO_INCREMENT') === false
            && !in_array("{$t}.{$k}", [
                'cariler.unvan', 'urunler_hizmetler.ad', 'depolar.ad', 'kasa_banka.hesap_adi',
                'masraf_kategoriler.ad', 'personeller.ad', 'varyantlar.ad', 'varyant_degerleri.deger',
                'varyant_degerleri.varyant_id', 'urun_varyant_degerleri.urun_id', 'urun_varyant_degerleri.varyant_deger_id',
                'urun_stok_depo.urun_id', 'urun_stok_depo.depo_id', 'stok_hareketleri.urun_id',
                'fatura_kalemleri.fatura_id', 'faturalar.belge_tipi', 'personel_hareketleri.personel_id',
                'personel_hareketleri.tip', 'schema_meta.meta_key',
                'users.username', 'users.password_hash', 'users.full_name', 'site_settings.setting_key',
                'site_urunler.ad_tr', 'site_urunler.gorsel', 'site_galeri.gorsel',
            ], true)) {
            kontrol("{$t}.{$k} NOT NULL ise DEFAULT'u var (strict modda atlanan alan INSERT'i bozmasın)", false, $tanim);
        }
    }
}

// site_urunler/site_settings: SiteIcerik tanımlarıyla aynı kolon kümesi
$siKod = kodSadece((string)file_get_contents($kok . '/app/models/SiteIcerik.php'));
foreach (['site_settings', 'site_urunler', 'site_galeri'] as $t) {
    if (!preg_match('/CREATE TABLE IF NOT EXISTS ' . $t . ' \((.*?)\) ENGINE/s', $siKod, $m)) {
        kontrol("SiteIcerik {$t} tanımı bulundu", false);
        continue;
    }
    $beklenen = [];
    foreach (preg_split('/\n/', $m[1]) as $satir) {
        if (preg_match('/^\s*([a-z_][a-z0-9_]*)\s+[A-Z]/', $satir, $km)) {
            $beklenen[$km[1]] = preg_replace('/\s+/', ' ', trim(rtrim(trim($satir), ',')));
        }
    }
    if ($t === 'site_urunler' && preg_match_all("/'(\w+)'\s*=>\s*\"ALTER TABLE site_urunler ADD COLUMN \\1 ([^\"]*?)(?: AFTER \w+)?\"/", $siKod, $am, PREG_SET_ORDER)) {
        foreach ($am as $a) {
            $beklenen[$a[1]] = $a[1] . ' ' . $a[2];
        }
    }
    $sema = array_map(static fn($s) => preg_replace('/\s+/', ' ', rtrim(trim($s), ',')), $kolonlar[$t] ?? []);
    $farklar = [];
    foreach ($beklenen as $k => $tanim) {
        if (!isset($sema[$k]) || strcasecmp($sema[$k], $tanim) !== 0) {
            $farklar[] = $k;
        }
    }
    foreach (array_diff(array_keys($sema), array_keys($beklenen)) as $k) {
        $farklar[] = '+' . $k;
    }
    kontrol("{$t} tanımı SiteIcerik.php ile birebir aynı", $farklar === [], implode(', ', $farklar));
}

// ═════════════════════════════════════════════════════════════════════
// 5) Bootstrap sırası ve şema sürümü kapısı
// ═════════════════════════════════════════════════════════════════════

$router = kodSadece((string)file_get_contents($kok . '/app/core/Router.php'));
$pSchema = strpos($router, 'Schema::bootstrap()');
$pAuth = strpos($router, 'AuthGuard::bootstrap()');
$pRbac = strpos($router, 'Rbac::bootstrap()');
$pTenant = strpos($router, 'TenantContext::bootstrap()');
kontrol('Router: Schema::bootstrap() AuthGuard/Rbac/TenantContext bootstrap\'inden ÖNCE',
    $pSchema !== false && $pAuth !== false && $pSchema < $pAuth && $pSchema < $pRbac && $pSchema < $pTenant);
kontrol('Router: imza tüm bootstrap\'lerden SONRA yazılıyor (Schema::isaretle)',
    ($pIsaret = strpos($router, 'Schema::isaretle()')) !== false && $pIsaret > $pTenant);

$index = (string)file_get_contents($kok . '/public/index.php');
$iSchema = strpos($index, "/Schema.php'");
kontrol('public/index.php Schema.php\'yi Database.php\'den sonra, Router.php\'den önce yüklüyor',
    $iSchema !== false && $iSchema > strpos($index, "/Database.php'") && $iSchema < strpos($index, "/Router.php'"));

foreach (['AuthGuard', 'Rbac', 'TenantContext'] as $sinif) {
    $kod = kodSadece((string)file_get_contents($kok . "/app/core/{$sinif}.php"));
    preg_match('/function bootstrap\(\)[^{]*\{(.*?)\n    \}/s', $kod, $m);
    $kapiVar = isset($m[1]) && (str_contains($m[1], 'Schema::guncelMi()')
        || (str_contains($m[1], 'self::semaGuncelMi()') && str_contains($kod, 'Schema::guncelMi()')));
    kontrol("{$sinif}::bootstrap() ağır kontrolleri Schema::guncelMi() kapısının arkasında", $kapiVar);
}

$schemaKod = kodSadece((string)file_get_contents($kok . '/app/core/Schema.php'));
preg_match('/function uygula\(\)[^{]*\{(.*?)\n    \}/s', $schemaKod, $m);
kontrol('Schema::uygula() açık transaction içinde DDL çalıştırmıyor', isset($m[1]) && str_contains($m[1], 'inTransaction()'));
preg_match('/function kodOzeti\(\)[^{]*\{(.*?)\n    \}/s', $schemaKod, $m);
kontrol('Şema imzası AuthGuard/Rbac/TenantContext/Schema dosya özetini içeriyor (değişince kontroller yeniden çalışır)',
    isset($m[1]) && str_contains($m[1], "'AuthGuard.php'") && str_contains($m[1], "'Rbac.php'")
    && str_contains($m[1], "'TenantContext.php'") && str_contains($m[1], "'Schema.php'"));

// ═════════════════════════════════════════════════════════════════════

$basarili = 0;
$basarisiz = [];
echo "=== Çekirdek şema (K1) + şema sürümü kapısı (O3) regresyon testi ===\n\n";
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
