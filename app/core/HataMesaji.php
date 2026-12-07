<?php
/**
 * HataMesaji
 * --------------------------------------------------------
 * Kullanıcıya gösterilecek hata metnini güvenli üretir ve ayrıntıyı loglar.
 *
 * Kural:
 *  - Uygulamanın kendi fırlattığı alan doğrulama istisnaları
 *    (InvalidArgumentException, DomainException, RuntimeException ve düz
 *    Exception) mesajı AYNEN döner — AMA mesaj SQL/DB izi taşımıyorsa.
 *  - PDOException, Error türleri, SQLSTATE/tablo adı sızdıran mesajlar ve
 *    zincirinde PDOException olan istisnalar: ayrıntı hata kimliğiyle
 *    error_log'a yazılır, kullanıcıya "varsayılan (Hata kodu: XXXX)" döner.
 */
final class HataMesaji
{
    public const VARSAYILAN = 'İşlem sırasında beklenmeyen bir hata oluştu.';

    /** 8 haneli hex hata kimliği. */
    public static function yeniKimlik(): string
    {
        try {
            return strtoupper(bin2hex(random_bytes(4)));
        } catch (Throwable $e) {
            return strtoupper(substr(md5(uniqid('', true)), 0, 8));
        }
    }

    /** Mesaj DB/SQL ayrıntısı sızdırıyor mu? */
    public static function sqlIziVar(string $mesaj): bool
    {
        return (bool)preg_match(
            '/SQLSTATE|SQL syntax|doesn\'t exist|Unknown column|Duplicate entry|Integrity constraint'
            . '|Base table|Data truncated|Incorrect \w+ value|Deadlock|Lock wait timeout|Cannot add or update'
            . '|Cannot delete or update|foreign key constraint|General error|Access denied|Connection refused'
            . '|Table \'|Column \'|\bPDO\b/i',
            $mesaj
        );
    }

    /** Verilen istisna "uygulamanın kendi doğrulama mesajı" mı? */
    public static function guvenliMi(Throwable $e): bool
    {
        if ($e instanceof Error) {
            return false;
        }
        for ($p = $e; $p !== null; $p = $p->getPrevious()) {
            if ($p instanceof PDOException || $p instanceof Error) {
                return false;
            }
        }
        $dogrulama = $e instanceof InvalidArgumentException
            || $e instanceof DomainException
            || $e instanceof RuntimeException
            || get_class($e) === 'Exception';
        if (!$dogrulama) {
            return false;
        }
        $mesaj = trim($e->getMessage());
        return $mesaj !== '' && !self::sqlIziVar($mesaj);
    }

    /** Ayrıntıyı error_log'a yazar. */
    public static function logla(Throwable $e, string $kimlik, string $baglam = ''): void
    {
        $url = (string)($_SERVER['REQUEST_URI'] ?? '');
        $uid = (int)($_SESSION['user_id'] ?? 0);
        error_log(sprintf(
            "[NYMAGRO HATA %s]%s %s: %s in %s:%d | URL: %s | Kullanıcı: %d\n%s",
            $kimlik,
            $baglam !== '' ? ' (' . $baglam . ')' : '',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $url,
            $uid,
            $e->getTraceAsString()
        ));
    }

    /**
     * Kullanıcıya gösterilebilir mesaj döner (gerekirse ayrıntıyı loglar).
     */
    public static function kullanici(Throwable $e, string $varsayilan = self::VARSAYILAN): string
    {
        if (self::guvenliMi($e)) {
            return $e->getMessage();
        }
        $kimlik = self::yeniKimlik();
        self::logla($e, $kimlik);
        return rtrim($varsayilan) . ' (Hata kodu: ' . $kimlik . ')';
    }

    /** @var bool Yanıt bir kez üretilsin (istisna + shutdown çifte çalışmasın). */
    private static bool $yanitVerildi = false;

    /** AJAX/JSON bekleyen istek mi? */
    public static function jsonIstegiMi(): bool
    {
        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        return str_contains($accept, 'application/json')
            || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);
    }

    /**
     * Yakalanmamış istisna / fatal için merkezi yanıt: HTTP 500, hata kimliği,
     * ayrıntı error_log'a. production: sade sayfa (yol/SQL/iz YOK);
     * development: ayrıntı gösterilir. JSON isteklerinde JSON döner.
     */
    public static function yakalanmamisHata(Throwable $e): void
    {
        if (self::$yanitVerildi) {
            return;
        }
        self::$yanitVerildi = true;

        $kimlik = self::yeniKimlik();
        try {
            self::logla($e, $kimlik, 'yakalanmamış');
        } catch (Throwable $x) {
            // log başarısızsa yanıt yine de verilsin
        }

        $dev = defined('APP_ENV') && APP_ENV === 'development';

        // Yarım kalmış çıktıyı at (fatal mesajı, kısmi sayfa).
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code(500);
        }

        if (self::jsonIstegiMi()) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            $mesaj = $dev
                ? get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
                : 'Beklenmeyen bir hata oluştu. Lütfen daha sonra tekrar deneyin.';
            echo json_encode(
                ['success' => false, 'message' => $mesaj, 'hata_kodu' => $kimlik],
                JSON_UNESCAPED_UNICODE
            );
            return;
        }

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $h = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $detay = '';
        if ($dev) {
            $detay = '<pre style="text-align:left;background:#f4f4f5;padding:12px;border-radius:6px;overflow:auto;font-size:12px">'
                . $h(get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString())
                . '</pre>';
        }
        $anasayfa = defined('BASE_URL') ? BASE_URL . '/' : '/';
        echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Bir hata oluştu</title></head>'
            . '<body style="font-family:system-ui,sans-serif;background:#f8fafc;color:#1f2937;margin:0">'
            . '<div style="max-width:640px;margin:10vh auto;padding:24px;background:#fff;border-radius:10px;box-shadow:0 1px 4px rgba(0,0,0,.1)">'
            . '<h1 style="font-size:22px;margin-top:0">Bir hata oluştu</h1>'
            . '<p>İsteğiniz işlenirken beklenmeyen bir sorun yaşandı. Lütfen birkaç dakika sonra tekrar deneyin; '
            . 'sorun sürerse aşağıdaki hata kodunu sistem yöneticinize iletin.</p>'
            . '<p>Hata kodu: <strong>' . $h($kimlik) . '</strong></p>'
            . $detay
            . '<p><a href="' . $h($anasayfa) . '">Ana sayfaya dön</a></p>'
            . '</div></body></html>';
    }
}
