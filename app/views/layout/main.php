<?php
/**
 * Ana Layout (main.php)
 * --------------------------------------------------------
 * Mobile-first tasarım sistemi. Üç navigasyon bileşeni:
 *   .sidebar        → ≥768px
 *   .mobile-topbar  → <768px
 *   .bottom-nav     → <768px  (+ "Daha" bottom-sheet paneli)
 * Görünürlükleri yalnızca CSS media query ile kontrol edilir (JS ile değil).
 *
 * Menü TEK merkezî diziden ($menu) üretilir; böylece alt navigasyondaki
 * dört ana öğenin sırası her sayfada aynı kalır (parmak hafızası).
 *
 * Beklenen değişkenler:
 *   $pageTitle   (string) — sayfa başlığı
 *   $activeMenu  (string) — aktif menü anahtarı
 *   $content     (string) — Controller::view() tarafından doldurulur
 */

$activeMenu = $activeMenu ?? '';
$pageTitle  = $pageTitle  ?? APP_NAME;
$currentUrl = trim((string)($_GET['url'] ?? ''), '/');
$currentSegments = $currentUrl !== '' ? explode('/', $currentUrl) : [];
$currentSection = strtolower($currentSegments[0] ?? 'dashboard');
$currentAction = strtolower(str_replace('-', '_', $currentSegments[1] ?? ''));

if ($activeMenu === '') {
    $activeMenu = [
        'musteri' => 'musteriler',
        'tedarikci' => 'tedarikciler',
        'personel' => 'personel',
        'urun' => 'urunler',
        'depo' => 'depolar',
        'satis' => 'satislar',
        'irsaliye' => 'irsaliyeler',
        'numune' => 'numuneler',
        'alis' => 'alislar',
        'teklif' => 'teklifler',
        'hesap' => 'hesaplar',
        'masraf' => 'masraflar',
        'nakit' => 'nakit',
        'kredi' => 'krediler',
        'demirbas' => 'demirbaslar',
        'proje' => 'projeler',
        'cek' => 'cek_portfoyu',
        'senet' => 'senet_portfoyu',
        'tanim' => 'tanimlar',
        'rapor' => 'raporlar',
        'raporlar' => 'raporlar',
        'fihrist' => 'fihrist',
        'takvim' => 'takvim',
        'companies' => 'companies',
        'periods' => 'companies',
        'dashboard' => 'dashboard',
    ][$currentSection] ?? $currentSection;
}

/* ── Merkezî menü tanımı ──────────────────────────────────────────────
   tip: 'link'    → tek satır
        'group'   → açılır alt menü
        'divider' → ayırıcı çizgi
   bnav: true → mobil alt navigasyonun sabit dört öğesinden biri        */
$menu = [
    ['tip' => 'link', 'key' => 'dashboard', 'ad' => 'Ana Sayfa', 'ikon' => 'fa-house', 'url' => '/dashboard', 'bnav' => true, 'bnavAd' => 'Ana Sayfa'],
    ['tip' => 'divider'],
    ['tip' => 'link', 'key' => 'musteriler', 'ad' => 'Müşteriler', 'ikon' => 'fa-users', 'url' => '/musteri', 'bnav' => true, 'bnavAd' => 'Müşteri'],
    ['tip' => 'link', 'key' => 'tedarikciler', 'ad' => 'Tedarikçiler', 'ikon' => 'fa-industry', 'url' => '/tedarikci'],
    ['tip' => 'link', 'key' => 'personel', 'ad' => 'Personel', 'ikon' => 'fa-user-tie', 'url' => '/personel'],
    ['tip' => 'divider'],
    ['tip' => 'group', 'key' => 'urunler_grup', 'ad' => 'Ürünler', 'ikon' => 'fa-tags', 'id' => 'grpUrunler', 'alt' => [
        ['key' => 'urunler', 'ad' => 'Ürün / Hizmet Tanımları', 'url' => '/urun', 'ikon' => 'fa-tags'],
        ['key' => 'depolar', 'ad' => 'Depolar', 'url' => '/depo', 'ikon' => 'fa-warehouse'],
        ['key' => 'urun_varyantlari', 'ad' => 'Ürün Varyantları', 'url' => '/urun/varyantlar', 'ikon' => 'fa-layer-group'],
    ]],
    ['tip' => 'link', 'key' => 'satislar', 'ad' => 'Satışlar', 'ikon' => 'fa-cart-shopping', 'url' => '/satis', 'bnav' => true, 'bnavAd' => 'Satış'],
    ['tip' => 'link', 'key' => 'alislar', 'ad' => 'Alışlar', 'ikon' => 'fa-truck', 'url' => '/alis', 'bnav' => true, 'bnavAd' => 'Alış'],
    /* İrsaliyeler ve Numuneler Satışlar'dan bağımsız kendi sayfalarıdır
       (satış belgeleri oldukları için yetkileri SATIS_VIEW'a bağlıdır). */
    ['tip' => 'link', 'key' => 'irsaliyeler', 'ad' => 'İrsaliyeler', 'ikon' => 'fa-truck-ramp-box', 'url' => '/irsaliye'],
    ['tip' => 'link', 'key' => 'numuneler', 'ad' => 'Numuneler', 'ikon' => 'fa-flask', 'url' => '/numune'],
    ['tip' => 'link', 'key' => 'teklifler', 'ad' => 'Teklifler', 'ikon' => 'fa-folder-open', 'url' => '/teklif'],
    ['tip' => 'divider'],
    ['tip' => 'group', 'key' => 'nakit_grup', 'ad' => 'Nakit Yönetimi', 'ikon' => 'fa-lira-sign', 'id' => 'grpNakit', 'alt' => [
        ['key' => 'hesaplar', 'ad' => 'Hesaplarım', 'url' => '/hesap', 'ikon' => 'fa-wallet'],
        ['key' => 'masraflar', 'ad' => 'Masraflar', 'url' => '/masraf', 'ikon' => 'fa-receipt'],
        ['key' => 'gelen_efaturalar', 'ad' => 'Gelen E-Faturalar', 'url' => '/nakit/gelen-e-faturalar', 'ikon' => 'fa-file-invoice'],
        ['key' => 'ebelge', 'ad' => 'e-Belge (XML)', 'url' => '/ebelge', 'ikon' => 'fa-file-code'],
        ['key' => 'krediler', 'ad' => 'Krediler', 'url' => '/kredi', 'ikon' => 'fa-building-columns'],
        ['key' => 'demirbaslar', 'ad' => 'Demirbaşlar', 'url' => '/demirbas', 'ikon' => 'fa-couch'],
        ['key' => 'projeler', 'ad' => 'Projeler', 'url' => '/proje', 'ikon' => 'fa-diagram-project'],
        ['key' => 'cek_portfoyu', 'ad' => 'Çek Portföyü', 'url' => '/cek', 'ikon' => 'fa-money-check'],
        ['key' => 'senet_portfoyu', 'ad' => 'Senet Portföyü', 'url' => '/senet', 'ikon' => 'fa-file-invoice-dollar'],
    ]],
    ['tip' => 'divider'],
    ['tip' => 'group', 'key' => 'raporlar', 'ad' => 'Raporlar', 'ikon' => 'fa-chart-column', 'id' => 'grpRaporlar', 'alt' => [
        ['key' => 'rapor_satis_alis', 'ad' => 'Satışlar - Alışlar', 'url' => '/rapor/satis_alis', 'ikon' => 'fa-chart-line'],
        ['key' => 'rapor_finansal', 'ad' => 'Finansal Raporlar', 'url' => '/rapor/finansal', 'ikon' => 'fa-chart-pie'],
        ['key' => 'rapor_stok', 'ad' => 'Stok Raporları', 'url' => '/rapor/stok', 'ikon' => 'fa-boxes-stacked'],
        ['key' => 'rapor_musteri', 'ad' => 'Müşteri Listesi', 'url' => '/rapor/musteri', 'ikon' => 'fa-address-card'],
    ]],
    ['tip' => 'link', 'key' => 'takvim', 'ad' => 'Takvim', 'ikon' => 'fa-calendar-days', 'url' => '/takvim'],
    ['tip' => 'link', 'key' => 'fihrist', 'ad' => 'Fihrist', 'ikon' => 'fa-address-book', 'url' => '/fihrist'],
    ['tip' => 'divider'],
    ['tip' => 'group', 'key' => 'ayarlar', 'ad' => 'Ayarlar', 'ikon' => 'fa-gear', 'id' => 'grpAyarlar', 'alt' => [
        ['key' => 'tanimlar', 'ad' => 'Tanımlar', 'url' => '/tanim', 'ikon' => 'fa-sliders'],
        ['key' => 'site', 'ad' => 'Site Yönetimi', 'url' => '/site', 'ikon' => 'fa-globe', 'vurgu' => true],
    ]],
];

/* ── RBAC: yalnızca VIEW izni olan modüller menüde görünür ────────────
   Frontend'de gizlemek TEK BAŞINA güvenlik değildir — backend (Router +
   Rbac::authorizeOrDeny) her endpoint'i AYRICA reddeder. Bu sadece UX. */
$menuModulePermission = [
    'musteriler' => 'MUSTERI_VIEW', 'tedarikciler' => 'TEDARIKCI_VIEW', 'personel' => 'PERSONEL_VIEW',
    'urunler' => 'URUN_VIEW', 'depolar' => 'DEPO_VIEW', 'urun_varyantlari' => 'URUN_VIEW',
    'satislar' => 'SATIS_VIEW', 'alislar' => 'ALIS_VIEW', 'teklifler' => 'TEKLIF_VIEW',
    'irsaliyeler' => 'SATIS_VIEW', 'numuneler' => 'SATIS_VIEW',
    'hesaplar' => 'HESAP_VIEW', 'masraflar' => 'MASRAF_VIEW', 'gelen_efaturalar' => 'NAKIT_VIEW',
    'ebelge' => 'EBELGE_VIEW',
    'krediler' => 'KREDI_VIEW', 'demirbaslar' => 'DEMIRBAS_VIEW', 'projeler' => 'PROJE_VIEW',
    'cek_portfoyu' => 'PORTFOY_VIEW', 'senet_portfoyu' => 'PORTFOY_VIEW',
    'rapor_satis_alis' => 'RAPOR_VIEW', 'rapor_finansal' => 'RAPOR_VIEW',
    'rapor_stok' => 'RAPOR_VIEW', 'rapor_musteri' => 'RAPOR_VIEW',
    'takvim' => 'TAKVIM_VIEW', 'fihrist' => 'FIHRIST_VIEW',
    'tanimlar' => 'TANIM_VIEW', 'site' => 'SITE_VIEW',
];
$menuCanSee = function (string $menuKey) use ($menuModulePermission): bool {
    if (!isset($menuModulePermission[$menuKey])) return true;
    if (!class_exists('Rbac') || !class_exists('AuthGuard') || !AuthGuard::isLoggedIn()) return true;
    return Rbac::currentUserCan($menuModulePermission[$menuKey]);
};
foreach ($menu as $mi => $mItem) {
    if ($mItem['tip'] === 'link') {
        if (!$menuCanSee($mItem['key'])) unset($menu[$mi]);
    } elseif ($mItem['tip'] === 'group') {
        $menu[$mi]['alt'] = array_values(array_filter($mItem['alt'], fn($alt) => $menuCanSee($alt['key'])));
        if (empty($menu[$mi]['alt'])) unset($menu[$mi]);
    }
}
$menu = array_values($menu);

/* ── Süper Yönetici özel menüsü (Kullanıcılar / Roller / Audit Log) ── */
if (class_exists('AuthGuard') && AuthGuard::isSuperAdmin()) {
    $menu[] = ['tip' => 'divider'];
    $menu[] = ['tip' => 'group', 'key' => 'yonetim_grup', 'ad' => 'Yönetim', 'ikon' => 'fa-user-shield', 'id' => 'grpYonetim', 'alt' => [
        ['key' => 'kullanicilar', 'ad' => 'Kullanıcılar', 'url' => '/kullanicilar', 'ikon' => 'fa-users-gear'],
        ['key' => 'roller', 'ad' => 'Roller', 'url' => '/roller', 'ikon' => 'fa-user-shield'],
        ['key' => 'audit', 'ad' => 'Audit Log', 'url' => '/audit', 'ikon' => 'fa-shield-halved'],
    ]];
}

/** Alt menü anahtarı → gerçek rota bölümü eşlemesi (aktiflik tespiti için) */
$altAktifMi = function (array $alt) use ($activeMenu, $currentSection, $currentAction): bool {
    if ($activeMenu === $alt['key']) return true;
    return match ($alt['key']) {
        'urunler'          => $currentSection === 'urun' && $currentAction !== 'varyantlar',
        'depolar'          => $currentSection === 'depo',
        'urun_varyantlari' => $currentSection === 'urun' && $currentAction === 'varyantlar',
        'hesaplar'         => $currentSection === 'hesap',
        'masraflar'        => $currentSection === 'masraf',
        'gelen_efaturalar' => $currentSection === 'nakit' && $currentAction === 'gelen_e_faturalar',
        'ebelge'           => $currentSection === 'ebelge',
        'krediler'         => $currentSection === 'kredi',
        'demirbaslar'      => $currentSection === 'demirbas',
        'projeler'         => $currentSection === 'proje',
        'cek_portfoyu'     => $currentSection === 'cek',
        'senet_portfoyu'   => $currentSection === 'senet',
        'tanimlar'         => $currentSection === 'tanim',
        'site'             => $currentSection === 'site',
        'rapor_satis_alis' => $currentSection === 'rapor' && $currentAction === 'satis_alis',
        'rapor_finansal'   => $currentSection === 'rapor' && in_array($currentAction, ['finansal', 'financial'], true),
        'rapor_stok'       => $currentSection === 'rapor' && $currentAction === 'stok',
        'rapor_musteri'    => $currentSection === 'rapor' && in_array($currentAction, ['musteri', 'musteri_listesi'], true),
        default            => false,
    };
};

/** Bir grubun herhangi bir alt öğesi aktif mi? */
$grupAktifMi = function (array $grup) use ($altAktifMi): bool {
    foreach ($grup['alt'] as $alt) {
        if ($altAktifMi($alt)) return true;
    }
    return false;
};

/* ── Mobil alt navigasyon: Ana Sayfa sabit + 3 kullanıcıya özel pin + "Daha" ── */
$bnavKisaAdlar = [
    'dashboard'        => 'Ana Sayfa',
    'musteriler'       => 'Müşteri',
    'tedarikciler'     => 'Tedarikçi',
    'personel'         => 'Personel',
    'urunler'          => 'Ürünler',
    'depolar'          => 'Depolar',
    'urun_varyantlari' => 'Varyant',
    'satislar'         => 'Satış',
    'alislar'          => 'Alış',
    'teklifler'        => 'Teklifler',
    'hesaplar'         => 'Hesaplar',
    'masraflar'        => 'Masraf',
    'gelen_efaturalar' => 'E-Fatura',
    'ebelge'           => 'e-Belge',
    'krediler'         => 'Krediler',
    'demirbaslar'      => 'Demirbaş',
    'projeler'         => 'Projeler',
    'cek_portfoyu'     => 'Çekler',
    'senet_portfoyu'   => 'Senetler',
    'rapor_satis_alis' => 'Satış/Alış',
    'rapor_finansal'   => 'Finans',
    'rapor_stok'       => 'Stok Rap.',
    'rapor_musteri'    => 'Müş. Rap.',
    'takvim'           => 'Takvim',
    'fihrist'          => 'Fihrist',
    'tanimlar'         => 'Tanımlar',
    'site'             => 'Site',
    'kullanicilar'     => 'Kullanıcı',
    'roller'           => 'Roller',
    'audit'            => 'Audit',
];

$bnavDashboard = null;
$bnavAdayHaritasi = [];
foreach ($menu as $m) {
    if ($m['tip'] === 'divider') {
        continue;
    }
    if ($m['tip'] === 'link') {
        $oge = [
            'key'    => $m['key'],
            'ad'     => $m['ad'],
            'bnavAd' => $bnavKisaAdlar[$m['key']] ?? ($m['bnavAd'] ?? $m['ad']),
            'url'    => $m['url'],
            'ikon'   => $m['ikon'],
            'aktif'  => $activeMenu === $m['key'],
        ];
        if ($m['key'] === 'dashboard') {
            $bnavDashboard = $oge;
        } else {
            $bnavAdayHaritasi[$m['key']] = $oge;
        }
    } else {
        foreach ($m['alt'] as $alt) {
            $bnavAdayHaritasi[$alt['key']] = [
                'key'    => $alt['key'],
                'ad'     => $alt['ad'],
                'bnavAd' => $bnavKisaAdlar[$alt['key']] ?? $alt['ad'],
                'url'    => $alt['url'],
                'ikon'   => $alt['ikon'],
                'aktif'  => $altAktifMi($alt),
            ];
        }
    }
}

$bnavVarsayilanPinler = ['musteriler', 'satislar', 'alislar'];
$bnavKullaniciPinleri = null;
$bnavOturumAcik = class_exists('AuthGuard') && AuthGuard::isLoggedIn();
if ($bnavOturumAcik) {
    $bnavUid = AuthGuard::userId();
    if (($_SESSION['user_mobile_nav_pins_uid'] ?? null) === $bnavUid && array_key_exists('user_mobile_nav_pins', $_SESSION)) {
        $bnavKullaniciPinleri = is_array($_SESSION['user_mobile_nav_pins']) ? $_SESSION['user_mobile_nav_pins'] : null;
    } else {
        try {
            if (!class_exists('User') && defined('MODELS_PATH') && file_exists(MODELS_PATH . '/User.php')) {
                require_once MODELS_PATH . '/User.php';
            }
            if (class_exists('User')) {
                $bnavUserModel = new User();
                if (method_exists($bnavUserModel, 'getMobileNavPins')) {
                    $bnavKullaniciPinleri = $bnavUserModel->getMobileNavPins($bnavUid);
                }
            }
            $_SESSION['user_mobile_nav_pins']     = $bnavKullaniciPinleri;
            $_SESSION['user_mobile_nav_pins_uid'] = $bnavUid;
        } catch (\Throwable $e) {
            $bnavKullaniciPinleri = null;
        }
    }
}

$bnavSeciliAnahtarlar = [];
$bnavKaynak = !empty($bnavKullaniciPinleri) ? $bnavKullaniciPinleri : $bnavVarsayilanPinler;
foreach ($bnavKaynak as $k) {
    if (isset($bnavAdayHaritasi[$k]) && !in_array($k, $bnavSeciliAnahtarlar, true)) {
        $bnavSeciliAnahtarlar[] = $k;
    }
    if (count($bnavSeciliAnahtarlar) >= 3) {
        break;
    }
}
// Yetki değişikliği vb. sebeple 3'ten az kaldıysa varsayılanlardan ve diğer erişilebilir sayfalardan tamamla
foreach (array_merge($bnavVarsayilanPinler, array_keys($bnavAdayHaritasi)) as $yedekKey) {
    if (count($bnavSeciliAnahtarlar) >= 3) {
        break;
    }
    if (isset($bnavAdayHaritasi[$yedekKey]) && !in_array($yedekKey, $bnavSeciliAnahtarlar, true)) {
        $bnavSeciliAnahtarlar[] = $yedekKey;
    }
}

$bnavSabit = [];
if ($bnavDashboard !== null) {
    $bnavSabit[] = $bnavDashboard;
}
foreach ($bnavSeciliAnahtarlar as $k) {
    $bnavSabit[] = $bnavAdayHaritasi[$k];
}

/* "Daha" panelindeki sayfalar: alt navigasyona sabitlenmemiş tüm erişilebilir sayfalar */
$bnavDaha = [];
foreach ($bnavAdayHaritasi as $k => $oge) {
    if (in_array($k, $bnavSeciliAnahtarlar, true)) {
        continue;
    }
    $bnavDaha[] = $oge;
}
$bnavTumAdaylar = array_values($bnavAdayHaritasi);
$bnavOzelPinAktif = !empty($bnavKullaniciPinleri);

/* ── Tenant / kullanıcı bilgileri ─────────────────────────────────────── */
$activeCompany = class_exists('TenantContext') ? TenantContext::activeCompany() : null;
$activePeriod  = class_exists('TenantContext') ? TenantContext::activePeriod() : null;
$periodStatusLabels = ['open' => 'Açık', 'locked' => 'Kilitli', 'closed' => 'Kapalı', 'archived' => 'Arşiv'];
$periodStatusClass  = ['open' => 'badge-success', 'locked' => 'badge-warning', 'closed' => 'badge-muted', 'archived' => 'badge-muted'];

$currentUserName   = class_exists('AuthGuard') && AuthGuard::isLoggedIn() ? AuthGuard::userName() : 'Misafir';
$currentUserRole   = class_exists('AuthGuard') && AuthGuard::isLoggedIn() ? AuthGuard::userRole() : 'guest';
$currentUserAvatar = (string)($_SESSION['user_avatar_path'] ?? '');
$roleLabels = [
    'super_admin' => 'Süper Yönetici',
    'admin' => 'Yönetici',
    'accountant' => 'Muhasebe',
    'user' => 'Kullanıcı',
    'guest' => 'Misafir',
];
$currentUserRoleLabel = $roleLabels[$currentUserRole] ?? 'Kullanıcı';

/* Tema: çerezden okunur → sunucu tarafında basılır, böylece sayfa
   açılışında açık/koyu tema arasında titreme (flash) olmaz. */
$tema = (($_COOKIE['nym_theme'] ?? '') === 'acik') ? 'acik' : 'koyu';

/* Kenar çubuğu daraltılmış mı (yalnızca ikon)? Tema gibi çerezden okunur ki
   sayfa açılışında genişlik titremesi olmasın. */
$sidebarDar = ($_COOKIE['nym_sidebar'] ?? '') === 'dar';

/* Şirket rengi (Şirket Ayarları → "Şirket rengi") sistemin vurgu rengini
   ezer. Seçim yapılmamışsa tasarım sisteminin varsayılanı kullanılır. */
$sirketRenkleri = [
    'emerald' => ['#22c55e', '#16a34a', '34,197,94',  '#15803d'],
    'blue'    => ['#3b82f6', '#2563eb', '59,130,246', '#1d4ed8'],
    'violet'  => ['#8b5cf6', '#7c3aed', '139,92,246', '#6d28d9'],
    'amber'   => ['#f59e0b', '#d97706', '245,158,11', '#b45309'],
    'rose'    => ['#f43f5e', '#e11d48', '244,63,94',  '#be123c'],
    'cyan'    => ['#06b6d4', '#0891b2', '6,182,212',  '#0e7490'],
    'slate'   => ['#94a3b8', '#64748b', '148,163,184','#334155'],
];
$sirketAyarlari = class_exists('TenantContext') ? TenantContext::activeCompanySettings() : [];
$sirketRengi = $sirketRenkleri[$sirketAyarlari['theme_color'] ?? ''] ?? null;

$sayfaBasligi = $topbarTitle ?? $pageTitle;
$sayfaIkonu   = $topbarIcon ?? '';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <!-- Panel sayfaları arama motorlarında indekslenmemeli -->
  <meta name="robots" content="noindex, nofollow, noarchive" />
  <meta name="googlebot" content="noindex, nofollow" />
  <title><?= htmlspecialchars($pageTitle) ?> — <?= htmlspecialchars(APP_NAME) ?></title>
  <meta name="csrf-token" content="<?= htmlspecialchars(Csrf::token(), ENT_QUOTES, 'UTF-8') ?>">

  <!-- PWA -->
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars(APP_NAME) ?>">
  <meta name="theme-color" content="<?= $tema === 'acik' ? '#f1f5f9' : '#0b1120' ?>">
  <?= SiteIkon::etiketler('panel') ?>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <link rel="stylesheet" href="<?= varlik('/css/panel-ui.css') ?>" />
  <?php if ($sirketRengi): ?>
  <style>
    :root {
      --accent: <?= $sirketRengi[0] ?>;
      --accent2: <?= $sirketRengi[1] ?>;
      --accent-text: <?= $sirketRengi[0] ?>;
      --glow: rgba(<?= $sirketRengi[2] ?>, .36);
      --accent-soft: rgba(<?= $sirketRengi[2] ?>, .15);
    }
    body[data-theme="acik"] {
      --accent-text: <?= $sirketRengi[3] ?>;
      --accent-soft: rgba(<?= $sirketRengi[2] ?>, .12);
    }
  </style>
  <?php endif; ?>
</head>
<body data-theme="<?= $tema === 'acik' ? 'acik' : 'koyu' ?>"<?= $sidebarDar ? ' class="sidebar-dar"' : '' ?>>

<!-- ═══ MASAÜSTÜ KENAR ÇUBUĞU ═══ -->
<aside class="sidebar">
  <div class="sidebar-head">
    <span class="sidebar-head-label">Menü</span>
    <button type="button" class="icon-btn sidebar-toggle js-sidebar-toggle"
            title="<?= $sidebarDar ? 'Menüyü genişlet' : 'Menüyü daralt' ?>"
            aria-label="<?= $sidebarDar ? 'Menüyü genişlet' : 'Menüyü daralt' ?>"
            aria-expanded="<?= $sidebarDar ? 'false' : 'true' ?>">
      <i class="fa-solid fa-angles-left"></i>
    </button>
  </div>

  <div class="tenant-box tenant-box-top">
    <div class="tenant-mark"></div>
    <div class="tenant-info">
      <div class="tenant-company" title="<?= htmlspecialchars($activeCompany['company_name'] ?? 'Şirket seçilmedi') ?>">
        <?= htmlspecialchars($activeCompany['company_name'] ?? 'Şirket seçilmedi') ?>
      </div>
      <div class="tenant-period">
        <span><?= htmlspecialchars(($activePeriod['period_name'] ?? 'Dönem seçilmedi') . (!empty($activePeriod['period_name']) ? ' Dönemi' : '')) ?></span>
        <?php if (!empty($activePeriod['status'])): ?>
          <span class="badge <?= $periodStatusClass[$activePeriod['status']] ?? 'badge-muted' ?>">
            <?= htmlspecialchars($periodStatusLabels[$activePeriod['status']] ?? $activePeriod['status']) ?>
          </span>
        <?php endif; ?>
      </div>
    </div>
    <div class="dropdown">
      <button class="tenant-menu-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Şirket işlemleri">
        <i class="fa-solid fa-ellipsis-vertical"></i>
      </button>
      <div class="dropdown-menu dropdown-menu-end">
        <a href="<?= BASE_URL ?>/companies/switch" class="dropdown-item"><i class="fa-solid fa-right-left"></i> Değiştir</a>
        <a href="<?= BASE_URL ?>/companies" class="dropdown-item"><i class="fa-solid fa-building"></i> Yönet</a>
        <?php if (!empty($activeCompany['id'])): ?>
          <a href="<?= BASE_URL ?>/companies/edit/<?= (int)$activeCompany['id'] ?>" class="dropdown-item"><i class="fa-solid fa-palette"></i> Ayarlar</a>
          <a href="<?= BASE_URL ?>/companies/periods/<?= (int)$activeCompany['id'] ?>" class="dropdown-item"><i class="fa-solid fa-calendar-days"></i> Dönemler</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <ul>
      <?php foreach ($menu as $m): ?>
        <?php if ($m['tip'] === 'divider'): ?>
          <li class="nav-divider"></li>

        <?php elseif ($m['tip'] === 'link'): ?>
          <li>
            <a href="<?= BASE_URL . $m['url'] ?>" class="nav-item<?= $activeMenu === $m['key'] ? ' active' : '' ?>">
              <i class="fa-solid <?= $m['ikon'] ?> nav-ico"></i>
              <span class="nav-txt"><?= htmlspecialchars($m['ad']) ?></span>
            </a>
          </li>

        <?php else: $acik = $grupAktifMi($m); ?>
          <li>
            <button type="button" class="nav-item js-nav-group<?= $acik ? ' active' : '' ?>"
                    data-hedef="<?= $m['id'] ?>" aria-expanded="<?= $acik ? 'true' : 'false' ?>">
              <i class="fa-solid <?= $m['ikon'] ?> nav-ico"></i>
              <span class="nav-txt"><?= htmlspecialchars($m['ad']) ?></span>
              <i class="fa-solid fa-chevron-down nav-caret"></i>
            </button>
            <ul class="nav-group<?= $acik ? ' open' : '' ?>" id="<?= $m['id'] ?>">
              <?php foreach ($m['alt'] as $alt): ?>
                <li>
                  <a href="<?= BASE_URL . $alt['url'] ?>"
                     class="nav-sub<?= $altAktifMi($alt) ? ' active' : '' ?><?= !empty($alt['vurgu']) ? ' is-highlight' : '' ?>">
                    <?= htmlspecialchars($alt['ad']) ?>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          </li>
        <?php endif; ?>
      <?php endforeach; ?>
    </ul>
  </nav>

</aside>

<!-- ═══ İÇERİK ═══ -->
<div class="main-wrap">

  <!-- Masaüstü üst bar -->
  <header class="top-bar">
    <div class="top-title">
      <?php if ($sayfaIkonu !== ''): ?><i class="<?= htmlspecialchars($sayfaIkonu) ?>"></i><?php endif; ?>
      <span><?= htmlspecialchars($sayfaBasligi) ?></span>
    </div>
    <div class="top-actions">
      <button type="button" class="icon-btn js-tema" title="Temayı değiştir" aria-label="Temayı değiştir">
        <i class="fa-solid <?= $tema === 'acik' ? 'fa-moon' : 'fa-sun' ?>"></i>
      </button>
      <a href="<?= BASE_URL ?>/takvim" class="icon-btn" title="Takvim">
        <i class="fa-regular fa-calendar-days"></i>
        <span class="dot-badge"><?= date('j') ?></span>
      </a>

      <div class="profile-wrap">
        <button class="profile-btn js-profil" aria-expanded="false">
          <div class="profile-avatar">
            <?php if ($currentUserAvatar !== ''): ?>
              <img src="<?= htmlspecialchars($currentUserAvatar) ?>" alt="<?= htmlspecialchars($currentUserName) ?>">
            <?php else: ?>
              <i class="fa-solid fa-user"></i>
            <?php endif; ?>
          </div>
          <div class="profile-meta">
            <div class="profile-name" title="<?= htmlspecialchars($currentUserName) ?>"><?= htmlspecialchars($currentUserName) ?></div>
            <div class="profile-role"><?= htmlspecialchars($currentUserRoleLabel) ?></div>
          </div>
          <i class="fa-solid fa-chevron-down profile-caret"></i>
        </button>

        <div class="profile-menu" id="profilMenu">
          <div class="pm-head">
            <div class="profile-avatar">
              <?php if ($currentUserAvatar !== ''): ?>
                <img src="<?= htmlspecialchars($currentUserAvatar) ?>" alt="<?= htmlspecialchars($currentUserName) ?>">
              <?php else: ?>
                <i class="fa-solid fa-user"></i>
              <?php endif; ?>
            </div>
            <div class="pm-head-meta">
              <div class="pm-head-name" title="<?= htmlspecialchars($currentUserName) ?>"><?= htmlspecialchars($currentUserName) ?></div>
              <div class="pm-head-role"><?= htmlspecialchars($currentUserRoleLabel) ?></div>
            </div>
          </div>
          <a href="<?= BASE_URL ?>/profil" class="pm-item"><i class="fa-solid fa-circle-user"></i> Hesabım</a>
          <a href="<?= BASE_URL ?>/profil/sifre-degistir" class="pm-item"><i class="fa-solid fa-lock"></i> Şifre Değiştir</a>
          <a href="<?= BASE_URL ?>/cikis" class="pm-item is-danger"><i class="fa-solid fa-arrow-right-from-bracket"></i> Çıkış Yap</a>
        </div>
      </div>
    </div>
  </header>

  <!-- Mobil üst bar -->
  <header class="mobile-topbar">
    <div class="mt-brand">
      <div class="brand-icon"><i class="fa-solid fa-chart-pie"></i></div>
      <div class="mt-titles">
        <div class="mt-title"><?= htmlspecialchars($sayfaBasligi) ?></div>
        <div class="mt-sub">
          <?= htmlspecialchars($activeCompany['short_name'] ?? $activeCompany['company_name'] ?? 'Şirket seçilmedi') ?>
          <?php if (!empty($activePeriod['period_name'])): ?>
            · <?= htmlspecialchars($activePeriod['period_name']) ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="mt-actions">
      <button type="button" class="icon-btn js-tema" title="Temayı değiştir" aria-label="Temayı değiştir">
        <i class="fa-solid <?= $tema === 'acik' ? 'fa-moon' : 'fa-sun' ?>"></i>
      </button>
      <a href="<?= BASE_URL ?>/profil" class="icon-btn" title="Hesabım"><i class="fa-solid fa-user"></i></a>
    </div>
  </header>

  <main class="page-content">
    <?= $content ?>
  </main>
</div>

<!-- ═══ MOBİL ALT NAVİGASYON ═══ -->
<nav class="bottom-nav">
  <div class="bottom-nav-inner" id="bnavBarInner">
    <?php foreach ($bnavSabit as $b): $aktif = !empty($b['aktif']) || $activeMenu === $b['key']; ?>
      <a href="<?= BASE_URL . $b['url'] ?>" class="bnav-item<?= $aktif ? ' active' : '' ?>" data-bnav-key="<?= htmlspecialchars($b['key']) ?>">
        <span class="bnav-icon-wrap<?= $aktif ? ' active' : '' ?>">
          <i class="fa-solid <?= $b['ikon'] ?> bnav-icon"></i>
        </span>
        <span class="bnav-label"><?= htmlspecialchars($b['bnavAd']) ?></span>
      </a>
    <?php endforeach; ?>
    <button type="button" class="bnav-item js-daha" aria-expanded="false">
      <span class="bnav-icon-wrap"><i class="fa-solid fa-ellipsis bnav-icon"></i></span>
      <span class="bnav-label">Daha</span>
    </button>
  </div>
</nav>

<div class="bnav-overlay" id="bnavOverlay"></div>

<div class="bnav-more-panel" id="bnavMorePanel"
     data-pins='<?= htmlspecialchars(json_encode(array_values($bnavSeciliAnahtarlar), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
     data-default-pins='<?= htmlspecialchars(json_encode($bnavVarsayilanPinler, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'>
  <div class="bnav-more-head">
    <div class="bnav-more-title" id="bnavMoreTitle">Tüm Sayfalar</div>
    <?php if ($bnavOturumAcik && count($bnavTumAdaylar) >= 3): ?>
      <button type="button" class="bnav-pin-edit-btn js-bnav-pin-toggle" id="bnavPinToggleBtn">
        <i class="fa-solid fa-thumbtack"></i>
        <span>Alt Barı Düzenle</span>
      </button>
    <?php endif; ?>
  </div>

  <div class="bnav-more-grid" id="bnavMoreNormalGrid">
    <?php foreach ($bnavDaha as $d): ?>
      <a href="<?= BASE_URL . $d['url'] ?>" class="bnav-more-item<?= $d['aktif'] ? ' active' : '' ?>" data-bnav-key="<?= htmlspecialchars($d['key']) ?>">
        <i class="fa-solid <?= $d['ikon'] ?>"></i> <?= htmlspecialchars($d['ad']) ?>
      </a>
    <?php endforeach; ?>
    <a href="<?= BASE_URL ?>/companies/switch" class="bnav-more-item" data-bnav-static="1"><i class="fa-solid fa-right-left"></i> Şirket Değiştir</a>
    <a href="<?= BASE_URL ?>/cikis" class="bnav-more-item" data-bnav-static="1"><i class="fa-solid fa-arrow-right-from-bracket"></i> Çıkış Yap</a>
  </div>

  <?php if ($bnavOturumAcik && count($bnavTumAdaylar) >= 3): ?>
  <div class="bnav-pin-editor" id="bnavPinEditor">
    <div class="bnav-pin-info">
      <span><i class="fa-solid fa-house"></i> <strong>Ana Sayfa</strong> sabittir. Diğer <strong>3</strong> butonu seçin:</span>
      <span class="bnav-pin-counter" id="bnavPinCounter">3 / 3</span>
    </div>
    <div class="bnav-pin-msg" id="bnavPinMsg" aria-live="polite"></div>
    <div class="bnav-more-grid" id="bnavPinGrid">
      <?php foreach ($bnavTumAdaylar as $aday):
        $pinIdx = array_search($aday['key'], $bnavSeciliAnahtarlar, true);
        $isPinned = $pinIdx !== false;
      ?>
        <button type="button"
                class="bnav-pin-card<?= $isPinned ? ' is-pinned' : '' ?>"
                data-key="<?= htmlspecialchars($aday['key']) ?>"
                data-ad="<?= htmlspecialchars($aday['ad'], ENT_QUOTES, 'UTF-8') ?>"
                data-bnav-ad="<?= htmlspecialchars($aday['bnavAd'], ENT_QUOTES, 'UTF-8') ?>"
                data-url="<?= htmlspecialchars($aday['url'], ENT_QUOTES, 'UTF-8') ?>"
                data-ikon="<?= htmlspecialchars($aday['ikon'], ENT_QUOTES, 'UTF-8') ?>"
                data-aktif="<?= $aday['aktif'] ? '1' : '0' ?>"
                aria-pressed="<?= $isPinned ? 'true' : 'false' ?>">
          <span class="bnav-pin-card-left">
            <i class="fa-solid <?= $aday['ikon'] ?>"></i>
            <span class="bnav-pin-card-txt"><?= htmlspecialchars($aday['ad']) ?></span>
          </span>
          <span class="bnav-pin-order"><?= $isPinned ? ($pinIdx + 1) : '' ?></span>
        </button>
      <?php endforeach; ?>
    </div>
    <div class="bnav-pin-actions">
      <button type="button" class="bnav-pin-btn bnav-pin-reset" id="bnavPinResetBtn">Varsayılana Dön</button>
      <div class="bnav-pin-actions-right">
        <button type="button" class="bnav-pin-btn bnav-pin-cancel" id="bnavPinCancelBtn">Vazgeç</button>
        <button type="button" class="bnav-pin-btn bnav-pin-save" id="bnavPinSaveBtn">
          <i class="fa-solid fa-check"></i> Kaydet
        </button>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<script>
  /* CSRF: panel-ui.js bu iki globali kullanarak TÜM form/fetch/link'lere
     otomatik token ekler — hiçbir modül view'i tek tek değiştirilmedi. */
  window.NYM_BASE_URL = <?= json_encode(BASE_URL) ?>;
  window.NYM_CSRF_TOKEN = <?= json_encode(Csrf::token()) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= varlik('/js/panel-ui.js') ?>"></script>
</body>
</html>
