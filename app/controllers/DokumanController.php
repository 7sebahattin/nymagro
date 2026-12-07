<?php

require_once CORE_PATH . '/OzelDosya.php';
require_once MODELS_PATH . '/CariDokuman.php';

final class DokumanController extends Controller
{
    private CariDokuman $dokumanModel;

    public function __construct()
    {
        $this->dokumanModel = new CariDokuman();
    }

    public function cari(string $tip = 'musteri', $id = 0): void
    {
        $tip = $this->normalizeTip($tip);
        if ($tip === null) {
            $this->redirect('dashboard');
        }
        $this->cariYetkisiniDogrula($tip, 'detay');

        $cariId = (int)$id;
        $cari = $this->dokumanModel->cariGetir($cariId, $tip);
        if (!$cari) {
            $this->setFlash('error', 'Cari kayıt bulunamadı.');
            $this->redirect($tip === 'musteri' ? 'musteri' : 'tedarikci');
        }

        $this->view('dokuman/cari', [
            'pageTitle' => $tip === 'musteri' ? 'Müşteri Dökümanları' : 'Tedarikçi Dökümanları',
            'activeMenu' => $tip === 'musteri' ? 'musteriler' : 'tedarikciler',
            'topbarIcon' => 'fa-regular fa-file-lines',
            'topbarTitle' => $tip === 'musteri' ? 'Müşteri Dökümanları' : 'Tedarikçi Dökümanları',
            'cari' => $cari,
            'cariTip' => $tip,
            'dokumanlar' => $this->dokumanModel->listele($cariId),
            'flash' => $this->getFlash(),
        ]);
    }

    public function yukle(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('dashboard');
        }

        $tip = $this->normalizeTip((string)($_POST['cari_tip'] ?? ''));
        $cariId = (int)($_POST['cari_id'] ?? 0);
        if ($tip === null || $cariId <= 0) {
            $this->setFlash('error', 'Geçersiz cari bilgisi.');
            $this->redirect('dashboard');
        }

        $this->cariYetkisiniDogrula($tip, 'guncelle');
        $cari = $this->dokumanModel->cariGetir($cariId, $tip);
        if (!$cari) {
            $this->setFlash('error', 'Cari kayıt bulunamadı.');
            $this->redirect($tip === 'musteri' ? 'musteri' : 'tedarikci');
        }

        $file = $_FILES['dosya'] ?? null;
        if (!$file || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->setFlash('error', 'Yüklenecek dosya seçilemedi.');
            $this->redirectToCari($tip, $cariId);
        }

        $maxSize = 15 * 1024 * 1024;
        if ((int)$file['size'] > $maxSize) {
            $this->setFlash('error', 'Dosya boyutu en fazla 15 MB olabilir.');
            $this->redirectToCari($tip, $cariId);
        }

        $originalName = (string)$file['name'];
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'csv'];
        if (!in_array($ext, $allowed, true)) {
            $this->setFlash('error', 'Bu dosya türü desteklenmiyor.');
            $this->redirectToCari($tip, $cariId);
        }

        // Dosya web kökü DIŞINDAKİ özel depoya yazılır (storage/private); rastgele ad.
        $companyId = TenantContext::activeCompanyId();
        try {
            $relativePath = OzelDosya::kaydet(
                (string)$file['tmp_name'],
                OzelDosya::TUR_CARI,
                [$companyId, $cariId],
                $ext
            );
        } catch (Throwable $e) {
            $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Dosya yüklenemedi.'));
            $this->redirectToCari($tip, $cariId);
        }
        $storedName = basename($relativePath);
        $targetPath = (string)OzelDosya::coz($relativePath, OzelDosya::TUR_CARI, false);
        $mimeType = '';
        if (function_exists('finfo_open') && $targetPath !== '') {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mimeType = (string)finfo_file($finfo, $targetPath);
                finfo_close($finfo);
            }
        }

        try {
            $this->dokumanModel->ekle([
            'cari_id' => $cariId,
            'baslik' => trim($_POST['baslik'] ?? ''),
            'aciklama' => trim($_POST['aciklama'] ?? ''),
            'orijinal_ad' => $originalName,
            'dosya_ad' => $storedName,
            'dosya_yolu' => $relativePath,
            'mime_type' => $mimeType,
            'boyut' => (int)$file['size'],
            ]);
        } catch (Throwable $e) {
            OzelDosya::sil($relativePath);
            $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Döküman kaydedilemedi.'));
            $this->redirectToCari($tip, $cariId);
        }

        $this->setFlash('success', 'Döküman yüklendi.');
        $this->redirectToCari($tip, $cariId);
    }

    /**
     * Güvenli indirme: oturum + RBAC (DOKUMAN_VIEW, Router) + aktif şirket eşleşmesi
     * (CariDokuman::getir company_id süzer) + ilgili cari modülü (MUSTERI/TEDARIKCI) görme izni.
     * Dosya özel depodan (yoksa eski konumlardan) sunulur; yol DB'den gelir, kullanıcıdan değil.
     */
    public function indir($id = 0): void
    {
        $doc = $this->dokumanModel->getir((int)$id);
        if (!$doc) {
            OzelDosya::bulunamadi();
        }

        $uid = (int)AuthGuard::userId();
        $tip = (string)($doc['cari_tip'] ?? '');
        $izinli = match ($tip) {
            'musteri'    => Rbac::can($uid, 'MUSTERI_VIEW'),
            'tedarikci'  => Rbac::can($uid, 'TEDARIKCI_VIEW'),
            default      => Rbac::can($uid, 'MUSTERI_VIEW') || Rbac::can($uid, 'TEDARIKCI_VIEW'),
        };
        if (!$izinli) {
            OzelDosya::bulunamadi();
        }

        $filePath = OzelDosya::coz((string)$doc['dosya_yolu'], OzelDosya::TUR_CARI);
        if ($filePath === null) {
            OzelDosya::bulunamadi();
        }
        OzelDosya::sun($filePath, (string)$doc['orijinal_ad']);
    }

    public function sil($id = 0): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('dashboard');
        }
        $doc = $this->dokumanModel->getir((int)$id);
        if (!$doc) {
            $this->setFlash('error', 'Döküman bulunamadı.');
            $this->redirect('dashboard');
        }
        $this->cariYetkisiniDogrula((string)($doc['cari_tip'] ?? ''), 'guncelle');

        try {
            $this->dokumanModel->sil((int)$id);
            $this->setFlash('success', 'Döküman listeden kaldırıldı.');
        } catch (Throwable $e) {
            $this->setFlash('error', $this->kullaniciHataMesaji($e, 'Döküman silinemedi.'));
        }
        $redirectTip = $this->normalizeTip((string)($_GET['tip'] ?? '')) ?? (string)$doc['cari_tip'];
        $this->redirectToCari($redirectTip, (int)$doc['cari_id']);
    }

    /**
     * DOKUMAN_* iznine EK OLARAK ilgili cari modülünün iznini arar (indir()
     * ile aynı mantık): müşteri belgeleri için MUSTERI_*, tedarikçi için
     * TEDARIKCI_*. Eskiden yalnızca DOKUMAN_* bakılıyordu — müşteri modülüne
     * erişimi olmayan kullanıcı müşteri belgelerini listeleyip yükleyip
     * silebiliyordu. İzin yoksa 403 (Rbac::authorizeOrDeny çıkış yapar).
     */
    private function cariYetkisiniDogrula(string $tip, string $islem): void
    {
        $controller = $this->normalizeTip($tip) === 'tedarikci' ? 'TedarikciController' : 'MusteriController';
        Rbac::authorizeOrDeny($controller, $islem);
    }

    private function normalizeTip(string $tip): ?string
    {
        $tip = strtolower(trim($tip));
        return in_array($tip, ['musteri', 'tedarikci'], true) ? $tip : null;
    }

    private function redirectToCari(string $tip, int $cariId): void
    {
        $tip = $this->normalizeTip($tip) ?? 'musteri';
        $this->redirect('dokuman/cari/' . $tip . '/' . $cariId);
    }
}
