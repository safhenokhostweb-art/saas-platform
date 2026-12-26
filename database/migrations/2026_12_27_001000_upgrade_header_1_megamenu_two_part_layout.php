<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-1';

    private const BLOCK_ID = 'hdr_corp_glass_01';

    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $row = DB::table('canvas_header_presets')->where('slug', self::SLUG)->first();
        if (! $row) {
            return;
        }

        $blocks = json_decode((string) $row->blocks, true);
        if (! is_array($blocks) || ! isset($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        $props = is_array($blocks[0]['props'] ?? null) ? $blocks[0]['props'] : [];
        $html = (string) ($props['custom_html'] ?? '');
        $css = (string) ($props['custom_css'] ?? '');

        $panelsHtml = <<<'HTML'
  <div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden>
    <div class="corp-mega-panel">
      <div class="corp-container corp-mega-inner">
        <div class="corp-mega-layout">
          <div class="corp-mega-main">
            <div>
              <p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p>
              <div class="corp-mega-grid corp-mega-grid--2col">
                <a href="#patterns" class="corp-mega-item">
                  <span class="corp-mega-title">نفت، گاز و پتروشیمی</span>
                  <span class="corp-mega-desc">طراحی و اجرای تأسیسات پالایشگاهی و خطوط انتقال</span>
                </a>
                <a href="#patterns" class="corp-mega-item">
                  <span class="corp-mega-title">نیروگاه و انرژی خورشیدی</span>
                  <span class="corp-mega-desc">تولید پاک و توسعه نیروگاه‌های مقیاس صنعتی</span>
                </a>
                <a href="#patterns" class="corp-mega-item">
                  <span class="corp-mega-title">مهندسی و ساخت (EPC)</span>
                  <span class="corp-mega-desc">مدیریت کلیددر‌دست پروژه‌های ملی و زیرساختی</span>
                </a>
                <a href="#patterns" class="corp-mega-item">
                  <span class="corp-mega-title">لجستیک و بازرگانی بین‌الملل</span>
                  <span class="corp-mega-desc">زنجیره تأمین مواد اولیه و صادرات منطقه‌ای</span>
                </a>
              </div>
            </div>
            <div class="corp-mega-footer">
              <span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span>
              <a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a>
            </div>
          </div>
          <a href="#patterns" class="corp-mega-featured">
            <div class="corp-mega-featured-media">
              <img src="/images/storefront-v1/laptop-featured.avif" alt="مجتمع تحقیق و مهندسی انرژی غرب" decoding="async" />
              <span class="corp-mega-featured-badge">پروژه شاخص</span>
            </div>
            <div class="corp-mega-featured-body">
              <strong class="corp-mega-featured-title">مجتمع تحقیق و مهندسی انرژی غرب</strong>
              <p class="corp-mega-featured-desc">بهره‌برداری از نخستین پردیس هوشمند پایش انرژی با کاهش ۲۴ درصدی مصرف صنعتی.</p>
              <span class="corp-mega-featured-cta">مطالعه گزارش پروژه ←</span>
            </div>
          </a>
        </div>
      </div>
    </div>
  </div>

  <div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden>
    <div class="corp-mega-panel">
      <div class="corp-container corp-mega-inner">
        <div class="corp-mega-layout">
          <div class="corp-mega-main">
            <div>
              <p class="corp-mega-heading">شفافیت و گزارش‌دهی مالی</p>
              <div class="corp-mega-grid corp-mega-grid--2col">
                <a href="#customize" class="corp-mega-item">
                  <span class="corp-mega-title">صورت‌های مالی حسابرسی‌شده</span>
                  <span class="corp-mega-desc">دسترسی به گزارش‌های فصلی و سالانه گروه</span>
                </a>
                <a href="#customize" class="corp-mega-item">
                  <span class="corp-mega-title">تقویم مجامع و اطلاعیه‌ها</span>
                  <span class="corp-mega-desc">برنامه زمان‌بندی مجامع عمومی و تقسیم سود</span>
                </a>
                <a href="#customize" class="corp-mega-item">
                  <span class="corp-mega-title">حاکمیت شرکتی</span>
                  <span class="corp-mega-desc">منشور اخلاقی، کمیته‌های تخصصی و اعضای هیئت‌مدیره</span>
                </a>
                <a href="#customize" class="corp-mega-item">
                  <span class="corp-mega-title">گزارش توسعه پایدار</span>
                  <span class="corp-mega-desc">عملکرد زیست‌محیطی و مسئولیت اجتماعی هلدینگ</span>
                </a>
              </div>
            </div>
            <div class="corp-mega-footer">
              <span>تهران، بلوار نلسون ماندلا · ۰۲۱-۸۸۵۰۴۲۱۰</span>
              <a href="#contact" class="corp-mega-footer-link">ارتباط با واحد مشاوره</a>
            </div>
          </div>
          <a href="#customize" class="corp-mega-featured">
            <div class="corp-mega-featured-media">
              <img src="/images/storefront-v1/laptop-featured.avif" alt="عملکرد مالی و چشم‌انداز راهبردی" decoding="async" />
              <span class="corp-mega-featured-badge">گزارش سالانه ۱۴۰۴</span>
            </div>
            <div class="corp-mega-featured-body">
              <strong class="corp-mega-featured-title">عملکرد مالی و چشم‌انداز راهبردی</strong>
              <p class="corp-mega-featured-desc">خلاصه دستاوردهای عملیاتی، رشد صادرات و برنامه سرمایه‌گذاری پنج‌ساله.</p>
              <span class="corp-mega-featured-cta">مشاهده خلاصه گزارش ←</span>
            </div>
          </a>
        </div>
      </div>
    </div>
  </div>
HTML;

        // Replace only the megamenu panels section inside <header> without touching bar/nav/drawer/bottom-nav.
        $updatedHtml = (string) preg_replace(
            '/\s*<div\b[^>]*\bid="panel-divisions"[^>]*>.*<\/header>/s',
            "\n" . $panelsHtml . "\n</header>",
            $html,
            1
        );

        if ($updatedHtml === $html && ! str_contains($html, 'corp-mega-featured')) {
            return;
        }

        // Upgrade only the megamenu CSS rules while preserving all --corp-* variables untouched.
        $megaCss = <<<'CSS'
/* --- Header 1 Two-Part Megamenu Upgrade --- */
.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 120; }
.corp-mega-wrap[hidden] { display: none !important; }
.corp-mega-panel { background: var(--corp-panel-bg); color: var(--corp-text); border: 1px solid var(--corp-border); border-inline: 0; border-top: 0; box-shadow: 0 24px 48px rgba(2, 6, 23, 0.14); animation: corpFadeIn 180ms var(--corp-ease) forwards; }
.corp-mega-inner { padding-block: 24px 20px; }
.corp-mega-layout { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 28px; align-items: stretch; }
.corp-mega-main { display: flex; flex-direction: column; justify-content: space-between; min-width: 0; }
.corp-mega-heading { margin: 0 0 14px; font-size: 12.5px; font-weight: 600; color: var(--corp-muted); }
.corp-mega-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.corp-mega-grid--2col { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 20px; }
.corp-mega-item { display: block; padding: 12px; border-radius: 10px; transition: background 150ms var(--corp-ease); }
.corp-mega-item:hover { background: var(--corp-panel-hover); }
.corp-mega-title { display: block; font-size: 14px; font-weight: 600; color: var(--corp-text); }
.corp-mega-desc { display: block; margin-top: 4px; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }
.corp-mega-footer { margin-top: 20px; padding-top: 14px; border-top: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 12px; color: var(--corp-muted); }
.corp-mega-footer-link { color: var(--corp-accent); font-weight: 600; }
.corp-mega-footer-link:hover { text-decoration: underline; }
.corp-mega-featured { display: flex; flex-direction: column; border: 1px solid var(--corp-border); border-radius: 14px; overflow: hidden; background: var(--corp-panel-bg); transition: transform 180ms var(--corp-ease), box-shadow 180ms var(--corp-ease); }
.corp-mega-featured:hover { transform: translateY(-2px); box-shadow: 0 16px 32px rgba(2, 6, 23, 0.08); }
.corp-mega-featured-media { position: relative; height: 156px; overflow: hidden; background: #0f172a; }
.corp-mega-featured-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
.corp-mega-featured-badge { position: absolute; bottom: 10px; inset-inline-start: 10px; padding: 4px 10px; border-radius: 999px; background: rgba(15, 23, 42, 0.78); color: #fff; font-size: 11px; font-weight: 600; backdrop-filter: blur(6px); }
.corp-mega-featured-body { padding: 14px 16px 16px; display: flex; flex-direction: column; gap: 6px; }
.corp-mega-featured-title { font-size: 14px; font-weight: 700; color: var(--corp-text); }
.corp-mega-featured-desc { margin: 0; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }
.corp-mega-featured-cta { margin-top: 4px; font-size: 12.5px; font-weight: 700; color: var(--corp-accent); }
/* --- End Header 1 Two-Part Megamenu Upgrade --- */
CSS;

        $css = (string) preg_replace(
            '/\/\*\s*---\s*Header 1 Two-Part Megamenu Upgrade\s*---\s*\*\/.*?\/\*\s*---\s*End Header 1 Two-Part Megamenu Upgrade\s*---\s*\*\//s',
            '',
            $css
        );
        $updatedCss = rtrim($css) . "\n\n" . $megaCss;

        // Ensure smooth dead-gap-free hover/click & Escape handling on megamenu JS.
        $updatedJs = <<<'JS'
document.addEventListener('DOMContentLoaded', () => {
  const header = document.getElementById('siteHeader');
  const triggers = document.querySelectorAll('[data-menu-trigger]');
  const panels = document.querySelectorAll('[data-menu-panel]');

  const drawer = document.getElementById('mobileDrawer');
  const openDrawerBtns = document.querySelectorAll('[data-open-drawer]');
  const closeDrawerBtns = document.querySelectorAll('[data-close-drawer]');
  const mobileToggles = document.querySelectorAll('[data-mobile-toggle]');
  const bottomTabs = document.querySelectorAll('[data-bnav-tab]');

  const searchModal = document.getElementById('searchModal');
  const searchInput = document.getElementById('searchInput');
  const searchItems = document.querySelectorAll('[data-search-text]');
  const openSearchBtns = document.querySelectorAll('[data-open-search]');
  const closeSearchBtns = document.querySelectorAll('[data-close-search]');

  let closeTimer = null;

  function syncScroll() {
    header?.classList.toggle('is-scrolled', window.scrollY > 12);
  }
  syncScroll();
  window.addEventListener('scroll', syncScroll, { passive: true });

  function cancelClose() {
    if (closeTimer) {
      clearTimeout(closeTimer);
      closeTimer = null;
    }
  }

  function scheduleClose() {
    cancelClose();
    closeTimer = setTimeout(closeAllMenus, 160);
  }

  function closeAllMenus() {
    cancelClose();
    panels.forEach((p) => { p.hidden = true; });
    triggers.forEach((t) => t.setAttribute('aria-expanded', 'false'));
  }

  function openMenu(id) {
    cancelClose();
    panels.forEach((p) => { p.hidden = true; });
    triggers.forEach((t) => t.setAttribute('aria-expanded', 'false'));
    const panel = document.getElementById('panel-' + id);
    const trigger = document.querySelector('[data-menu-trigger="' + id + '"]');
    if (panel && trigger) {
      panel.hidden = false;
      trigger.setAttribute('aria-expanded', 'true');
    }
  }

  triggers.forEach((trigger) => {
    const id = trigger.getAttribute('data-menu-trigger');
    if (!id) return;
    trigger.addEventListener('mouseenter', () => openMenu(id));
    trigger.addEventListener('mouseleave', scheduleClose);
    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      if (trigger.getAttribute('aria-expanded') === 'true') closeAllMenus();
      else openMenu(id);
    });
  });

  panels.forEach((panel) => {
    panel.addEventListener('mouseenter', cancelClose);
    panel.addEventListener('mouseleave', scheduleClose);
  });

  header?.addEventListener('mouseleave', scheduleClose);
  document.addEventListener('click', (e) => {
    if (header && !header.contains(e.target)) closeAllMenus();
  });

  function openDrawer() {
    if (!drawer) return;
    closeAllMenus();
    closeSearch();
    drawer.hidden = false;
    document.body.style.overflow = 'hidden';
    openDrawerBtns.forEach((b) => b.setAttribute('aria-expanded', 'true'));
  }

  function closeDrawer() {
    if (!drawer) return;
    drawer.hidden = true;
    document.body.style.overflow = '';
    openDrawerBtns.forEach((b) => b.setAttribute('aria-expanded', 'false'));
  }

  openDrawerBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      if (drawer && !drawer.hidden) closeDrawer();
      else openDrawer();
    });
  });
  closeDrawerBtns.forEach((btn) => btn.addEventListener('click', closeDrawer));

  mobileToggles.forEach((btn) => {
    const id = btn.getAttribute('data-mobile-toggle');
    const sub = id ? document.getElementById('mobile-sub-' + id) : null;
    if (!sub) return;
    btn.addEventListener('click', () => {
      const expanded = btn.getAttribute('aria-expanded') === 'true';
      btn.setAttribute('aria-expanded', String(!expanded));
      sub.hidden = expanded;
    });
  });

  bottomTabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const id = tab.getAttribute('data-bnav-tab');
      if (id === 'menu' || id === 'search') return;
      bottomTabs.forEach((item) => item.classList.remove('is-active'));
      tab.classList.add('is-active');
    });
  });

  function openSearch() {
    if (!searchModal) return;
    closeAllMenus();
    closeDrawer();
    searchModal.hidden = false;
    if (searchInput) {
      searchInput.value = '';
      filterSearch('');
      setTimeout(() => searchInput.focus(), 40);
    }
  }

  function closeSearch() {
    if (searchModal) searchModal.hidden = true;
  }

  function filterSearch(raw) {
    const q = raw.trim().toLowerCase();
    searchItems.forEach((item) => {
      const text = (item.getAttribute('data-search-text') || '').toLowerCase();
      item.style.display = !q || text.includes(q) ? 'block' : 'none';
    });
  }

  openSearchBtns.forEach((b) => b.addEventListener('click', openSearch));
  closeSearchBtns.forEach((b) => b.addEventListener('click', closeSearch));
  searchInput?.addEventListener('input', (e) => filterSearch(e.target.value));

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      closeAllMenus();
      closeDrawer();
      closeSearch();
    }
  });
});
JS;

        $props['custom_html'] = $updatedHtml;
        $props['custom_css'] = $updatedCss;
        $props['custom_js'] = $updatedJs;
        $blocks[0]['props'] = $props;

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        $this->syncCustomerSite($blocks[0]);
    }

    public function down(): void
    {
        // Idempotent megamenu upgrade migration.
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function syncCustomerSite(array $block): void
    {
        $pdo = $this->connectCustomerSitePdo();
        if (! $pdo instanceof PDO) {
            return;
        }

        $nowStr = now()->toDateTimeString();

        foreach (['canvas_draft_data', 'active_canvas_theme_data'] as $settingKey) {
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = ? LIMIT 1');
            $stmt->execute([$settingKey]);
            $raw = $stmt->fetchColumn();
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                continue;
            }
            $data['header_blocks'] = [$block];
            $upd = $pdo->prepare('UPDATE settings SET value = ?, updated_at = ? WHERE `key` = ?');
            $upd->execute([
                json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $nowStr,
                $settingKey,
            ]);
        }

        $activeRevId = (int) ($pdo->query("SELECT value FROM settings WHERE `key` = 'active_theme_revision_id' LIMIT 1")->fetchColumn() ?: 0);
        if ($activeRevId > 0) {
            $this->updateRevisionHeader($pdo, $activeRevId, $block);
        }

        $stmt = $pdo->prepare('SELECT id FROM theme_instance_revisions WHERE theme_data LIKE ? OR theme_data LIKE ?');
        $stmt->execute(['%' . self::SLUG . '%', '%' . self::BLOCK_ID . '%']);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $revId) {
            $id = (int) $revId;
            if ($id > 0 && $id !== $activeRevId) {
                $this->updateRevisionHeader($pdo, $id, $block);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function updateRevisionHeader(PDO $pdo, int $revId, array $block): void
    {
        $stmt = $pdo->prepare('SELECT theme_data FROM theme_instance_revisions WHERE id = ? LIMIT 1');
        $stmt->execute([$revId]);
        $raw = $stmt->fetchColumn();
        if (! is_string($raw) || $raw === '') {
            return;
        }
        $data = json_decode($raw, true);
        if (! is_array($data)) {
            return;
        }
        $data['header_blocks'] = [$block];
        $upd = $pdo->prepare('UPDATE theme_instance_revisions SET theme_data = ? WHERE id = ?');
        $upd->execute([
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $revId,
        ]);
    }

    private function connectCustomerSitePdo(): ?PDO
    {
        $envPath = dirname(base_path()) . DIRECTORY_SEPARATOR . 'customer-site' . DIRECTORY_SEPARATOR . '.env';
        if (! is_file($envPath)) {
            return null;
        }

        $env = [];
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1), " \t\n\r\0\x0B\"'");
            $env[$k] = $v;
        }

        if (($env['DB_CONNECTION'] ?? 'mysql') !== 'mysql' || empty($env['DB_DATABASE'])) {
            return null;
        }

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $env['DB_HOST'] ?? '127.0.0.1',
                $env['DB_PORT'] ?? '3306',
                $env['DB_DATABASE']
            );

            return new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (Throwable) {
            return null;
        }
    }
};
