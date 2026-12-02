<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\AdvancedSearch\Model\Client\ClientResolver;
use Magento\Elasticsearch\SearchAdapter\SearchIndexNameResolver;
use Magento\Framework\App\CacheInterface;
use Magento\OpenSearch\Model\SearchClient;

/**
 * Facts about the OpenSearch cluster and product indexes (cached for 10 minutes).
 */
class IndexState
{
    private const LIFETIME = 600;
    private const INDEX_ID = 'catalogsearch_fulltext';

    /**
     * @var ClientResolver
     */
    private ClientResolver $clientResolver;

    /**
     * @var SearchIndexNameResolver
     */
    private SearchIndexNameResolver $indexNameResolver;

    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * @param ClientResolver $clientResolver
     * @param SearchIndexNameResolver $indexNameResolver
     * @param CacheInterface $cache
     */
    public function __construct(
        ClientResolver $clientResolver,
        SearchIndexNameResolver $indexNameResolver,
        CacheInterface $cache
    ) {
        $this->clientResolver = $clientResolver;
        $this->indexNameResolver = $indexNameResolver;
        $this->cache = $cache;
    }

    /**
     * Whether an index (or alias) maps the vector field, so a k-NN query can run on it.
     *
     * @param string $index
     * @param bool $useCache
     * @return bool
     */
    public function hasVectorField(string $index, bool $useCache = true): bool
    {
        $key = 'meetmage_semantic_field_' . hash('sha256', $index);
        if ($useCache) {
            $cached = $this->cache->load($key);
            if ($cached === '1' || $cached === '0') {
                return $cached === '1';
            }
        }
        $has = false;
        try {
            $client = $this->client();
            if ($client) {
                $mapping = $client->getOpenSearchClient()->indices()->getMapping(['index' => $index]);
                foreach ($mapping as $definition) {
                    $properties = $definition['mappings']['properties']
                        ?? ($definition['mappings']['document']['properties'] ?? []);
                    $has = $has || isset($properties[Config::VECTOR_FIELD]);
                }
            }
        } catch (\Throwable $e) {
            $has = false;
        }
        $this->cache->save($has ? '1' : '0', $key, [QueryEmbedder::CACHE_TAG], self::LIFETIME);
        return $has;
    }

    /**
     * Score of the nearest product for a vector in an index (0 when none or on error).
     *
     * @param string $index
     * @param float[] $vector
     * @return float
     */
    public function topScore(string $index, array $vector): float
    {
        try {
            $client = $this->client();
            if (!$client || !$vector) {
                return 0.0;
            }
            $response = $client->getOpenSearchClient()->search(['index' => $index, 'body' => [
                'size' => 1,
                '_source' => false,
                'query' => ['knn' => [Config::VECTOR_FIELD => ['vector' => $vector, 'k' => 1]]],
            ]]);
            return (float) ($response['hits']['hits'][0]['_score'] ?? 0.0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Name of a store's product index alias.
     *
     * @param int $storeId
     * @return string
     */
    public function getIndexName(int $storeId): string
    {
        return $this->indexNameResolver->getIndexName($storeId, self::INDEX_ID);
    }

    /**
     * Number of documents in an index, and how many have a vector.
     *
     * @param string $index
     * @return array{documents:int,vectors:int}
     */
    public function countVectors(string $index): array
    {
        try {
            $client = $this->client();
            if (!$client) {
                return ['documents' => 0, 'vectors' => 0];
            }
            $os = $client->getOpenSearchClient();
            $all = $os->count(['index' => $index]);
            $with = $os->count(['index' => $index, 'body' => [
                'query' => ['exists' => ['field' => Config::VECTOR_FIELD]],
            ]]);
            return ['documents' => (int) ($all['count'] ?? 0), 'vectors' => (int) ($with['count'] ?? 0)];
        } catch (\Throwable $e) {
            return ['documents' => 0, 'vectors' => 0];
        }
    }

    /**
     * OpenSearch version and whether the k-NN plugin is installed ('' when unreachable).
     *
     * @return array{version:string,knn:bool,error:string}
     */
    public function getCluster(): array
    {
        try {
            $client = $this->client();
            if (!$client) {
                $error = (string) __('The search engine is not OpenSearch.');
                return ['version' => '', 'knn' => false, 'error' => $error];
            }
            $os = $client->getOpenSearchClient();
            $info = $os->info();
            $plugins = $os->cat()->plugins(['format' => 'json']);
            $knn = false;
            foreach ((array) $plugins as $plugin) {
                $knn = $knn || (($plugin['component'] ?? '') === 'opensearch-knn');
            }
            return ['version' => (string) ($info['version']['number'] ?? ''), 'knn' => $knn, 'error' => ''];
        } catch (\Throwable $e) {
            return ['version' => '', 'knn' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * The OpenSearch client, or null when another engine is configured.
     *
     * @return SearchClient|null
     */
    private function client(): ?SearchClient
    {
        $client = $this->clientResolver->create();
        return $client instanceof SearchClient ? $client : null;
    }
}
