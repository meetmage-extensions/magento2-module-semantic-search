<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Test\Unit\Model;

use MeetMage\SemanticSearch\Model\HybridQuery;
use PHPUnit\Framework\TestCase;

class HybridQueryTest extends TestCase
{
    private HybridQuery $hybrid;

    protected function setUp(): void
    {
        $this->hybrid = new HybridQuery();
    }

    /**
     * Shape of Magento's quick search query: keyword matches in should, filters in must.
     *
     * @return array<string,mixed>
     */
    private function magentoQuery(): array
    {
        return ['index' => 'magento2_product_1', 'body' => ['query' => ['bool' => [
            'should' => [['match' => ['_search' => ['query' => 'jacket']]]],
            'minimum_should_match' => 1,
            'must' => [['terms' => ['visibility' => [3, 4]]]],
        ]]]];
    }

    public function testAddsRescaledKnnClauseToShouldAndKeepsFilters(): void
    {
        $query = $this->hybrid->apply($this->magentoQuery(), [0.1, 0.2, 0.3], 'vec', 40.0, 50, 0.86, 0.06);
        $bool = $query['body']['query']['bool'];

        $this->assertCount(2, $bool['should']);
        $clause = $bool['should'][1]['function_score'];
        $this->assertSame(['vec' => ['vector' => [0.1, 0.2, 0.3], 'k' => 50]], $clause['query']['knn']);
        $this->assertSame('replace', $clause['boost_mode']);
        $this->assertSame(HybridQuery::SCRIPT, $clause['script_score']['script']['source']);
        $this->assertEqualsWithDelta(
            ['floor' => 0.80, 'range' => 0.06, 'weight' => 40.0],
            $clause['script_score']['script']['params'],
            0.000001
        );
        $this->assertSame([['terms' => ['visibility' => [3, 4]]]], $bool['must']);
        $this->assertSame(1, $bool['minimum_should_match']);
    }

    public function testPointsFavourTheClosestMatchesOnly(): void
    {
        // Measured with nomic-embed-text for "warm jacket for rain"
        $top = 0.8558;
        $this->assertEqualsWithDelta(40.0, $this->hybrid->points(0.8558, $top, 0.06, 40), 0.01);
        $this->assertEqualsWithDelta(34.5, $this->hybrid->points(0.8476, $top, 0.06, 40), 0.1);
        $this->assertEqualsWithDelta(8.5, $this->hybrid->points(0.8086, $top, 0.06, 40), 0.1);
        $this->assertSame(0.0, $this->hybrid->points(0.7187, $top, 0.06, 40));
    }

    public function testQueryWithoutBoolOrVectorIsUnchanged(): void
    {
        $noBool = ['body' => ['query' => ['match_all' => []]]];
        $this->assertSame($noBool, $this->hybrid->apply($noBool, [1.0], 'vec', 1.0, 5, 0.9, 0.06));
        $this->assertSame(
            $this->magentoQuery(),
            $this->hybrid->apply($this->magentoQuery(), [], 'vec', 1.0, 5, 0.9, 0.06)
        );
    }

    public function testFindsSearchTermInNestedBoolQuery(): void
    {
        $match = new class {
            /** @return array<int,mixed> */
            public function getMatches(): array
            {
                return [];
            }

            public function getValue(): string
            {
                return '  warm rain jacket ';
            }
        };
        $filter = new class {
        };
        $bool = new class ($filter, $match) {
            /** @var array<int,object> */
            private array $should;

            public function __construct(object $filter, object $match)
            {
                $this->should = [$filter, $match];
            }

            /** @return array<int,object> */
            public function getShould(): array
            {
                return $this->should;
            }

            /** @return array<int,object> */
            public function getMust(): array
            {
                return [];
            }
        };

        $this->assertSame('warm rain jacket', $this->hybrid->findSearchTerm($bool));
        $this->assertSame('', $this->hybrid->findSearchTerm(null));
    }
}
