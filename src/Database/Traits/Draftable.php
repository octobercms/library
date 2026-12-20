<?php namespace October\Rain\Database\Traits;

use October\Rain\Database\Scopes\DraftableScope;

/**
 * Draftable trait keeps drafts of a record in the same table. A draft is a copy that
 * points to its primary record, and a new record can start out as a first draft.
 *
 * Model table must have draft_mode, primary_id and primary_attrs table columns.
 * In the model class definition:
 *
 *   use \October\Rain\Database\Traits\Draftable;
 *
 *   $table->draftable();
 *
 * The draft modes are constants of DraftableScope:
 *
 *   MODE_PUBLISHED // The live record, the only mode found by default.
 *   MODE_DRAFT // A draft of a published record.
 *   MODE_NEW_SAVED // A committed first draft of a new record.
 *   MODE_NEW_UNSAVED // A temporary first draft of a new record.
 *
 * Query builder methods:
 *
 *   $query->withDrafts(); // Includes the records in every mode.
 *   $query->withOnlyDrafts(); // Finds only the drafts of published records.
 *   $query->withSavedDrafts(); // Includes the committed first drafts.
 *
 * The unique validation rules are skipped while a record is a draft, and deleting
 * a record without the trash deletes its drafts too.
 *
 * @property int $primary_id
 * @property array $primary_attrs
 * @property \October\Rain\Database\Model|null $primaryRecord
 * @property \October\Rain\Database\Collection|null $drafts
 * @method \October\Rain\Database\Relations\HasMany drafts()
 * @method \October\Rain\Database\Relations\BelongsTo primaryRecord()
 *
 * @package october\database
 * @author Alexey Bobkov, Samuel Georges
 */
trait Draftable
{
    /**
     * @var array|null draftableRules holds the validation rules while a draft is validated without its unique rules
     */
    protected $draftableRules;

    /**
     * bootDraftable trait for a model.
     */
    public static function bootDraftable()
    {
        static::addGlobalScope(new DraftableScope);
    }

    /**
     * initializeDraftable trait for a model.
     */
    public function initializeDraftable()
    {
        // Align the in-memory default with the schema default
        $this->attributes[$this->getDraftModeColumnName()] ??= DraftableScope::MODE_PUBLISHED;

        if (!$this->isJsonable('primary_attrs')) {
            $this->addJsonable('primary_attrs');
        }

        $this->belongsTo['primaryRecord'] = [
            static::class,
            'key' => 'primary_id',
            'scope' => 'withDrafts',
            'replicate' => false
        ];

        $this->hasMany['drafts'] = [
            static::class,
            'key' => 'primary_id',
            'scope' => 'withDrafts',
            'replicate' => false,
            'delete' => true
        ];

        $this->bindEvent('model.beforeValidate', function () {
            if ($this->isDraftStatus()) {
                $this->removeDraftableUniqueRules();
            }
        });

        $this->bindEvent('model.afterValidate', function () {
            $this->restoreDraftableUniqueRules();
        });
    }

    /**
     * getDraftRecords returns the drafts of the primary record, from the primary record or one of its drafts.
     */
    public function getDraftRecords()
    {
        if ($this->primary_id) {
            return $this->primaryRecord->drafts;
        }

        return $this->drafts;
    }

    /**
     * getDraftId returns the key of this draft.
     */
    public function getDraftId(): string
    {
        return $this->getKey();
    }

    /**
     * getDraftName returns the name given to this draft.
     */
    public function getDraftName(): string
    {
        $attrs = $this->primary_attrs;
        return $attrs['name'] ?? '';
    }

    /**
     * getDraftNotes returns the notes given to this draft.
     */
    public function getDraftNotes(): string
    {
        $attrs = $this->primary_attrs;
        return $attrs['notes'] ?? '';
    }

    /**
     * countDrafts will return the number of available drafts.
     */
    public function countDrafts(): int
    {
        return $this->drafts()->count();
    }

    /**
     * saveAsFirstDraft saves a new record as a temporary first draft, with attributes such as name and notes.
     */
    public function saveAsFirstDraft(array $attrs = [])
    {
        $this->{$this->getDraftModeColumnName()} = DraftableScope::MODE_NEW_UNSAVED;

        $this->primary_attrs = $attrs;

        $this->save(['force' => true]);
    }

    /**
     * createNewDraft saves a copy of this published record as its draft, with attributes such as name and notes.
     */
    public function createNewDraft(array $attrs = [])
    {
        $model = $this->replicateWithRelations();

        $model->{$this->getDraftModeColumnName()} = DraftableScope::MODE_DRAFT;

        $model->primary_id = $this->getKey();

        $model->primary_attrs = $attrs;

        $model->save(['force' => true]);

        return $model;
    }

    /**
     * setDraftAutosave sets the draft attributes without committing the draft.
     */
    public function setDraftAutosave(array $attrs): void
    {
        $this->primary_attrs = $attrs;
    }

    /**
     * setDraftCommit sets the draft attributes and commits a temporary first draft, ready to save.
     */
    public function setDraftCommit(array $attrs): void
    {
        // Convert autosave to saved
        if ($this->getDraftModeColumn() === DraftableScope::MODE_NEW_UNSAVED) {
            $this->{$this->getDraftModeColumnName()} = DraftableScope::MODE_NEW_SAVED;
        }

        $this->primary_attrs = $attrs;
    }

    /**
     * setDraftPublish marks the record as published and clears the draft attributes, ready to save.
     */
    public function setDraftPublish(): void
    {
        $this->{$this->getDraftModeColumnName()} = DraftableScope::MODE_PUBLISHED;

        $this->primary_attrs = [];
    }

    /**
     * isDraftStatus returns true if the record is a draft of any kind.
     */
    public function isDraftStatus(): bool
    {
        return $this->getDraftModeColumn() !== DraftableScope::MODE_PUBLISHED;
    }

    /**
     * isFirstDraftStatus returns true if the record is a first draft of a new record.
     */
    public function isFirstDraftStatus(): bool
    {
        return in_array($this->getDraftModeColumn(), [
            DraftableScope::MODE_NEW_SAVED,
            DraftableScope::MODE_NEW_UNSAVED
        ]);
    }

    /**
     * isUnsavedDraftStatus returns true if the record is a temporary first draft.
     */
    public function isUnsavedDraftStatus(): bool
    {
        return $this->getDraftModeColumn() === DraftableScope::MODE_NEW_UNSAVED;
    }

    /**
     * removeDraftableUniqueRules takes out the unique rules for one validation, since a draft
     * shares its values with the primary record.
     */
    protected function removeDraftableUniqueRules(): void
    {
        // Keep the first copy when an earlier validation was halted before it could restore the rules
        $this->draftableRules ??= $this->rules;

        foreach (array_keys($this->rules) as $name) {
            foreach (['unique', 'unique_site', \Illuminate\Validation\Rules\Unique::class] as $rule) {
                $this->removeValidationRule($name, $rule);
            }
        }
    }

    /**
     * restoreDraftableUniqueRules puts back the rules taken out for the validation of a draft.
     */
    protected function restoreDraftableUniqueRules(): void
    {
        if ($this->draftableRules === null) {
            return;
        }

        $this->rules = $this->draftableRules;
        $this->draftableRules = null;
    }

    /**
     * getDraftModeColumn returns the value of the draft column.
     */
    public function getDraftModeColumn(): int
    {
        return (int) $this->{$this->getDraftModeColumnName()};
    }

    /**
     * getDraftModeColumnName gets the name of the "draft_mode" column.
     */
    public function getDraftModeColumnName(): string
    {
        return 'draft_mode';
    }

    /**
     * getQualifiedDraftModeColumnName gets the fully qualified "draft_mode" column.
     */
    public function getQualifiedDraftModeColumnName(): string
    {
        return $this->getTable().'.'.$this->getDraftModeColumnName();
    }
}
