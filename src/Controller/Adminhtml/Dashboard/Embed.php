<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Controller\Adminhtml\Dashboard;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use MeetMage\SemanticSearch\Model\Embedder;

/**
 * "Embed changed products now" button (up to 500 products per click; cron and the CLI do the rest).
 */
class Embed extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MeetMage_SemanticSearch::dashboard';
    private const LIMIT = 500;

    /**
     * @var Embedder
     */
    private Embedder $embedder;

    /**
     * @param Context $context
     * @param Embedder $embedder
     */
    public function __construct(Context $context, Embedder $embedder)
    {
        parent::__construct($context);
        $this->embedder = $embedder;
    }

    /**
     * @inheritdoc
     */
    public function execute(): Redirect
    {
        $errors = [];
        $result = $this->embedder->run(false, self::LIMIT, true, function (string $line) use (&$errors): void {
            if (str_contains($line, 'failed')) {
                $errors[] = $line;
            }
        });
        $message = (string) __(
            '%1 product(s) embedded, %2 unchanged, %3 failed.',
            $result['embedded'],
            $result['unchanged'],
            $result['failed']
        );
        if ($result['failed'] > 0) {
            $this->messageManager->addErrorMessage($message . ' ' . implode(' ', array_slice($errors, 0, 2)));
        } else {
            $this->messageManager->addSuccessMessage($message);
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}
