<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\Framework\FlagManager;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Store\Model\StoreManagerInterface;
use MeetMage\SemanticSearch\Model\Provider\Pool;
use MeetMage\SemanticSearch\Model\Provider\ProviderInterface;

/**
 * Embeds products whose text changed and pushes their vectors into the search index.
 *
 * The hash of model key + text decides whether a product needs a new vector, so running
 * this again costs nothing for unchanged products.
 */
class Embedder
{
    private const FLAG_LAST_RUN = 'meetmage_semantic_last_run';
    private const INDEXER = 'catalogsearch_fulltext';

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var ProductTexts
     */
    private ProductTexts $productTexts;

    /**
     * @var EmbeddingStore
     */
    private EmbeddingStore $store;

    /**
     * @var Pool
     */
    private Pool $provider;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var IndexerRegistry
     */
    private IndexerRegistry $indexerRegistry;

    /**
     * @var FlagManager
     */
    private FlagManager $flagManager;

    /**
     * @param Config $config
     * @param ProductTexts $productTexts
     * @param EmbeddingStore $store
     * @param Pool $provider
     * @param StoreManagerInterface $storeManager
     * @param IndexerRegistry $indexerRegistry
     * @param FlagManager $flagManager
     */
    public function __construct(
        Config $config,
        ProductTexts $productTexts,
        EmbeddingStore $store,
        Pool $provider,
        StoreManagerInterface $storeManager,
        IndexerRegistry $indexerRegistry,
        FlagManager $flagManager
    ) {
        $this->config = $config;
        $this->productTexts = $productTexts;
        $this->store = $store;
        $this->provider = $provider;
        $this->storeManager = $storeManager;
        $this->indexerRegistry = $indexerRegistry;
        $this->flagManager = $flagManager;
    }

    /**
     * Embed what's new or changed.
     *
     * @param bool $all Check every searchable product (otherwise only changed or missing ones)
     * @param int $limit Maximum products to embed in this run (0 = no limit)
     * @param bool $reindex Push changed vectors into the search index afterwards
     * @param callable|null $log
     * @return array{embedded:int,unchanged:int,failed:int}
     */
    public function run(bool $all = false, int $limit = 0, bool $reindex = true, ?callable $log = null): array
    {
        $result = ['embedded' => 0, 'unchanged' => 0, 'failed' => 0];
        $startedAt = gmdate('Y-m-d H:i:s');
        $lastRun = (string) $this->flagManager->getFlagData(self::FLAG_LAST_RUN);
        $changedSince = !$all && $lastRun !== '' ? array_flip($this->productTexts->getChangedIds($lastRun)) : null;
        $modelKey = $this->config->getModelKey();
        $embeddedIds = [];

        foreach ($this->storeManager->getStores() as $storeModel) {
            $storeId = (int) $storeModel->getId();
            $ids = $this->productTexts->getSearchableIds($storeId);
            if (!$all) {
                $known = $this->store->getHashes($storeId, $ids, $modelKey);
                $ids = array_values(array_filter(
                    $ids,
                    fn (int $id) => !isset($known[$id]) || $changedSince === null || isset($changedSince[$id])
                ));
            }
            foreach (array_chunk($ids, $this->config->getBatchSize()) as $chunk) {
                if ($limit > 0 && $result['embedded'] >= $limit) {
                    break 2;
                }
                $outcome = $this->embedChunk($storeId, $chunk, $modelKey, $log);
                $result['embedded'] += count($outcome['embedded']);
                $result['unchanged'] += $outcome['unchanged'];
                $result['failed'] += $outcome['failed'];
                foreach ($outcome['embedded'] as $id) {
                    $embeddedIds[$id] = $id;
                }
            }
        }
        if ($result['failed'] === 0) {
            $this->flagManager->saveFlag(self::FLAG_LAST_RUN, $startedAt);
        }
        if ($reindex && $embeddedIds) {
            $this->indexerRegistry->get(self::INDEXER)->reindexList(array_values($embeddedIds));
            $this->write($log, sprintf('Updated %d product(s) in the search index.', count($embeddedIds)));
        }
        return $result;
    }

    /**
     * Embed one batch of products of a store.
     *
     * @param int $storeId
     * @param int[] $ids
     * @param string $modelKey
     * @param callable|null $log
     * @return array{embedded:int[],unchanged:int,failed:int}
     */
    private function embedChunk(int $storeId, array $ids, string $modelKey, ?callable $log): array
    {
        $texts = $this->productTexts->getTexts($storeId, $ids);
        $known = $this->store->getHashes($storeId, array_keys($texts), $modelKey);
        $todo = [];
        $unchanged = 0;
        foreach ($texts as $id => $text) {
            $hash = hash('sha256', $modelKey . "\n" . $text);
            if (($known[$id] ?? '') === $hash) {
                $unchanged++;
                continue;
            }
            $todo[$id] = ['text' => $text, 'hash' => $hash];
        }
        if (!$todo) {
            return ['embedded' => [], 'unchanged' => $unchanged, 'failed' => 0];
        }
        try {
            $vectors = $this->provider->embed(array_column($todo, 'text'), ProviderInterface::PURPOSE_DOCUMENT);
        } catch (\Throwable $e) {
            $this->write($log, sprintf('Store %d: %d product(s) failed: %s', $storeId, count($todo), $e->getMessage()));
            return ['embedded' => [], 'unchanged' => $unchanged, 'failed' => count($todo)];
        }
        $embedded = [];
        foreach (array_keys($todo) as $i => $id) {
            $this->store->save($id, $storeId, $modelKey, $todo[$id]['hash'], $vectors[$i]);
            $embedded[] = $id;
        }
        $this->write($log, sprintf('Store %d: embedded %d product(s).', $storeId, count($embedded)));
        return ['embedded' => $embedded, 'unchanged' => $unchanged, 'failed' => 0];
    }

    /**
     * Pass a line to the optional log callback.
     *
     * @param callable|null $log
     * @param string $line
     * @return void
     */
    private function write(?callable $log, string $line): void
    {
        if ($log !== null) {
            $log($line);
        }
    }
}
