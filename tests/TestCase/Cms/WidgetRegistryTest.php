<?php
declare(strict_types=1);

namespace App\Test\TestCase\Cms;

use App\Cms\Fields\FieldContext;
use App\Cms\Fields\FieldValidator;
use App\Cms\Widgets\WidgetRegistry;
use Cake\TestSuite\TestCase;

/**
 * The widget registry (Phase 06, plan §4): every shipped widget is valid and its defaults pass its
 * own validation; adding a widget is adding a folder; broken widgets are skipped and reported.
 */
class WidgetRegistryTest extends TestCase
{
    private string $tmp = '';

    protected function tearDown(): void
    {
        if ($this->tmp !== '' && is_dir($this->tmp)) {
            self::removeDir($this->tmp);
        }
        parent::tearDown();
    }

    public function testEveryShippedWidgetIsValid(): void
    {
        $registry = new WidgetRegistry();
        $this->assertSame([], $registry->problems());
        $expected = [
            'button', 'call_to_action', 'category_carousel', 'category_grid', 'contact_form', 'countdown', 'divider',
            'faq', 'gallery', 'heading', 'hero', 'image', 'image_text', 'logos', 'map', 'newsletter',
            'product_carousel', 'product_grid', 'product_highlights', 'promo_banner', 'reviews', 'rich_text',
            'social_links', 'spacer', 'testimonials', 'video',
        ];
        $types = array_keys($registry->all());
        sort($types);
        $this->assertSame($expected, $types);
        foreach ($registry->all() as $widget) {
            [$errors] = FieldValidator::validate($widget->fields, [], FieldContext::permissive(), $widget->type);
            $this->assertSame([], $errors, "defaults of {$widget->type}");
            $this->assertFileExists($widget->template);
        }
    }

    public function testProductAndReviewWidgetsWaitForTheirData(): void
    {
        $registry = new WidgetRegistry();
        foreach (['product_grid', 'product_highlights', 'product_carousel', 'category_grid', 'category_carousel'] as $type) {
            $widget = $registry->get($type);
            $this->assertNotNull($widget);
            $this->assertSame('products', $widget->requires);
            $this->assertFalse($registry->available($widget), $type);
        }
        $this->assertFalse($registry->available($registry->get('reviews')));
        $this->assertTrue($registry->available($registry->get('heading')));
        // Phase 07 declares the catalog available.
        $withCatalog = new WidgetRegistry(null, ['products']);
        $this->assertTrue($withCatalog->available($withCatalog->get('product_grid')));
    }

    public function testAddingAWidgetIsAddingAFolder(): void
    {
        $this->tmp = TMP . 'widgets-' . bin2hex(random_bytes(4));
        mkdir($this->tmp . DS . 'badge', 0777, true);
        file_put_contents($this->tmp . DS . 'badge' . DS . 'widget.json', json_encode([
            'type' => 'badge', 'name' => 'Badge', 'category' => 'basic', 'icon' => 'tag',
            'description' => 'A badge.', 'requires' => null,
            'fields' => ['text' => ['type' => 'text', 'label' => 'Text', 'max' => 20, 'default' => 'New']],
        ]));
        file_put_contents($this->tmp . DS . 'badge' . DS . 'template.php', '<span><?= h($s[\'text\']) ?></span>');
        mkdir($this->tmp . DS . 'broken', 0777, true);
        file_put_contents($this->tmp . DS . 'broken' . DS . 'widget.json', json_encode([
            'type' => 'broken', 'name' => 'Broken', 'category' => 'basic', 'icon' => 'x', 'description' => 'x',
            'fields' => ['code' => ['type' => 'javascript', 'label' => 'Code', 'default' => '']],
        ]));

        $registry = new WidgetRegistry([ROOT . DS . 'storefront' . DS . 'widgets', $this->tmp]);
        $this->assertNotNull($registry->get('badge'));
        $this->assertNull($registry->get('broken'));
        $this->assertCount(1, $registry->problems());
        $this->assertStringContainsString('Widget broken', $registry->problems()[0]);
    }

    /**
     * @param string $dir Dir.
     * @return void
     */
    private static function removeDir(string $dir): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . DS . $entry;
            is_dir($path) ? self::removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
