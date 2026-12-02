<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Plugin;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Search\RequestInterface;
use Magento\OpenSearch\SearchAdapter\Mapper;
use MeetMage\SemanticSearch\Model\Config;
use MeetMage\SemanticSearch\Model\HybridQuery;
use MeetMage\SemanticSearch\Model\IndexState;
use MeetMage\SemanticSearch\Model\QueryEmbedder;
use MeetMage\SemanticSearch\Model\SearchToggle;
use Psr\Log\LoggerInterface;

/**
 * Adds the meaning-based (k-NN) clause to storefront quick search. If the provider fails,
 * the search runs exactly as before.
 */
class QueryMapperPlugin
{
    private const QUICK_SEARCH = 'quick_search_container';
    private const OUTAGE_KEY = 'meetmage_semantic_provider_down';
    private const OUTAGE_SECONDS = 60;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var QueryEmbedder
     */
    private QueryEmbedder $queryEmbedder;

    /**
     * @var HybridQuery
     */
    private HybridQuery $hybridQuery;

    /**
     * @var SearchToggle
     */
    private SearchToggle $toggle;

    /**
     * @var IndexState
     */
    private IndexState $indexState;

    /**
     * @var LoggerInterface
     */
    private LoggerInterface $logger;

    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * @param Config $config
     * @param QueryEmbedder $queryEmbedder
     * @param HybridQuery $hybridQuery
     * @param SearchToggle $toggle
     * @param IndexState $indexState
     * @param LoggerInterface $logger
     * @param CacheInterface $cache
     */
    public function __construct(
        Config $config,
        QueryEmbedder $queryEmbedder,
        HybridQuery $hybridQuery,
        SearchToggle $toggle,
        IndexState $indexState,
        LoggerInterface $logger,
        CacheInterface $cache
    ) {
        $this->config = $config;
        $this->queryEmbedder = $queryEmbedder;
        $this->hybridQuery = $hybridQuery;
        $this->toggle = $toggle;
        $this->indexState = $indexState;
        $this->logger = $logger;
        $this->cache = $cache;
    }

    /**
     * Add the k-NN clause to quick search queries.
     *
     * @param Mapper $subject
     * @param array<string,mixed> $result
     * @param RequestInterface $request
     * @return array<string,mixed>
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterBuildQuery(Mapper $subject, array $result, RequestInterface $request): array
    {
        if ($request->getName() !== self::QUICK_SEARCH || $this->toggle->isDisabled() || !$this->config->isActive()) {
            return $result;
        }
        $term = $this->hybridQuery->findSearchTerm($request->getQuery());
        $index = (string) ($result['index'] ?? '');
        // A k-NN query on an index without the vector field fails, so wait for the full reindex
        if (mb_strlen($term) < 2 || $index === '' || !$this->indexState->hasVectorField($index)) {
            return $result;
        }
        // After a provider failure, skip AI for a minute instead of making every search wait for it
        if ($this->cache->load(self::OUTAGE_KEY)) {
            return $result;
        }
        try {
            $vector = $this->queryEmbedder->embed($term);
        } catch (\Throwable $e) {
            $this->cache->save('1', self::OUTAGE_KEY, [QueryEmbedder::CACHE_TAG], self::OUTAGE_SECONDS);
            $this->logger->warning('MeetMage AI Semantic Search: keyword search only: ' . $e->getMessage());
            return $result;
        }
        // Scores are rescaled against the query's best match, so look that up first
        $topScore = $this->indexState->topScore($index, $vector);
        if ($topScore <= 0 || $topScore < $this->config->getMinSimilarity()) {
            return $result;
        }
        return $this->hybridQuery->apply(
            $result,
            $vector,
            Config::VECTOR_FIELD,
            $this->config->getBoost(),
            $this->config->getK(),
            $topScore,
            $this->config->getWindow()
        );
    }
}
