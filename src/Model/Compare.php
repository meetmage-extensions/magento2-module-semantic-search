<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\App\Area;
use Magento\Search\Api\SearchInterface;
use Magento\Store\Model\App\Emulation;

/**
 * Runs the real storefront quick search twice, keyword-only and with AI, for side-by-side results.
 */
class Compare
{
    /**
     * @var SearchInterface
     */
    private SearchInterface $search;

    /**
     * @var SearchCriteriaBuilder
     */
    private SearchCriteriaBuilder $criteriaBuilder;

    /**
     * @var FilterBuilder
     */
    private FilterBuilder $filterBuilder;

    /**
     * @var SearchToggle
     */
    private SearchToggle $toggle;

    /**
     * @var Emulation
     */
    private Emulation $emulation;

    /**
     * @var CollectionFactory
     */
    private CollectionFactory $collectionFactory;

    /**
     * @var Visibility
     */
    private Visibility $visibility;

    /**
     * @var SortOrderBuilder
     */
    private SortOrderBuilder $sortOrderBuilder;

    /**
     * @var IndexState
     */
    private IndexState $indexState;

    /**
     * @var QueryEmbedder
     */
    private QueryEmbedder $queryEmbedder;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @param SearchInterface $search
     * @param SearchCriteriaBuilder $criteriaBuilder
     * @param FilterBuilder $filterBuilder
     * @param SearchToggle $toggle
     * @param Emulation $emulation
     * @param CollectionFactory $collectionFactory
     * @param Visibility $visibility
     * @param SortOrderBuilder $sortOrderBuilder
     * @param IndexState $indexState
     * @param QueryEmbedder $queryEmbedder
     * @param Config $config
     */
    public function __construct(
        SearchInterface $search,
        SearchCriteriaBuilder $criteriaBuilder,
        FilterBuilder $filterBuilder,
        SearchToggle $toggle,
        Emulation $emulation,
        CollectionFactory $collectionFactory,
        Visibility $visibility,
        SortOrderBuilder $sortOrderBuilder,
        IndexState $indexState,
        QueryEmbedder $queryEmbedder,
        Config $config
    ) {
        $this->indexState = $indexState;
        $this->queryEmbedder = $queryEmbedder;
        $this->config = $config;
        $this->search = $search;
        $this->criteriaBuilder = $criteriaBuilder;
        $this->filterBuilder = $filterBuilder;
        $this->toggle = $toggle;
        $this->emulation = $emulation;
        $this->collectionFactory = $collectionFactory;
        $this->visibility = $visibility;
        $this->sortOrderBuilder = $sortOrderBuilder;
    }

    /**
     * Top results for a term, without and with the AI clause.
     *
     * @param string $term
     * @param int $storeId
     * @param int $limit
     * @return array{keyword:array<int,array{id:int,name:string,score:float}>,
     *     semantic:array<int,array{id:int,name:string,score:float}>,top:float,threshold:float}
     */
    public function run(string $term, int $storeId, int $limit = 10): array
    {
        $top = 0.0;
        try {
            $top = $this->indexState->topScore(
                $this->indexState->getIndexName($storeId),
                $this->queryEmbedder->embed($term)
            );
        } catch (\Throwable $e) {
            $top = 0.0;
        }
        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $this->toggle->setDisabled(true);
            $keyword = $this->searchIds($term, $limit);
            $this->toggle->setDisabled(false);
            $semantic = $this->searchIds($term, $limit);
        } finally {
            $this->toggle->setDisabled(false);
            $this->emulation->stopEnvironmentEmulation();
        }
        $names = $this->names(array_merge(array_keys($keyword), array_keys($semantic)), $storeId);
        $format = function (array $scores) use ($names): array {
            $rows = [];
            foreach ($scores as $id => $score) {
                $rows[] = ['id' => $id, 'name' => $names[$id] ?? ('#' . $id), 'score' => round($score, 2)];
            }
            return $rows;
        };
        return [
            'keyword' => $format($keyword),
            'semantic' => $format($semantic),
            'top' => round($top, 4),
            'threshold' => $this->config->getMinSimilarity(),
        ];
    }

    /**
     * Product IDs and scores of a quick search.
     *
     * @param string $term
     * @param int $limit
     * @return array<int,float>
     */
    private function searchIds(string $term, int $limit): array
    {
        $this->criteriaBuilder->addFilter(
            $this->filterBuilder->setField('search_term')->setValue($term)->create()
        );
        $this->criteriaBuilder->addFilter(
            $this->filterBuilder->setField('visibility')
                ->setValue($this->visibility->getVisibleInSearchIds())
                ->setConditionType('in')
                ->create()
        );
        $criteria = $this->criteriaBuilder->create();
        $criteria->setRequestName('quick_search_container');
        $criteria->setSortOrders([
            $this->sortOrderBuilder->setField('relevance')->setDirection(SortOrder::SORT_DESC)->create(),
        ]);
        $criteria->setPageSize($limit);
        $criteria->setCurrentPage(0);
        $result = [];
        foreach ($this->search->search($criteria)->getItems() as $document) {
            $score = $document->getCustomAttribute('score');
            $result[(int) $document->getId()] = $score ? (float) $score->getValue() : 0.0;
        }
        return $result;
    }

    /**
     * Product names in a store.
     *
     * @param int[] $ids
     * @param int $storeId
     * @return array<int,string>
     */
    private function names(array $ids, int $storeId): array
    {
        if (!$ids) {
            return [];
        }
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)->addIdFilter(array_unique($ids))->addAttributeToSelect('name');
        $names = [];
        foreach ($collection as $product) {
            $names[(int) $product->getId()] = (string) $product->getName();
        }
        return $names;
    }
}
