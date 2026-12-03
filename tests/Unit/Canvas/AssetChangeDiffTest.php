<?php

namespace Tests\Unit\Canvas;

use SaaSPlatform\ThemeRuntime\Canvas\AssetChangeDiff;
use SaaSPlatform\ThemeRuntime\Canvas\PersianChangeNarrator;
use Tests\TestCase;

/**
 * Phase 2 (Axis 2) — the shared diff engine + Persian narrator that both the
 * platform and the tenant site use. These tests pin the "smallest change"
 * contract: nested leaf paths, ignored bookkeeping keys, and plain Persian
 * sentences with old/new values and no raw JSON or snake_case paths.
 */
class AssetChangeDiffTest extends TestCase
{
    private function differ(): AssetChangeDiff
    {
        return new AssetChangeDiff();
    }

    private function narrator(): PersianChangeNarrator
    {
        return new PersianChangeNarrator($this->differ());
    }

    public function test_nested_leaf_change_is_reported_with_its_full_path(): void
    {
        $before = ['blocks' => [['id' => 'b1', 'type' => 'heading', 'props' => ['text' => 'قدیمی']]]];
        $after  = ['blocks' => [['id' => 'b1', 'type' => 'heading', 'props' => ['text' => 'جدید']]]];

        $items = $this->differ()->diff($before, $after);

        $this->assertCount(1, $items);
        $this->assertSame('blocks.0.props.text', $items[0]['path']);
        $this->assertSame('modified', $items[0]['kind']);
        $this->assertSame('قدیمی', $items[0]['old']);
        $this->assertSame('جدید', $items[0]['new']);
    }

    public function test_added_and_removed_values_are_reported(): void
    {
        $items = $this->differ()->diff(
            ['title' => 'الف', 'description' => 'توضیح'],
            ['title' => 'الف', 'price' => 12000],
        );

        $byPath = collect($items)->keyBy('path');

        $this->assertSame('removed', $byPath['description']['kind']);
        $this->assertSame('added', $byPath['price']['kind']);
        $this->assertNull($byPath['price']['old']);
        $this->assertSame(12000, $byPath['price']['new']);
    }

    public function test_bookkeeping_keys_never_fabricate_a_change(): void
    {
        $before = ['id' => 1, 'title' => 'یک', 'updated_at' => '2026-01-01', 'is_current' => false];
        $after  = ['id' => 9, 'title' => 'یک', 'updated_at' => '2026-12-01', 'is_current' => true];

        $this->assertSame([], $this->differ()->diff($before, $after));
    }

    public function test_describe_value_never_returns_raw_json(): void
    {
        $differ = $this->differ();

        $this->assertSame('بلوک «heading»', $differ->describeValue(['id' => 'b1', 'type' => 'heading']));
        $this->assertSame('خالی', $differ->describeValue([]));
        $this->assertSame('فعال', $differ->describeValue(true));
        $this->assertSame('—', $differ->describeValue(null));
    }

    public function test_narrator_turns_a_leaf_change_into_a_plain_persian_sentence(): void
    {
        $after = ['blocks' => [['id' => 'b1', 'type' => 'heading', 'props' => ['text' => 'جدید']]]];
        $items = $this->differ()->diff(
            ['blocks' => [['id' => 'b1', 'type' => 'heading', 'props' => ['text' => 'قدیمی']]]],
            $after,
        );

        $sentences = $this->narrator()->narrate($items, 'section', 'سکشن نمونه', $after);

        $this->assertCount(1, $sentences);
        $this->assertStringContainsString('قدیمی', $sentences[0]);
        $this->assertStringContainsString('جدید', $sentences[0]);
        $this->assertStringNotContainsString('blocks.', $sentences[0]);
        $this->assertStringNotContainsString('props', $sentences[0]);
        $this->assertStringNotContainsString('{', $sentences[0]);
    }

    public function test_narrator_renders_booleans_and_numbers_in_persian(): void
    {
        $items = $this->differ()->diff(['is_active' => true, 'sort_order' => 1], ['is_active' => false, 'sort_order' => 2]);
        $sentences = $this->narrator()->narrate($items, 'header', 'هدر نمونه', []);

        $joined = implode(' ', $sentences);

        $this->assertStringContainsString('فعال', $joined);
        $this->assertStringContainsString('غیرفعال', $joined);
        $this->assertStringContainsString('2', $joined);
    }

    public function test_identical_snapshots_narrate_to_nothing(): void
    {
        $snapshot = ['title' => 'یک', 'blocks' => [['type' => 'text']]];

        $this->assertSame([], $this->narrator()->narrate($this->differ()->diff($snapshot, $snapshot), 'section', 'سکشن', $snapshot));
    }

    public function test_added_block_is_named_not_dumped(): void
    {
        $after = ['blocks' => [['id' => 'b1', 'type' => 'heading', 'props' => []]]];
        $items = $this->differ()->diff(['blocks' => []], $after);
        $sentences = $this->narrator()->narrate($items, 'section', 'سکشن', $after);

        $this->assertNotEmpty($sentences);
        $this->assertStringContainsString('اضافه شد', implode(' ', $sentences));
        $this->assertStringNotContainsString('{', implode(' ', $sentences));
    }
}
