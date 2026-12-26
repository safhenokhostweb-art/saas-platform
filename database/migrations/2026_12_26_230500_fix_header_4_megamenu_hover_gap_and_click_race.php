<?php

declare(strict_types=1);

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

        $slug = 'header-hdr-shrkty-4';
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

        // 1. Replace `margin-top: 10px` with `padding-top: 10px` on `.corp-mega-wrap`
        //    so moving the pointer from `.corp-nav-link` to `.corp-mega-panel` never
        //    crosses a dead gap that fires `mouseleave` on `#siteHeader` and closes the panel.
        $css = (string) ($props['custom_css'] ?? '');
        $css = str_replace(
            '.corp-mega-wrap { position: absolute; inset-inline: 0; margin-top: 10px; padding-inline: 14px; z-index: 150; }',
            '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; margin-top: 0; padding-top: 10px; padding-inline: 14px; z-index: 150; }',
            $css
        );
        if (! str_contains($css, '.corp-mega-wrap[hidden]')) {
            $css = str_replace(
                '.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; margin-top: 0; padding-top: 10px; padding-inline: 14px; z-index: 150; }',
                ".corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; margin-top: 0; padding-top: 10px; padding-inline: 14px; z-index: 150; }\n.corp-mega-wrap[hidden] { display: none !important; }",
                $css
            );
        }
        $props['custom_css'] = $css;

        // 2. Harden JS so hovering a trigger opens the panel without an immediate click closing it,
        //    and add a short close delay on header mouseleave for smooth diagonal pointer travel.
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
      const justHovered = lastHoverOpenId === id && (Date.now() - lastHoverOpenAt) < 350;
      if (justHovered) {
        openMenu(id);
        return;
      }
      if (trigger.getAttribute('aria-expanded') === 'true') closeAllMenus();
      else openMenu(id);
    });
  });

  panels.forEach((panel) => {
    panel.addEventListener('mouseenter', cancelClose);
    panel.addEventListener('mouseleave', scheduleClose);
  });

  header?.addEventListener('mouseenter', cancelClose);
  header?.addEventListener('mouseleave', scheduleClose);
JS;

        if (str_contains($js, $oldDesktopJs)) {
            $js = str_replace($oldDesktopJs, $newDesktopJs, $js);
        }
        $props['custom_js'] = $js;
        $props['_preset_slug'] = $slug;

        $block['props'] = $props;
        $blocks[0] = $block;

        $now = now();
        DB::table('canvas_header_presets')
            ->where('slug', $slug)
            ->update([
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

        $draftRow = DB::select("SELECT value FROM `customer_site`.`settings` WHERE `key` = 'canvas_draft_data' LIMIT 1");
        $activeRow = DB::select("SELECT value FROM `customer_site`.`settings` WHERE `key` = 'active_canvas_theme_data' LIMIT 1");
        $baseRaw = $activeRow[0]->value ?? $draftRow[0]->value ?? null;
        if (! is_string($baseRaw) || $baseRaw === '') {
            return;
        }

        $themeData = json_decode($baseRaw, true);
        if (! is_array($themeData)) {
            return;
        }

        $existingBlockId = (string) ($themeData['header_blocks'][0]['id'] ?? $block['id'] ?? 'hdr_corp_floating_04');
        $syncedBlock = [
            'id' => $existingBlockId !== '' ? $existingBlockId : 'hdr_corp_floating_04',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $themeData['header_blocks'] = [$syncedBlock];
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
            "SELECT id, revision_number FROM `customer_site`.`theme_instance_revisions` WHERE theme_identifier = 'default' ORDER BY id DESC LIMIT 1"
        );
        $nextRevNum = $latestRev !== [] ? ((int) $latestRev[0]->revision_number) + 1 : 1;
        $meta = json_encode(['theme_name' => 'قالب پایه', 'reason' => 'fix_header_4_megamenu_hover_gap'], JSON_UNESCAPED_UNICODE);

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

    public function down(): void
    {
        // Idempotent megamenu hover-gap and click-race fix migration.
    }
};
