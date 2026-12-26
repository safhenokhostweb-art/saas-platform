<?php

declare(strict_types=1);

use App\Services\AssetProvisioning\HeaderFullFidelityNormalizer;
use App\Services\AssetProvisioning\HeaderRegionAdapter;
use App\Services\AssetProvisioning\HtmlToIrExtractor;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityModePolicy;
use SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-1';

    private const BLOCK_ID = 'hdr_corp_glass_01';

    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $html = <<<'HTML'
<header id="siteHeader" class="corp-header corp-style-glass">
  <div class="corp-bar">
    <div class="corp-container corp-bar-inner">
      <a href="#" class="corp-brand">
        <span class="corp-logo-box">
          <svg viewBox="0 0 24 24" class="corp-logo-icon" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
            <path d="M4 19L12 5l8 14M8.5 13.5h7" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </span>
        <span class="corp-brand-name">گروه صنعتی آرسین</span>
      </a>

      <nav class="corp-nav" aria-label="منوی اصلی">
        <a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions">
          <span>حوزه‌های فعالیت</span>
          <svg viewBox="0 0 24 24" class="corp-chevron" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </a>
        <a href="#standards" class="corp-nav-link">پروژه‌ها</a>
        <a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors">
          <span>امور سهامداران</span>
          <svg viewBox="0 0 24 24" class="corp-chevron" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </a>
        <a href="#standards" class="corp-nav-link">درباره ما</a>
        <a href="#export" class="corp-nav-link">اخبار</a>
      </nav>

      <div class="corp-actions">
        <button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="11" cy="11" r="7" />
            <path d="M20 20l-3.5-3.5" stroke-linecap="round" />
          </svg>
        </button>
        <a href="#contact" class="corp-cta">درخواست جلسه</a>
        <button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو" aria-expanded="false" aria-controls="mobileDrawer">
          <span class="corp-menu-lines" aria-hidden="true"></span>
        </button>
      </div>
    </div>
  </div>

  <div id="panel-divisions" class="corp-mega-wrap" data-menu-panel hidden>
    <div class="corp-mega-panel">
      <div class="corp-container corp-mega-inner">
        <p class="corp-mega-heading">شرکت‌ها و دپارتمان‌های تخصصی</p>
        <div class="corp-mega-grid">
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
    </div>
  </div>

  <div id="panel-investors" class="corp-mega-wrap" data-menu-panel hidden>
    <div class="corp-mega-panel">
      <div class="corp-container corp-mega-inner">
        <p class="corp-mega-heading">شفافیت و گزارش‌دهی مالی</p>
        <div class="corp-mega-grid">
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
    </div>
  </div>
</header>

<div id="mobileDrawer" class="corp-drawer-root" role="dialog" aria-modal="true" aria-label="منوی موبایل" hidden>
  <div class="corp-drawer-backdrop" data-close-drawer></div>
  <aside class="corp-drawer-panel">
    <div class="corp-drawer-head">
      <span class="corp-brand">
        <span class="corp-logo-box"><svg viewBox="0 0 24 24" class="corp-logo-icon" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
          <path d="M4 19L12 5l8 14M8.5 13.5h7" stroke-linecap="round" stroke-linejoin="round" />
        </svg></span>
        <span class="corp-brand-name">گروه صنعتی آرسین</span>
      </span>
      <button type="button" class="corp-icon-btn" data-close-drawer aria-label="بستن منو">✕</button>
    </div>

    <div class="corp-drawer-body">
      <button type="button" class="corp-drawer-search" data-open-search>
        <span>جستجو در خدمات و مطالب...</span>
      </button>
      <nav class="corp-drawer-nav" aria-label="منوی کشویی">
        <div class="corp-drawer-group">
          <button type="button" class="corp-drawer-trigger" data-mobile-toggle="divisions" aria-expanded="false">
            <span class="corp-drawer-label"><span>حوزه‌های فعالیت</span></span>
            <svg viewBox="0 0 24 24" class="corp-chevron" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </button>
          <div class="corp-drawer-sub" id="mobile-sub-divisions" hidden>
            <a href="#patterns" class="corp-drawer-sub-link">
              <strong>نفت، گاز و پتروشیمی</strong>
              <small>طراحی و اجرای تأسیسات پالایشگاهی و خطوط انتقال</small>
            </a>
            <a href="#patterns" class="corp-drawer-sub-link">
              <strong>نیروگاه و انرژی خورشیدی</strong>
              <small>تولید پاک و توسعه نیروگاه‌های مقیاس صنعتی</small>
            </a>
            <a href="#patterns" class="corp-drawer-sub-link">
              <strong>مهندسی و ساخت (EPC)</strong>
              <small>مدیریت کلیددر‌دست پروژه‌های ملی و زیرساختی</small>
            </a>
            <a href="#patterns" class="corp-drawer-sub-link">
              <strong>لجستیک و بازرگانی بین‌الملل</strong>
              <small>زنجیره تأمین مواد اولیه و صادرات منطقه‌ای</small>
            </a>
          </div>
        </div>
        <a href="#standards" class="corp-drawer-link"><span>پروژه‌ها</span></a>
        <div class="corp-drawer-group">
          <button type="button" class="corp-drawer-trigger" data-mobile-toggle="investors" aria-expanded="false">
            <span class="corp-drawer-label"><span>امور سهامداران</span></span>
            <svg viewBox="0 0 24 24" class="corp-chevron" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </button>
          <div class="corp-drawer-sub" id="mobile-sub-investors" hidden>
            <a href="#customize" class="corp-drawer-sub-link">
              <strong>صورت‌های مالی حسابرسی‌شده</strong>
              <small>دسترسی به گزارش‌های فصلی و سالانه گروه</small>
            </a>
            <a href="#customize" class="corp-drawer-sub-link">
              <strong>تقویم مجامع و اطلاعیه‌ها</strong>
              <small>برنامه زمان‌بندی مجامع عمومی و تقسیم سود</small>
            </a>
            <a href="#customize" class="corp-drawer-sub-link">
              <strong>حاکمیت شرکتی</strong>
              <small>منشور اخلاقی، کمیته‌های تخصصی و اعضای هیئت‌مدیره</small>
            </a>
            <a href="#customize" class="corp-drawer-sub-link">
              <strong>گزارش توسعه پایدار</strong>
              <small>عملکرد زیست‌محیطی و مسئولیت اجتماعی هلدینگ</small>
            </a>
          </div>
        </div>
        <a href="#standards" class="corp-drawer-link"><span>درباره ما</span></a>
        <a href="#export" class="corp-drawer-link"><span>اخبار</span></a>
      </nav>
    </div>

    <div class="corp-drawer-foot">
      <a href="#contact" class="corp-cta corp-cta-drawer" data-close-drawer>درخواست جلسه</a>
      <div class="corp-drawer-contact">
        <span>تهران، بلوار نلسون ماندلا</span>
        <a href="tel:۰۲۱۸۸۵۰۴۲۱۰" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a>
      </div>
    </div>
  </aside>
</div>

<nav class="corp-bottom-nav" aria-label="منوی پایین موبایل">
  <div class="corp-bottom-nav-inner">
    <a href="#" class="corp-bnav-item is-active" data-bnav-tab="home">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5" /><path d="M5 9.5V20h14V9.5" /></svg></span>
      <span class="corp-bnav-label">خانه</span>
    </a>
    <a href="#services" class="corp-bnav-item" data-bnav-tab="services">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></svg></span>
      <span class="corp-bnav-label">راهکارها</span>
    </a>
    <button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search" aria-label="جستجو">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg></span>
      <span class="corp-bnav-label">جستجو</span>
    </button>
    <a href="#contact" class="corp-bnav-item" data-bnav-tab="action">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" /></svg></span>
      <span class="corp-bnav-label">مشاوره</span>
    </a>
    <button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu" aria-label="منو">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg></span>
      <span class="corp-bnav-label">منو</span>
    </button>
  </div>
</nav>

<div id="searchModal" class="corp-search-overlay" role="dialog" aria-modal="true" aria-label="جستجو" hidden>
  <div class="corp-search-backdrop" data-close-search></div>
  <div class="corp-search-dialog">
    <div class="corp-search-row">
      <input id="searchInput" type="search" class="corp-search-input" placeholder="جستجو در خدمات و مطالب گروه صنعتی آرسین..." />
      <button type="button" class="corp-icon-btn" data-close-search aria-label="بستن">✕</button>
    </div>
    <div class="corp-search-results">
      <a href="#contact" class="corp-search-item" data-search-text="حوزه نفت، گاز و پتروشیمی دپارتمان‌ها شرح توانمندی‌های طراحی و اجرای پروژه‌های پالایشگاهی">
        <span class="corp-search-title">حوزه نفت، گاز و پتروشیمی</span>
        <span class="corp-search-meta">دپارتمان‌ها · شرح توانمندی‌های طراحی و اجرای پروژه‌های پالایشگاهی</span>
      </a>
      <a href="#contact" class="corp-search-item" data-search-text="صورت‌های مالی حسابرسی‌شده ۱۴۰۴ امور سهامداران گزارش‌های دوره‌ای و عملکرد تلفیقی گروه صنعتی آرسین">
        <span class="corp-search-title">صورت‌های مالی حسابرسی‌شده ۱۴۰۴</span>
        <span class="corp-search-meta">امور سهامداران · گزارش‌های دوره‌ای و عملکرد تلفیقی گروه صنعتی آرسین</span>
      </a>
      <a href="#contact" class="corp-search-item" data-search-text="پردیس هوشمند مهندسی انرژی پروژه‌ها گزارش کامل بهره‌برداری و صرفه‌جویی انرژی">
        <span class="corp-search-title">پردیس هوشمند مهندسی انرژی</span>
        <span class="corp-search-meta">پروژه‌ها · گزارش کامل بهره‌برداری و صرفه‌جویی انرژی</span>
      </a>
      <a href="#contact" class="corp-search-item" data-search-text="تماس با دفتر مرکزی تهران ارتباط با ما نشانی دفتر بلوار نلسون ماندلا و شماره مستقیم دبیرخانه">
        <span class="corp-search-title">تماس با دفتر مرکزی تهران</span>
        <span class="corp-search-meta">ارتباط با ما · نشانی دفتر بلوار نلسون ماندلا و شماره مستقیم دبیرخانه</span>
      </a>
    </div>
  </div>
</div>
HTML;

        $css = <<<'CSS'
:root {
  --corp-font: "Vazirmatn", system-ui, -apple-system, sans-serif;
  --corp-container: 1280px;
  --corp-height: 72px;
  --corp-nav-gap: 32px;
  --corp-page-bg: #FAFAFA;
  --corp-page-text: #0F172A;
  --corp-surface: rgba(255, 255, 255, 0.88);
  --corp-text: #0F172A;
  --corp-nav-text: #475569;
  --corp-muted: #64748B;
  --corp-border: #E2E8F0;
  --corp-panel-bg: #FFFFFF;
  --corp-panel-hover: #F8FAFC;
  --corp-accent: #1E3A8A;
  --corp-cta-bg: #1E3A8A;
  --corp-cta-text: #FFFFFF;
  --corp-radius: 12px;
  --corp-ease: cubic-bezier(0.16, 1, 0.3, 1);
}

*, *::before, *::after { box-sizing: border-box; }
a { color: inherit; text-decoration: none; }
button { font-family: inherit; }

.corp-container { width: 100%; max-width: var(--corp-container); margin-inline: auto; padding-inline: 20px; }

.corp-header { position: sticky; top: 0; inset-inline: 0; z-index: 100; }
.corp-header.is-scrolled .corp-bar { box-shadow: 0 12px 32px rgba(2, 6, 23, 0.08); }

.corp-utility { background: #F8FAFC; border-bottom: 1px solid var(--corp-border); font-size: 12px; color: var(--corp-nav-text); }
.corp-utility-inner { height: 36px; display: flex; align-items: center; justify-content: space-between; }
.corp-hotline { font-variant-numeric: tabular-nums; }

.corp-bar {
  background: var(--corp-surface);
  color: var(--corp-text);
  backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
  border-bottom: 1px solid var(--corp-border);
}
.corp-bar-inner { height: var(--corp-height); display: flex; align-items: center; justify-content: space-between; gap: 28px; }

.corp-brand { display: inline-flex; align-items: center; gap: 10px; font-size: 17px; font-weight: 700; white-space: nowrap; flex-shrink: 0; }
.corp-logo-box { width: 32px; height: 32px; border-radius: 8px; background: var(--corp-accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.corp-logo-icon { width: 16px; height: 16px; }

.corp-nav { display: none; align-items: center; gap: var(--corp-nav-gap); font-size: 14px; font-weight: 500; }
.corp-nav-split, .corp-actions-split { flex: 1; }
.corp-actions-split { justify-content: flex-end; }
.corp-nav-link { position: relative; display: inline-flex; align-items: center; gap: 5px; padding-block: 8px; color: var(--corp-nav-text); white-space: nowrap; transition: color 150ms var(--corp-ease); }
.corp-nav-link:hover, .corp-nav-link[aria-expanded="true"] { color: var(--corp-text); }
.corp-chevron { width: 14px; height: 14px; opacity: 0.65; transition: transform 180ms var(--corp-ease); }
[aria-expanded="true"] .corp-chevron { transform: rotate(180deg); opacity: 1; }

.corp-actions { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
.corp-icon-btn { width: 38px; height: 38px; border: 0; border-radius: 10px; background: transparent; color: var(--corp-nav-text); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; font-size: 16px; }
.corp-icon-btn:hover { background: var(--corp-panel-hover); color: var(--corp-text); }

.corp-cta { display: none; align-items: center; justify-content: center; padding: 9px 18px; border-radius: var(--corp-radius); background: var(--corp-cta-bg); color: var(--corp-cta-text); font-size: 13.5px; font-weight: 600; white-space: nowrap; transition: opacity 150ms var(--corp-ease); }
.corp-cta:hover { opacity: 0.9; }
.corp-cta-drawer { display: flex; width: 100%; min-height: 46px; }

.corp-menu-btn { width: 40px; height: 40px; border: 1px solid var(--corp-border); border-radius: 10px; background: transparent; color: var(--corp-text); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
.corp-menu-lines { position: relative; width: 18px; height: 2px; background: currentColor; border-radius: 2px; }
.corp-menu-lines::before, .corp-menu-lines::after { content: ""; position: absolute; inset-inline: 0; height: 2px; background: currentColor; border-radius: 2px; }
.corp-menu-lines::before { top: -6px; }
.corp-menu-lines::after { top: 6px; }

.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 120; }
.corp-mega-wrap[hidden] { display: none !important; }
.corp-mega-panel { background: var(--corp-panel-bg); color: var(--corp-text); border: 1px solid var(--corp-border); border-inline: 0; border-top: 0; box-shadow: 0 24px 48px rgba(2, 6, 23, 0.14); animation: corpFadeIn 180ms var(--corp-ease) forwards; }
.corp-mega-inner { padding-block: 28px; }
.corp-mega-heading { margin: 0 0 14px; font-size: 12.5px; font-weight: 600; color: var(--corp-muted); }
.corp-mega-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.corp-mega-item { display: block; padding: 12px; border-radius: 10px; transition: background 150ms var(--corp-ease); }
.corp-mega-item:hover { background: var(--corp-panel-hover); }
.corp-mega-title { display: block; font-size: 14px; font-weight: 600; }
.corp-mega-desc { display: block; margin-top: 4px; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }

.corp-drawer-root { position: fixed; inset: 0; z-index: 220; display: flex; }
.corp-drawer-root[hidden] { display: none; }
.corp-drawer-backdrop { position: fixed; inset: 0; background: rgba(2, 6, 23, 0.52); backdrop-filter: blur(4px); }

.corp-drawer-panel {
  position: relative;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  overflow-y: auto;
  background: rgba(255, 255, 255, 0.96);
  backdrop-filter: blur(22px); -webkit-backdrop-filter: blur(22px);
  color: var(--corp-text);
  box-shadow: 0 24px 60px rgba(2, 6, 23, 0.3);
  animation: corpDrawerSlide 220ms var(--corp-ease) forwards;
  width: min(86vw, 340px); height: 100%; border-left: 1px solid var(--corp-border);
}

.corp-drawer-head { padding: 16px 20px; border-bottom: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.corp-drawer-body { padding: 16px 20px; flex: 1; }
.corp-drawer-search { width: 100%; padding: 11px 14px; margin-bottom: 14px; border: 1px solid var(--corp-border); border-radius: 12px; background: var(--corp-panel-hover); color: var(--corp-muted); text-align: right; font-size: 13px; cursor: pointer; }
.corp-drawer-nav { display: flex; flex-direction: column; }
.corp-drawer-group, .corp-drawer-link { border-bottom: 1px solid var(--corp-border); }
.corp-drawer-link, .corp-drawer-trigger {
  width: 100%;
  min-height: 50px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  border: 0;
  background: transparent;
  color: var(--corp-text);
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
  padding-block: 10px;
}
.corp-drawer-label { display: inline-flex; align-items: center; gap: 10px; }
.corp-drawer-num { font-size: 12px; font-weight: 400; color: var(--corp-muted); font-variant-numeric: tabular-nums; }
.corp-drawer-sub { padding: 0 12px 14px 0; display: flex; flex-direction: column; gap: 8px; }
.corp-drawer-sub[hidden] { display: none; }
.corp-drawer-sub-link { display: block; padding: 8px 10px; border-radius: 8px; color: var(--corp-nav-text); }
.corp-drawer-sub-link:hover { background: var(--corp-panel-hover); color: var(--corp-text); }
.corp-drawer-sub-link strong { display: block; font-size: 13.5px; font-weight: 600; }
.corp-drawer-sub-link small { display: block; margin-top: 2px; font-size: 12px; color: var(--corp-muted); line-height: 1.6; }

.corp-drawer-foot { padding: 16px 20px 22px; border-top: 1px solid var(--corp-border); background: #F8FAFC; }
.corp-drawer-contact { margin-top: 12px; display: flex; align-items: center; justify-content: space-between; font-size: 12px; color: var(--corp-muted); font-variant-numeric: tabular-nums; }

.corp-bottom-nav { position: fixed; inset-inline: 0; bottom: 0; z-index: 160; }
.corp-bottom-nav-inner {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  align-items: stretch;
  background: rgba(255, 255, 255, 0.88);
  backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
  border-top: 1px solid var(--corp-border);
}
.corp-bnav-item {
  position: relative;
  min-height: 56px;
  border: 0;
  background: transparent;
  color: #64748B;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 3px;
  cursor: pointer;
  padding: 6px 4px;
  transition: color 150ms var(--corp-ease), background 150ms var(--corp-ease);
}
.corp-bnav-item.is-active { color: #0F172A; }
.corp-bnav-item.is-active::before { content: ""; position: absolute; top: 0; inset-inline: 16px; height: 2px; background: var(--corp-accent); border-radius: 2px; }
.corp-bnav-icon-wrap { display: inline-flex; align-items: center; justify-content: center; padding: 3px 10px; border-radius: 999px; transition: background 150ms var(--corp-ease); }
.corp-bnav-center-badge {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: var(--corp-accent);
  color: #fff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 8px 20px rgba(2, 6, 23, 0.25);
}
.corp-bnav-icon { width: 19px; height: 19px; }
.corp-bnav-label { font-size: 10.5px; font-weight: 600; white-space: nowrap; }

.corp-search-overlay { position: fixed; inset: 0; z-index: 250; display: flex; align-items: flex-start; justify-content: center; padding: 80px 16px 16px; }
.corp-search-overlay[hidden] { display: none; }
.corp-search-backdrop { position: fixed; inset: 0; background: rgba(2, 6, 23, 0.55); backdrop-filter: blur(4px); }
.corp-search-dialog { position: relative; width: 100%; max-width: 540px; background: #fff; color: #0f172a; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 24px 60px rgba(2, 6, 23, 0.25); overflow: hidden; animation: corpFadeIn 180ms var(--corp-ease) forwards; }
.corp-search-row { display: flex; align-items: center; gap: 8px; padding: 12px 16px; border-bottom: 1px solid #e2e8f0; }
.corp-search-input { width: 100%; border: 0; font-family: inherit; font-size: 15px; outline: none; }
.corp-search-results { padding: 10px; max-height: 300px; overflow-y: auto; }
.corp-search-item { display: block; padding: 10px 12px; border-radius: 10px; }
.corp-search-item:hover { background: #f8fafc; }
.corp-search-title { display: block; font-size: 14px; font-weight: 600; }
.corp-search-meta { display: block; margin-top: 2px; font-size: 12.5px; color: #64748b; }

@keyframes corpFadeIn { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
@keyframes corpDrawerSlide { from { opacity: 0; transform: translateX(28px); } to { opacity: 1; transform: translateX(0); } }

@media (min-width: 900px) {
  .corp-nav, .corp-cta { display: inline-flex; }
  .corp-menu-btn, .corp-bottom-nav, .corp-drawer-root { display: none !important; }
}

@media (max-width: 899px) {
  .corp-mega-wrap, .corp-utility, .corp-actions-split { display: none !important; }
}

@media (prefers-reduced-motion: reduce) {
  .corp-mega-panel, .corp-drawer-panel, .corp-search-dialog { animation: none; }
}
CSS;

        $js = <<<'JS'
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

  function syncScroll() {
    header?.classList.toggle('is-scrolled', window.scrollY > 12);
  }
  syncScroll();
  window.addEventListener('scroll', syncScroll, { passive: true });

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

        $ir = app(HtmlToIrExtractor::class)->extract([
            'kind' => 'header',
            'full_fidelity' => true,
            'title' => 'هدر شرکتی 1',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ]);

        $binding = app(HeaderRegionAdapter::class)->adapt(
            $ir,
            new ImportContext('header', 'header', 'both', FidelityModePolicy::MODE_FULL_FIDELITY)
        );
        $props = app(HeaderFullFidelityNormalizer::class)->normalize($binding->props);

        $props['_preset_slug'] = self::SLUG;
        $props['custom_render_mode'] = FidelityModePolicy::MODE_FULL_FIDELITY;
        $props['logo_text'] = 'گروه صنعتی آرسین';
        $props['cta_text'] = 'درخواست جلسه';
        $props['cta_url'] = '#contact';
        $props['ctaLabel'] = 'درخواست جلسه';
        $props['ctaUrl'] = '#contact';
        $props['topbar_enable'] = false;
        $props['topbar_phone'] = '02188504210';
        $props['topbar_address'] = 'تهران، بلوار نلسون ماندلا';
        $props['show_search'] = true;
        $props['sticky'] = true;
        $props['bg_color'] = 'rgba(255, 255, 255, 0.88)';
        $props['text_color'] = '#0F172A';
        $props['menu_color'] = '#475569';
        $props['menu_bg_hover'] = '#F8FAFC';
        $props['border_bottom_color'] = '#E2E8F0';
        $props['border_bottom_width'] = 1;
        $props['cta_bg_color'] = '#1E3A8A';
        $props['cta_text_color'] = '#FFFFFF';
        $props['logo_badge_bg'] = '#1E3A8A';
        $props['logo_badge_color'] = '#FFFFFF';
        $props['min_height'] = 72;
        $props['header_radius'] = 12;
        $props['menu_gap'] = 32;
        $props['content_max_width'] = 1280;
        $props['backdrop_blur'] = 18;
        $props['mobile_drawer_width'] = 340;
        $props['drawer_bg'] = 'rgba(255, 255, 255, 0.96)';
        $props['drawer_text'] = '#0F172A';
        $props['drawer_divider_color'] = '#E2E8F0';
        $props['drawer_overlay_color'] = 'rgba(2, 6, 23, 0.52)';
        $props['mobile_bottom_bar_enable'] = true;
        $props['mobile_bottom_bar_bg'] = 'rgba(255, 255, 255, 0.88)';
        $props['mobile_bottom_bar_text_color'] = '#64748B';
        $props['mobile_bottom_bar_active_color'] = '#0F172A';
        $props['mobile_bottom_bar_border_color'] = '#E2E8F0';
        $props['mobile_bottom_bar_border_width'] = 1;
        $props['mobile_bottom_bar_blur'] = 18;
        $props['mobile_bottom_bar_height'] = 56;

        $baselineNav = [];
        foreach ((is_array($props['nav_links'] ?? null) ? $props['nav_links'] : []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $baselineNav[] = [
                'label' => trim((string) ($item['label'] ?? '')),
                'url' => trim((string) ($item['url'] ?? '#')),
            ];
        }

        $props['_ff_baseline'] = [
            'logo_text' => 'گروه صنعتی آرسین',
            'logo_image' => '',
            'logo_alt' => '',
            'mobile_logo' => '',
            'cta_text' => 'درخواست جلسه',
            'cta_url' => '#contact',
            'topbar_phone' => '02188504210',
            'topbar_email' => '',
            'topbar_address' => 'تهران، بلوار نلسون ماندلا',
            'bg_color' => 'rgba(255, 255, 255, 0.88)',
            'text_color' => '#0F172A',
            'nav_links' => $baselineNav,
        ];

        $block = [
            'id' => self::BLOCK_ID,
            'type' => 'nav_header',
            'props' => $props,
        ];

        $now = now();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => self::SLUG],
            [
                'title' => 'هدر شرکتی 1',
                'description' => 'هدر شرکتی شفاف مدرن (Stripe / Linear) با مگامنو ۴ستونه، دراور موبایل، نوار پایین موبایل و جستجوی سریع',
                'is_active' => true,
                'blocks' => json_encode([$block], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        $this->syncCustomerSiteActiveHeader($block);
    }

    public function down(): void
    {
        // Idempotent header registration & customer-site sync migration.
    }

    /**
     * Align customer-site's active draft, active theme data, and active revision
     * (plus any legacy revision carrying header-hdr-shrkty-1) with the exact header block.
     *
     * @param  array<string, mixed>  $block
     */
    private function syncCustomerSiteActiveHeader(array $block): void
    {
        $pdo = $this->connectCustomerSitePdo();
        if (! $pdo instanceof PDO) {
            return;
        }

        $nowStr = now()->toDateTimeString();

        // 1) Update settings: canvas_draft_data & active_canvas_theme_data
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

        // 2) Update active revision pointed to by settings.active_theme_revision_id
        $activeRevId = (int) ($pdo->query("SELECT value FROM settings WHERE `key` = 'active_theme_revision_id' LIMIT 1")->fetchColumn() ?: 0);
        if ($activeRevId > 0) {
            $this->updateRevisionHeader($pdo, $activeRevId, $block);
        }

        // 3) Also keep any revision referencing header-hdr-shrkty-1 aligned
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
