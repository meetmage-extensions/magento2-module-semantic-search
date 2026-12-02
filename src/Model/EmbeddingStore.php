<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Sql\Expression;

/**
 * Reads and writes stored product vectors.
 */
class EmbeddingStore
{
    public const TABLE = 'meetmage_semantic_embedding';

    /**
     * @var ResourceConnection
     */
    private ResourceConnection $resource;

    /**
     * @var Vector
     */
    private Vector $vector;

    /**
     * @param ResourceConnection $resource
     * @param Vector $vector
     */
    public function __construct(ResourceConnection $resource, Vector $vector)
    {
        $this->resource = $resource;
        $this->vector = $vector;
    }

    /**
     * Stored text hashes for products of a store, for the current model only.
     *
     * @param int $storeId
     * @param int[] $productIds
     * @param string $modelKey
     * @return array<int,string> product ID => text hash
     */
    public function getHashes(int $storeId, array $productIds, string $modelKey): array
    {
        if (!$productIds) {
            return [];
        }
        $connection = $this->connection();
        $pairs = $connection->fetchPairs(
            $connection->select()
                ->from($this->table(), ['product_id', 'text_hash'])
                ->where('store_id = ?', $storeId)
                ->where('model_key = ?', $modelKey)
                ->where('product_id IN (?)', array_map('intval', $productIds))
        );
        return array_map('strval', $pairs);
    }

    /**
     * Save a vector.
     *
     * @param int $productId
     * @param int $storeId
     * @param string $modelKey
     * @param string $hash
     * @param float[] $vector
     * @return void
     */
    public function save(int $productId, int $storeId, string $modelKey, string $hash, array $vector): void
    {
        $this->connection()->insertOnDuplicate(
            $this->table(),
            [
                'product_id' => $productId,
                'store_id' => $storeId,
                'model_key' => $modelKey,
                'text_hash' => $hash,
                'vector' => $this->vector->pack($vector),
            ],
            ['model_key', 'text_hash', 'vector']
        );
    }

    /**
     * Vectors of the current model for products of a store.
     *
     * @param int $storeId
     * @param int[] $productIds
     * @param string $modelKey
     * @return array<int,float[]>
     */
    public function getVectors(int $storeId, array $productIds, string $modelKey): array
    {
        if (!$productIds) {
            return [];
        }
        $connection = $this->connection();
        $rows = $connection->fetchPairs(
            $connection->select()
                ->from($this->table(), ['product_id', 'vector'])
                ->where('store_id = ?', $storeId)
                ->where('model_key = ?', $modelKey)
                ->where('product_id IN (?)', array_map('intval', $productIds))
        );
        $vectors = [];
        foreach ($rows as $productId => $binary) {
            $values = $this->vector->unpack((string) $binary);
            if ($values) {
                $vectors[(int) $productId] = $values;
            }
        }
        return $vectors;
    }

    /**
     * Number of vectors per store for the current model.
     *
     * @param string $modelKey
     * @return array<int,int> store ID => count
     */
    public function countByStore(string $modelKey): array
    {
        $connection = $this->connection();
        return array_map('intval', $connection->fetchPairs(
            $connection->select()
                ->from($this->table(), ['store_id', 'n' => new Expression('COUNT(*)')])
                ->where('model_key = ?', $modelKey)
                ->group('store_id')
        ));
    }

    /**
     * Vectors stored for another model (to re-embed after a settings change).
     *
     * @param string $modelKey
     * @return int
     */
    public function countOutdated(string $modelKey): int
    {
        $connection = $this->connection();
        return (int) $connection->fetchOne(
            $connection->select()
                ->from($this->table(), [new Expression('COUNT(*)')])
                ->where('model_key <> ?', $modelKey)
        );
    }

    /**
     * Connection.
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    /**
     * Table name.
     *
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
