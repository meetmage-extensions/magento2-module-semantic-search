<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

/**
 * Adds a meaning-based (k-NN) clause to Magento's OpenSearch query. Pure logic, no I/O.
 *
 * Magento puts the keyword matches in bool.should (with minimum_should_match 1) and the filters
 * (visibility, category, price, store) in bool.must. The k-NN clause becomes one more "should":
 * keyword matches score as before, products that only match by meaning can now be found, and
 * the filters still apply to both.
 *
 * Raw k-NN scores are squeezed into a narrow band (a good and a poor match differ by ~0.05),
 * while keyword (BM25) scores range from 0 to 60+. So the k-NN score is rescaled relative to the
 * query's best match: products within the window below it get up to the full weight, the rest
 * nothing. That makes the AI part strong enough to re-rank, without promoting weak matches.
 */
class HybridQuery
{
    public const SCRIPT = 'double v = (_score - params.floor) / params.range;'
        . ' return v > 0 ? Math.min(v, 1.0) * params.weight : 0;';

    /**
     * Return the query with the vector clause added (unchanged when it has no bool query).
     *
     * @param array<string,mixed> $query Result of Mapper::buildQuery()
     * @param float[] $vector Query embedding
     * @param string $field Vector field
     * @param float $weight Score of the best semantic match
     * @param int $k Nearest products to consider
     * @param float $topScore k-NN score of the query's best match (0 to 1)
     * @param float $window Scores this far below the best match still count
     * @return array<string,mixed>
     */
    public function apply(
        array $query,
        array $vector,
        string $field,
        float $weight,
        int $k,
        float $topScore,
        float $window
    ): array {
        if (!isset($query['body']['query']['bool']) || !is_array($query['body']['query']['bool']) || !$vector) {
            return $query;
        }
        $window = max(0.001, $window);
        $clause = ['function_score' => [
            'query' => ['knn' => [$field => [
                'vector' => array_values(array_map('floatval', $vector)),
                'k' => max(1, $k),
            ]]],
            'script_score' => ['script' => [
                'source' => self::SCRIPT,
                'params' => ['floor' => $topScore - $window, 'range' => $window, 'weight' => $weight],
            ]],
            'boost_mode' => 'replace',
            // Candidates outside the window don't count as a match, so they can't fill the results
            'min_score' => 0.0001,
        ]];

        $bool = &$query['body']['query']['bool'];
        $bool['should'] = isset($bool['should']) && is_array($bool['should']) ? $bool['should'] : [];
        $bool['should'][] = $clause;
        $bool['minimum_should_match'] = 1;
        return $query;
    }

    /**
     * Semantic points a product gets, as computed by SCRIPT (for tests and the admin preview).
     *
     * @param float $score k-NN score of the product
     * @param float $topScore
     * @param float $window
     * @param float $weight
     * @return float
     */
    public function points(float $score, float $topScore, float $window, float $weight): float
    {
        $v = ($score - ($topScore - $window)) / max(0.001, $window);
        return $v > 0 ? min($v, 1.0) * $weight : 0.0;
    }

    /**
     * The search term of a quick search request (first non-empty match query value).
     *
     * @param mixed $query A Magento search request query
     * @return string
     */
    public function findSearchTerm(mixed $query): string
    {
        if (!is_object($query)) {
            return '';
        }
        if (method_exists($query, 'getMatches') && method_exists($query, 'getValue')) {
            $value = $query->getValue();
            return is_string($value) ? trim($value) : '';
        }
        foreach (['getShould', 'getMust'] as $getter) {
            if (!method_exists($query, $getter)) {
                continue;
            }
            foreach ((array) $query->$getter() as $child) {
                $term = $this->findSearchTerm($child);
                if ($term !== '') {
                    return $term;
                }
            }
        }
        return '';
    }
}
