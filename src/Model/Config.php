<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Typed access to Stores > Configuration > MeetMage > AI Semantic Search (global settings:
 * the vector field belongs to the search index, which is shared by every store view).
 */
class Config
{
    public const XML_PATH_ENABLED = 'meetmage_semanticsearch/general/enabled';
    public const XML_PATH_PROVIDER = 'meetmage_semanticsearch/provider/provider';
    public const XML_PATH_API_KEY = 'meetmage_semanticsearch/provider/api_key';
    public const XML_PATH_MODEL = 'meetmage_semanticsearch/provider/model';
    public const XML_PATH_DIMENSIONS = 'meetmage_semanticsearch/provider/dimensions';
    public const XML_PATH_OLLAMA_URL = 'meetmage_semanticsearch/provider/ollama_url';
    public const XML_PATH_TIMEOUT = 'meetmage_semanticsearch/provider/timeout';
    public const XML_PATH_ATTRIBUTES = 'meetmage_semanticsearch/indexing/attributes';
    public const XML_PATH_MAX_LENGTH = 'meetmage_semanticsearch/indexing/max_length';
    public const XML_PATH_BATCH_SIZE = 'meetmage_semanticsearch/indexing/batch_size';
    public const XML_PATH_BOOST = 'meetmage_semanticsearch/ranking/weight';
    public const XML_PATH_K = 'meetmage_semanticsearch/ranking/candidates';
    public const XML_PATH_WINDOW = 'meetmage_semanticsearch/ranking/window';
    public const XML_PATH_MIN_SIMILARITY = 'meetmage_semanticsearch/ranking/min_similarity';

    public const PROVIDER_OPENAI = 'openai';
    public const PROVIDER_GEMINI = 'gemini';
    public const PROVIDER_OLLAMA = 'ollama';

    /** Name of the vector field in the product search index */
    public const VECTOR_FIELD = 'mm_semantic_vector';

    private const DEFAULT_MODELS = [
        self::PROVIDER_OPENAI => 'text-embedding-3-small',
        self::PROVIDER_GEMINI => 'gemini-embedding-001',
        self::PROVIDER_OLLAMA => 'nomic-embed-text',
    ];

    /**
     * @var ScopeConfigInterface
     */
    private ScopeConfigInterface $scopeConfig;

    /**
     * @var EncryptorInterface
     */
    private EncryptorInterface $encryptor;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param EncryptorInterface $encryptor
     */
    public function __construct(ScopeConfigInterface $scopeConfig, EncryptorInterface $encryptor)
    {
        $this->scopeConfig = $scopeConfig;
        $this->encryptor = $encryptor;
    }

    /**
     * Whether semantic search is on.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENABLED);
    }

    /**
     * Whether semantic search is on and the store searches with OpenSearch (k-NN needs it).
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->isEnabled() && $this->scopeConfig->getValue('catalog/search/engine') === 'opensearch';
    }

    /**
     * Provider code: openai, gemini or ollama.
     *
     * @return string
     */
    public function getProvider(): string
    {
        $provider = (string) $this->scopeConfig->getValue(self::XML_PATH_PROVIDER);
        return isset(self::DEFAULT_MODELS[$provider]) ? $provider : self::PROVIDER_OLLAMA;
    }

    /**
     * Decrypted API key ('' when none).
     *
     * @return string
     */
    public function getApiKey(): string
    {
        $value = (string) $this->scopeConfig->getValue(self::XML_PATH_API_KEY);
        return $value === '' ? '' : trim($this->encryptor->decrypt($value));
    }

    /**
     * Model name, or the provider's default.
     *
     * @return string
     */
    public function getModel(): string
    {
        $model = trim((string) $this->scopeConfig->getValue(self::XML_PATH_MODEL));
        return $model !== '' ? $model : self::DEFAULT_MODELS[$this->getProvider()];
    }

    /**
     * Vector size.
     *
     * @return int
     */
    public function getDimensions(): int
    {
        $dimensions = (int) $this->scopeConfig->getValue(self::XML_PATH_DIMENSIONS);
        return $dimensions >= 64 ? min($dimensions, 4096) : 768;
    }

    /**
     * Base URL of the Ollama server, without a trailing slash.
     *
     * @return string
     */
    public function getOllamaUrl(): string
    {
        $url = rtrim(trim((string) $this->scopeConfig->getValue(self::XML_PATH_OLLAMA_URL)), '/');
        return $url !== '' ? $url : 'http://localhost:11434';
    }

    /**
     * HTTP timeout for provider calls.
     *
     * @return int
     */
    public function getTimeout(): int
    {
        $timeout = (int) $this->scopeConfig->getValue(self::XML_PATH_TIMEOUT);
        return $timeout > 0 ? min($timeout, 120) : 20;
    }

    /**
     * Timeout for a provider call, short while a shopper waits for search results.
     *
     * @param string $purpose ProviderInterface::PURPOSE_QUERY or PURPOSE_DOCUMENT
     * @return int
     */
    public function getTimeoutFor(string $purpose): int
    {
        return $purpose === 'query' ? min(3, $this->getTimeout()) : $this->getTimeout();
    }

    /**
     * Identifies the vector space: vectors from different keys can't be compared.
     *
     * @return string
     */
    public function getModelKey(): string
    {
        return $this->getProvider() . '|' . $this->getModel() . '|' . $this->getDimensions();
    }

    /**
     * Extra attribute codes for the product text.
     *
     * @return string[]
     */
    public function getAttributes(): array
    {
        $codes = array_map('trim', explode(',', (string) $this->scopeConfig->getValue(self::XML_PATH_ATTRIBUTES)));
        return array_values(array_unique(array_filter(
            $codes,
            fn (string $code) => (bool) preg_match('/^[a-z][a-z0-9_]{0,59}$/', $code)
        )));
    }

    /**
     * Maximum characters of product text sent to the provider.
     *
     * @return int
     */
    public function getMaxLength(): int
    {
        $length = (int) $this->scopeConfig->getValue(self::XML_PATH_MAX_LENGTH);
        return $length >= 200 ? min($length, 8000) : 2000;
    }

    /**
     * Products per provider request.
     *
     * @return int
     */
    public function getBatchSize(): int
    {
        $size = (int) $this->scopeConfig->getValue(self::XML_PATH_BATCH_SIZE);
        return $size > 0 ? min($size, 100) : 32;
    }

    /**
     * Points the best meaning-based match adds to a product's search score.
     *
     * @return float
     */
    public function getBoost(): float
    {
        return max(0.0, (float) $this->scopeConfig->getValue(self::XML_PATH_BOOST));
    }

    /**
     * How far below the best match (in k-NN score) a product still gets semantic points.
     *
     * @return float
     */
    public function getWindow(): float
    {
        $window = (float) $this->scopeConfig->getValue(self::XML_PATH_WINDOW);
        return $window > 0 ? min($window, 0.5) : 0.06;
    }

    /**
     * Nearest products added per search.
     *
     * @return int
     */
    public function getK(): int
    {
        $k = (int) $this->scopeConfig->getValue(self::XML_PATH_K);
        return $k > 0 ? min($k, 500) : 50;
    }

    /**
     * Below this best-match k-NN score (0 to 1), a search gets no AI help at all (0 = always on).
     *
     * Empty means automatic: 0.80 for nomic-embed-text, measured on a test catalog (real searches
     * scored 0.82-0.87 at best, unrelated or nonsense ones 0.72-0.79), and off for other models,
     * whose score ranges differ. The comparison page shows the best score of any search.
     *
     * @return float
     */
    public function getMinSimilarity(): float
    {
        $value = trim((string) $this->scopeConfig->getValue(self::XML_PATH_MIN_SIMILARITY));
        if ($value === '') {
            return str_starts_with($this->getModel(), 'nomic-embed') ? 0.80 : 0.0;
        }
        return min(1.0, max(0.0, (float) $value));
    }
}
