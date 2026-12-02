<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Console\Command;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use MeetMage\SemanticSearch\Model\Compare;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento meetmage:semantic:compare "warm jacket for rain" [--store=1]
 */
class CompareCommand extends Command
{
    /**
     * @var Compare
     */
    private Compare $compare;

    /**
     * @var State
     */
    private State $state;

    /**
     * @param Compare $compare
     * @param State $state
     * @param string|null $name
     */
    public function __construct(Compare $compare, State $state, ?string $name = null)
    {
        $this->compare = $compare;
        $this->state = $state;
        parent::__construct($name);
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('meetmage:semantic:compare')
            ->setDescription('Compare storefront search results: keyword only vs with AI')
            ->addArgument('term', InputArgument::REQUIRED, 'Search term')
            ->addOption('store', null, InputOption::VALUE_REQUIRED, 'Store view ID', '1')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Results per column', '10');
        parent::configure();
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->state->setAreaCode(Area::AREA_FRONTEND);
        } catch (LocalizedException $e) {
            unset($e);
        }
        $result = $this->compare->run(
            (string) $input->getArgument('term'),
            (int) $input->getOption('store'),
            max(1, min(50, (int) $input->getOption('limit')))
        );
        $rows = [];
        $count = max(count($result['keyword']), count($result['semantic']));
        for ($i = 0; $i < $count; $i++) {
            $k = $result['keyword'][$i] ?? null;
            $s = $result['semantic'][$i] ?? null;
            $rows[] = [
                $i + 1,
                $k ? $k['name'] . ' (' . $k['score'] . ')' : '',
                $s ? $s['name'] . ' (' . $s['score'] . ')' : '',
            ];
        }
        (new Table($output))->setHeaders(['#', 'Keyword only', 'With AI'])->setRows($rows)->render();
        $output->writeln(sprintf(
            'Best AI match score: %.4f (minimum similarity %.2f: AI is %s for this search)',
            $result['top'],
            $result['threshold'],
            $result['top'] > 0 && $result['top'] >= $result['threshold'] ? 'used' : 'not used'
        ));
        if ($count === 0) {
            $output->writeln('<comment>No results either way.</comment>');
        }
        return Command::SUCCESS;
    }
}
