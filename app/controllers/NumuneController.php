<?php
/**
 * Controller: NumuneController
 * --------------------------------------------------------
 * Numuneler sayfası (sidebar → Numuneler). Satışlar'dan bağımsız kendi
 * listesi ve ekleme ekranı vardır:
 *   GET /numune       → Numune listesi
 *   GET /numune/ekle  → Yeni Numune Fişi
 * Kayıt/detay/iptal gibi ortak işlemler SatisController'dan miras alınır
 * (aynı faturalar tablosu, belge_tipi='numune'). Yetki: SATIS modülü.
 */

require_once __DIR__ . '/SatisController.php';

final class NumuneController extends SatisController
{
    protected ?string $sabitTip = 'numune';
}
