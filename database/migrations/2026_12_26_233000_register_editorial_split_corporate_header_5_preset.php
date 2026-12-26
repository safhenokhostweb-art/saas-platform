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
    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $html = <<<'HTML'
<header id="siteHeader" class="corp-header corp-style-editorial">
  <div class="corp-bar">
    <div class="corp-container corp-bar-inner">
      <!-- منوی راست -->
      <nav class="corp-nav corp-nav-split" aria-label="منوی راست">
        <a href="#patterns" class="corp-nav-link" data-menu-trigger="divisions" aria-expanded="false" aria-controls="panel-divisions">
          <span>حوزه‌های فعالیت</span>
          <svg viewBox="0 0 24 24" class="corp-chevron" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </a>
        <a href="#standards" class="corp-nav-link">پروژه‌ها</a>
      </nav>

      <!-- نشان تجاری مرکزی -->
      <a href="#" class="corp-brand">
        <span class="corp-logo-box">
          <svg viewBox="0 0 24 24" class="corp-logo-icon" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true">
            <path d="M4 19L12 5l8 14M8.5 13.5h7" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </span>
        <span class="corp-brand-name">گروه صنعتی آرسین</span>
      </a>

      <!-- منوی چپ و دکمه اقدام -->
      <div class="corp-actions corp-actions-split">
        <nav class="corp-nav" aria-label="منوی چپ">
          <a href="#customize" class="corp-nav-link" data-menu-trigger="investors" aria-expanded="false" aria-controls="panel-investors">
            <span>امور سهامداران</span>
            <svg viewBox="0 0 24 24" class="corp-chevron" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </a>
          <a href="#standards" class="corp-nav-link">درباره ما</a>
        </nav>
        <button type="button" class="corp-icon-btn" data-open-search aria-label="جستجو">
          <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="11" cy="11" r="7" />
            <path d="M20 20l-3.5-3.5" stroke-linecap="round" />
          </svg>
        </button>
        <a href="#contact" class="corp-cta">درخواست جلسه</a>
      </div>

      <button type="button" class="corp-menu-btn" data-open-drawer aria-label="باز کردن منو" aria-expanded="false" aria-controls="mobileDrawer">
        <span class="corp-menu-lines" aria-hidden="true"></span>
      </button>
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

<!-- 1. منوی کشویی اختصاصی موبایل -->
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
            <span class="corp-drawer-label"><span class="corp-drawer-num">۰۱</span><span>حوزه‌های فعالیت</span></span>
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
        <a href="#standards" class="corp-drawer-link"><span class="corp-drawer-num">۰۲</span><span>پروژه‌ها</span></a>
        <div class="corp-drawer-group">
          <button type="button" class="corp-drawer-trigger" data-mobile-toggle="investors" aria-expanded="false">
            <span class="corp-drawer-label"><span class="corp-drawer-num">۰۳</span><span>امور سهامداران</span></span>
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
        <a href="#standards" class="corp-drawer-link"><span class="corp-drawer-num">۰۴</span><span>درباره ما</span></a>
        <a href="#export" class="corp-drawer-link"><span class="corp-drawer-num">۰۵</span><span>اخبار</span></a>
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

<!-- 2. نوار پایین اختصاصی موبایل با آیکن -->
<nav class="corp-bottom-nav" aria-label="منوی پایین موبایل">
  <div class="corp-bottom-nav-inner">
    <a href="#" class="corp-bnav-item is-active" data-bnav-tab="home">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5" /><path d="M5 9.5V20h14V9.5" /></svg></span>
      <span class="corp-bnav-label">آغاز</span>
    </a>
    <a href="#services" class="corp-bnav-item" data-bnav-tab="services">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></svg></span>
      <span class="corp-bnav-label">آثار</span>
    </a>
    <a href="#contact" class="corp-bnav-item is-center" data-bnav-tab="action">
      <span class="corp-bnav-center-badge"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.63 2.63a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.45-1.2a2 2 0 0 1 2.11-.45c.85.3 1.73.51 2.63.63A2 2 0 0 1 22 16.92z" /></svg></span>
      <span class="corp-bnav-label">مشاوره</span>
    </a>
    <button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search" aria-label="آرشیو">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg></span>
      <span class="corp-bnav-label">آرشیو</span>
    </button>
    <button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu" aria-label="نمایه">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg></span>
      <span class="corp-bnav-label">نمایه</span>
    </button>
  </div>
</nav>

<!-- پنجره جستجوی سریع -->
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
  --corp-surface: #FFFFFF;
  --corp-text: #0F172A;
  --corp-nav-text: #475569;
  --corp-muted: #64748B;
  --corp-border: #E2E8F0;
  --corp-panel-bg: #FFFFFF;
  --corp-panel-hover: #F8FAFC;
  --corp-accent: #0F172A;
  --corp-cta-bg: #0F172A;
  --corp-cta-text: #FFFFFF;
  --corp-radius: 8px;
  --corp-ease: cubic-bezier(0.16, 1, 0.3, 1);
}

*, *::before, *::after { box-sizing: border-box; }
a { color: inherit; text-decoration: none; }
button { font-family: inherit; }

.corp-container { width: 100%; max-width: var(--corp-container); margin-inline: auto; padding-inline: 20px; }

/* Header Shell */
.corp-header { position: sticky; top: 0; inset-inline: 0; z-index: 140; font-family: var(--corp-font); }
.corp-header.is-scrolled .corp-bar { box-shadow: 0 12px 32px rgba(2, 6, 23, 0.08); }

.corp-utility { background: #F8FAFC; border-bottom: 1px solid var(--corp-border); font-size: 12px; color: var(--corp-nav-text); }
.corp-utility-inner { height: 36px; display: flex; align-items: center; justify-content: space-between; }
.corp-hotline { font-variant-numeric: tabular-nums; }

.corp-bar {
  background: var(--corp-surface);
  color: var(--corp-text);
  border-bottom: 1px solid var(--corp-border);
}
.corp-bar-inner { height: var(--corp-height); display: flex; align-items: center; justify-content: space-between; gap: 28px; }

.corp-brand { display: inline-flex; align-items: center; gap: 10px; font-size: 17px; font-weight: 700; white-space: nowrap; flex-shrink: 0; }
.corp-logo-box { width: 32px; height: 32px; border-radius: 8px; background: var(--corp-accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.corp-logo-icon { width: 16px; height: 16px; }

.corp-nav { display: none; align-items: center; gap: var(--corp-nav-gap); font-size: 14px; font-weight: 500; }
.corp-nav-link { position: relative; display: inline-flex; align-items: center; gap: 5px; padding-block: 8px; color: var(--corp-nav-text); white-space: nowrap; transition: color 150ms var(--corp-ease); }
.corp-nav-link:hover, .corp-nav-link[aria-expanded="true"] { color: var(--corp-text); }
.corp-chevron { width: 14px; height: 14px; opacity: 0.65; transition: transform 180ms var(--corp-ease); }
[aria-expanded="true"] .corp-chevron { transform: rotate(180deg); opacity: 1; }

.corp-actions { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
.corp-icon-btn { width: 36px; height: 36px; border: 0; border-radius: 8px; background: transparent; color: var(--corp-nav-text); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; font-size: 16px; }
.corp-icon-btn:hover { background: var(--corp-panel-hover); color: var(--corp-text); }

.corp-cta { display: none; align-items: center; justify-content: center; padding: 8px 16px; border-radius: var(--corp-radius); background: var(--corp-cta-bg); color: var(--corp-cta-text); font-size: 13px; font-weight: 500; white-space: nowrap; transition: opacity 150ms var(--corp-ease); }
.corp-cta:hover { opacity: 0.9; }
.corp-cta-lg { display: inline-flex; padding: 12px 24px; font-size: 14.5px; font-weight: 600; }
.corp-cta-drawer { display: flex; width: 100%; min-height: 46px; }

.corp-menu-btn { width: 40px; height: 40px; border: 1px solid var(--corp-border); border-radius: 10px; background: transparent; color: var(--corp-text); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
.corp-menu-lines { position: relative; width: 18px; height: 2px; background: currentColor; border-radius: 2px; }
.corp-menu-lines::before, .corp-menu-lines::after { content: ""; position: absolute; inset-inline: 0; height: 2px; background: currentColor; border-radius: 2px; }
.corp-menu-lines::before { top: -6px; }
.corp-menu-lines::after { top: 6px; }

/* Desktop Mega-Menu */
.corp-mega-wrap { position: absolute; inset-inline: 0; top: 100%; z-index: 150; }
.corp-mega-wrap[hidden] { display: none !important; }
.corp-mega-panel { background: var(--corp-panel-bg); color: var(--corp-text); border: 1px solid var(--corp-border); border-inline: 0; border-top: 0; box-shadow: 0 24px 48px rgba(2, 6, 23, 0.14); animation: corpFadeIn 180ms var(--corp-ease) forwards; }
.corp-mega-inner { padding-block: 28px; }
.corp-mega-heading { margin: 0 0 14px; font-size: 12.5px; font-weight: 600; color: var(--corp-muted); }
.corp-mega-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.corp-mega-item { display: block; padding: 12px; border-radius: 10px; transition: background 150ms var(--corp-ease); }
.corp-mega-item:hover { background: var(--corp-panel-hover); }
.corp-mega-title { display: block; font-size: 14px; font-weight: 600; }
.corp-mega-desc { display: block; margin-top: 4px; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }

/* 1. Slide-Out Mobile Drawer (Customized for editorial) */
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

/* 2. Bottom Mobile Navigation Bar with Icons (editorial) */
.corp-bottom-nav {
  position: fixed;
  inset-inline: 0;
  bottom: 0;
  z-index: 160;
}

.corp-bottom-nav-inner {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  align-items: stretch;
  background: #FFFFFF;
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
  border-left: 1px solid var(--corp-border);
}

.corp-bnav-item:last-child { border-left: 0; }
.corp-bnav-item.is-center { background: var(--corp-text); color: var(--corp-panel-bg); }

.corp-bnav-item.is-active {
  color: #0F172A;
}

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

/* Search Modal */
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
  .corp-style-editorial .corp-bar-inner {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    gap: 24px;
  }
  .corp-style-editorial .corp-nav-split {
    justify-content: flex-start;
    min-width: 0;
  }
  .corp-style-editorial .corp-brand {
    justify-self: center;
  }
  .corp-style-editorial .corp-actions-split {
    justify-content: flex-end;
    min-width: 0;
    flex-shrink: 1;
    gap: 20px;
  }
  .corp-style-editorial .corp-actions-split .corp-nav {
    gap: 20px;
  }
  .corp-style-editorial .corp-actions-split .corp-icon-btn {
    display: none;
  }
  .corp-menu-btn, .corp-bottom-nav, .corp-drawer-root { display: none !important; }
}

@media (min-width: 1120px) {
  .corp-style-editorial .corp-actions-split .corp-nav {
    gap: 26px;
  }
  .corp-style-editorial .corp-actions-split .corp-icon-btn {
    display: inline-flex;
  }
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

  // Slide-out drawer elements
  const drawer = document.getElementById('mobileDrawer');
  const openDrawerBtns = document.querySelectorAll('[data-open-drawer]');
  const closeDrawerBtns = document.querySelectorAll('[data-close-drawer]');
  const mobileToggles = document.querySelectorAll('[data-mobile-toggle]');
  const bottomTabs = document.querySelectorAll('[data-bnav-tab]');

  // Search modal elements
  const searchModal = document.getElementById('searchModal');
  const searchInput = document.getElementById('searchInput');
  const searchItems = document.querySelectorAll('[data-search-text]');
  const openSearchBtns = document.querySelectorAll('[data-open-search]');
  const closeSearchBtns = document.querySelectorAll('[data-close-search]');

  // 1. Scroll elevation
  function syncScroll() {
    header?.classList.toggle('is-scrolled', window.scrollY > 12);
  }
  syncScroll();
  window.addEventListener('scroll', syncScroll, { passive: true });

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
  document.addEventListener('click', (e) => {
    if (header && !header.contains(e.target)) closeAllMenus();
  });

  // 3. Mobile Slide-Out Drawer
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

  // Drawer accordion submenus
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

  // 4. Bottom Mobile Navigation active state
  bottomTabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      const id = tab.getAttribute('data-bnav-tab');
      if (id === 'menu' || id === 'search') return;
      bottomTabs.forEach((item) => item.classList.remove('is-active'));
      tab.classList.add('is-active');
    });
  });

  // 5. Quick Search Modal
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

  // 6. Escape key closes overlays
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
            'title' => 'هدر شرکتی 5',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ]);

        $binding = app(HeaderRegionAdapter::class)->adapt(
            $ir,
            new ImportContext('header', 'header', 'both', FidelityModePolicy::MODE_FULL_FIDELITY)
        );
        $props = app(HeaderFullFidelityNormalizer::class)->normalize($binding->props);
        $slug = 'header-hdr-shrkty-5';
        $props['_preset_slug'] = $slug;
        $props['bg_color'] = '';
        $props['text_color'] = '';

        $block = [
            'id' => 'hdr_corp_editorial_05',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $now = now();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => $slug],
            [
                'title' => 'هدر شرکتی 5',
                'description' => 'هدر شرکتی استایل تحریریه متقارن (Polestar / Kinfolk) با نشان تجاری مرکزی، منوی دوطرفه متقارن، مگامنوی ۴ستونه، منوی کشویی موبایل، نوار پایین موبایل و جستجوی سریع',
                'is_active' => true,
                'blocks' => json_encode([$block], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );

        // Synchronize local sibling customer_site database if present on the same MySQL instance.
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

        $baseRaw = $draftRow[0]->value ?? $activeRow[0]->value ?? null;
        if (! is_string($baseRaw) || $baseRaw === '') {
            return;
        }

        $themeData = json_decode($baseRaw, true);
        if (! is_array($themeData)) {
            return;
        }

        $existingBlockId = (string) ($themeData['header_blocks'][0]['id'] ?? $block['id']);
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
            $meta = json_encode(['theme_name' => 'قالب پایه', 'reason' => 'sync_header_5_editorial_split'], JSON_UNESCAPED_UNICODE);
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
        // Idempotent preset registration and customer-site sync migration.
    }
};
