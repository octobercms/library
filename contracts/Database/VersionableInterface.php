<?php namespace October\Contracts\Database;

/**
 * VersionableInterface
 *
 * @package october\contracts
 * @author Alexey Bobkov, Samuel Georges
 */
interface VersionableInterface
{
    /**
     * isVersionStatus
     * @return bool
     */
    public function isVersionStatus(): bool;

    /**
     * getIsVersionColumn
     * @return string
     */
    public function getIsVersionColumn(): string;
}
