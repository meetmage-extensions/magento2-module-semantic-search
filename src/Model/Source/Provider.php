<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use MeetMage\SemanticSearch\Model\Config;

/**
 * Embedding providers.
 */
class Provider implements OptionSourceInterface
{
    /**
     * Options for the settings dropdown.
     *
     * @return array<int,array<string,mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::PROVIDER_OLLAMA, 'label' => __('Ollama (self-hosted, free)')],
            ['value' => Config::PROVIDER_OPENAI, 'label' => __('OpenAI')],
            ['value' => Config::PROVIDER_GEMINI, 'label' => __('Google Gemini')],
        ];
    }
}
