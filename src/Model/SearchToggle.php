<?php
declare(strict_types=1);

namespace MeetMage\SemanticSearch\Model;

/**
 * Lets the comparison tools run a keyword-only search in the same request.
 */
class SearchToggle
{
    /**
     * @var bool
     */
    private bool $disabled = false;

    /**
     * Turn the semantic clause on or off for searches in this request.
     *
     * @param bool $disabled
     * @return void
     */
    public function setDisabled(bool $disabled): void
    {
        $this->disabled = $disabled;
    }

    /**
     * Whether the semantic clause is off.
     *
     * @return bool
     */
    public function isDisabled(): bool
    {
        return $this->disabled;
    }
}
