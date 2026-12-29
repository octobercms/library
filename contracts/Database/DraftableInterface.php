<?php namespace October\Contracts\Database;

/**
 * DraftableInterface
 *
 * @package october\contracts
 * @author Alexey Bobkov, Samuel Georges
 */
interface DraftableInterface
{
    /**
     * isDraftStatus
     * @return bool
     */
    public function isDraftStatus(): bool;

    /**
     * getDraftModeColumnName
     * @return string
     */
    public function getDraftModeColumnName(): string;
}
