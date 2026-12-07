<?php
/**
 * IkonController
 * --------------------------------------------------------
 * Herkese açık (oturum gerektirmez) simge servisi. Router, bu rotaları
 * oturum/şema bootstrap'inden ÖNCE doğrudan buraya yollar.
 *
 *   /ikon/{16|32|48|96|180|192|512}.png  → özel favicon'un kare, ölçeklenmiş hâli
 *   /ikon/panel.webmanifest              → panel PWA manifesti (özel simgeli)
 *   /ikon/site.webmanifest               → public site PWA manifesti (özel simgeli)
 *
 * Özel favicon yoksa PNG uçları 404 döner (layout'lar zaten eski sabit
 * dosyalara bağlanır) ve manifestler public/ altındaki sabit dosyayla aynen
 * sunulur. Bkz. app/core/SiteIkon.php.
 */
class IkonController extends Controller
{
    public function png($boyut = 0): void
    {
        $boyut = (int)$boyut;
        $kaynak = SiteIkon::dosya();
        if (!in_array($boyut, SiteIkon::BOYUTLAR, true) || $kaynak === null) {
            $this->yok();
        }

        session_write_close(); // oturum kilidini bırak; ikon isteği kimseyi bekletmesin

        // iOS ana ekran simgesinde şeffaflık siyaha döner → 180px opak beyaz zemin
        $opak  = ($boyut === 180);
        $onbellekDizini = ROOT_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR
            . 'uploads' . DIRECTORY_SEPARATOR . 'site' . DIRECTORY_SEPARATOR . 'favicon'
            . DIRECTORY_SEPARATOR . 'cache';
        $onbellek = $onbellekDizini . DIRECTORY_SEPARATOR
            . substr(md5($kaynak . '|' . (string)@filemtime($kaynak)), 0, 16) . '_' . $boyut . '.png';

        $bayt = is_file($onbellek) ? (string)@file_get_contents($onbellek) : '';
        if ($bayt === '') {
            $bayt = $this->olcekle($kaynak, $boyut, $opak) ?? '';
            if ($bayt !== '') {
                if (!is_dir($onbellekDizini)) {
                    @mkdir($onbellekDizini, 0755, true);
                }
                @file_put_contents($onbellek, $bayt);
            }
        }

        $tur = 'image/png';
        if ($bayt === '') {
            // GD yok / çözülemedi: özgün dosyayı olduğu gibi ver (tarayıcı kendisi ölçekler)
            $bilgi = @getimagesize($kaynak);
            $tur = is_array($bilgi) ? (string)($bilgi['mime'] ?? '') : '';
            if (!in_array($tur, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
                $this->yok();
            }
            $bayt = (string)file_get_contents($kaynak);
        }

        $this->basliklar($tur, 31536000, true); // adreste ?v= sürümü var → uzun önbellek güvenli
        header('Content-Length: ' . strlen($bayt));
        echo $bayt;
        exit;
    }

    public function manifest($tip = ''): void
    {
        $tip = (string)$tip;
        $veri = $this->manifestVerisi($tip);
        if ($veri === null) {
            $this->yok();
        }
        session_write_close();

        $cikti = json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $this->basliklar('application/manifest+json; charset=utf-8', 3600, false);
        header('Content-Length: ' . strlen((string)$cikti));
        echo $cikti;
        exit;
    }

    /** Sabit manifest şablonu + (varsa) özel favicon simgeleri; geçersiz tip/şablonda null. */
    private function manifestVerisi(string $tip): ?array
    {
        if (!in_array($tip, ['panel', 'site'], true)) {
            return null;
        }
        $sablon = ROOT_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . $tip . '.webmanifest';
        $veri = json_decode(is_file($sablon) ? (string)file_get_contents($sablon) : '', true);
        if (!is_array($veri)) {
            return null;
        }

        if (SiteIkon::dosya() !== null) {
            // Özel favicon: ölçeklenmiş simgeler. "maskable" bilerek YOK — rastgele bir
            // favicon güvenli alan payı içermez, maske kesip bozabilir.
            $veri['icons'] = [];
            foreach ([192, 512] as $b) {
                $veri['icons'][] = [
                    'src'     => SiteIkon::url($b),
                    'sizes'   => $b . 'x' . $b,
                    'type'    => 'image/png',
                    'purpose' => 'any',
                ];
            }
        }
        return $veri;
    }

    /**
     * session_start() PHP'nin varsayılan "no-store" önbellek başlıklarını koyar;
     * burada bilinçli olarak geçersiz kılınır.
     */
    private function basliklar(string $tur, int $saniye, bool $degismez): void
    {
        header_remove('Pragma');
        header('Content-Type: ' . $tur);
        header('Cache-Control: public, max-age=' . $saniye . ($degismez ? ', immutable' : ''));
        header('Expires: ' . gmdate('D, d M Y H:i:s', time() + $saniye) . ' GMT');
        header('X-Robots-Tag: noindex');
    }

    private function yok(): void
    {
        http_response_code(404);
        header('Cache-Control: no-store');
        exit;
    }

    /** Görseli kare tuvale (oran korunarak sığdırılır) ölçekler; başaramazsa null. */
    private function olcekle(string $kaynak, int $boyut, bool $opak): ?string
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagepng')) {
            return null;
        }
        $ham = @file_get_contents($kaynak);
        $im = $ham === false ? false : @imagecreatefromstring($ham);
        if ($im === false) {
            return null;
        }
        $g = imagesx($im);
        $y = imagesy($im);
        if ($g < 1 || $y < 1) {
            return null;
        }

        $tuval = imagecreatetruecolor($boyut, $boyut);
        if ($opak) {
            imagealphablending($tuval, true);
            imagefill($tuval, 0, 0, imagecolorallocate($tuval, 255, 255, 255));
        } else {
            imagealphablending($tuval, false);
            imagesavealpha($tuval, true);
            imagefill($tuval, 0, 0, imagecolorallocatealpha($tuval, 0, 0, 0, 127));
        }

        $oran = min($boyut / $g, $boyut / $y);
        $yg = max(1, (int)round($g * $oran));
        $yy = max(1, (int)round($y * $oran));
        imagecopyresampled($tuval, $im, (int)(($boyut - $yg) / 2), (int)(($boyut - $yy) / 2), 0, 0, $yg, $yy, $g, $y);

        ob_start();
        imagepng($tuval, null, 9);
        $png = (string)ob_get_clean();
        return $png !== '' ? $png : null;
    }
}
