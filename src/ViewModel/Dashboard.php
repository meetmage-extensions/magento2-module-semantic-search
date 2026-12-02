<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\ViewModel;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use MeetMage\SemanticSearch\Model\Compare;
use MeetMage\SemanticSearch\Model\Config;
use MeetMage\SemanticSearch\Model\EmbeddingStore;
use MeetMage\SemanticSearch\Model\IndexState;

/**
 * Data for the admin page.
 */
class Dashboard implements ArgumentInterface
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var IndexState
     */
    private IndexState $indexState;

    /**
     * @var EmbeddingStore
     */
    private EmbeddingStore $store;

    /**
     * @var StoreManagerInterface
     */
    private StoreManagerInterface $storeManager;

    /**
     * @var Compare
     */
    private Compare $compare;

    /**
     * @var RequestInterface
     */
    private RequestInterface $request;

    /**
     * @var UrlInterface
     */
    private UrlInterface $url;

    /**
     * @param Config $config
     * @param IndexState $indexState
     * @param EmbeddingStore $store
     * @param StoreManagerInterface $storeManager
     * @param Compare $compare
     * @param RequestInterface $request
     * @param UrlInterface $url Backend URL builder
     */
    public function __construct(
        Config $config,
        IndexState $indexState,
        EmbeddingStore $store,
        StoreManagerInterface $storeManager,
        Compare $compare,
        RequestInterface $request,
        UrlInterface $url
    ) {
        $this->config = $config;
        $this->indexState = $indexState;
        $this->store = $store;
        $this->storeManager = $storeManager;
        $this->compare = $compare;
        $this->request = $request;
        $this->url = $url;
    }

    /**
     * Settings summary.
     *
     * @return array{enabled:bool,active:bool,provider:string,model:string,dimensions:int}
     */
    public function getSettings(): array
    {
        return [
            'enabled' => $this->config->isEnabled(),
            'active' => $this->config->isActive(),
            'provider' => $this->config->getProvider(),
            'model' => $this->config->getModel(),
            'dimensions' => $this->config->getDimensions(),
        ];
    }

    /**
     * OpenSearch version and k-NN plugin.
     *
     * @return array{version:string,knn:bool,error:string}
     */
    public function getCluster(): array
    {
        return $this->indexState->getCluster();
    }

    /**
     * Per store view: index, vector field, documents with vectors, stored embeddings.
     *
     * @return array<int,array<string,mixed>>
     */
    public function getStores(): array
    {
        $stored = $this->store->countByStore($this->config->getModelKey());
        $rows = [];
        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int) $store->getId();
            $index = $this->indexState->getIndexName($storeId);
            $rows[] = [
                'id' => $storeId,
                'name' => (string) $store->getName(),
                'index' => $index,
                'mapped' => $this->indexState->hasVectorField($index, false),
                'counts' => $this->indexState->countVectors($index),
                'stored' => $stored[$storeId] ?? 0,
            ];
        }
        return $rows;
    }

    /**
     * Stored vectors from an older provider/model/size.
     *
     * @return int
     */
    public function getOutdatedCount(): int
    {
        return $this->store->countOutdated($this->config->getModelKey());
    }

    /**
     * Search term to compare.
     *
     * @return string
     */
    public function getTerm(): string
    {
        return trim((string) $this->request->getParam('q'));
    }

    /**
     * Store view to compare in.
     *
     * @return int
     */
    public function getCompareStoreId(): int
    {
        $storeId = (int) $this->request->getParam('store');
        if ($storeId > 0) {
            return $storeId;
        }
        $default = $this->storeManager->getDefaultStoreView();
        return $default ? (int) $default->getId() : 1;
    }

    /**
     * Comparison results, or null without a term. Errors are returned as a message.
     *
     * @return array<string,mixed>|null
     */
    public function getComparison(): ?array
    {
        $term = $this->getTerm();
        if ($term === '') {
            return null;
        }
        try {
            return $this->compare->run(mb_substr($term, 0, 200), $this->getCompareStoreId(), 10);
        } catch (\Throwable $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * Store views for the comparison form.
     *
     * @return array<int,string>
     */
    public function getStoreOptions(): array
    {
        $options = [];
        foreach ($this->storeManager->getStores() as $store) {
            $options[(int) $store->getId()] = (string) $store->getName();
        }
        return $options;
    }

    /**
     * URL of this page.
     *
     * @return string
     */
    public function getPageUrl(): string
    {
        return $this->url->getUrl('meetmage_semantic/dashboard/index');
    }

    /**
     * URL of the embed action.
     *
     * @return string
     */
    public function getEmbedUrl(): string
    {
        return $this->url->getUrl('meetmage_semantic/dashboard/embed');
    }

    /**
     * Settings page.
     *
     * @return string
     */
    public function getSettingsUrl(): string
    {
        return $this->url->getUrl('adminhtml/system_config/edit', ['section' => 'meetmage_semanticsearch']);
    }
}
