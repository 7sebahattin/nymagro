<?php
/**
 * Controller: DepoController
 */

require_once MODELS_PATH . '/Depo.php';

class DepoController extends Controller
{
    private Depo $depo;

    public function __construct()
    {
        $this->depo = new Depo();
    }

    public function index()
    {
        $depolar = $this->depo->listele();

        // Hizmet / stok takibi kapalı kalemlerde hatalı stok var mı?
        // (Bu kayıtlar artık oluşmuyor — bkz. Urun::stokHareketiEkle() — ama
        // düzeltmeden ÖNCE oluşmuş olanlar veride kalmış olabilir.)
        require_once MODELS_PATH . '/Urun.php';
        $urunModel = new Urun();
        $hataliStoklar = [];
        try {
            $hataliStoklar = $urunModel->stokTakipDisiHataliKayitlar();
        } catch (Throwable $e) {
            error_log('[NYMAGRO] Hatalı stok taraması başarısız: ' . $e->getMessage());
        }

        $this->view('depolar/index', [
            'depolar'       => $depolar,
            'hataliStoklar' => $hataliStoklar,
            'topbarTitle'   => 'Depo Yönetimi',
            'topbarIcon'    => 'fa-solid fa-warehouse',
            'activeMenu'    => 'depolar',
            'flash'         => $this->getFlash()
        ]);
    }

    /**
     * Hizmet / stok takibi kapalı kalemlerdeki hatalı stok kayıtlarını onarır.
     *
     * POST + CSRF ile korunur (veri değiştiren bir işlem). Yetki: DEPO_UPDATE
     * (Rbac::classifyAction 'stokOnar' adını VIEW sayacağı için burada açıkça
     * aranır — bu uç stok bakiyelerini değiştirir).
     */
    public function stokOnar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('depo');
        }
        if (!Rbac::currentUserCan('DEPO_UPDATE')) {
            http_response_code(403);
            die('Stok onarımı için yetkiniz yok.');
        }

        require_once MODELS_PATH . '/Urun.php';
        $urunModel = new Urun();
        try {
            $sonuc = $urunModel->stokTakipDisiKayitlariOnar();
            if ($sonuc['onarilan'] === 0) {
                $this->setFlash('success', 'Düzeltilecek hatalı stok kaydı bulunamadı.');
            } else {
                $this->setFlash('success', sprintf(
                    '%d kalem onarıldı: %s',
                    $sonuc['onarilan'],
                    implode(' · ', array_slice($sonuc['detay'], 0, 5))
                ));
            }
        } catch (Throwable $e) {
            $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Onarım sırasında hata.'));
        }
        $this->redirect('depo');
    }

    public function kaydet()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('depo');
        }
        {
            $ad = trim($_POST['ad'] ?? '');
            if ($ad !== '') {
                try {
                    $this->depo->ekle([
                        'ad'      => $ad,
                        'adres'   => trim($_POST['adres'] ?? ''),
                        'yetkili' => trim($_POST['yetkili'] ?? ''),
                        'telefon' => trim($_POST['telefon'] ?? '')
                    ]);
                    $this->setFlash('success', 'Depo başarıyla oluşturuldu.');
                } catch (Throwable $e) {
                    $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Depo oluşturulamadı.'));
                }
            } else {
                $this->setFlash('error', 'Depo adı boş olamaz.');
            }
        }
        $this->redirect('depo');
    }

    public function sil(int $id)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('depo');
        }
        // Ana (varsayılan) depo kontrolü Depo::sil() içinde, aktif şirkete göre
        // yapılır — eskiden sabit "id 1" bakılıyordu (yalnızca ilk şirket için doğru).
        try {
            $this->depo->sil($id);
            $this->setFlash('success', 'Depo silindi.');
        } catch (Throwable $e) {
            $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Depo silinemedi.'));
        }
        $this->redirect('depo');
    }

    public function detay(int $id)
    {
        $depo = $this->depo->getir($id);
        if (!$depo) {
            $this->setFlash('error', 'Depo bulunamadı.');
            $this->redirect('depo');
        }

        $stoklar = $this->depo->stokDurumu($id);
        $toplamDeger = $this->depo->depoDegeri($id);

        $this->view('depolar/detay', [
            'depo'         => $depo,
            'stoklar'      => $stoklar,
            'toplamDeger'  => $toplamDeger,
            'topbarTitle'  => $depo['ad'] . ' Detayı',
            'topbarIcon'   => 'fa-solid fa-warehouse',
            'activeMenu'   => 'depolar',
            'flash'        => $this->getFlash()
        ]);
    }

    public function guncelle(int $id)
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('depo/detay/' . $id);
        }
        {
            try {
                if (!$this->depo->getir($id)) {
                    throw new InvalidArgumentException('Depo bulunamadı.');
                }
                $this->depo->guncelle($id, [
                    'ad'      => trim($_POST['ad'] ?? ''),
                    'adres'   => trim($_POST['adres'] ?? ''),
                    'yetkili' => trim($_POST['yetkili'] ?? ''),
                    'telefon' => trim($_POST['telefon'] ?? '')
                ]);
                $this->setFlash('success', 'Depo bilgileri güncellendi.');
            } catch (Throwable $e) {
                $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Depo güncellenemedi.'));
            }
        }
        $this->redirect('depo/detay/' . $id);
    }

    /** Stok Sayımı Ekranı */
    public function sayim(int $id)
    {
        $depo = $this->depo->getir($id);
        if (!$depo) {
            $this->setFlash('error', 'Depo bulunamadı.');
            $this->redirect('depo');
        }

        $stoklar = $this->depo->stokDurumu($id);

        $this->view('depolar/sayim', [
            'depo'        => $depo,
            'stoklar'     => $stoklar,
            'topbarTitle' => 'Stok Sayımı: ' . $depo['ad'],
            'topbarIcon'  => 'fa-solid fa-calculator',
            'activeMenu'  => 'depolar'
        ]);
    }

    /** Stok Sayımı Kaydet */
    public function sayimKaydet(int $id)
    {
        $depo = $this->depo->getir($id);
        if (!$depo) {
            $this->setFlash('error', 'Depo bulunamadı.');
            $this->redirect('depo');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('depo/detay/' . $id);
        }
        {
            $sayimlar = $_POST['sayim'] ?? []; // [urun_id => miktar]

            require_once MODELS_PATH . '/Urun.php';
            // Urun kurucusu (DDL) transaction AÇILMADAN önce örneklenir.
            $uModel = new Urun();

            // Sayım tek bir işlem: bir satırın stok hareketi yazılamazsa
            // (stokHareketiEkle() artık istisna fırlatır) önceki satırlar da
            // geri alınır — yarım kalmış sayım "başarılı" diye kaydedilmez.
            $db = Database::getInstance();
            $db->begin();
            try {
                foreach ($sayimlar as $urunId => $yeniMiktar) {
                    $urunId = (int)$urunId;
                    $mevcut = $this->depo->urunStokMiktari($urunId, $id);
                    $fark = (float)$yeniMiktar - $mevcut;

                    if ($fark != 0) {
                        $tip = $fark > 0 ? 'giris' : 'cikis';
                        $uModel->stokHareketiEkle($urunId, abs($fark), $tip, 'Stok Sayımı Farkı', $id);
                    }
                }
                $db->commit();
            } catch (Throwable $e) {
                $db->rollBack();
                error_log('[NYMAGRO] Stok sayımı kaydedilemedi (depo #' . $id . '): ' . $e->getMessage());
                $this->setFlash('error', 'Stok sayımı kaydedilemedi; hiçbir stok değişikliği yapılmadı. Lütfen tekrar deneyin.');
                $this->redirect('depo/sayim/' . $id);
            }

            $this->setFlash('success', 'Stok sayımı başarıyla kaydedildi.');
        }
        $this->redirect('depo/detay/' . $id);
    }
}
