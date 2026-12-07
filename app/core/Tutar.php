<?php
/**
 * Tutar — kullanıcıdan gelen para tutarlarını tek bir yerde ayrıştırır.
 *
 * Neden: masraf düzenleme formu tutarı "1.250,50" (Türkçe, binlik noktalı)
 * basıyor, sunucu ise yalnızca virgülü noktaya çeviriyordu. (float)"1.250.50"
 * PHP'de 1.25 olduğundan 1.000 TL üzeri her masraf düzenlemede sessizce
 * 1000 kat küçülüyordu.
 *
 * Kabul edilen biçimler:
 *   "1.250,50"  "1250,50"  "1 250,50"  → 1250.50  (Türkçe)
 *   "1250.50"   "1250"                  → 1250.50 / 1250 (uluslararası / düz)
 *   "1.250"     "12.345.678"            → binlik ayraçlı tam sayı (Türkçe)
 *   "1,250.50"                          → 1250.50 (İngilizce binlik)
 */
final class Tutar
{
    public static function coz(mixed $deger): float
    {
        if (is_int($deger) || is_float($deger)) {
            return (float)$deger;
        }
        $ham = preg_replace('/[\s\x{00A0}₺]|TL|TRY/u', '', (string)$deger) ?? '';
        if ($ham === '') {
            return 0.0;
        }
        $virgul = strrpos($ham, ',');
        $nokta  = strrpos($ham, '.');

        if ($virgul !== false && $nokta !== false) {
            // İkisi de var: sonda olan ondalık ayraçtır.
            if ($virgul > $nokta) {
                $ham = str_replace('.', '', $ham);
                $ham = str_replace(',', '.', $ham);
            } else {
                $ham = str_replace(',', '', $ham);
            }
        } elseif ($virgul !== false) {
            $ham = str_replace(',', '.', $ham);
        } elseif ($nokta !== false && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $ham)) {
            // "1.250" / "12.345.678": yalnızca binlik ayraçlı tam sayı.
            $ham = str_replace('.', '', $ham);
        }

        return is_numeric($ham) ? (float)$ham : 0.0;
    }
}
