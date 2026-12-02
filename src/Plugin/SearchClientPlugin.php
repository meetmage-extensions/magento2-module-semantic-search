<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Plugin;

use Magento\OpenSearch\Model\SearchClient;
use MeetMage\SemanticSearch\Model\Config;

/**
 * Turns on k-NN for new product indexes and maps the vector field.
 *
 * Magento creates a fresh index on every full reindex, so these settings apply from the next
 * full catalogsearch_fulltext reindex after the module is enabled.
 */
class SearchClientPlugin
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @param Config $config
     */
    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    /**
     * Add index.knn to the settings of product indexes.
     *
     * @param SearchClient $subject
     * @param string $index
     * @param array<string,mixed> $settings
     * @return array<int,mixed>
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeCreateIndex(SearchClient $subject, string $index, array $settings): array
    {
        if ($this->config->isActive() && $this->isProductIndex($index)) {
            $settings['settings']['index']['knn'] = true;
        }
        return [$index, $settings];
    }

    /**
     * Map the vector field in product indexes.
     *
     * @param SearchClient $subject
     * @param array<string,mixed> $fields
     * @param string $index
     * @param string $entityType
     * @return array<int,mixed>
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeAddFieldsMapping(
        SearchClient $subject,
        array $fields,
        string $index,
        string $entityType
    ): array {
        if ($this->config->isActive() && $this->isProductIndex($index)) {
            $fields[Config::VECTOR_FIELD] = [
                'type' => 'knn_vector',
                'dimension' => $this->config->getDimensions(),
                'method' => [
                    'name' => 'hnsw',
                    'space_type' => 'cosinesimil',
                    'engine' => 'lucene',
                ],
            ];
        }
        return [$fields, $index, $entityType];
    }

    /**
     * Whether an index name belongs to the product search index (e.g. magento2_product_1_v3).
     *
     * @param string $index
     * @return bool
     */
    private function isProductIndex(string $index): bool
    {
        return str_contains($index, '_product_');
    }
}
