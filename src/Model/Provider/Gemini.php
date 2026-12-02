<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Provider;

use Magento\Framework\Exception\LocalizedException;
use MeetMage\SemanticSearch\Model\Config;

/**
 * Google Gemini embeddings API (batchEmbedContents), with retrieval task types.
 */
class Gemini implements ProviderInterface
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/%s:batchEmbedContents';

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
        $key = $this->config->getApiKey();
        if ($key === '') {
            throw new LocalizedException(__('Add your Gemini API key in the AI Semantic Search settings.'));
        }
        $model = preg_replace('#^models/#', '', $this->config->getModel()) ?? '';
        $requests = [];
        foreach (array_values($texts) as $text) {
            $requests[] = [
                'model' => 'models/' . $model,
                'content' => ['parts' => [['text' => $text]]],
                'taskType' => $purpose === self::PURPOSE_QUERY ? 'RETRIEVAL_QUERY' : 'RETRIEVAL_DOCUMENT',
                'outputDimensionality' => $this->config->getDimensions(),
            ];
        }
        $data = $this->http->post(
            sprintf(self::URL, rawurlencode($model)),
            ['requests' => $requests],
            ['x-goog-api-key' => $key],
            $this->config->getTimeoutFor($purpose),
            'Gemini'
        );
        $vectors = [];
        foreach ((array) ($data['embeddings'] ?? []) as $row) {
            $vectors[] = array_map('floatval', (array) ($row['values'] ?? []));
        }
        if (count($vectors) !== count($texts)) {
            throw new LocalizedException(
                __('Gemini returned %1 vectors for %2 texts.', count($vectors), count($texts))
            );
        }
        return $vectors;
    }
}
