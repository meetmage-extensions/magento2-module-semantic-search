<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use MeetMage\SemanticSearch\Model\Config;
use MeetMage\SemanticSearch\Model\Embedder;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento meetmage:semantic:embed [--all] [--limit=N] [--no-reindex]
 */
class EmbedCommand extends Command
{
    /**
     * @var Embedder
     */
    private Embedder $embedder;

    /**
     * @var Config
     */
    private Config $config;

    /**
     * @var State
     */
    private State $state;

    /**
     * @param Embedder $embedder
     * @param Config $config
     * @param State $state
     * @param string|null $name
     */
    public function __construct(Embedder $embedder, Config $config, State $state, ?string $name = null)
    {
        $this->embedder = $embedder;
        $this->config = $config;
        $this->state = $state;
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('meetmage:semantic:embed')
            ->setDescription('Create AI embeddings for new and changed products and update the search index')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Check every product (unchanged ones cost nothing)')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Embed at most this many products', '0')
            ->addOption('no-reindex', null, InputOption::VALUE_NONE, 'Do not update the search index afterwards');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_CRONTAB);
        } catch (LocalizedException $e) {
            unset($e);
        }
        if (!$this->config->isEnabled()) {
            $output->writeln('<comment>AI Semantic Search is disabled in the settings; embedding anyway.</comment>');
        }
        $output->writeln(sprintf('Model: <info>%s</info>', $this->config->getModelKey()));
        $result = $this->embedder->run(
            (bool) $input->getOption('all'),
            max(0, (int) $input->getOption('limit')),
            !$input->getOption('no-reindex'),
            function (string $line) use ($output): void {
                $output->writeln('  ' . $line);
            }
        );
        $output->writeln(sprintf(
            '<info>%d embedded, %d unchanged, %d failed.</info>',
            $result['embedded'],
            $result['unchanged'],
            $result['failed']
        ));
        return $result['failed'] > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}
