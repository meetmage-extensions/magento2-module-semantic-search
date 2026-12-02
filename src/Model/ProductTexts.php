<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\ResourceConnection;

/**
 * Loads searchable products of a store and builds their text.
 */
class ProductTexts
{
    /**
     * @var CollectionFactory
     */
    private CollectionFactory $collectionFactory;

    /**
     * @var CategoryCollectionFactory
     */
    private CategoryCollectionFactory $categoryCollectionFactory;

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var Visibility
     */
    private Visibility $visibility;

    /**
     * @var TextBuilder
     */
    private TextBuilder $textBuilder;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var ProductResource
     */
    private ProductResource $productResource;

    /**
     * @var array<int,array<int,string>> store ID => category ID => name
     */
    private array $categoryNames = [];

    /**
     * @param CollectionFactory $collectionFactory
     * @param CategoryCollectionFactory $categoryCollectionFactory
     * @param ResourceConnection $resource
     * @param Visibility $visibility
     * @param TextBuilder $textBuilder
     * @param Config $config
     * @param ProductResource $productResource
     */
    public function __construct(
        CollectionFactory $collectionFactory,
        CategoryCollectionFactory $categoryCollectionFactory,
        ResourceConnection $resource,
        Visibility $visibility,
        TextBuilder $textBuilder,
        Config $config,
        ProductResource $productResource
    ) {
        $this->collectionFactory = $collectionFactory;
        $this->categoryCollectionFactory = $categoryCollectionFactory;
        $this->resource = $resource;
        $this->visibility = $visibility;
        $this->textBuilder = $textBuilder;
        $this->config = $config;
        $this->productResource = $productResource;
    }

    /**
     * IDs of enabled products visible in search in a store.
     *
     * @param int $storeId
     * @return int[]
     */
    public function getSearchableIds(int $storeId): array
    {
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)
            ->addStoreFilter($storeId)
            ->addAttributeToFilter('status', ['eq' => Status::STATUS_ENABLED])
            // The attribute itself, not setVisibility(): that reads the category index, which lags behind
            ->addAttributeToFilter('visibility', ['in' => $this->visibility->getVisibleInSearchIds()]);
        return array_map('intval', $collection->getAllIds());
    }

    /**
     * IDs of products changed since a time (UTC 'Y-m-d H:i:s').
     *
     * @param string $since
     * @return int[]
     */
    public function getChangedIds(string $since): array
    {
        $connection = $this->resource->getConnection();
        return array_map('intval', $connection->fetchCol(
            $connection->select()
                ->from($this->resource->getTableName('catalog_product_entity'), ['entity_id'])
                ->where('updated_at >= ?', $since)
        ));
    }

    /**
     * Text per product for a store.
     *
     * @param int $storeId
     * @param int[] $productIds
     * @return array<int,string>
     */
    public function getTexts(int $storeId, array $productIds): array
    {
        if (!$productIds) {
            return [];
        }
        $attributeCodes = $this->config->getAttributes();
        $collection = $this->collectionFactory->create();
        $collection->setStoreId($storeId)
            ->addIdFilter($productIds)
            ->addAttributeToSelect(array_merge(['name', 'short_description', 'description'], $attributeCodes));
        $productCategories = $this->getProductCategories($productIds);
        $names = $this->getCategoryNames($storeId);

        $texts = [];
        /** @var Product $product */
        foreach ($collection as $product) {
            $productId = (int) $product->getId();
            $categories = [];
            foreach ($productCategories[$productId] ?? [] as $categoryId) {
                if (isset($names[$categoryId])) {
                    $categories[] = $names[$categoryId];
                }
            }
            $texts[$productId] = $this->textBuilder->build(
                (string) $product->getName(),
                $categories,
                $this->attributeValues($product, $attributeCodes, $storeId),
                (string) $product->getData('short_description'),
                (string) $product->getData('description'),
                $this->config->getMaxLength()
            );
        }
        return $texts;
    }

    /**
     * Readable values (option labels) of the extra attributes.
     *
     * @param Product $product
     * @param string[] $codes
     * @param int $storeId
     * @return array<string,string>
     */
    private function attributeValues(Product $product, array $codes, int $storeId): array
    {
        $values = [];
        foreach ($codes as $code) {
            if ($product->getData($code) === null || $product->getData($code) === '') {
                continue;
            }
            $attribute = $this->productResource->getAttribute($code);
            if (!$attribute) {
                continue;
            }
            $value = $attribute->getFrontend()->getValue($product);
            $value = is_array($value) ? implode(', ', $value) : (string) $value;
            if ($value !== '' && strtolower($value) !== 'no') {
                $values[(string) ($attribute->getStoreLabel($storeId) ?: $code)] = $value;
            }
        }
        return $values;
    }

    /**
     * Category IDs per product.
     *
     * @param int[] $productIds
     * @return array<int,int[]>
     */
    private function getProductCategories(array $productIds): array
    {
        $connection = $this->resource->getConnection();
        $rows = $connection->fetchAll(
            $connection->select()
                ->from($this->resource->getTableName('catalog_category_product'), ['product_id', 'category_id'])
                ->where('product_id IN (?)', $productIds)
        );
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['product_id']][] = (int) $row['category_id'];
        }
        return $map;
    }

    /**
     * Names of the store's categories below the root category level.
     *
     * @param int $storeId
     * @return array<int,string>
     */
    private function getCategoryNames(int $storeId): array
    {
        if (!isset($this->categoryNames[$storeId])) {
            $collection = $this->categoryCollectionFactory->create();
            $collection->setStoreId($storeId)
                ->addAttributeToSelect('name')
                ->addAttributeToFilter('level', ['gt' => 1]);
            $names = [];
            foreach ($collection as $category) {
                $names[(int) $category->getId()] = (string) $category->getName();
            }
            $this->categoryNames[$storeId] = $names;
        }
        return $this->categoryNames[$storeId];
    }
}
