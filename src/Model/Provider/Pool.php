<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Provider;

use Magento\Framework\Exception\LocalizedException;
use MeetMage\SemanticSearch\Model\Config;

/**
 * The configured provider, with a dimension check on every response.
 */
class Pool
{
    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var array<string,ProviderInterface>
     */
    private array $providers;

    /**
     * @param Config $config
     * @param OpenAi $openAi
     * @param Gemini $gemini
     * @param Ollama $ollama
     */
    public function __construct(Config $config, OpenAi $openAi, Gemini $gemini, Ollama $ollama)
    {
        $this->config = $config;
        $this->providers = [
            Config::PROVIDER_OPENAI => $openAi,
            Config::PROVIDER_GEMINI => $gemini,
            Config::PROVIDER_OLLAMA => $ollama,
        ];
    }

    /**
     * Embed with the configured provider.
     *
     * @param string[] $texts
     * @param string $purpose
     * @return array<int,float[]>
     * @throws LocalizedException
     */
    public function embed(array $texts, string $purpose): array
    {
        if (!$texts) {
            return [];
        }
        $vectors = $this->providers[$this->config->getProvider()]->embed($texts, $purpose);
        $expected = $this->config->getDimensions();
        foreach ($vectors as $vector) {
            if (count($vector) !== $expected) {
                throw new LocalizedException(__(
                    'The model returns %1-dimension vectors, but Vector Dimensions is set to %2. '
                    . 'Change the setting to %1, then embed all products and reindex.',
                    count($vector),
                    $expected
                ));
            }
        }
        return $vectors;
    }
}
