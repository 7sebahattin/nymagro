<?php

class TanimController extends Controller
{
    public function index(): void
    {
        $model = $this->model('Tanim');

        $this->view('tanimlar/index', [
            'pageTitle' => 'Tanımlar',
            'activeMenu' => 'tanimlar',
            'topbarTitle' => 'Tanımlar',
            'topbarIcon' => 'fa-solid fa-gear',
            'types' => $model->types(),
            'grouped' => $model->grouped(),
            'flash' => $this->getFlash(),
        ]);
    }

    public function kaydet(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('tanim');
        }
        try {
            $this->model('Tanim')->kaydet($_POST);
            $this->setFlash('success', 'Tanım kaydedildi.');
        } catch (Throwable $e) {
            error_log('Tanım kaydetme hatası: ' . $e->getMessage());
            $this->setFlash('error', $this->kullaniciHataMesaji($e));
        }

        $this->redirect('tanim');
    }

    public function sil(int $id = 0): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('tanim');
        }
        if ($id > 0) {
            $this->model('Tanim')->sil($id);
            $this->setFlash('success', 'Tanım silindi.');
        }

        $this->redirect('tanim');
    }

    /** Diğer formlardan ("yeni kategori/marka/sınıflandırma ekle" vb.) sayfa yenilenmeden tanım eklemek için. */
    public function kaydetAjax(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'error' => 'Bu işlem sadece POST ile yapılabilir.']);
            exit;
        }
        try {
            $id = $this->model('Tanim')->kaydet($_POST);
            echo json_encode(['success' => true, 'id' => $id, 'ad' => trim((string)($_POST['ad'] ?? ''))]);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => $this->kullaniciHataMesaji($e)]);
        }
        exit;
    }
}
