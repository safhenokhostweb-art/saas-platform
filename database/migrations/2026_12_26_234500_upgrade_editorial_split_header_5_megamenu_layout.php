<?php

declare(strict_types=1);

use App\Services\AssetProvisioning\HeaderFullFidelityNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $slug = 'header-hdr-shrkty-5';
        $preset = DB::table('canvas_header_presets')->where('slug', $slug)->first();
        if (! $preset) {
            return;
        }

        $blocks = json_decode((string) $preset->blocks, true);
        if (! is_array($blocks) || empty($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        $block = $blocks[0];
        $props = is_array($block['props'] ?? null) ? $block['props'] : [];

        // 1. Rebuild #panel-divisions and #panel-investors with 2-part layout:
        //    2x2 item grid + bottom footer bar + featured photo card with badge/title/desc/CTA.
        $panelDivisions = <<<'HTML'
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
HTML;

        $panelInvestors = <<<'HTML'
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

        $html = (string) ($props['custom_html'] ?? '');
        $html = (string) preg_replace(
            '/<div\s+id="panel-divisions"\s+class="corp-mega-wrap"[\s\S]*?(?=\s*<div\s+id="panel-investors")/u',
            $panelDivisions . "\n\n",
            $html
        );
        $html = (string) preg_replace(
            '/<div\s+id="panel-investors"\s+class="corp-mega-wrap"[\s\S]*?(?=\s*<\/header>)/u',
            $panelInvestors . "\n",
            $html
        );
        $props['custom_html'] = $html;

        // 2. Append editorial-scoped 2-part mega-menu CSS preserving all --corp-* variables,
        //    gapless positioning (top: 100%), hidden guard, and z-index stacking.
        $css = (string) ($props['custom_css'] ?? '');
        $megaCssBlock = <<<'CSS'
/* Two-part Mega-Menu (Editorial Split #5: 2x2 grid + featured photo card + footer) */
.corp-mega-inner { padding-block: 26px 22px; }
.corp-mega-layout { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 32px; align-items: stretch; }
.corp-mega-main { display: flex; flex-direction: column; justify-content: space-between; min-width: 0; }
.corp-mega-heading { margin: 0 0 16px; font-size: 12.5px; font-weight: 600; color: var(--corp-muted); }
.corp-mega-grid--2col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 24px; }
.corp-mega-item { display: block; padding: 12px 14px; border-radius: 10px; transition: background 150ms var(--corp-ease); }
.corp-mega-title { display: block; font-size: 14px; font-weight: 700; color: var(--corp-text); }
.corp-mega-footer { margin-top: 24px; padding-top: 14px; border-top: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 12px; color: var(--corp-muted); }
.corp-mega-footer-link { color: var(--corp-accent); font-weight: 600; }
.corp-mega-footer-link:hover { text-decoration: underline; }
.corp-mega-featured { display: flex; flex-direction: column; border: 1px solid var(--corp-border); border-radius: 14px; overflow: hidden; background: var(--corp-panel-bg); transition: transform 180ms var(--corp-ease), box-shadow 180ms var(--corp-ease); }
.corp-mega-featured:hover { transform: translateY(-2px); box-shadow: 0 16px 32px rgba(2, 6, 23, 0.08); }
.corp-mega-featured-media { position: relative; height: 168px; overflow: hidden; background: var(--corp-accent); }
.corp-mega-featured-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
.corp-mega-featured-badge { position: absolute; bottom: 10px; inset-inline-start: 10px; padding: 4px 10px; border-radius: 999px; background: rgba(15, 23, 42, 0.85); color: #fff; font-size: 11px; font-weight: 600; backdrop-filter: blur(6px); }
.corp-mega-featured-body { padding: 14px 16px 16px; display: flex; flex-direction: column; gap: 6px; }
.corp-mega-featured-title { font-size: 14.5px; font-weight: 700; color: var(--corp-text); }
.corp-mega-featured-desc { margin: 0; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }
.corp-mega-featured-cta { margin-top: 6px; font-size: 12.5px; font-weight: 700; color: var(--corp-accent); }
CSS;

        if (! str_contains($css, '.corp-mega-layout')) {
            $css = rtrim($css) . "\n\n" . $megaCssBlock . "\n";
        }
        $props['custom_css'] = $css;

        // 3. Harden desktop mega-menu JS: smooth hover delay, panel mouseenter/mouseleave,
        //    and click-after-hover race protection while preserving Escape closing.
        $js = (string) ($props['custom_js'] ?? '');
        $oldDesktopJs = <<<'JS'
  // 2. Desktop Mega-Menus
  function closeAllMenus() {
    panels.forEach((p) => { p.hidden = true; });
    triggers.forEach((t) => t.setAttribute('aria-expanded', 'false'));
  }

  function openMenu(id) {
    closeAllMenus();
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
    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      if (trigger.getAttribute('aria-expanded') === 'true') closeAllMenus();
      else openMenu(id);
    });
  });

  header?.addEventListener('mouseleave', closeAllMenus);
JS;

        $newDesktopJs = <<<'JS'
  // 2. Desktop Mega-Menus
  let closeTimer = null;
  let lastHoverOpenId = null;
  let lastHoverOpenAt = 0;

  function cancelClose() {
    if (closeTimer) {
      clearTimeout(closeTimer);
      closeTimer = null;
    }
  }

  function scheduleClose() {
    cancelClose();
    closeTimer = setTimeout(closeAllMenus, 140);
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
    trigger.addEventListener('mouseenter', () => {
      lastHoverOpenId = id;
      lastHoverOpenAt = Date.now();
      openMenu(id);
    });
    trigger.addEventListener('click', (e) => {
      e.preventDefault();
      const justHovered = lastHoverOpenId === id && (Date.now() - lastHoverOpenAt) < 400;
      if (trigger.getAttribute('aria-expanded') === 'true' && !justHovered) {
        closeAllMenus();
      } else {
        openMenu(id);
      }
    });
  });

  panels.forEach((panel) => {
    panel.addEventListener('mouseenter', cancelClose);
    panel.addEventListener('mouseleave', scheduleClose);
  });

  header?.addEventListener('mouseenter', cancelClose);
  header?.addEventListener('mouseleave', scheduleClose);
JS;

        if (! str_contains($js, 'closeTimer') && str_contains($js, $oldDesktopJs)) {
            $js = str_replace($oldDesktopJs, $newDesktopJs, $js);
        }
        $props['custom_js'] = $js;

        $props['bg_color'] = '';
        $props['text_color'] = '';
        $props['_preset_slug'] = $slug;

        // Clear stale extracted snapshots so HeaderFullFidelityNormalizer recomputes them cleanly.
        unset($props['custom_links'], $props['custom_texts'], $props['custom_css_vars']);
        $props = app(HeaderFullFidelityNormalizer::class)->normalize($props);
        $props['bg_color'] = '';
        $props['text_color'] = '';
        $props['_preset_slug'] = $slug;

        $block['props'] = $props;
        $blocks[0] = $block;

        $now = now();
        DB::table('canvas_header_presets')
            ->where('slug', $slug)
            ->update([
                'description' => 'هدر شرکتی استایل تحریریه متقارن (Polestar / Kinfolk) با نشان تجاری مرکزی، منوی دوطرفه متقارن، مگامنوی دو بخشی (گرید ۲×۲ + کارت شاخص عکس‌دار + فوتر)، دراور موبایل، نوار پایین موبایل و جستجوی سریع',
                'blocks' => json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
            ]);

        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $hasCustomerDb = DB::select(
            "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'customer_site' LIMIT 1"
        );
        if ($hasCustomerDb === []) {
            return;
        }

        $activeRow = DB::select("SELECT value FROM `customer_site`.`settings` WHERE `key` = 'active_canvas_theme_data' LIMIT 1");
        $draftRow = DB::select("SELECT value FROM `customer_site`.`settings` WHERE `key` = 'canvas_draft_data' LIMIT 1");
        $baseRaw = $activeRow[0]->value ?? $draftRow[0]->value ?? null;
        if (! is_string($baseRaw) || $baseRaw === '') {
            return;
        }

        $themeData = json_decode($baseRaw, true);
        if (! is_array($themeData)) {
            return;
        }

        $existingBlockId = (string) ($themeData['header_blocks'][0]['id'] ?? $block['id'] ?? 'hdr_corp_editorial_05');
        $syncedBlock = [
            'id' => $existingBlockId !== '' ? $existingBlockId : 'hdr_corp_editorial_05',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $themeData['header_blocks'] = [$syncedBlock];
        if (! empty($themeData['header_variants']) && is_array($themeData['header_variants'])) {
            foreach ($themeData['header_variants'] as $idx => $variant) {
                if (is_array($variant) && ! empty($variant['is_default'])) {
                    $themeData['header_variants'][$idx]['blocks'] = [$syncedBlock];
                }
            }
        }

        $encodedTheme = json_encode($themeData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        DB::update(
            "UPDATE `customer_site`.`settings` SET `value` = ?, `updated_at` = ? WHERE `key` = 'canvas_draft_data'",
            [$encodedTheme, $now]
        );
        DB::update(
            "UPDATE `customer_site`.`settings` SET `value` = ?, `updated_at` = ? WHERE `key` = 'active_canvas_theme_data'",
            [$encodedTheme, $now]
        );

        $latestRev = DB::select(
            "SELECT id, revision_number, theme_data FROM `customer_site`.`theme_instance_revisions` WHERE theme_identifier = 'default' ORDER BY id DESC LIMIT 1"
        );
        $needsNewRevision = true;
        $nextRevNum = 1;
        if ($latestRev !== []) {
            $nextRevNum = ((int) $latestRev[0]->revision_number) + 1;
            $latestData = json_decode((string) $latestRev[0]->theme_data, true);
            $latestHeaderProps = $latestData['header_blocks'][0]['props'] ?? [];
            if (
                ($latestHeaderProps['_preset_slug'] ?? '') === $slug
                && ($latestHeaderProps['custom_css'] ?? '') === ($props['custom_css'] ?? '')
                && ($latestHeaderProps['custom_html'] ?? '') === ($props['custom_html'] ?? '')
                && ($latestHeaderProps['custom_js'] ?? '') === ($props['custom_js'] ?? '')
            ) {
                $needsNewRevision = false;
            }
        }

        if ($needsNewRevision) {
            $meta = json_encode(['theme_name' => 'قالب پایه', 'reason' => 'upgrade_header_5_megamenu_2part'], JSON_UNESCAPED_UNICODE);
            DB::insert(
                "INSERT INTO `customer_site`.`theme_instance_revisions` (`theme_identifier`, `revision_number`, `type`, `theme_data`, `metadata`, `created_at`) VALUES ('default', ?, 'publish', ?, ?, ?)",
                [$nextRevNum, $encodedTheme, $meta, $now]
            );
            $newRevId = DB::select("SELECT id FROM `customer_site`.`theme_instance_revisions` WHERE theme_identifier = 'default' ORDER BY id DESC LIMIT 1")[0]->id ?? null;
            if ($newRevId !== null) {
                DB::update(
                    "UPDATE `customer_site`.`settings` SET `value` = ?, `updated_at` = ? WHERE `key` = 'active_theme_revision_id'",
                    [(string) $newRevId, $now]
                );
                DB::update(
                    "UPDATE `customer_site`.`site_themes` SET `active_revision_id` = ?, `updated_at` = ? WHERE `theme_slug` = 'default'",
                    [(int) $newRevId, $now]
                );
            }
        }
    }

    public function down(): void
    {
        // Idempotent megamenu upgrade migration.
    }
};
