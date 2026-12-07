<?php

final class User
{
    /** Asgari şifre uzunluğu. Panelde cari/fatura verisi tutulduğu için 6 karakter yetersizdi. */
    public const MIN_PASSWORD_LENGTH = 10;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Şifre, tahmin edilmesi kolay yaygın seçeneklerden biri mi?
     *
     * Kapsamlı bir sözlük değil — uzunluk kuralını sağladığı hâlde pratikte ilk
     * denenecek olan kalıpları eler (klavye dizileri, "sifre123456" vb.).
     * Karşılaştırma büyük/küçük harf duyarsızdır.
     */
    public static function yayginSifreMi(string $sifre): bool
    {
        $normal = mb_strtolower(trim($sifre));
        $yaygin = [
            '1234567890', '0123456789', 'qwertyuiop', 'asdfghjkl', 'password',
            'password1', 'password123', 'parola123', 'sifre123', 'şifre123',
            'sifre1234', 'admin12345', 'administrator', 'qwerty123', 'iloveyou',
            '1234512345', '1111111111', '0000000000', 'abcdefghij', 'welcome123',
        ];
        if (in_array($normal, $yaygin, true)) {
            return true;
        }
        // Tek bir karakterin tekrarı ("aaaaaaaaaa") da fiilen tahmin edilebilirdir.
        return $normal !== '' && preg_match('/^(.)\1+$/u', $normal) === 1;
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne(
            "SELECT id, username, email, phone, full_name, title, bio, avatar_path,
                    role, status, last_login_at, created_at
             FROM users
             WHERE id = :id
             LIMIT 1",
            [':id' => $id]
        );
    }

    public function updateProfile(int $id, array $data): array
    {
        $username = trim((string)($data['username'] ?? ''));
        $email    = trim((string)($data['email'] ?? ''));
        $fullName = trim((string)($data['full_name'] ?? ''));
        $phone    = trim((string)($data['phone'] ?? ''));
        $title    = trim((string)($data['title'] ?? ''));
        $bio      = trim((string)($data['bio'] ?? ''));

        if ($username === '' || !preg_match('/^[A-Za-z0-9_.-]{3,80}$/', $username)) {
            return ['ok' => false, 'message' => 'Kullanıcı adı en az 3 karakter olmalı; harf, rakam, nokta, tire ve alt çizgi kullanılabilir.'];
        }
        if ($fullName === '') {
            return ['ok' => false, 'message' => 'Ad soyad alanı zorunlu.'];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Geçerli bir e-posta adresi yazın.'];
        }

        $exists = $this->db->selectOne(
            "SELECT id FROM users
             WHERE id <> :id
               AND (username = :username OR (:email <> '' AND email = :email))
             LIMIT 1",
            [':id' => $id, ':username' => $username, ':email' => $email]
        );
        if ($exists) {
            return ['ok' => false, 'message' => 'Bu kullanıcı adı veya e-posta başka bir kullanıcıda kayıtlı.'];
        }

        $this->db->update('users', [
            'username' => $username,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
            'full_name' => $fullName,
            'title' => $title !== '' ? $title : null,
            'bio' => $bio !== '' ? $bio : null,
        ], ['id' => $id]);

        return ['ok' => true, 'message' => 'Hesap bilgileriniz güncellendi.'];
    }

    public function updateAvatar(int $id, string $avatarPath): void
    {
        $this->db->update('users', ['avatar_path' => $avatarPath], ['id' => $id]);
    }

    public function removeAvatar(int $id): void
    {
        $this->db->update('users', ['avatar_path' => null], ['id' => $id]);
    }

    public function changePassword(int $id, string $currentPassword, string $newPassword, string $confirmPassword): array
    {
        $currentPassword = (string)$currentPassword;
        $newPassword = (string)$newPassword;
        $confirmPassword = (string)$confirmPassword;

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            return ['ok' => false, 'message' => 'Tüm şifre alanları zorunlu.'];
        }
        if (mb_strlen($newPassword) < self::MIN_PASSWORD_LENGTH) {
            return ['ok' => false, 'message' => 'Yeni şifre en az ' . self::MIN_PASSWORD_LENGTH . ' karakter olmalı.'];
        }
        if (self::yayginSifreMi($newPassword)) {
            return ['ok' => false, 'message' => 'Bu şifre çok yaygın kullanılıyor; tahmin edilmesi kolaydır. Lütfen başka bir şifre seçin.'];
        }
        if ($newPassword !== $confirmPassword) {
            return ['ok' => false, 'message' => 'Yeni şifre ve tekrar alanı eşleşmiyor.'];
        }

        $user = $this->db->selectOne(
            "SELECT password_hash FROM users WHERE id = :id LIMIT 1",
            [':id' => $id]
        );
        if (!$user || !password_verify($currentPassword, (string)$user['password_hash'])) {
            return ['ok' => false, 'message' => 'Mevcut şifreniz hatalı.'];
        }

        $this->db->update('users', [
            'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
        ], ['id' => $id]);

        return ['ok' => true, 'message' => 'Şifreniz güncellendi.'];
    }

    /** Mobil alt bar (Ana Sayfa hariç) varsayılan 3 sabit kısayol anahtarı. */
    public const DEFAULT_MOBILE_NAV_PINS = ['musteriler', 'satislar', 'alislar'];
    public const MOBILE_NAV_PIN_LIMIT    = 3;

    private static bool $mobilePinColChecked = false;

    /**
     * users.mobile_nav_pins kolonunu idempotent olarak ekler.
     * Açık transaction içindeyken DDL örtük commit yapacağı için atlanır.
     */
    public function ensureMobileNavPinsColumn(): void
    {
        if (self::$mobilePinColChecked || $this->db->inTransaction()) {
            return;
        }
        try {
            $col = $this->db->selectOne(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'mobile_nav_pins'"
            );
            if (!$col) {
                $this->db->query("ALTER TABLE users ADD COLUMN mobile_nav_pins VARCHAR(255) NULL DEFAULT NULL");
            }
            self::$mobilePinColChecked = true;
        } catch (\Throwable $e) {
            // Sessizce geç — varsayılan kısayollar kullanılmaya devam eder
        }
    }

    /**
     * Ham pin listesini temizler: 'dashboard' dışlanır, tekilleştirilir, en fazla 3 öğe.
     *
     * @param array<int,mixed> $pins
     * @return array<int,string>
     */
    public static function sanitizeMobileNavPins(array $pins): array
    {
        $temiz = [];
        foreach ($pins as $k) {
            if (!is_string($k)) {
                continue;
            }
            $k = strtolower(trim($k));
            if ($k === '' || $k === 'dashboard' || !preg_match('/^[a-z0-9_]{2,40}$/', $k)) {
                continue;
            }
            if (!in_array($k, $temiz, true)) {
                $temiz[] = $k;
            }
            if (count($temiz) >= self::MOBILE_NAV_PIN_LIMIT) {
                break;
            }
        }
        return $temiz;
    }

    /**
     * Kullanıcının kayıtlı mobil alt bar pin anahtarlarını döner (kayıt yoksa null).
     *
     * @return array<int,string>|null
     */
    public function getMobileNavPins(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $this->ensureMobileNavPinsColumn();
        try {
            $row = $this->db->selectOne(
                "SELECT mobile_nav_pins FROM users WHERE id = :id LIMIT 1",
                [':id' => $userId]
            );
            $raw = trim((string)($row['mobile_nav_pins'] ?? ''));
            if ($raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return null;
            }
            $temiz = self::sanitizeMobileNavPins($decoded);
            return empty($temiz) ? null : $temiz;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Kullanıcının mobil alt bar pin tercihini kaydeder (null = varsayılana dön).
     *
     * @param array<int,string>|null $pins
     * @return array<int,string>|null
     */
    public function saveMobileNavPins(int $userId, ?array $pins): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        $this->ensureMobileNavPinsColumn();
        $temiz = is_array($pins) ? self::sanitizeMobileNavPins($pins) : null;
        $json  = !empty($temiz) ? json_encode($temiz, JSON_UNESCAPED_UNICODE) : null;
        $this->db->update('users', ['mobile_nav_pins' => $json], ['id' => $userId]);
        return !empty($temiz) ? $temiz : null;
    }
}
