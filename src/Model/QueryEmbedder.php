<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Json;
use MeetMage\SemanticSearch\Model\Provider\Pool;
use MeetMage\SemanticSearch\Model\Provider\ProviderInterface;

/**
 * Embeds search terms, cached for 30 days so a popular search costs one provider call.
 */
class QueryEmbedder
{
    public const CACHE_TAG = 'MEETMAGE_SEMANTIC';
    private const LIFETIME = 2592000;

    /**
     * @var Pool
     */
    private Pool $provider;

    /**
     * @var CacheInterface
     */
    private CacheInterface $cache;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var Json
     */
    private Json $json;

    /**
     * @param Pool $provider
     * @param CacheInterface $cache
     * @param Config $config
     * @param Json $json
     */
    public function __construct(Pool $provider, CacheInterface $cache, Config $config, Json $json)
    {
        $this->provider = $provider;
        $this->cache = $cache;
        $this->config = $config;
        $this->json = $json;
    }

    /**
     * Vector for a search term.
     *
     * @param string $term
     * @return float[]
     */
    public function embed(string $term): array
    {
        $term = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $term) ?? $term));
        if ($term === '') {
            return [];
        }
        $key = 'meetmage_semantic_q_' . hash('sha256', $this->config->getModelKey() . "\n" . $term);
        $cached = $this->cache->load($key);
        if (is_string($cached) && $cached !== '') {
            $vector = $this->json->unserialize($cached);
            if (is_array($vector) && $vector) {
                return array_map('floatval', $vector);
            }
        }
        $vector = $this->provider->embed([$term], ProviderInterface::PURPOSE_QUERY)[0] ?? [];
        if ($vector) {
            $this->cache->save((string) $this->json->serialize($vector), $key, [self::CACHE_TAG], self::LIFETIME);
        }
        return $vector;
    }
}
