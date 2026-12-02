<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Provider;

use Magento\Framework\Exception\LocalizedException;
use MeetMage\SemanticSearch\Model\Config;

/**
 * OpenAI embeddings API (text-embedding-3 models support a custom size).
 */
class OpenAi implements ProviderInterface
{
    private const URL = 'https://api.openai.com/v1/embeddings';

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
            throw new LocalizedException(__('Add your OpenAI API key in the AI Semantic Search settings.'));
        }
        $body = ['model' => $this->config->getModel(), 'input' => array_values($texts)];
        if (str_starts_with($this->config->getModel(), 'text-embedding-3')) {
            $body['dimensions'] = $this->config->getDimensions();
        }
        $data = $this->http->post(
            self::URL,
            $body,
            ['Authorization' => 'Bearer ' . $key],
            $this->config->getTimeoutFor($purpose),
            'OpenAI'
        );
        $vectors = [];
        foreach ((array) ($data['data'] ?? []) as $row) {
            $position = (int) ($row['index'] ?? count($vectors));
            $vectors[$position] = array_map('floatval', (array) ($row['embedding'] ?? []));
        }
        ksort($vectors);
        if (count($vectors) !== count($texts)) {
            throw new LocalizedException(
                __('OpenAI returned %1 vectors for %2 texts.', count($vectors), count($texts))
            );
        }
        return array_values($vectors);
    }
}
