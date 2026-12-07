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

final class IrsaliyeController extends SatisController
{
    protected ?string $sabitTip = 'irsaliye';
}
