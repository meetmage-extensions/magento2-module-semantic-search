<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Cron;

use MeetMage\SemanticSearch\Model\Config;
use MeetMage\SemanticSearch\Model\Embedder;

/**
 * Every 15 minutes: embed new and changed products (up to 1,000 per run) and update the index.
 */
class EmbedChanged
{
    private const LIMIT = 1000;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var Embedder
     */
    private Embedder $embedder;

    /**
     * @param Config $config
     * @param Embedder $embedder
     */
    public function __construct(Config $config, Embedder $embedder)
    {
        $this->config = $config;
        $this->embedder = $embedder;
    }

    /**
     * Run.
     *
     * @return void
     */
    public function execute(): void
    {
        if ($this->config->isActive()) {
            $this->embedder->run(false, self::LIMIT);
        }
    }
}
