<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Provider;

use Magento\Framework\Exception\LocalizedException;
use MeetMage\SemanticSearch\Model\Config;

/**
 * Ollama (/api/embed) running on your own server: free, and no text leaves your infrastructure.
 */
class Ollama implements ProviderInterface
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var HttpJson
     */
    private HttpJson $http;

    /**
     * @param Config $config
     * @param HttpJson $http
     */
    public function __construct(Config $config, HttpJson $http)
    {
        $this->config = $config;
        $this->http = $http;
    }

    /**
     * @inheritdoc
     */
    public function embed(array $texts, string $purpose): array
    {
        $model = $this->config->getModel();
        $prefix = '';
        // nomic-embed-text is trained with task prefixes and works noticeably better with them
        if (str_starts_with($model, 'nomic-embed')) {
            $prefix = $purpose === self::PURPOSE_QUERY ? 'search_query: ' : 'search_document: ';
        }
        $data = $this->http->post(
            $this->config->getOllamaUrl() . '/api/embed',
            ['model' => $model, 'input' => array_map(fn ($t) => $prefix . $t, array_values($texts))],
            [],
            $this->config->getTimeoutFor($purpose),
            'Ollama'
        );
        $vectors = array_map(
            fn ($row) => array_map('floatval', (array) $row),
            (array) ($data['embeddings'] ?? [])
        );
        if (count($vectors) !== count($texts)) {
            throw new LocalizedException(
                __('Ollama returned %1 vectors for %2 texts.', count($vectors), count($texts))
            );
        }
        return array_values($vectors);
    }
}
