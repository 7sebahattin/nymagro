<?php
/**
 * EskiKodKorumasi
 * --------------------------------------------------------
 * Paylaşımlı sunucuda PHP OPcache, FTP ile üzerine yazılan dosyaların eski
 * derlenmiş hâllerini bir süre çalıştırabiliyor; yeni eklenen dosyalar ise
 * hemen taze derleniyor. Yeni bir dosya, değişmiş bir dosyanın yeni hâline
 * dayanıyorsa (ör. IrsaliyeController → SatisController::$sabitTip) bu
 * karışım fatal hataya yol açar.
 *
 * tazele(): verilen dosyaları OPcache'ten anında düşürür ve isteği bir kez
 * aynı adrese yönlendirir (sonraki istek dosyaları taze derler). Yine de
 * eski kod görülürse döngüye girmeden "güncelleniyor" mesajı gösterir.
 * Asıl önlem dağıtım sonrası OPcache sıfırlamasıdır (public/opcache-sifirla.php);
 * bu sınıf onun çalışmadığı durumlar için güvenlik ağıdır.
 */

final class EskiKodKorumasi
{
    /** @param string[] $dosyalar OPcache'ten düşürülecek mutlak yollar */
    public static function tazele(array $dosyalar): void
    {
        if (function_exists('opcache_invalidate')) {
            foreach ($dosyalar as $dosya) {
                @opcache_invalidate($dosya, true);
            }
        }

        $istek = (string)($_SERVER['REQUEST_URI'] ?? '/');
        if (!headers_sent() && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && !str_contains($istek, '_tazele=1')) {
            header('Location: ' . $istek . (str_contains($istek, '?') ? '&' : '?') . '_tazele=1', true, 302);
            exit;
        }

        http_response_code(503);
        header('Retry-After: 60');
        echo '<!DOCTYPE html><html lang="tr"><meta charset="utf-8"><title>Güncelleniyor</title>'
           . '<body style="font-family:sans-serif;max-width:560px;margin:80px auto;padding:0 20px;">'
           . '<h2>Sistem güncelleniyor</h2><p>Yeni sürüm yükleniyor. Lütfen bir dakika sonra sayfayı yenileyin.</p>'
           . '</body></html>';
        exit;
    }
}
