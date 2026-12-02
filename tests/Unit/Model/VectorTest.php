<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Test\Unit\Model;

use MeetMage\SemanticSearch\Model\Vector;
use PHPUnit\Framework\TestCase;

class VectorTest extends TestCase
{
    public function testPackUnpackRoundTripUsesFourBytesPerValue(): void
    {
        $vector = new Vector();
        $values = [0.125, -0.5, 0.333333, 1.0];
        $binary = $vector->pack($values);

        $this->assertSame(16, strlen($binary));
        $this->assertEqualsWithDelta($values, $vector->unpack($binary), 0.000001);
    }

    public function testUnpackRejectsBrokenData(): void
    {
        $this->assertSame([], (new Vector())->unpack('abc'));
        $this->assertSame([], (new Vector())->unpack(''));
    }

    public function testCosine(): void
    {
        $vector = new Vector();
        $this->assertEqualsWithDelta(1.0, $vector->cosine([1, 2, 3], [2, 4, 6]), 0.000001);
        $this->assertEqualsWithDelta(0.0, $vector->cosine([1, 0], [0, 1]), 0.000001);
        $this->assertSame(0.0, $vector->cosine([1, 2], [1, 2, 3]));
    }
}
