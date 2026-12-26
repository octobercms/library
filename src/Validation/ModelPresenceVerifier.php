<?php namespace October\Rain\Validation;

use Illuminate\Validation\DatabasePresenceVerifierInterface;

/**
 * ModelPresenceVerifier adds conditions when the unique and exists rules count the rows
 * of a model table, such as leaving out its drafts and versions. Other tables are counted
 * as they are.
 *
 * @package october\validation
 * @author Alexey Bobkov, Samuel Georges
 */
class ModelPresenceVerifier implements DatabasePresenceVerifierInterface
{
    /**
     * @var DatabasePresenceVerifierInterface verifier that counts the rows
     */
    protected $verifier;

    /**
     * @var string table of the model
     */
    protected $table;

    /**
     * @var array conditions for the table of the model, keyed by column
     */
    protected $conditions;

    /**
     * __construct
     */
    public function __construct(DatabasePresenceVerifierInterface $verifier, string $table, array $conditions)
    {
        $this->verifier = $verifier;
        $this->table = $table;
        $this->conditions = $conditions;
    }

    /**
     * getCount counts the number of objects in a collection having the given value.
     */
    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
    {
        return $this->verifier->getCount(
            $collection,
            $column,
            $value,
            $excludeId,
            $idColumn,
            $this->addTableConditions($collection, $extra)
        );
    }

    /**
     * getMultiCount counts the number of objects in a collection with the given values.
     */
    public function getMultiCount($collection, $column, array $values, array $extra = [])
    {
        return $this->verifier->getMultiCount(
            $collection,
            $column,
            $values,
            $this->addTableConditions($collection, $extra)
        );
    }

    /**
     * setConnection sets the connection to be used.
     */
    public function setConnection($connection)
    {
        $this->verifier->setConnection($connection);
    }

    /**
     * addTableConditions adds the conditions to a count on the table of the model, keeping the
     * rule's own condition for a column.
     */
    protected function addTableConditions($collection, array $extra): array
    {
        if ($collection !== $this->table) {
            return $extra;
        }

        return $extra + $this->conditions;
    }
}
