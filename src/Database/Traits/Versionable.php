<?php namespace October\Rain\Database\Traits;

use October\Rain\Database\Scopes\VersionableScope;
use Exception;

/**
 * Versionable trait keeps snapshots of a record in the same table. A version is a copy of
 * the versionable attributes that points to its primary record, and can be restored to it.
 *
 * Model table must have is_version, primary_id and primary_attrs table columns.
 * In the model class definition:
 *
 *   use \October\Rain\Database\Traits\Versionable;
 *
 *   protected $versionable = ['title', 'content'];
 *
 *   $table->versionable();
 *
 * Query builder methods:
 *
 *   $query->withVersions(); // Includes the versions.
 *   $query->withOnlyVersions(); // Finds only the versions.
 *
 * Versions hold the versionable attributes and leave out the relations. Deleting a
 * record without the trash deletes its versions too.
 *
 * @property int $primary_id
 * @property array $primary_attrs
 * @property \October\Rain\Database\Model|null $primaryRecord
 * @property \October\Rain\Database\Collection|null $versions
 * @method \October\Rain\Database\Relations\HasMany versions()
 * @method \October\Rain\Database\Relations\BelongsTo primaryRecord()
 *
 * @package october\database
 * @author Alexey Bobkov, Samuel Georges
 */
trait Versionable
{
    /**
     * @var array versionable list of attributes to store in a version and restore from it.
     *
     * protected $versionable = [];
     */

    /**
     * bootVersionable trait for a model.
     */
    public static function bootVersionable()
    {
        static::addGlobalScope(new VersionableScope);
    }

    /**
     * initializeVersionable trait for a model.
     */
    public function initializeVersionable()
    {
        if (!$this->isJsonable('primary_attrs')) {
            $this->addJsonable('primary_attrs');
        }

        // Draftable defines the same relation, able to find a primary record that is a draft
        $this->belongsTo['primaryRecord'] ??= [
            static::class,
            'key' => 'primary_id',
            'replicate' => false
        ];

        $this->hasMany['versions'] = [
            static::class,
            'key' => 'primary_id',
            'scope' => 'withOnlyVersions',
            'replicate' => false,
            'delete' => true
        ];
    }

    /**
     * getVersionRecords returns the versions of the primary record, from the primary record or one of its versions.
     */
    public function getVersionRecords()
    {
        if ($this->primary_id) {
            return $this->primaryRecord->versions;
        }

        return $this->versions;
    }

    /**
     * countVersions will return the number of available versions.
     */
    public function countVersions(): int
    {
        return $this->versions()->count();
    }

    /**
     * saveVersionSnapshot saves the versionable attributes of this record as its version, with
     * attributes such as name and notes.
     */
    public function saveVersionSnapshot(array $attrs = [])
    {
        $model = $this->newInstance();

        foreach ($this->getVersionableTransferAttributes() as $attr) {
            $model->$attr = $this->$attr;
        }

        $model->{$this->getIsVersionColumn()} = true;

        $model->primary_id = $this->getKey();

        $model->primary_attrs = $attrs;

        $model->save(['force' => true]);

        return $model;
    }

    /**
     * restoreVersionSnapshot copies this version to its primary record, or the given model, after saving
     * the current state of that record as another version.
     */
    public function restoreVersionSnapshot($toModel = null)
    {
        $toModel = $toModel ?: $this->primaryRecord;
        if (!$toModel) {
            throw new Exception(sprintf('Unable to find the primary record of version "%s".', $this->getKey()));
        }

        $toModel->saveVersionSnapshot();

        foreach ($this->getVersionableTransferAttributes() as $attr) {
            $toModel->$attr = $this->$attr;
        }

        $toModel->save(['force' => true]);

        return $toModel;
    }

    /**
     * isVersionStatus returns true if the record is a version.
     */
    public function isVersionStatus(): bool
    {
        return (bool) $this->{$this->getIsVersionColumn()};
    }

    /**
     * getVersionableTransferAttributes returns the attributes stored in a version and restored from it.
     */
    protected function getVersionableTransferAttributes()
    {
        if (!property_exists($this, 'versionable') || !is_array($this->versionable)) {
            throw new Exception(sprintf(
                'The $versionable property in %s must be an array to use the Versionable trait.',
                static::class
            ));
        }

        return $this->versionable;
    }

    /**
     * getIsVersionColumn gets the name of the "is_version" column.
     */
    public function getIsVersionColumn(): string
    {
        return 'is_version';
    }

    /**
     * getQualifiedIsVersionColumn gets the fully qualified "is_version" column.
     */
    public function getQualifiedIsVersionColumn(): string
    {
        return $this->getTable().'.'.$this->getIsVersionColumn();
    }
}
