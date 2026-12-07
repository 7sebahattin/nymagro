<?php
/**
 * Model: Depo
 * --------------------------------------------------------
 * depolar ve urun_stok_depo tabloları üzerinde işlemler.
 *
 * Stok takibine tabi kalemlerin tanımı için Urun sınıfına bağımlıdır
 * (Urun::stokTakipKosuluSql — hizmetler depoda listelenmez).
 */
require_once __DIR__ . '/Urun.php';

class Depo
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function listele(): array
    {
        return $this->db->select("SELECT * FROM depolar WHERE silindi_mi = 0 AND company_id = :cid ORDER BY ad ASC", [':cid' => TenantContext::activeCompanyId()]);
    }

    public function getir(int $id): ?array
    {
        return $this->db->selectOne("SELECT * FROM depolar WHERE id = :id AND silindi_mi = 0 AND company_id = :cid", [':id' => $id, ':cid' => TenantContext::activeCompanyId()]);
    }

    public function ekle(array $veri): int
    {
        $id = $this->db->insert('depolar', $veri);
        Audit::log('CREATE', 'DEPO', $id, null, $veri, 'Depo oluşturuldu: ' . ($veri['ad'] ?? ''));
        return $id;
    }

    public function guncelle(int $id, array $veri): int
    {
        $before = $this->getir($id);
        $sonuc = $this->db->update('depolar', $veri, ['id' => $id]);
        Audit::log('UPDATE', 'DEPO', $id, $before, $veri, 'Depo güncellendi: ' . ($veri['ad'] ?? ''));
        return $sonuc;
    }

    /** Aktif şirketin ilk (varsayılan) deposu; hiç depo yoksa null. */
    public function ilkDepoId(): ?int
    {
        $row = $this->db->selectOne(
            "SELECT id FROM depolar WHERE silindi_mi = 0 AND company_id = :cid ORDER BY id ASC LIMIT 1",
            [':cid' => TenantContext::activeCompanyId()]
        );
        return $row ? (int)$row['id'] : null;
    }

    /**
     * Aktif şirketin varsayılan deposu. Şirkette hiç depo yoksa "Ana Depo"
     * oluşturulur — boş veritabanında / yeni açılan şirkette ilk fatura
     * var olmayan (ya da başka şirkete ait) depo_id = 1'e yazılmasın.
     */
    public function varsayilanDepoId(): int
    {
        $id = $this->ilkDepoId();
        if ($id !== null) {
            return $id;
        }
        return $this->ekle(['ad' => 'Ana Depo']);
    }

    /** Depoda (değeri sıfır olsa bile) fiziksel stok var mı? */
    public function stokVarMi(int $depoId): bool
    {
        $row = $this->db->selectOne(
            "SELECT COALESCE(SUM(ABS(usd.miktar)), 0) AS toplam
             FROM urun_stok_depo usd
             JOIN urunler_hizmetler u ON usd.urun_id = u.id
             WHERE usd.depo_id = :depo_id AND u.silindi_mi = 0 AND u.company_id = :cid
               AND " . Urun::stokTakipKosuluSql('u'),
            [':depo_id' => $depoId, ':cid' => TenantContext::activeCompanyId()]
        );
        return (float)($row['toplam'] ?? 0) > 0.0001;
    }

    /**
     * Depoyu siler — içinde stok olan bir depo silinemez. Kontrol miktar
     * üzerinden yapılır: eskiden yalnızca miktar × alış fiyatı > 0 bakılıyordu,
     * alış fiyatı 0 olan ürünlerin bulunduğu depo stokla birlikte silinebiliyordu.
     */
    public function sil(int $id): int
    {
        if (!$this->getir($id)) {
            throw new InvalidArgumentException('Depo bulunamadı.');
        }
        if ($this->stokVarMi($id)) {
            throw new RuntimeException('İçinde stok olan depo silinemez.');
        }
        if ($this->ilkDepoId() === $id) {
            throw new RuntimeException('Şirketin ana (varsayılan) deposu silinemez.');
        }
        $before = $this->getir($id);
        $sonuc = $this->db->softDelete('depolar', $id);
        Audit::log('DELETE', 'DEPO', $id, $before, null, 'Depo silindi: ' . ($before['ad'] ?? ''));
        return $sonuc;
    }

    /** Depodaki ürün stok durumunu ve değerlerini getirir */
    public function stokDurumu(int $depoId): array
    {
        $sql = "SELECT u.id as urun_id, u.ad as urun_adi, u.stok_kodu, u.marka, u.birim, u.alis_fiyati, usd.miktar
                FROM urun_stok_depo usd
                JOIN urunler_hizmetler u ON usd.urun_id = u.id
                WHERE usd.depo_id = :depo_id AND u.silindi_mi = 0 AND u.company_id = :cid
                  AND " . Urun::stokTakipKosuluSql('u') . "
                ORDER BY u.ad ASC";
        return $this->db->select($sql, [':depo_id' => $depoId, ':cid' => TenantContext::activeCompanyId()]);
    }

    /** Depodaki toplam stok değerini hesaplar */
    public function depoDegeri(int $depoId): float
    {
        $sql = "SELECT SUM(usd.miktar * u.alis_fiyati) as toplam_deger
                FROM urun_stok_depo usd
                JOIN urunler_hizmetler u ON usd.urun_id = u.id
                WHERE usd.depo_id = :depo_id AND u.silindi_mi = 0 AND u.company_id = :cid
                  AND " . Urun::stokTakipKosuluSql('u') . "";
        $row = $this->db->selectOne($sql, [':depo_id' => $depoId, ':cid' => TenantContext::activeCompanyId()]);
        return (float)($row['toplam_deger'] ?? 0);
    }

    /** Bir ürünün bu depodaki mevcut stok miktarı (stok sayımı farkı hesaplamak için). */
    public function urunStokMiktari(int $urunId, int $depoId): float
    {
        $row = $this->db->selectOne(
            "SELECT usd.miktar FROM urun_stok_depo usd
             JOIN urunler_hizmetler u ON u.id = usd.urun_id
             WHERE usd.urun_id = :uid AND usd.depo_id = :did AND u.company_id = :cid",
            [':uid' => $urunId, ':did' => $depoId, ':cid' => TenantContext::activeCompanyId()]
        );
        return (float)($row['miktar'] ?? 0);
    }
}
