<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Plugin;

use Magento\Elasticsearch\Model\Adapter\BatchDataMapper\ProductDataMapper;
use MeetMage\SemanticSearch\Model\Config;
use MeetMage\SemanticSearch\Model\EmbeddingStore;

/**
 * Adds stored vectors to the product documents Magento sends to OpenSearch.
 */
class ProductDataMapperPlugin
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var EmbeddingStore
     */
    private EmbeddingStore $store;

    /**
     * @param Config $config
     * @param EmbeddingStore $store
     */
    public function __construct(Config $config, EmbeddingStore $store)
    {
        $this->config = $config;
        $this->store = $store;
    }

    /**
     * Add the vector field to each document that has a vector of the current model.
     *
     * @param ProductDataMapper $subject
     * @param array<int|string,array<string,mixed>> $documents
     * @param array<int|string,mixed> $documentData
     * @param int|string $storeId
     * @param array<string,mixed> $context
     * @return array<int|string,array<string,mixed>>
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterMap(
        ProductDataMapper $subject,
        array $documents,
        array $documentData,
        $storeId,
        array $context = []
    ): array {
        if (!$documents || !$this->config->isActive()) {
            return $documents;
        }
        $vectors = $this->store->getVectors(
            (int) $storeId,
            array_map('intval', array_keys($documents)),
            $this->config->getModelKey()
        );
        foreach ($vectors as $productId => $vector) {
            if (isset($documents[$productId])) {
                $documents[$productId][Config::VECTOR_FIELD] = $vector;
            }
        }
        return $documents;
    }
}
