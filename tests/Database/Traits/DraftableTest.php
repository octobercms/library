<?php

use October\Rain\Database\ModelException;
use October\Rain\Database\Scopes\DraftableScope;

/**
 * DraftableTest
 */
class DraftableTest extends TestCase
{
    /**
     * @var Illuminate\Database\Capsule\Manager capsule shared across tests so a single
     * :memory: connection is reused, keeping table drops and creates reliable
     */
    protected static $capsule;

    /**
     * @var mixed savedFacadeApp
     */
    protected $savedFacadeApp;

    /**
     * setUp test
     */
    public function setUp(): void
    {
        if (!self::$capsule) {
            self::$capsule = new Illuminate\Database\Capsule\Manager;
            self::$capsule->addConnection([
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => ''
            ]);

            self::$capsule->setEventDispatcher(new Illuminate\Events\Dispatcher);
        }

        $capsule = self::$capsule;
        $capsule->setAsGlobal();
        $capsule->bootEloquent();

        // Wire a real container as the facade root so the validator and the replicator resolve
        $this->savedFacadeApp = Illuminate\Support\Facades\Facade::getFacadeApplication();

        $app = new Illuminate\Container\Container;
        $translator = new Illuminate\Translation\Translator(new Illuminate\Translation\ArrayLoader, 'en');
        $app->singleton('db', fn () => $capsule->getDatabaseManager());
        $app->bind('db.replicator', October\Rain\Database\Replicator::class);
        $app->instance('translator', $translator);
        $app->instance('validator', new Illuminate\Validation\Factory($translator, $app));
        $app->instance('validation.presence', new Illuminate\Validation\DatabasePresenceVerifier($capsule->getDatabaseManager()));
        $app->instance('request', Illuminate\Http\Request::create('/'));
        $app->instance('app', $app);
        Illuminate\Support\Facades\Facade::clearResolvedInstances();
        Illuminate\Support\Facades\Facade::setFacadeApplication($app);

        // Re-register model events against the dispatcher so the delete events fire
        TestModelDraftablePost::flushEventListeners();
        TestModelDraftableTrashPost::flushEventListeners();

        // The trash events are registered once at boot, so the flush above removes them
        TestModelDraftableTrashPost::bootSoftDelete();

        $capsule->schema()->dropIfExists('test_draftable_posts');
        $capsule->schema()->create('test_draftable_posts', function ($table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->string('slug')->nullable();
            $table->integer('draft_mode')->default(1);
            $table->integer('primary_id')->nullable();
            $table->mediumText('primary_attrs')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * tearDown test
     */
    public function tearDown(): void
    {
        Illuminate\Support\Facades\Facade::setFacadeApplication($this->savedFacadeApp);
    }

    /**
     * testDefaultScopeLeavesOutDrafts confirms only published records are found unless the drafts are asked for
     */
    public function testDefaultScopeLeavesOutDrafts()
    {
        $post = $this->makePost('Live');
        $post->createNewDraft();

        $saved = new TestModelDraftablePost(['title' => 'Saved']);
        $saved->saveAsFirstDraft();
        $saved->setDraftCommit([]);
        $saved->save(['force' => true]);

        $unsaved = new TestModelDraftablePost(['title' => 'Unsaved']);
        $unsaved->saveAsFirstDraft();

        $this->assertEquals(['Live'], TestModelDraftablePost::pluck('title')->all());
        $this->assertEquals(4, TestModelDraftablePost::withDrafts()->count());
        $this->assertEquals([DraftableScope::MODE_DRAFT], TestModelDraftablePost::withOnlyDrafts()->pluck('draft_mode')->all());
        $this->assertEquals(['Live', 'Saved'], TestModelDraftablePost::withSavedDrafts()->orderBy('id')->pluck('title')->all());
    }

    /**
     * testFirstDraftIsCommittedThenPublished confirms a new record moves through the first draft modes
     */
    public function testFirstDraftIsCommittedThenPublished()
    {
        $post = new TestModelDraftablePost(['title' => 'New']);
        $post->saveAsFirstDraft(['name' => 'First Draft']);

        $this->assertTrue($post->isUnsavedDraftStatus());
        $this->assertTrue($post->isFirstDraftStatus());
        $this->assertEquals('First Draft', $post->getDraftName());

        $post->setDraftCommit(['name' => 'Committed', 'notes' => 'Ready']);

        $this->assertEquals(DraftableScope::MODE_NEW_SAVED, $post->getDraftModeColumn());
        $this->assertEquals('Ready', $post->getDraftNotes());

        $post->setDraftPublish();
        $post->save(['force' => true]);

        $this->assertFalse($post->isDraftStatus());
        $this->assertEquals([], $post->primary_attrs);
        $this->assertEquals([$post->getKey()], TestModelDraftablePost::pluck('id')->all());
    }

    /**
     * testNewDraftCopiesPublishedRecord confirms a draft copies the record and is found from either side
     */
    public function testNewDraftCopiesPublishedRecord()
    {
        $post = $this->makePost('Live');

        $draft = $post->createNewDraft(['name' => 'Draft 1', 'notes' => 'Some notes']);

        $this->assertEquals(DraftableScope::MODE_DRAFT, $draft->getDraftModeColumn());
        $this->assertEquals($post->getKey(), $draft->primary_id);
        $this->assertEquals('Live', $draft->title);
        $this->assertEquals('Draft 1', $draft->getDraftName());
        $this->assertEquals('Some notes', $draft->getDraftNotes());

        $this->assertEquals(1, $post->countDrafts());
        $this->assertEquals([$draft->getKey()], $post->getDraftRecords()->modelKeys());
        $this->assertEquals([$draft->getKey()], $draft->getDraftRecords()->modelKeys());
        $this->assertEquals($post->getKey(), $draft->primaryRecord->getKey());
    }

    /**
     * testDraftSkipsUniqueRules confirms a draft saves with the values of its primary record, keeping the rules for later
     */
    public function testDraftSkipsUniqueRules()
    {
        $post = $this->makePost('Live');
        $draft = $post->createNewDraft();

        $draft->title = 'Changed';
        $draft->save();

        $this->assertEquals('Changed', TestModelDraftablePost::withDrafts()->find($draft->getKey())->title);
        $this->assertEquals('required|unique', $draft->rules['slug']);

        $this->expectException(ModelException::class);

        $this->makePost('Live');
    }

    /**
     * testDeleteRemovesDrafts confirms deleting a record deletes its drafts
     */
    public function testDeleteRemovesDrafts()
    {
        $post = $this->makePost('Live');
        $post->createNewDraft();
        $other = $this->makePost('Other');
        $otherDraft = $other->createNewDraft();

        $post->delete();

        $this->assertEquals([$other->getKey(), $otherDraft->getKey()], TestModelDraftablePost::withDrafts()->orderBy('id')->pluck('id')->all());
    }

    /**
     * testTrashKeepsDrafts confirms trashing a record keeps its drafts until it is deleted for good
     */
    public function testTrashKeepsDrafts()
    {
        $post = TestModelDraftableTrashPost::create(['title' => 'Live', 'slug' => 'live']);
        $draft = $post->createNewDraft();

        $post->delete();

        $this->assertNotNull(TestModelDraftableTrashPost::withDrafts()->find($draft->getKey()));

        $post->forceDelete();

        $this->assertEquals(0, TestModelDraftableTrashPost::withDrafts()->withTrashed()->count());
    }

    /**
     * makePost saves a published post with a slug taken from its title
     */
    protected function makePost(string $title): TestModelDraftablePost
    {
        $post = new TestModelDraftablePost(['title' => $title, 'slug' => strtolower($title)]);
        $post->save();

        return $post;
    }
}

/**
 * TestModelDraftablePost example class
 */
class TestModelDraftablePost extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\Draftable;
    use \October\Rain\Database\Traits\Validation;

    /**
     * @var array rules for validation
     */
    public $rules = [
        'title' => 'required',
        'slug' => 'required|unique',
    ];

    /**
     * @var string table
     */
    protected $table = 'test_draftable_posts';

    /**
     * @var array fillable
     */
    protected $fillable = ['title', 'slug'];
}

/**
 * TestModelDraftableTrashPost example class
 */
class TestModelDraftableTrashPost extends TestModelDraftablePost
{
    use \October\Rain\Database\Traits\SoftDelete;
}
