<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use MeetMage\SemanticSearch\Model\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @param array<string,mixed> $values
     * @param bool $enabled
     */
    private function config(array $values, bool $enabled = true): Config
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(fn (string $path) => $values[$path] ?? null);
        $scopeConfig->method('isSetFlag')->willReturn($enabled);
        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('decrypt')->willReturnCallback(fn (string $v) => 'decrypted-' . $v);
        return new Config($scopeConfig, $encryptor);
    }

    public function testDefaultModelPerProviderAndModelKey(): void
    {
        $config = $this->config([Config::XML_PATH_PROVIDER => 'openai', Config::XML_PATH_DIMENSIONS => '512']);
        $this->assertSame('text-embedding-3-small', $config->getModel());
        $this->assertSame('openai|text-embedding-3-small|512', $config->getModelKey());

        $this->assertSame('nomic-embed-text', $this->config([Config::XML_PATH_PROVIDER => 'unknown'])->getModel());
    }

    public function testActiveOnlyWithOpenSearch(): void
    {
        $this->assertTrue($this->config(['catalog/search/engine' => 'opensearch'])->isActive());
        $this->assertFalse($this->config(['catalog/search/engine' => 'elasticsearch8'])->isActive());
        $this->assertFalse($this->config(['catalog/search/engine' => 'opensearch'], false)->isActive());
    }

    public function testAttributesAreValidatedAndApiKeyDecrypted(): void
    {
        $config = $this->config([
            Config::XML_PATH_ATTRIBUTES => 'color, material,DROP TABLE,color,size_1',
            Config::XML_PATH_API_KEY => 'abc',
        ]);
        $this->assertSame(['color', 'material', 'size_1'], $config->getAttributes());
        $this->assertSame('decrypted-abc', $config->getApiKey());
        $this->assertSame('', $this->config([])->getApiKey());
    }

    public function testLimitsAreClamped(): void
    {
        $config = $this->config([
            Config::XML_PATH_K => '9999',
            Config::XML_PATH_MIN_SIMILARITY => '3',
            Config::XML_PATH_DIMENSIONS => '10',
            Config::XML_PATH_OLLAMA_URL => 'http://ollama:11434/ ',
        ]);
        $this->assertSame(500, $config->getK());
        $this->assertSame(1.0, $config->getMinSimilarity());
        $this->assertSame(768, $config->getDimensions());
        $this->assertSame('http://ollama:11434', $config->getOllamaUrl());
    }
}
