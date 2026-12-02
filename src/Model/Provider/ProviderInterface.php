<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model\Provider;

use Magento\Framework\Exception\LocalizedException;

/**
 * Turns texts into embedding vectors.
 */
interface ProviderInterface
{
    public const PURPOSE_DOCUMENT = 'document';
    public const PURPOSE_QUERY = 'query';

    /**
     * Embed texts, keeping their order.
     *
     * @param string[] $texts
     * @param string $purpose PURPOSE_DOCUMENT for products, PURPOSE_QUERY for search terms
     * @return array<int,float[]>
     * @throws LocalizedException
     */
    public function embed(array $texts, string $purpose): array;
}
