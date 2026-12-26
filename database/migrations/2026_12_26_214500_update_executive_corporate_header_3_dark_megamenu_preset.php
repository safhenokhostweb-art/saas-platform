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
<header id="siteHeader" class="corp-header corp-style-executive">
  <div class="corp-utility">
    <div class="corp-container corp-utility-inner">
      <span class="corp-utility-loc">تهران، بلوار نلسون ماندلا <span class="corp-utility-sep">·</span> <span class="corp-utility-en" dir="ltr">ARSIN GROUP</span></span>
      <a href="tel:02188504210" class="corp-hotline" dir="ltr">
        <svg viewBox="0 0 24 24" class="corp-hotline-icon" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.63 2.63a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.45-1.2a2 2 0 0 1 2.11-.45c.85.3 1.73.51 2.63.63A2 2 0 0 1 22 16.92z" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span>۰۲۱-۸۸۵۰۴۲۱۰</span>
      </a>
    </div>
  </div>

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
        <a href="tel:02188504210" dir="ltr">۰۲۱-۸۸۵۰۴۲۱۰</a>
      </div>
    </div>
  </aside>
</div>

<nav class="corp-bottom-nav" aria-label="منوی پایین موبایل">
  <div class="corp-bottom-nav-inner">
    <a href="#" class="corp-bnav-item is-active" data-bnav-tab="home">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5" /><path d="M5 9.5V20h14V9.5" /></svg></span>
      <span class="corp-bnav-label">صفحه اول</span>
    </a>
    <a href="#services" class="corp-bnav-item" data-bnav-tab="services">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5" /><rect x="14" y="3" width="7" height="7" rx="1.5" /><rect x="3" y="14" width="7" height="7" rx="1.5" /><rect x="14" y="14" width="7" height="7" rx="1.5" /></svg></span>
      <span class="corp-bnav-label">حوزه‌ها</span>
    </a>
    <a href="#contact" class="corp-bnav-item is-center" data-bnav-tab="action">
      <span class="corp-bnav-center-badge"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.33 1.78.63 2.63a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.45-1.2a2 2 0 0 1 2.11-.45c.85.3 1.73.51 2.63.63A2 2 0 0 1 22 16.92z" /></svg></span>
      <span class="corp-bnav-label">جلسه</span>
    </a>
    <button type="button" class="corp-bnav-item" data-open-search data-bnav-tab="search" aria-label="جستجو">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg></span>
      <span class="corp-bnav-label">جستجو</span>
    </button>
    <button type="button" class="corp-bnav-item" data-open-drawer data-bnav-tab="menu" aria-label="ساختار">
      <span class="corp-bnav-icon-wrap"><svg viewBox="0 0 24 24" class="corp-bnav-icon" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" /></svg></span>
      <span class="corp-bnav-label">ساختار</span>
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
  --corp-page-bg: #090D16;
  --corp-page-text: #F8FAFC;
  --corp-surface: #020617;
  --corp-text: #F8FAFC;
  --corp-nav-text: #CBD5E1;
  --corp-muted: #94A3B8;
  --corp-border: rgba(255, 255, 255, 0.12);
  --corp-panel-bg: #0B1120;
  --corp-panel-hover: rgba(255, 255, 255, 0.06);
  --corp-accent: #8C5221;
  --corp-cta-bg: #8C5221;
  --corp-cta-text: #FFFFFF;
  --corp-radius: 12px;
  --corp-ease: cubic-bezier(0.16, 1, 0.3, 1);
}

*, *::before, *::after { box-sizing: border-box; }
a { color: inherit; text-decoration: none; }
button { font-family: inherit; }

.corp-container { width: 100%; max-width: var(--corp-container); margin-inline: auto; padding-inline: 20px; }

.corp-header { position: sticky; top: 0; inset-inline: 0; z-index: 100; }
.corp-header.is-scrolled .corp-bar { box-shadow: 0 12px 32px rgba(2, 6, 23, 0.36); }

.corp-utility { background: #0B1120; border-bottom: 1px solid var(--corp-border); font-size: 12px; color: var(--corp-nav-text); }
.corp-utility-inner { height: 36px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
.corp-utility-loc { display: inline-flex; align-items: center; gap: 8px; }
.corp-utility-sep { opacity: 0.45; }
.corp-utility-en { font-size: 11px; letter-spacing: 0.08em; color: var(--corp-muted); }
.corp-hotline { display: inline-flex; align-items: center; gap: 6px; font-variant-numeric: tabular-nums; color: var(--corp-text); }
.corp-hotline-icon { width: 13px; height: 13px; opacity: 0.8; }

.corp-bar {
  background: var(--corp-surface);
  color: var(--corp-text);
  border-bottom: 1px solid var(--corp-border);
}
.corp-bar-inner { height: var(--corp-height); display: flex; align-items: center; justify-content: space-between; gap: 28px; }

.corp-brand { display: inline-flex; align-items: center; gap: 10px; font-size: 17px; font-weight: 700; white-space: nowrap; flex-shrink: 0; color: var(--corp-text); }
.corp-logo-box { width: 32px; height: 32px; border-radius: 8px; background: var(--corp-accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.corp-logo-icon { width: 16px; height: 16px; }

.corp-nav { display: none; align-items: center; gap: var(--corp-nav-gap); font-size: 14px; font-weight: 500; }
.corp-nav-link { position: relative; display: inline-flex; align-items: center; gap: 5px; padding-block: 8px; color: var(--corp-nav-text); white-space: nowrap; transition: color 150ms var(--corp-ease); }
.corp-nav-link:hover, .corp-nav-link[aria-expanded="true"] { color: var(--corp-text); }
.corp-nav-link[aria-expanded="true"]::after { content: ""; position: absolute; inset-inline: 0; bottom: -1px; height: 2px; background: var(--corp-accent); border-radius: 2px; }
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

/* Desktop Mega-Menu (dark executive with 2x2 grid + featured card + footer) */
.corp-mega-wrap { position: absolute; inset-inline: 0; z-index: 120; }
.corp-mega-panel { background: var(--corp-panel-bg); color: var(--corp-text); border: 1px solid var(--corp-border); border-inline: 0; border-top: 0; box-shadow: 0 24px 48px rgba(2, 6, 23, 0.55); animation: corpFadeIn 180ms var(--corp-ease) forwards; }
.corp-mega-inner { padding-block: 26px 22px; }
.corp-mega-layout { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 32px; align-items: stretch; }
.corp-mega-main { display: flex; flex-direction: column; justify-content: space-between; min-width: 0; }
.corp-mega-heading { margin: 0 0 16px; font-size: 12.5px; font-weight: 600; color: var(--corp-muted); }
.corp-mega-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.corp-mega-grid--2col { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px 24px; }
.corp-mega-item { display: block; padding: 12px 14px; border-radius: 10px; transition: background 150ms var(--corp-ease); }
.corp-mega-item:hover { background: var(--corp-panel-hover); }
.corp-mega-title { display: block; font-size: 14px; font-weight: 700; color: var(--corp-text); }
.corp-mega-desc { display: block; margin-top: 4px; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }
.corp-mega-footer { margin-top: 24px; padding-top: 14px; border-top: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: space-between; gap: 16px; font-size: 12px; color: var(--corp-muted); }
.corp-mega-footer-link { color: var(--corp-text); font-weight: 600; }
.corp-mega-footer-link:hover { color: #e2a266; text-decoration: underline; }

.corp-mega-featured { display: flex; flex-direction: column; border: 1px solid var(--corp-border); border-radius: 14px; overflow: hidden; background: rgba(15, 23, 42, 0.72); transition: transform 180ms var(--corp-ease), border-color 180ms var(--corp-ease); }
.corp-mega-featured:hover { transform: translateY(-2px); border-color: rgba(255, 255, 255, 0.24); }
.corp-mega-featured-media { position: relative; height: 176px; overflow: hidden; background: #020617; }
.corp-mega-featured-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
.corp-mega-featured-badge { position: absolute; bottom: 10px; inset-inline-start: 10px; padding: 4px 10px; border-radius: 999px; background: rgba(2, 6, 23, 0.8); color: #fff; font-size: 11px; font-weight: 600; backdrop-filter: blur(6px); border: 1px solid rgba(255, 255, 255, 0.14); }
.corp-mega-featured-body { padding: 14px 16px 16px; display: flex; flex-direction: column; gap: 6px; }
.corp-mega-featured-title { font-size: 14.5px; font-weight: 700; color: var(--corp-text); }
.corp-mega-featured-desc { margin: 0; font-size: 12.5px; line-height: 1.7; color: var(--corp-muted); }
.corp-mega-featured-cta { margin-top: 6px; font-size: 12.5px; font-weight: 700; color: #f8fafc; }

/* Slide-Out Mobile Drawer */
.corp-drawer-root { position: fixed; inset: 0; z-index: 220; display: flex; }
.corp-drawer-root[hidden] { display: none; }
.corp-drawer-backdrop { position: fixed; inset: 0; background: rgba(2, 6, 23, 0.52); backdrop-filter: blur(4px); }
.corp-drawer-panel { position: relative; display: flex; flex-direction: column; justify-content: space-between; overflow-y: auto; background: rgba(2, 6, 23, 0.96); color: var(--corp-text); box-shadow: 0 24px 60px rgba(2, 6, 23, 0.3); animation: corpDrawerSlide 220ms var(--corp-ease) forwards; width: min(86vw, 340px); height: 100%; border-left: 1px solid var(--corp-border); }
.corp-drawer-head { padding: 16px 20px; border-bottom: 1px solid var(--corp-border); display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.corp-drawer-body { padding: 16px 20px; flex: 1; }
.corp-drawer-search { width: 100%; padding: 11px 14px; margin-bottom: 14px; border: 1px solid var(--corp-border); border-radius: 12px; background: var(--corp-panel-hover); color: var(--corp-muted); text-align: right; font-size: 13px; cursor: pointer; }
.corp-drawer-nav { display: flex; flex-direction: column; }
.corp-drawer-group, .corp-drawer-link { border-bottom: 1px solid var(--corp-border); }
.corp-drawer-link, .corp-drawer-trigger { width: 100%; min-height: 50px; display: flex; align-items: center; justify-content: space-between; gap: 8px; border: 0; background: transparent; color: var(--corp-text); font-size: 15px; font-weight: 600; cursor: pointer; padding-block: 10px; }
.corp-drawer-label { display: inline-flex; align-items: center; gap: 10px; }
.corp-drawer-sub { padding: 0 12px 14px 0; display: flex; flex-direction: column; gap: 8px; }
.corp-drawer-sub[hidden] { display: none; }
.corp-drawer-sub-link { display: block; padding: 8px 10px; border-radius: 8px; color: var(--corp-nav-text); }
.corp-drawer-sub-link:hover { background: var(--corp-panel-hover); color: var(--corp-text); }
.corp-drawer-sub-link strong { display: block; font-size: 13.5px; font-weight: 600; }
.corp-drawer-sub-link small { display: block; margin-top: 2px; font-size: 12px; color: var(--corp-muted); line-height: 1.6; }
.corp-drawer-foot { padding: 16px 20px 22px; border-top: 1px solid var(--corp-border); background: rgba(255,255,255,0.03); }
.corp-drawer-contact { margin-top: 12px; display: flex; align-items: center; justify-content: space-between; font-size: 12px; color: var(--corp-muted); font-variant-numeric: tabular-nums; }

/* Bottom Mobile Navigation Bar */
.corp-bottom-nav { position: fixed; inset-inline: 0; bottom: 0; z-index: 160; }
.corp-bottom-nav-inner { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); align-items: stretch; background: #020617; border-top: 1px solid var(--corp-border); }
.corp-bnav-item { position: relative; min-height: 56px; border: 0; background: transparent; color: #94A3B8; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3px; cursor: pointer; padding: 6px 4px; transition: color 150ms var(--corp-ease), background 150ms var(--corp-ease); }
.corp-bnav-item.is-active { color: #FFFFFF; background: rgba(255,255,255,0.08); border-radius: 10px; margin: 4px 2px; min-height: 48px; }
.corp-bnav-icon-wrap { display: inline-flex; align-items: center; justify-content: center; padding: 3px 10px; border-radius: 999px; transition: background 150ms var(--corp-ease); }
.corp-bnav-center-badge { width: 40px; height: 40px; border-radius: 12px; background: var(--corp-accent); color: #fff; display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 8px 20px rgba(2, 6, 23, 0.25); margin-top: -22px; border: 3px solid #020617; }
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
  .corp-menu-btn, .corp-bottom-nav, .corp-drawer-root { display: none !important; }
}

@media (max-width: 899px) {
  .corp-mega-wrap, .corp-utility { display: none !important; }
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
            'title' => 'هدر شرکتی شماره 3',
            'html' => $html,
            'css' => $css,
            'js' => $js,
        ]);

        $binding = app(HeaderRegionAdapter::class)->adapt(
            $ir,
            new ImportContext('header', 'header', 'both', FidelityModePolicy::MODE_FULL_FIDELITY)
        );
        $props = app(HeaderFullFidelityNormalizer::class)->normalize($binding->props);
        $slug = 'header-hdr-shrkt-shmarh-3';
        $props['_preset_slug'] = $slug;

        $block = [
            'id' => 'hdr_corp_exec_03',
            'type' => 'nav_header',
            'props' => $props,
        ];

        $now = now();
        DB::table('canvas_header_presets')->updateOrInsert(
            ['slug' => $slug],
            [
                'title' => 'هدر شرکتی شماره 3',
                'description' => 'هدر شرکتی سازمانی و هیئت‌مدیره (تیره) با نوار بالا، مگامنو ۲×۲ همراه با کارت شاخص و فوتر پنل، منوی کشویی موبایل و نوار پایین موبایل',
                'is_active' => true,
                'blocks' => json_encode([$block], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    public function down(): void
    {
        // Idempotent preset update migration.
    }
};
