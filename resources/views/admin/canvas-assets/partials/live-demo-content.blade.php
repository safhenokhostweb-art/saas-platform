{{-- ADR-091: sample page content so sticky/shrink/hover/mobile menu can be
     tested inside the isolated studio iframe. It uses the same runtime
     tokens as customer-site and keeps enough height for real scrolling. --}}
<main class="tb-live-demo-content">
    <section class="tb-live-demo-hero">
        <small>پیش‌نمایش زندهٔ دارایی Canvas</small>
        <h1>همین صفحه، همان چیزی است که مشتری می‌بیند</h1>
        <p>
            این محتوای نمونه فقط برای تست رفتار واقعی دارایی است: چسبیدن هنگام اسکرول،
            جمع‌شدن نرم، حالت هاور، جستجو و منوی موبایل. با ابزار بالای پیش‌نمایش،
            اندازهٔ نمایشگر را عوض کنید و اسکرول خودکار را اجرا کنید.
        </p>
        <div class="tb-live-demo-actions">
            <a class="tb-live-demo-btn" href="#">شروع خرید</a>
            <a class="tb-live-demo-btn is-ghost" href="#">مشاهدهٔ محصولات</a>
        </div>
    </section>

    <section class="tb-live-demo-grid">
        <article class="tb-live-demo-card">
            <h3>ارسال سریع</h3>
            <p>سفارش‌ها در همان روز کاری پردازش و تحویل پست می‌شوند.</p>
        </article>
        <article class="tb-live-demo-card">
            <h3>پشتیبانی واقعی</h3>
            <p>پاسخ‌گویی توسط تیم انسانی، نه ربات؛ در تمام روزهای کاری.</p>
        </article>
        <article class="tb-live-demo-card">
            <h3>ضمانت اصالت</h3>
            <p>همهٔ محصولات با ضمانت اصالت و امکان بازگشت هفت‌روزه ارائه می‌شوند.</p>
        </article>
    </section>

    <section class="tb-live-demo-hero" style="min-height: 48vh; background: linear-gradient(135deg, #f0fdf4, #eff6ff);">
        <small>فاصله‌گذاری واقعی صفحه</small>
        <h1>ادامهٔ محتوا برای تست اسکرول</h1>
        <p>تا اینجا صفحه به‌اندازهٔ کافی بلند شده است؛ هدر باید هنگام اسکرول رفتار چسبان و جمع‌شوندهٔ خود را دقیقاً مثل سایت مشتری نشان دهد.</p>
    </section>
    <div class="tb-live-demo-spacer" aria-hidden="true"></div>
</main>
