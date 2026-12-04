<?php
declare(strict_types=1);

namespace App\Test\TestCase\Cms;

use App\Cms\Fields\FieldContext;
use App\Cms\Fields\FieldValidator;
use App\Cms\RichText;
use App\Cms\VideoUrl;
use Cake\TestSuite\TestCase;

/**
 * Widget field validation (Phase 06, plan §4 and §9): every field type refuses bad values;
 * rich text is cleaned by HTMLPurifier; videos and links are data, never code.
 */
class FieldValidatorTest extends TestCase
{
    private FieldContext $context;

    protected function setUp(): void
    {
        parent::setUp();
        $media = [7 => 'image', 8 => 'logo'];
        $pages = ['11111111-2222-3333-4444-555555555555' => true];
        $this->context = new FieldContext(
            fn(int $id): ?string => $media[$id] ?? null,
            fn(string $uuid): bool => isset($pages[$uuid]),
        );
    }

    /**
     * @param array<string, mixed> $field Field.
     * @param mixed $value Value.
     * @return array{0: array<string, list<string>>, 1: mixed}
     */
    private function check(array $field, mixed $value): array
    {
        return FieldValidator::checkField($field + ['label' => 'Field'], $value, $this->context, 'f');
    }

    public function testTextIsLimitedAndControlCharactersAreRefused(): void
    {
        $field = ['type' => 'text', 'max' => 5];
        $this->assertSame([[], 'abc'], $this->check($field, '  abc '));
        $this->assertNotSame([], $this->check($field, 'abcdef')[0]);
        $this->assertNotSame([], $this->check($field, "a\x07b")[0]);
        $this->assertNotSame([], $this->check($field, ['abc'])[0]);
        $this->assertNotSame([], $this->check($field + ['required' => true], '   ')[0]);
        $this->assertSame([[], "a\nb"], $this->check($field + ['multiline' => true], "a\r\nb"));
        // Script is just text here: it's escaped when printed (tested on the storefront).
        $this->assertSame([], $this->check(['type' => 'text', 'max' => 100], '<script>alert(1)</script>')[0]);
    }

    public function testRichTextIsCleanedByHtmlPurifier(): void
    {
        $field = ['type' => 'richtext', 'max' => 200];
        [$errors, $clean] = $this->check($field, '<p onclick="x()" style="color:red" class="c">Hi <strong>you</strong>'
            . '<script>alert(1)</script><iframe src="https://evil.test"></iframe>'
            . '<a href="javascript:alert(1)">bad</a> <a href="https://ok.test" target="_blank">ok</a>'
            . '<img src="https://evil.test/x.png" onerror="x()"></p><h1>Big</h1><h2>Sub</h2>');
        $this->assertSame([], $errors);
        $this->assertIsString($clean);
        foreach (['<script', 'onclick', 'style=', 'class=', '<iframe', 'javascript:', '<img', 'onerror', '<h1'] as $bad) {
            $this->assertStringNotContainsString($bad, $clean, $bad);
        }
        $this->assertStringContainsString('<strong>you</strong>', $clean);
        $this->assertStringContainsString('<h2>Sub</h2>', $clean);
        $this->assertStringContainsString('href="https://ok.test"', $clean);
        $this->assertStringContainsString('noopener', $clean);
        $this->assertStringContainsString('noreferrer', $clean);
        // Limits count the visible text.
        $this->assertNotSame([], $this->check(['type' => 'richtext', 'max' => 5], '<p>abcdefgh</p>')[0]);
        $this->assertSame('', RichText::clean('<p></p>'));
        $this->assertSame('', RichText::clean('<p><br></p>'));
    }

    public function testLinksArePagesOrSafeUrls(): void
    {
        $field = ['type' => 'link'];
        $this->assertSame([[], ['kind' => 'home']], $this->check($field, ['kind' => 'home', 'url' => 'ignored']));
        $this->assertSame([[], ['kind' => 'url', 'url' => '/pages/about']], $this->check($field, ['kind' => 'url', 'url' => '/pages/about']));
        foreach (['https://shop.example/x', 'mailto:hello@example.com', 'tel:+91 98765 43210'] as $ok) {
            $this->assertSame([], $this->check($field, ['kind' => 'url', 'url' => $ok])[0], $ok);
        }
        foreach (['javascript:alert(1)', 'http://plain.example', '//evil.test', 'data:text/html,x', 'https://a b', 'mailto:nope'] as $bad) {
            $this->assertNotSame([], $this->check($field, ['kind' => 'url', 'url' => $bad])[0], $bad);
        }
        $this->assertSame([], $this->check($field, ['kind' => 'page', 'page' => '11111111-2222-3333-4444-555555555555'])[0]);
        $this->assertNotSame([], $this->check($field, ['kind' => 'page', 'page' => '99999999-2222-3333-4444-555555555555'])[0]);
        $this->assertNotSame([], $this->check($field, ['kind' => 'script'])[0]);
        $this->assertNotSame([], $this->check($field, 'https://example.com')[0]);
    }

    public function testMediaMustExistInTheLibrary(): void
    {
        $this->assertSame([[], 7], $this->check(['type' => 'media'], 7));
        $this->assertSame([[], null], $this->check(['type' => 'media'], null));
        $this->assertNotSame([], $this->check(['type' => 'media'], 99)[0]);
        $this->assertNotSame([], $this->check(['type' => 'media'], '7')[0]);
        $list = ['type' => 'media_list', 'max' => 2];
        $this->assertSame([[], [7, 8]], $this->check($list, [7, 8, 7]));
        $this->assertNotSame([], $this->check(['type' => 'media_list', 'max' => 1], [7, 8])[0]);
        $this->assertNotSame([], $this->check($list, [7, 99])[0]);
    }

    public function testColorsAreThemeColorNamesNeverHex(): void
    {
        $field = ['type' => 'theme_color', 'allow' => ['none', 'primary', 'surface']];
        $this->assertSame([[], 'primary'], $this->check($field, 'primary'));
        $this->assertNotSame([], $this->check($field, 'accent')[0], 'not allowed by this field');
        $this->assertNotSame([], $this->check($field, '#ff0000')[0]);
        $this->assertNotSame([], $this->check($field, 'red;background:url(x)')[0]);
        $this->assertContains('primary', FieldValidator::colorNames());
        $this->assertNotContains('heading_font', FieldValidator::colorNames());
    }

    public function testVideosAreYouTubeOrVimeoOnly(): void
    {
        $field = ['type' => 'video'];
        $this->assertSame([], $this->check($field, 'https://www.youtube.com/watch?v=dQw4w9WgXcQ')[0]);
        $this->assertSame([[], ''], $this->check($field, ''));
        foreach (['http://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://evil.test/watch?v=dQw4w9WgXcQ', '<iframe src=x>', 'https://www.youtube.com/watch?v=short'] as $bad) {
            $this->assertNotSame([], $this->check($field, $bad)[0], $bad);
        }
        $this->assertSame(['provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'], VideoUrl::parse('https://youtu.be/dQw4w9WgXcQ'));
        $this->assertSame(['provider' => 'youtube', 'id' => 'dQw4w9WgXcQ'], VideoUrl::parse('https://www.youtube.com/shorts/dQw4w9WgXcQ'));
        $this->assertSame(['provider' => 'vimeo', 'id' => '76979871'], VideoUrl::parse('https://vimeo.com/76979871'));
        $this->assertSame(
            'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0',
            VideoUrl::embed(['provider' => 'youtube', 'id' => 'dQw4w9WgXcQ']),
        );
    }

    public function testDatesEmailsNumbersAndSelects(): void
    {
        $this->assertSame([[], '2027-01-31T18:30'], $this->check(['type' => 'datetime'], '2027-01-31T18:30'));
        $this->assertNotSame([], $this->check(['type' => 'datetime'], '2027-02-31T18:30')[0]);
        $this->assertNotSame([], $this->check(['type' => 'datetime'], 'tomorrow')[0]);
        $this->assertSame([[], 'a@example.com'], $this->check(['type' => 'email'], ' a@example.com '));
        $this->assertNotSame([], $this->check(['type' => 'email'], "a@example.com\r\nBcc: x@y.z")[0]);
        $this->assertSame([[], 3], $this->check(['type' => 'integer', 'min' => 1, 'max' => 5], 3));
        $this->assertNotSame([], $this->check(['type' => 'integer', 'min' => 1, 'max' => 5], 9)[0]);
        $this->assertNotSame([], $this->check(['type' => 'integer', 'min' => 1, 'max' => 5], '3')[0]);
        $this->assertNotSame([], $this->check(['type' => 'select', 'options' => ['a' => 'A']], 'b')[0]);
        $this->assertNotSame([], $this->check(['type' => 'boolean'], 'yes')[0]);
    }

    public function testRepeatableItemsAreValidatedEachWithAPath(): void
    {
        $field = ['type' => 'items', 'min' => 1, 'max' => 2, 'fields' => [
            'question' => ['type' => 'text', 'label' => 'Q', 'max' => 10, 'default' => 'Q'],
            'answer' => ['type' => 'richtext', 'label' => 'A', 'max' => 100, 'default' => ''],
        ]];
        [$errors, $clean] = $this->check($field, [['question' => 'Why?', 'answer' => '<p>Because<script>x</script></p>']]);
        $this->assertSame([], $errors);
        $this->assertSame([['question' => 'Why?', 'answer' => '<p>Because</p>']], $clean);
        [$errors] = $this->check($field, [['question' => str_repeat('x', 20)]]);
        $this->assertArrayHasKey('f.0.question', $errors);
        $this->assertNotSame([], $this->check($field, [])[0], 'min 1');
        $this->assertNotSame([], $this->check($field, [[], [], []])[0], 'max 2');
        [$errors] = $this->check($field, [['question' => 'Q', 'unknown' => 1]]);
        $this->assertArrayHasKey('f.0.unknown', $errors);
    }

    public function testProductSourcesAreDataForPhase07(): void
    {
        $field = ['type' => 'product_source', 'min' => 1, 'max' => 24];
        $this->assertSame(
            [[], ['source' => 'featured', 'count' => 8, 'category' => null]],
            $this->check($field, ['source' => 'featured', 'count' => 8, 'category' => 'ignored']),
        );
        $this->assertSame([], $this->check($field, ['source' => 'category', 'count' => 4, 'category' => 'mens-shirts'])[0]);
        $this->assertNotSame([], $this->check($field, ['source' => 'category', 'count' => 4])[0]);
        $this->assertNotSame([], $this->check($field, ['source' => 'sql', 'count' => 4])[0]);
        $this->assertNotSame([], $this->check($field, ['source' => 'new', 'count' => 99])[0]);
    }

    public function testSchemaProblemsAreReported(): void
    {
        $this->assertSame([], FieldValidator::schemaProblems([
            'title' => ['type' => 'text', 'label' => 'Title', 'max' => 10, 'default' => 'Hi'],
        ]));
        $problems = FieldValidator::schemaProblems([
            'a' => ['type' => 'html', 'label' => 'Raw HTML', 'default' => ''],
            'b' => ['type' => 'text', 'label' => 'B', 'max' => 2, 'default' => 'too long'],
            'c' => ['type' => 'theme_color', 'label' => 'C', 'allow' => ['#fff'], 'default' => 'none'],
            'd' => ['type' => 'items', 'label' => 'D', 'min' => 0, 'max' => 2, 'default' => [], 'fields' => [
                'inner' => ['type' => 'items', 'label' => 'I', 'min' => 0, 'max' => 1, 'default' => [], 'fields' => []],
            ]],
            'Bad-Name' => ['type' => 'text', 'label' => 'X', 'max' => 1, 'default' => ''],
        ]);
        $this->assertCount(5, $problems, implode("\n", $problems));
    }

    public function testResolveKeepsValidValuesAndFallsBackToDefaults(): void
    {
        $fields = [
            'a' => ['type' => 'text', 'label' => 'A', 'max' => 5, 'default' => 'def'],
            'b' => ['type' => 'integer', 'label' => 'B', 'min' => 1, 'max' => 3, 'default' => 2],
        ];
        $this->assertSame(['a' => 'ok', 'b' => 2], FieldValidator::resolve($fields, ['a' => 'ok', 'b' => 99, 'gone' => 1]));
        $this->assertSame(['a' => 'def', 'b' => 2], FieldValidator::resolve($fields, null));
    }
}
