<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Test\Unit\Model;

use MeetMage\SemanticSearch\Model\TextBuilder;
use PHPUnit\Framework\TestCase;

class TextBuilderTest extends TestCase
{
    public function testBuildsReadableTextFromProductFields(): void
    {
        $text = (new TextBuilder())->build(
            'Trail Backpack',
            ['Bags', 'Hiking', 'Bags'],
            ['Color' => 'Green', 'Material' => ''],
            '<p>Light &amp; tough.</p>',
            '<div data-content-type="row"><p>Holds 30&nbsp;litres.</p><script>x()</script>{{widget type="x"}}</div>',
            2000
        );

        $this->assertSame(
            'Trail Backpack. Categories: Bags, Hiking. Color: Green. Light & tough. Holds 30 litres.',
            $text
        );
    }

    public function testRepeatedShortDescriptionIsNotAddedTwice(): void
    {
        $text = (new TextBuilder())->build('Mug', [], [], 'Ceramic mug.', 'Ceramic mug.', 2000);
        $this->assertSame('Mug. Ceramic mug.', $text);
    }

    public function testTextIsCutToMaxLength(): void
    {
        $text = (new TextBuilder())->build('Tent', [], [], str_repeat('word ', 200), '', 50);
        $this->assertLessThanOrEqual(50, mb_strlen($text));
        $this->assertStringStartsWith('Tent. word word', $text);
        $this->assertStringEndsNotWith(' ', $text);
    }
}
