<?php
/**
 * SiteIkon
 * --------------------------------------------------------
 * Site Yönetimi → Genel & İletişim → Favicon alanından yüklenen özel simgeyi
 * (site_settings.favicon_path) panelde, giriş ekranında, yazdırma sayfalarında,
 * public sitede ve PWA manifestlerinde TEK yerden kullandırır.
 *
 * NEDEN VAR
 * Önceden özel favicon yalnızca public site layout'una bağlıydı; panel, giriş,
 * yazdırma ve iki manifest (panel.webmanifest / site.webmanifest) hâlâ
 * public/ altındaki sabit yeşil stok dosyalara (favicon.ico, favicon-*.png,
 * apple-touch-icon.png, android-chrome-*.png) bakıyordu. Tarayıcı sekmesinde
 * ve "Uygulamayı yükle" penceresinde eski simge görünmeye devam ediyordu.
 *
 * Özel favicon YOKSA davranış eskisiyle birebir aynıdır (sabit dosyalar).
 * Özel favicon VARSA simgeler IkonController üzerinden /ikon/{boyut}.png
 * adresinden, manifestler /ikon/{panel|site}.webmanifest adresinden sunulur.
 */
final class SiteIkon
{
    /** IkonController'ın üretmeye izin verdiği kare boyutlar (önbellek şişmesin). */
    public const BOYUTLAR = [16, 32, 48, 96, 180, 192, 512];

    private static bool $okundu = false;
    private static string $ham = '';

    /** Ayardaki ham değer (boş = özel favicon yok). Tek sorgu, istek boyunca önbellekli. */
    private static function ham(): string
    {
        if (!self::$okundu) {
            self::$okundu = true;
            try {
                $satir = Database::getInstance()->selectOne(
                    "SELECT setting_value FROM site_settings WHERE setting_key = 'favicon_path' LIMIT 1"
                );
                self::$ham = trim((string)($satir['setting_value'] ?? ''));
            } catch (Throwable $e) {
                // Tablo henüz yoksa / veritabanı hazır değilse: varsayılan simge.
                self::$ham = '';
            }
        }
        return self::$ham;
    }

    /**
     * Özel favicon'un diskteki mutlak yolu; yoksa/geçersizse null.
     * Yalnızca public/uploads/site/favicon/ altındaki dosyalar kabul edilir.
     */
    public static function dosya(): ?string
    {
        $ham = self::ham();
        if ($ham === '' || preg_match('~^(?:https?:)?//~i', $ham)) {
            return null;
        }
        $kok  = ROOT_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR;
        $taban = realpath($kok . 'uploads' . DIRECTORY_SEPARATOR . 'site' . DIRECTORY_SEPARATOR . 'favicon');
        $tam   = realpath($kok . str_replace('/', DIRECTORY_SEPARATOR, ltrim($ham, '/')));
        if ($taban === false || $tam === false
            || !str_starts_with($tam, $taban . DIRECTORY_SEPARATOR)
            || !is_file($tam)) {
            return null;
        }
        return $tam;
    }

    /** Önbellek kırıcı: favicon değişince (yeni dosya adı/zamanı) değişir. */
    public static function surum(): string
    {
        $tam = self::dosya();
        if ($tam === null) {
            return '';
        }
        return substr(md5(self::ham() . '|' . (string)@filemtime($tam)), 0, 10);
    }

    public static function url(int $boyut): string
    {
        return BASE_URL . '/ikon/' . $boyut . '.png?v=' . self::surum();
    }

    public static function manifestUrl(string $tip): string
    {
        return BASE_URL . '/ikon/' . $tip . '.webmanifest?v=' . self::surum();
    }

    /**
     * <head> içine basılacak simge (ve istenirse manifest) etiketleri.
     *
     * @param string|null $manifest 'panel' | 'site' | null (manifest etiketi yok)
     */
    public static function etiketler(?string $manifest = null): string
    {
        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $cikti = [];

        if (self::dosya() !== null) {
            $cikti[] = '<link rel="icon" type="image/png" sizes="32x32" href="' . $e(self::url(32)) . '">';
            $cikti[] = '<link rel="icon" type="image/png" sizes="16x16" href="' . $e(self::url(16)) . '">';
            $cikti[] = '<link rel="apple-touch-icon" sizes="180x180" href="' . $e(self::url(180)) . '">';
            if ($manifest !== null) {
                $cikti[] = '<link rel="manifest" href="' . $e(self::manifestUrl($manifest)) . '">';
            }
            return implode("\n  ", $cikti) . "\n";
        }

        // Özel favicon yok → eski (sabit dosya) davranış
        $cikti[] = '<link rel="icon" href="' . $e(varlik('/favicon.ico')) . '" sizes="any">';
        $cikti[] = '<link rel="icon" type="image/png" sizes="32x32" href="' . $e(varlik('/favicon-32x32.png')) . '">';
        $cikti[] = '<link rel="icon" type="image/png" sizes="16x16" href="' . $e(varlik('/favicon-16x16.png')) . '">';
        $cikti[] = '<link rel="apple-touch-icon" sizes="180x180" href="' . $e(varlik('/apple-touch-icon.png')) . '">';
        if ($manifest !== null) {
            $cikti[] = '<link rel="manifest" href="' . $e(varlik('/' . $manifest . '.webmanifest')) . '">';
        }
        return implode("\n  ", $cikti) . "\n";
    }
}
