<?php
declare(strict_types=1);

namespace App\Test\TestCase\Cms;

use App\Cms\Fields\FieldContext;
use App\Cms\PageContent;
use App\Cms\Widgets\WidgetRegistry;
use Cake\TestSuite\TestCase;

/**
 * Page content structure (Phase 06, plan §3): sections → columns → widgets, validated with paths,
 * limits enforced, unknown widgets refused (and skipped when rendering old versions).
 */
class PageContentTest extends TestCase
{
    private WidgetRegistry $widgets;

    protected function setUp(): void
    {
        parent::setUp();
        $this->widgets = new WidgetRegistry();
    }

    /**
     * @param list<array<string, mixed>> $widgets Widgets.
     * @param array<string, mixed> $column Column extras.
     * @return array<string, mixed>
     */
    private static function page(array $widgets, array $column = []): array
    {
        return ['schema' => 1, 'sections' => [[
            'id' => 's1',
            'settings' => ['background' => 'surface'],
            'columns' => [['id' => 'c1', 'widgets' => $widgets] + $column],
        ]]];
    }

    public function testValidContentIsCompletedWithDefaults(): void
    {
        [$errors, $clean] = PageContent::validate(
            self::page([['id' => 'w1', 'type' => 'heading', 'settings' => ['text' => 'Hello']]]),
            $this->widgets,
            FieldContext::permissive(),
        );
        $this->assertSame([], $errors);
        $section = $clean['sections'][0];
        $this->assertSame('surface', $section['settings']['background']);
        $this->assertSame('contained', $section['settings']['width']);
        $this->assertSame(['phone' => 12, 'tablet' => 12, 'desktop' => 12], $section['columns'][0]['width']);
        $widget = $section['columns'][0]['widgets'][0];
        $this->assertSame(['text' => 'Hello', 'level' => 'h2', 'align' => 'start', 'color' => 'text'], $widget['settings']);
        $this->assertSame([], $widget['hidden_on']);
    }

    public function testErrorsCarryThePathToTheWidget(): void
    {
        [$errors] = PageContent::validate(
            self::page([
                ['id' => 'w1', 'type' => 'heading', 'settings' => ['text' => 'ok']],
                ['id' => 'w2', 'type' => 'button', 'settings' => ['link' => ['kind' => 'url', 'url' => 'javascript:alert(1)']]],
                ['id' => 'w3', 'type' => 'php_eval', 'settings' => []],
                ['id' => 'w1', 'type' => 'spacer', 'hidden_on' => ['watch']],
            ]),
            $this->widgets,
            FieldContext::permissive(),
        );
        $this->assertArrayHasKey('content.sections.0.columns.0.widgets.1.settings.link', $errors);
        $this->assertArrayHasKey('content.sections.0.columns.0.widgets.2.type', $errors);
        $this->assertArrayHasKey('content.sections.0.columns.0.widgets.3.id', $errors, 'duplicate id');
        $this->assertArrayHasKey('content.sections.0.columns.0.widgets.3.hidden_on', $errors);
    }

    public function testStructureAndLimits(): void
    {
        $context = FieldContext::permissive();
        $this->assertArrayHasKey('content', PageContent::validate('nope', $this->widgets, $context)[0]);
        $this->assertArrayHasKey('content.schema', PageContent::validate(['schema' => 9, 'sections' => []], $this->widgets, $context)[0]);
        $tooManyColumns = ['schema' => 1, 'sections' => [['id' => 's', 'columns' => array_map(
            fn(int $i): array => ['id' => "c{$i}", 'widgets' => []],
            range(1, 5),
        )]]];
        $this->assertArrayHasKey('content.sections.0.columns', PageContent::validate($tooManyColumns, $this->widgets, $context)[0]);
        $badWidth = self::page([], ['width' => ['phone' => 13, 'tablet' => 6, 'desktop' => 6]]);
        $this->assertArrayHasKey('content.sections.0.columns.0.width', PageContent::validate($badWidth, $this->widgets, $context)[0]);
        $tooManyWidgets = self::page(array_map(fn(int $i): array => ['id' => "w{$i}", 'type' => 'spacer'], range(1, 41)));
        $this->assertArrayHasKey('content.sections.0.columns.0.widgets', PageContent::validate($tooManyWidgets, $this->widgets, $context)[0]);
        $tooManySections = ['schema' => 1, 'sections' => array_fill(0, 61, [])];
        $this->assertArrayHasKey('content.sections', PageContent::validate($tooManySections, $this->widgets, $context)[0]);
    }

    public function testResolveSkipsWidgetsThatNoLongerExist(): void
    {
        $stored = self::page([
            ['id' => 'w1', 'type' => 'retired_widget', 'settings' => []],
            ['id' => 'w2', 'type' => 'heading', 'settings' => ['text' => 'Kept', 'level' => 'h9']],
        ]);
        $resolved = PageContent::resolve($stored, $this->widgets);
        $widgets = $resolved['sections'][0]['columns'][0]['widgets'];
        $this->assertCount(1, $widgets);
        $this->assertSame('Kept', $widgets[0]['settings']['text']);
        $this->assertSame('h2', $widgets[0]['settings']['level'], 'invalid stored value falls back to the default');
    }

    public function testReferencesCollectMediaAndPages(): void
    {
        $uuid = '11111111-2222-3333-4444-555555555555';
        [, $clean] = PageContent::validate(['schema' => 1, 'sections' => [[
            'id' => 's1',
            'settings' => ['background_image' => 3],
            'columns' => [['id' => 'c1', 'widgets' => [
                ['id' => 'w1', 'type' => 'image', 'settings' => ['image' => 5, 'link' => ['kind' => 'page', 'page' => $uuid]]],
                ['id' => 'w2', 'type' => 'gallery', 'settings' => ['images' => [5, 6]]],
                ['id' => 'w3', 'type' => 'testimonials', 'settings' => ['items' => [['quote' => 'Great', 'photo' => 9]]]],
            ]]],
        ]]], $this->widgets, FieldContext::permissive());
        $refs = PageContent::references($clean, $this->widgets);
        sort($refs['media']);
        $this->assertSame([3, 5, 6, 9], $refs['media']);
        $this->assertSame([$uuid], $refs['pages']);
    }
}
