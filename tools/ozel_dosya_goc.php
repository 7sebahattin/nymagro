<?php
/**
 * Özel dosya göç aracı
 * --------------------------------------------------------
 * Eski (web'den girişsiz erişilebilen) konumlardaki cari dokümanları, masraf
 * belgeleri ve gelen e-fatura PDF'lerini storage/private altına taşır ve DB
 * yollarını günceller.
 *
 * Taranan eski konumlar:
 *   public/uploads/{cari-dokumanlar|masraflar|gelen-efaturalar}/...
 *   public/public/uploads/...   (eski NakitController::storePdf hatasının yazdığı yer)
 *
 * ÇALIŞTIRMA (yalnızca sunucu terminalinden):
 *   php tools/ozel_dosya_goc.php             # varsayılan: --dry-run (hiçbir şey değişmez)
 *   php tools/ozel_dosya_goc.php --uygula    # gerçekten taşır + DB'yi günceller
 *
 * Güvenlidir/tekrar çalıştırılabilir: zaten depoda olan kayıtlar atlanır;
 * dosyası bulunamayanlar raporlanır ve DB'ye dokunulmaz. DB'de kaydı olmayan
 * (sahipsiz) eski dosyalar TAŞINMAZ, yalnızca listelenir — hâlâ herkese açıktır,
 * elle inceleyip silin/taşıyın.
 * public/uploads altındaki site görsellerine (logo, ürün, favicon, avatar) dokunmaz.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Bu araç yalnızca komut satırından çalıştırılabilir.\n");
}

require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/core/OzelDosya.php';

$uygula = in_array('--uygula', $argv, true);
if (in_array('--dry-run', $argv, true) && $uygula) {
    exit("--dry-run ve --uygula birlikte kullanılamaz.\n");
}
echo $uygula ? "MOD: UYGULA (dosyalar taşınacak, DB güncellenecek)\n" : "MOD: DRY-RUN (hiçbir şey değişmeyecek; gerçek için --uygula)\n";

$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET),
    DB_USER,
    DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

$ozet = [];   // tür => [tasinan, atlanan, sorunlu]
$sorunlar = [];
$kullanilanEski = []; // gerçek yol => true (DB'de kaydı olan eski dosyalar)

$uzantiAl = static function (string $yol, string $varsayilan): string {
    $e = strtolower(pathinfo($yol, PATHINFO_EXTENSION));
    return preg_match('/^[a-z0-9]{1,8}$/', $e) ? $e : $varsayilan;
};

/**
 * @param callable $guncelle fn(array $satir, string $yeniGoreli): void
 */
$isle = static function (string $tur, array $satirlar, callable $yolBul, callable $altSeg, callable $guncelle)
    use ($uygula, &$ozet, &$sorunlar, &$kullanilanEski, $uzantiAl): void {
    $ozet[$tur] = ['tasinan' => 0, 'atlanan' => 0, 'sorunlu' => 0];
    foreach ($satirlar as $r) {
        $id = (int)$r['id'];
        // Zaten özel depoda mı?
        $mevcut = $yolBul($r, false);
        if ($mevcut !== null) {
            $ozet[$tur]['atlanan']++;
            continue;
        }
        $kaynak = $yolBul($r, true);
        if ($kaynak === null) {
            $ozet[$tur]['sorunlu']++;
            $sorunlar[] = "[$tur #$id] dosya bulunamadı: " . ($r['_gosterim'] ?? '?');
            continue;
        }
        $kullanilanEski[$kaynak] = true;
        $segmentler = $altSeg($r);
        if ($segmentler === null) {
            $ozet[$tur]['sorunlu']++;
            $sorunlar[] = "[$tur #$id] şirket/üst kayıt belirlenemedi (company_id boş): $kaynak";
            continue;
        }
        if (!$uygula) {
            echo "  [dry-run] $tur #$id: $kaynak -> storage/private/$tur/...\n";
            $ozet[$tur]['tasinan']++;
            continue;
        }
        try {
            $yeni = OzelDosya::tasi($kaynak, $tur, $segmentler, $uzantiAl($kaynak, 'bin'));
            try {
                $guncelle($r, $yeni);
            } catch (Throwable $e) {
                // DB güncellenemediyse dosyayı eski yerine geri koy.
                $geri = OzelDosya::coz($yeni, $tur, false);
                if ($geri !== null) {
                    @rename($geri, $kaynak);
                }
                throw $e;
            }
            $ozet[$tur]['tasinan']++;
        } catch (Throwable $e) {
            $ozet[$tur]['sorunlu']++;
            $sorunlar[] = "[$tur #$id] taşınamadı ($kaynak): " . $e->getMessage();
        }
    }
};

// 1) Cari dokümanlar (dosya_yolu: 'public/uploads/cari-dokumanlar/..' | 'uploads/cari-dokumanlar/..' | yeni göreli)
$satirlar = $pdo->query("SELECT id, company_id, cari_id, dosya_yolu, dosya_ad FROM cari_dokumanlar")->fetchAll();
foreach ($satirlar as &$r) { $r['_gosterim'] = (string)$r['dosya_yolu']; } unset($r);
$isle(
    OzelDosya::TUR_CARI,
    $satirlar,
    static fn(array $r, bool $eskiDahil) => OzelDosya::coz((string)$r['dosya_yolu'], OzelDosya::TUR_CARI, $eskiDahil),
    static fn(array $r) => $r['company_id'] ? [(int)$r['company_id'], (int)$r['cari_id']] : null,
    static function (array $r, string $yeni) use ($pdo): void {
        $pdo->prepare("UPDATE cari_dokumanlar SET dosya_yolu = :y, dosya_ad = :a WHERE id = :id")
            ->execute([':y' => $yeni, ':a' => basename($yeni), ':id' => $r['id']]);
    }
);

// 2) Masraf belgeleri (DB'de yalnızca dosya_adi; konum masraflar/{masrafId}/{ad} ya da masraflar/{şirket}/{masrafId}/{ad})
$satirlar = $pdo->query(
    "SELECT b.id, b.masraf_id, b.dosya_adi, COALESCE(b.company_id, m.company_id) AS company_id
     FROM masraf_belgeler b LEFT JOIN masraflar m ON m.id = b.masraf_id"
)->fetchAll();
foreach ($satirlar as &$r) { $r['_gosterim'] = 'masraflar/' . $r['masraf_id'] . '/' . $r['dosya_adi']; } unset($r);
$isle(
    OzelDosya::TUR_MASRAF,
    $satirlar,
    static function (array $r, bool $eskiDahil): ?string {
        $ad = basename((string)$r['dosya_adi']);
        return ($r['company_id'] ? OzelDosya::coz('masraflar/' . (int)$r['company_id'] . '/' . (int)$r['masraf_id'] . '/' . $ad, OzelDosya::TUR_MASRAF, false) : null)
            ?? ($eskiDahil ? OzelDosya::coz('masraflar/' . (int)$r['masraf_id'] . '/' . $ad, OzelDosya::TUR_MASRAF, true) : null);
    },
    static fn(array $r) => $r['company_id'] ? [(int)$r['company_id'], (int)$r['masraf_id']] : null,
    static function (array $r, string $yeni) use ($pdo): void {
        $pdo->prepare("UPDATE masraf_belgeler SET dosya_adi = :a, company_id = COALESCE(company_id, :c) WHERE id = :id")
            ->execute([':a' => basename($yeni), ':c' => $r['company_id'], ':id' => $r['id']]);
    }
);

// 3) Gelen e-fatura PDF'leri (pdf_path: 'public/uploads/gelen-efaturalar/..' vb.)
$satirlar = $pdo->query("SELECT id, company_id, pdf_path FROM gelen_efaturalar WHERE pdf_path IS NOT NULL AND pdf_path <> ''")->fetchAll();
foreach ($satirlar as &$r) { $r['_gosterim'] = (string)$r['pdf_path']; } unset($r);
$isle(
    OzelDosya::TUR_EFATURA,
    $satirlar,
    static fn(array $r, bool $eskiDahil) => OzelDosya::coz((string)$r['pdf_path'], OzelDosya::TUR_EFATURA, $eskiDahil),
    static fn(array $r) => $r['company_id'] ? [(int)$r['company_id']] : null,
    static function (array $r, string $yeni) use ($pdo): void {
        $pdo->prepare("UPDATE gelen_efaturalar SET pdf_path = :y WHERE id = :id")->execute([':y' => $yeni, ':id' => $r['id']]);
    }
);

// 4) Eski konumlarda kalan, DB'de kaydı olmayan (sahipsiz) dosyalar — yalnızca raporlanır.
$sahipsiz = [];
foreach (OzelDosya::eskiKokler() as $kok) {
    foreach ([OzelDosya::TUR_CARI, OzelDosya::TUR_MASRAF, OzelDosya::TUR_EFATURA] as $tur) {
        $dizin = $kok . DIRECTORY_SEPARATOR . $tur;
        if (!is_dir($dizin)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dizin, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || $f->getFilename() === '.htaccess') {
                continue;
            }
            $real = $f->getRealPath();
            if ($real !== false && is_file($real) && !isset($kullanilanEski[$real])) {
                $sahipsiz[] = $real;
            }
        }
    }
}

echo "\n=== ÖZET ===\n";
foreach ($ozet as $tur => $o) {
    printf("%-18s taşınacak/taşınan: %d | zaten depoda: %d | sorunlu: %d\n", $tur, $o['tasinan'], $o['atlanan'], $o['sorunlu']);
}
if ($sorunlar) {
    echo "\n=== TAŞINAMAYANLAR ===\n" . implode("\n", $sorunlar) . "\n";
}
if ($sahipsiz) {
    echo "\n=== DB'DE KAYDI OLMAYAN ESKİ DOSYALAR (taşınmadı, hâlâ web'den erişilebilir olabilir) ===\n"
        . implode("\n", $sahipsiz) . "\n";
}
if (!$uygula) {
    echo "\nDry-run: hiçbir değişiklik yapılmadı. Uygulamak için: php tools/ozel_dosya_goc.php --uygula\n";
}
exit($sorunlar ? 2 : 0);
