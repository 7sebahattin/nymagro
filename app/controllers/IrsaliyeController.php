<?php
/**
 * Controller: IrsaliyeController
 * --------------------------------------------------------
 * İrsaliyeler sayfası (sidebar → İrsaliyeler). Satışlar'dan bağımsız kendi
 * listesi ve ekleme ekranı vardır:
 *   GET /irsaliye       → İrsaliye listesi
 *   GET /irsaliye/ekle  → Yeni İrsaliye
 * Kayıt/detay/iptal gibi ortak işlemler SatisController'dan miras alınır
 * (aynı faturalar tablosu, belge_tipi='irsaliye'). Yetki: SATIS modülü.
 */

require_once __DIR__ . '/SatisController.php';

// OPcache koruması: sunucu SatisController'ın eski (final, $sabitTip'siz)
// derlenmiş hâlini çalıştırıyorsa bu sınıf tanımlanamaz (fatal). Önce
// ilgili dosyaları önbellekten düşürüp isteği yeniler (bkz. EskiKodKorumasi).
if (!property_exists('SatisController', 'sabitTip')) {
    require_once CORE_PATH . '/EskiKodKorumasi.php';
    EskiKodKorumasi::tazele([
        CONTROLLERS_PATH . '/SatisController.php',
        CORE_PATH . '/Router.php',
        CORE_PATH . '/Rbac.php',
        VIEWS_PATH . '/layout/main.php',
        VIEWS_PATH . '/satislar/index.php',
        VIEWS_PATH . '/satislar/ekle.php',
        VIEWS_PATH . '/satislar/detay.php',
        VIEWS_PATH . '/satislar/duzenle.php',
    ]);
}

// Koşullu tanım: sınıf bağlama (extends) yukarıdaki kontrolden SONRA,
// çalışma anında yapılsın diye.
if (!class_exists('IrsaliyeController', false)) {
    final class IrsaliyeController extends SatisController
    {
        protected ?string $sabitTip = 'irsaliye';
    }
}
