<?php
/**
 * OzelDosya — web kökü DIŞINDA, girişsiz erişilemeyen dosya deposu.
 * --------------------------------------------------------
 * Kapsam: cari dokümanları, masraf belgeleri, gelen e-fatura PDF'leri.
 * (Site görselleri: logo/favicon/ürün/avatar public/uploads altında HERKESE
 * AÇIK kalır; bu sınıf onlar için KULLANILMAZ.)
 *
 * Depo kökü: ROOT_PATH/storage/private  (web sunucusu public/ dizinini sunar;
 * ayrıca storage/.htaccess tüm erişimi reddeder).
 * DB'de saklanan yol, kökten itibaren GÖRELİ yoldur: 'cari-dokumanlar/1/5/ab12.pdf'.
 * Dosya yalnızca yetki + şirket kontrolü yapan indirme uçlarından sunulur.
 *
 * Eski kayıtlar (public/uploads/..., uploads/..., K3 hatasının yazdığı
 * public/public/uploads/...) coz() ile geriye uyumlu bulunur; tools/ozel_dosya_goc.php
 * bunları depoya taşır.
 */
final class OzelDosya
{
    public const TUR_CARI    = 'cari-dokumanlar';
    public const TUR_MASRAF  = 'masraflar';
    public const TUR_EFATURA = 'gelen-efaturalar';

    private const TURLER = [self::TUR_CARI, self::TUR_MASRAF, self::TUR_EFATURA];

    /** Tarayıcıda satır içi gösterilebilen güvenli türler; kalanı indirilir. */
    private const INLINE_MIME = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp',
    ];

    public static function kok(): string
    {
        return ROOT_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'private';
    }

    /**
     * Eski (genel erişimli) konumların 'uploads' kökleri.
     * @return string[]
     */
    public static function eskiKokler(): array
    {
        return [
            ROOT_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
            ROOT_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads',
        ];
    }

    /**
     * Yüklenen dosyayı depoya taşır. Dönen değer DB'ye yazılacak göreli yoldur.
     *
     * @param string[] $altSegmentler tür altındaki güvenli klasör adları (ör. [company, cari])
     */
    public static function kaydet(string $geciciYol, string $tur, array $altSegmentler, string $uzanti): string
    {
        [$hedef, $goreli] = self::hedefHazirla($tur, $altSegmentler, $uzanti);
        if (!is_uploaded_file($geciciYol) || !move_uploaded_file($geciciYol, $hedef)) {
            throw new RuntimeException('Dosya depoya taşınamadı.');
        }
        @chmod($hedef, 0640);
        return $goreli;
    }

    /**
     * Var olan (eski konumdaki) bir dosyayı depoya taşır (göç aracı için).
     * Aynı dosya sisteminde rename, değilse kopyala + sil. Dönen: göreli yol.
     */
    public static function tasi(string $kaynakYol, string $tur, array $altSegmentler, string $uzanti): string
    {
        if (!is_file($kaynakYol)) {
            throw new RuntimeException('Kaynak dosya bulunamadı.');
        }
        [$hedef, $goreli] = self::hedefHazirla($tur, $altSegmentler, $uzanti);
        if (!@rename($kaynakYol, $hedef)) {
            if (!copy($kaynakYol, $hedef)) {
                throw new RuntimeException('Dosya depoya taşınamadı.');
            }
            @unlink($kaynakYol);
        }
        @chmod($hedef, 0640);
        return $goreli;
    }

    /** Hedef klasörü (0750) güvenle hazırlar; [mutlak hedef dosya, göreli yol] döner. */
    private static function hedefHazirla(string $tur, array $altSegmentler, string $uzanti): array
    {
        if (!in_array($tur, self::TURLER, true)) {
            throw new InvalidArgumentException('Geçersiz dosya türü.');
        }
        $uzanti = strtolower($uzanti);
        if (!preg_match('/^[a-z0-9]{1,8}$/', $uzanti)) {
            throw new RuntimeException('Geçersiz dosya uzantısı.');
        }
        $parcalar = [$tur];
        foreach ($altSegmentler as $s) {
            $s = (string)$s;
            if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $s)) {
                throw new RuntimeException('Geçersiz klasör adı.');
            }
            $parcalar[] = $s;
        }

        $kok = self::kok();
        if (!is_dir($kok) && !mkdir($kok, 0750, true) && !is_dir($kok)) {
            throw new RuntimeException('Depolama klasörü oluşturulamadı.');
        }
        $kokReal = realpath($kok);
        $hedefDizin = $kok . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parcalar);
        if (!is_dir($hedefDizin) && !mkdir($hedefDizin, 0750, true) && !is_dir($hedefDizin)) {
            throw new RuntimeException('Depolama klasörü oluşturulamadı.');
        }
        $dizinReal = realpath($hedefDizin);
        if ($kokReal === false || $dizinReal === false || !self::icinde($dizinReal, $kokReal)) {
            throw new RuntimeException('Depolama yolu geçersiz.');
        }

        $ad = bin2hex(random_bytes(16)) . '.' . $uzanti;
        return [$dizinReal . DIRECTORY_SEPARATOR . $ad, implode('/', $parcalar) . '/' . $ad];
    }

    /** Depodaki göreli yolu siler (başarısız kayıt geri alımı için). */
    public static function sil(string $goreliYol): void
    {
        $mutlak = self::coz($goreliYol, null, false);
        if ($mutlak !== null) {
            @unlink($mutlak);
        }
    }

    /**
     * Göreli yolu mutlak dosya yoluna çözer; yoksa null. Önce özel depo, sonra
     * (geriye uyum) eski konumlar. Sonuç her zaman izinli köklerden birinin içindedir.
     *
     * @param string|null $tur       verilirse yol <kök>/<tür>/ altında olmak zorundadır
     * @param bool        $eskiDahil eski konumlara bakılsın mı
     */
    public static function coz(string $goreliYol, ?string $tur = null, bool $eskiDahil = true): ?string
    {
        $yol = str_replace('\\', '/', trim($goreliYol));
        if ($yol === '' || str_contains($yol, "\0")) {
            return null;
        }
        $yol = ltrim($yol, '/');
        foreach (explode('/', $yol) as $p) {
            if ($p === '..') {
                return null;
            }
        }

        $adaylar = [[self::kok(), $yol]];
        if ($eskiDahil) {
            // DB'de 'public/uploads/x', 'public/public/uploads/x' ya da 'uploads/x' olabilir.
            $eski = preg_replace('~^(public/)+~', '', $yol);
            $eski = preg_replace('~^uploads/~', '', (string)$eski);
            foreach (self::eskiKokler() as $k) {
                $adaylar[] = [$k, (string)$eski];
            }
        }

        foreach ($adaylar as [$kok, $goreli]) {
            $kokReal = realpath($kok);
            if ($kokReal === false) {
                continue;
            }
            $sinir = $tur !== null ? realpath($kokReal . DIRECTORY_SEPARATOR . $tur) : $kokReal;
            if ($sinir === false) {
                continue;
            }
            $real = realpath($kokReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $goreli));
            if ($real !== false && is_file($real) && $real !== $sinir && self::icinde($real, $sinir)) {
                return $real;
            }
        }
        return null;
    }

    /**
     * Dosyayı güvenli başlıklarla sunar ve çıkar.
     *
     * @param string $indirmeAdi kullanıcıya gösterilecek ad (orijinal ad)
     */
    public static function sun(string $mutlakYol, string $indirmeAdi): void
    {
        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $f = finfo_open(FILEINFO_MIME_TYPE);
            if ($f) {
                $m = finfo_file($f, $mutlakYol);
                finfo_close($f);
                if (is_string($m) && $m !== '') {
                    $mime = $m;
                }
            }
        }
        $inline = in_array($mime, self::INLINE_MIME, true);

        // Header injection / garip karakter temizliği
        $ad = preg_replace('/[\x00-\x1f\x7f"\\\\\/]+/u', '_', $indirmeAdi) ?? '';
        $ad = trim($ad);
        if ($ad === '' || $ad === '.' || $ad === '..') {
            $ad = 'dosya';
        }
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $ad) ?: 'dosya';

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
            . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($ad));
        header('Content-Length: ' . filesize($mutlakYol));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Cache-Control: private, no-store');
        readfile($mutlakYol);
        exit;
    }

    /** Standart 404 (yetki/şirket uyuşmazlığında aynı yanıt: varlık sızdırma). */
    public static function bulunamadi(): void
    {
        http_response_code(404);
        exit('Dosya bulunamadı.');
    }

    private static function icinde(string $yol, string $kok): bool
    {
        $yol = str_replace('\\', '/', $yol);
        $kok = rtrim(str_replace('\\', '/', $kok), '/');
        return $yol === $kok || str_starts_with($yol, $kok . '/');
    }
}
