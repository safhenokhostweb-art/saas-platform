<?php

namespace SaaSPlatform\ThemeRuntime\Canvas;

use SaaSPlatform\ThemeRuntime\BlockRegistry;

/**
 * Phase 2 (Axis 2) — turns a structural diff into plain Persian sentences a
 * non-technical site manager can read.
 *
 * Rules that matter for comprehension:
 *  - never print a JSON path, a snake_case key, or a raw array;
 *  - name the thing that changed (asset, block, field) before the value;
 *  - render booleans as «فعال/غیرفعال» and numbers with their unit;
 *  - one sentence per leaf change, so the modal reads as a changelog.
 *
 * Shared by the platform (asset edits, theme updates) and by the tenant site
 * (site-editor saves) so the same edit always produces the same sentence.
 */
class PersianChangeNarrator
{
    private const KIND_LABELS = [
        'header'      => 'قالب هدر',
        'footer'      => 'قالب فوتر',
        'section'     => 'قالب سکشن',
        'button_pack' => 'پک دکمه',
        'icon_pack'   => 'پک آیکون',
        'motion'      => 'موشن',
        'theme'       => 'قالب',
        'theme_page'  => 'صفحه قالب',
    ];

    private const FIELD_LABELS = [
        'title'            => 'عنوان',
        'name'             => 'نام',
        'slug'             => 'شناسه',
        'description'      => 'توضیحات',
        'preview_image'    => 'تصویر پیش‌نمایش',
        'access_type'      => 'نوع دسترسی',
        'price'            => 'قیمت',
        'discount_price'   => 'قیمت با تخفیف',
        'category_label'   => 'دسته‌بندی',
        'component_alias'  => 'نام کامپوننت',
        'default_config'   => 'تنظیمات پیش‌فرض',
        'is_active'        => 'وضعیت فعال بودن',
        'sort_order'       => 'ترتیب نمایش',
        'current_version'  => 'نسخه',
        'blocks'           => 'بلوک‌ها',
        'presets'          => 'پریست‌ها',
        'items'            => 'آیکون‌ها',
        'background'       => 'رنگ پس‌زمینه',
        'background_color' => 'رنگ پس‌زمینه',
        'background_image' => 'تصویر پس‌زمینه',
        'text_color'       => 'رنگ متن',
        'primary_color'    => 'رنگ اصلی',
        'secondary_color'  => 'رنگ ثانویه',
        'accent_color'     => 'رنگ تأکیدی',
        'border_color'     => 'رنگ حاشیه',
        'hover_color'      => 'رنگ حالت هاور',
        'color'            => 'رنگ',
        'font_family'      => 'فونت',
        'font_size'        => 'اندازه فونت',
        'font_weight'      => 'ضخامت فونت',
        'text_align'       => 'تراز متن',
        'textAlign'        => 'تراز متن',
        'direction'        => 'جهت',
        'height'           => 'ارتفاع',
        'width'            => 'عرض',
        'min_height'       => 'حداقل ارتفاع',
        'max_width'        => 'حداکثر عرض',
        'padding'          => 'فاصله داخلی',
        'margin'           => 'فاصله بیرونی',
        'gap'              => 'فاصله بین عناصر',
        'radius'           => 'گردی گوشه‌ها',
        'border_radius'    => 'گردی گوشه‌ها',
        'shadow'           => 'سایه',
        'sticky'           => 'حالت چسبان',
        'is_sticky'        => 'حالت چسبان',
        'transparent'      => 'شفاف بودن',
        'container'        => 'محدوده محتوا',
        'custom_css'       => 'CSS سفارشی',
        'custom_class'     => 'کلاس سفارشی',
        'label'            => 'متن',
        'text'             => 'متن',
        'content'          => 'محتوا',
        'url'              => 'لینک',
        'link'             => 'لینک',
        'href'             => 'لینک',
        'target'           => 'نحوه باز شدن لینک',
        'image'            => 'تصویر',
        'image_url'        => 'آدرس تصویر',
        'icon'             => 'آیکون',
        'motion'           => 'موشن',
        'motion_asset_id'  => 'موشن انتخاب‌شده',
        'motion_params'    => 'تنظیمات موشن',
        'visible'          => 'نمایش',
        'is_visible'       => 'نمایش',
        'columns'          => 'ستون‌ها',
        'items_per_row'    => 'تعداد در هر ردیف',
        'limit'            => 'تعداد نمایش',
        'source'           => 'منبع داده',
        'button_text'      => 'متن دکمه',
        'button_url'       => 'لینک دکمه',
        'title_color'      => 'رنگ عنوان',
        'overlay'          => 'لایه پوششی',
        'overlay_color'    => 'رنگ لایه پوششی',
        'logo'             => 'لوگو',
        'logo_url'         => 'آدرس لوگو',
        'menu'             => 'منو',
        'menu_items'       => 'آیتم‌های منو',
    ];

    private const UNIT_FIELDS = [
        'height' => ' پیکسل', 'width' => ' پیکسل', 'min_height' => ' پیکسل',
        'max_width' => ' پیکسل', 'font_size' => ' پیکسل', 'radius' => ' پیکسل',
        'border_radius' => ' پیکسل', 'padding' => '', 'margin' => '', 'gap' => '',
    ];

    public function __construct(
        private readonly AssetChangeDiff $differ,
    ) {}

    /**
     * @param array<int, array{path: string, kind: string, old: mixed, new: mixed}> $items
     * @param array<string, mixed> $afterSnapshot used to resolve block types for labels
     * @return array<int, string>
     */
    public function narrate(array $items, string $assetKind, string $assetTitle, array $afterSnapshot = []): array
    {
        $sentences = [];

        foreach ($items as $item) {
            $sentence = $this->sentence($item, $assetKind, $assetTitle, $afterSnapshot);
            if ($sentence !== null && !in_array($sentence, $sentences, true)) {
                $sentences[] = $sentence;
            }
        }

        return $sentences;
    }

    /**
     * @param array{path: string, kind: string, old: mixed, new: mixed} $item
     */
    public function sentence(array $item, string $assetKind, string $assetTitle, array $afterSnapshot = []): ?string
    {
        $path = (string) ($item['path'] ?? '');
        if ($path === '') {
            return null;
        }

        $kindLabel = self::KIND_LABELS[$assetKind] ?? 'دارایی';
        $segments = explode('.', $path);
        $field = $this->fieldKey($segments);
        $fieldLabel = $this->fieldLabel($field);
        $block = $this->resolveBlock($afterSnapshot, $path) ?: $this->resolveBlockFromValue($item['new'] ?? null) ?: $this->resolveBlockFromValue($item['old'] ?? null);
        $entity = $this->entityLabel($block, $assetKind, $assetTitle);

        $old = $this->formatValue($item['old'] ?? null, $field);
        $new = $this->formatValue($item['new'] ?? null, $field);

        return match ($item['kind'] ?? 'modified') {
            'added'   => $this->addedSentence($entity, $fieldLabel, $new, $item['new'] ?? null),
            'removed' => $this->removedSentence($entity, $fieldLabel, $old, $item['old'] ?? null),
            default   => $this->modifiedSentence($entity, $fieldLabel, $old, $new, $kindLabel, $assetTitle),
        };
    }

    private function modifiedSentence(string $entity, string $fieldLabel, string $old, string $new, string $kindLabel, string $assetTitle): string
    {
        if ($fieldLabel === '') {
            return sprintf('%s در %s از «%s» به «%s» تغییر کرد.', $entity, $kindLabel, $old, $new);
        }

        return sprintf('%s %s از «%s» به «%s» تغییر کرد.', $fieldLabel, $entity, $old, $new);
    }

    private function addedSentence(string $entity, string $fieldLabel, string $new, mixed $rawValue): string
    {
        if (is_array($rawValue) && isset($rawValue['type'])) {
            return sprintf('%s به صفحه اضافه شد.', $entity);
        }

        if ($fieldLabel === '') {
            return sprintf('%s اضافه شد.', $entity);
        }

        return sprintf('%s برای %s به «%s» تنظیم شد.', $fieldLabel, $entity, $new);
    }

    private function removedSentence(string $entity, string $fieldLabel, string $old, mixed $rawValue): string
    {
        if (is_array($rawValue) && isset($rawValue['type'])) {
            return sprintf('%s حذف شد.', $entity);
        }

        if ($fieldLabel === '') {
            return sprintf('%s حذف شد.', $entity);
        }

        return sprintf('%s از %s حذف شد (مقدار قبلی: «%s»).', $fieldLabel, $entity, $old);
    }

    private function fieldKey(array $segments): string
    {
        $last = end($segments);

        if (is_string($last) && !is_numeric($last) && $last !== 'props') {
            return $last;
        }

        $previous = $segments[count($segments) - 2] ?? '';

        return is_string($previous) && !is_numeric($previous) ? $previous : '';
    }

    private function fieldLabel(string $field): string
    {
        if ($field === '') {
            return '';
        }

        if (isset(self::FIELD_LABELS[$field])) {
            return self::FIELD_LABELS[$field];
        }

        // Fallback: a readable-ish identifier is still better than a raw
        // dotted path, but prefer the registry's own label when the field
        // belongs to a known block schema.
        return str_replace(['_', '-'], ' ', $field);
    }

    private function entityLabel(?array $block, string $assetKind, string $assetTitle): string
    {
        if ($block !== null && isset($block['type'])) {
            $type = (string) $block['type'];
            $registry = BlockRegistry::all();
            $label = $registry[$type]['label'] ?? null;

            if (is_string($label) && $label !== '') {
                return 'بلوک «' . $label . '»';
            }

            return 'بلوک «' . $type . '»';
        }

        $kindLabel = self::KIND_LABELS[$assetKind] ?? 'دارایی';

        return $assetTitle !== '' ? $kindLabel . ' «' . $assetTitle . '»' : $kindLabel;
    }

    private function resolveBlock(array $snapshot, string $path): ?array
    {
        $node = $snapshot;
        foreach (explode('.', $path) as $segment) {
            if (!is_array($node)) {
                return null;
            }

            $key = is_numeric($segment) ? (int) $segment : $segment;
            if (!array_key_exists($key, $node)) {
                return null;
            }

            $node = $node[$key];

            if (is_array($node) && isset($node['type'])) {
                return $node;
            }
        }

        return null;
    }

    private function resolveBlockFromValue(mixed $value): ?array
    {
        return is_array($value) && isset($value['type']) ? $value : null;
    }

    private function formatValue(mixed $value, string $field): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'فعال' : 'غیرفعال';
        }

        if (is_array($value)) {
            return $this->differ->describeValue($value);
        }

        if (is_numeric($value)) {
            $unit = self::UNIT_FIELDS[$field] ?? '';
            return (string) $value . $unit;
        }

        $text = trim((string) $value);
        if ($text === '') {
            return 'خالی';
        }

        // Colors read better as-is; long text is clipped by describeValue.
        return mb_strlen($text) > 80 ? mb_substr($text, 0, 77) . '…' : $text;
    }
}
