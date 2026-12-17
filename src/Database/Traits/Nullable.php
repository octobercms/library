<?php namespace October\Rain\Database\Traits;

use Exception;

/**
 * Nullable will set empty attributes to values equivalent to NULL in the database.
 *
 * @package october\database
 * @author Alexey Bobkov, Samuel Georges
 */
trait Nullable
{
    /**
     * @var array nullable attribute names which should be set to null when empty.
     *
     * protected $nullable = [];
     */

    /**
     * initializeNullable trait for a model
     */
    public function initializeNullable()
    {
        if (!is_array($this->nullable)) {
            throw new Exception(sprintf(
                'The $nullable property in %s must be an array to use the Nullable trait.',
                static::class
            ));
        }

        $this->bindEvent('model.beforeSaveDone', [$this, 'nullableBeforeSave']);
    }

    /**
     * addNullable attribute to the nullable attributes list
     */
    public function addNullable($attributes = null)
    {
        $attributes = is_array($attributes) ? $attributes : func_get_args();

        $this->nullable = array_merge($this->nullable, $attributes);
    }

    /**
     * checkNullableValue checks if the supplied value is empty, excluding zero.
     */
    public function checkNullableValue($value): bool
    {
        if ($value === 0 || $value === '0' || $value === 0.0 || $value === false) {
            return false;
        }

        return empty($value);
    }

    /**
     * isNullableEmptyString checks for an empty string that is hidden by its cast. For example,
     * a numeric cast reads it as zero and a date cast reads it as the current time.
     */
    protected function isNullableEmptyString($field): bool
    {
        return ($this->attributes[$field] ?? null) === ''
            && ($this->hasCast($field) || $this->isDateAttribute($field))
            && !$this->isClassCastable($field);
    }

    /**
     * originalIsEquivalent compares a hidden empty string as null, since that is how it is saved.
     * Comparing the cast values would miss a change from zero to empty.
     */
    public function originalIsEquivalent($key)
    {
        if (
            in_array($key, $this->nullable) &&
            array_key_exists($key, $this->original) &&
            $this->isNullableEmptyString($key)
        ) {
            return in_array($this->original[$key], [null, ''], true);
        }

        return parent::originalIsEquivalent($key);
    }

    /**
     * nullableBeforeSave will nullify empty fields at time of saving.
     */
    public function nullableBeforeSave()
    {
        foreach ($this->nullable as $field) {
            if ($this->isNullableEmptyString($field) || $this->checkNullableValue($this->{$field})) {
                if ($this->exists) {
                    $this->attributes[$field] = null;
                }
                else {
                    unset($this->attributes[$field]);
                }
            }
        }
    }
}
