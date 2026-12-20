<?php namespace October\Rain\Database\Schema;

use Illuminate\Database\Schema\Blueprint as BaseBlueprint;

/**
 * Blueprint proxy class
 *
 * @package october\database
 * @author Alexey Bobkov, Samuel Georges
 */
class Blueprint extends BaseBlueprint
{
    /**
     * multisite adds columns used by the Multisite trait
     *
     * @param  string  $column
     * @param  string|null  $indexName names the composite index, the root index uses it with a `_root` suffix
     * @return void
     */
    public function multisite($column = 'site_id', $indexName = null)
    {
        $this->unsignedBigInteger($column)->nullable();

        $this->unsignedBigInteger('site_root_id')->nullable();

        $this->index([$column, 'site_root_id'], $indexName);

        $this->index('site_root_id', $indexName ? "{$indexName}_root" : null);
    }

    /**
     * draftable adds columns used by the Draftable trait
     *
     * @return void
     */
    public function draftable()
    {
        $this->integer('draft_mode')->default(1);

        $this->primaryRecordColumns();
    }

    /**
     * versionable adds columns used by the Versionable trait
     *
     * @return void
     */
    public function versionable()
    {
        $this->boolean('is_version')->default(false);

        $this->primaryRecordColumns();
    }

    /**
     * primaryRecordColumns adds the columns that drafts and versions share, once per blueprint
     */
    protected function primaryRecordColumns()
    {
        foreach ($this->getAddedColumns() as $column) {
            if ($column->name === 'primary_id') {
                return;
            }
        }

        $this->unsignedBigInteger('primary_id')->nullable()->index();

        $this->mediumText('primary_attrs')->nullable();
    }
}
