<?php

/**
 * VersionableTest
 */
class VersionableTest extends TestCase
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
        TestModelVersionablePost::flushEventListeners();
        TestModelVersionableDraftPost::flushEventListeners();
        TestModelVersionableBarePost::flushEventListeners();
        TestModelVersionableUniquePost::flushEventListeners();

        $capsule->schema()->dropIfExists('test_versionable_posts');
        $capsule->schema()->create('test_versionable_posts', function ($table) {
            $table->increments('id');
            $table->string('title')->nullable();
            $table->string('content')->nullable();
            $table->string('slug')->nullable();
            $table->integer('draft_mode')->default(1);
            $table->boolean('is_version')->default(false);
            $table->integer('primary_id')->nullable();
            $table->mediumText('primary_attrs')->nullable();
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
     * testSnapshotHoldsVersionableAttributes confirms a version copies the versionable attributes and stays out of the default query
     */
    public function testSnapshotHoldsVersionableAttributes()
    {
        $post = TestModelVersionablePost::create(['title' => 'One', 'content' => 'First', 'slug' => 'one']);

        $version = $post->saveVersionSnapshot(['name' => 'Version 1']);

        $this->assertTrue($version->isVersionStatus());
        $this->assertEquals($post->getKey(), $version->primary_id);
        $this->assertEquals(['name' => 'Version 1'], $version->primary_attrs);
        $this->assertEquals(['One', 'First', null], [$version->title, $version->content, $version->slug]);

        $this->assertEquals([$post->getKey()], TestModelVersionablePost::pluck('id')->all());
        $this->assertEquals([$version->getKey()], TestModelVersionablePost::withOnlyVersions()->pluck('id')->all());
        $this->assertEquals(2, TestModelVersionablePost::withVersions()->count());
    }

    /**
     * testVersionsAreFoundFromEitherSide confirms the versions relation finds the versions of the primary record
     */
    public function testVersionsAreFoundFromEitherSide()
    {
        $post = TestModelVersionablePost::create(['title' => 'One']);
        $first = $post->saveVersionSnapshot();
        $second = $post->saveVersionSnapshot();

        $expected = [$first->getKey(), $second->getKey()];

        $this->assertEquals(2, $post->countVersions());
        $this->assertEquals($expected, $post->getVersionRecords()->modelKeys());
        $this->assertEquals($expected, $first->getVersionRecords()->modelKeys());
    }

    /**
     * testRestoreCopiesVersionToPrimaryRecord confirms restoring a version saves the current state as another version first
     */
    public function testRestoreCopiesVersionToPrimaryRecord()
    {
        $post = TestModelVersionablePost::create(['title' => 'One', 'content' => 'First']);
        $version = $post->saveVersionSnapshot();

        $post->title = 'Two';
        $post->content = 'Second';
        $post->save();

        $restored = $version->restoreVersionSnapshot();

        $fresh = TestModelVersionablePost::find($post->getKey());

        $this->assertEquals($post->getKey(), $restored->getKey());
        $this->assertEquals(['One', 'First'], [$fresh->title, $fresh->content]);
        $this->assertEquals(['One', 'Two'], $post->versions()->orderBy('id')->pluck('title')->all());
    }

    /**
     * testPrimaryRecordWithoutDrafts confirms a version finds its primary record when the model has no drafts
     */
    public function testPrimaryRecordWithoutDrafts()
    {
        $post = TestModelVersionablePost::create(['title' => 'One']);
        $version = $post->saveVersionSnapshot();

        $this->assertEquals($post->getKey(), $version->primaryRecord->getKey());
    }

    /**
     * testDraftsAndVersionsStayApart confirms each relation only finds its own kind when the model uses both traits
     */
    public function testDraftsAndVersionsStayApart()
    {
        $post = TestModelVersionableDraftPost::create(['title' => 'One']);
        $draft = $post->createNewDraft();
        $version = $post->saveVersionSnapshot();

        $this->assertEquals([$draft->getKey()], $post->drafts->modelKeys());
        $this->assertEquals([$version->getKey()], $post->versions->modelKeys());
        $this->assertEquals($post->getKey(), $draft->primaryRecord->getKey());
        $this->assertEquals($post->getKey(), $version->primaryRecord->getKey());
        $this->assertEquals([$post->getKey()], TestModelVersionableDraftPost::pluck('id')->all());
    }

    /**
     * testPrimaryRecordSavesBesideVersion confirms the unique rules of a record leave its versions out
     */
    public function testPrimaryRecordSavesBesideVersion()
    {
        $post = TestModelVersionableUniquePost::create(['title' => 'One']);
        $post->saveVersionSnapshot();

        $post->content = 'Changed';
        $post->save();

        $this->assertEquals('Changed', TestModelVersionableUniquePost::find($post->getKey())->content);
    }

    /**
     * testDeleteRemovesVersions confirms deleting a record deletes its versions
     */
    public function testDeleteRemovesVersions()
    {
        $post = TestModelVersionablePost::create(['title' => 'One']);
        $post->saveVersionSnapshot();
        $other = TestModelVersionablePost::create(['title' => 'Other']);
        $otherVersion = $other->saveVersionSnapshot();

        $post->delete();

        $this->assertEquals([$other->getKey(), $otherVersion->getKey()], TestModelVersionablePost::withVersions()->orderBy('id')->pluck('id')->all());
    }

    /**
     * testSnapshotNeedsVersionableAttributes confirms a model has to list the attributes a version holds
     */
    public function testSnapshotNeedsVersionableAttributes()
    {
        $post = TestModelVersionableBarePost::create(['title' => 'One']);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('$versionable property');

        $post->saveVersionSnapshot();
    }
}

/**
 * TestModelVersionablePost example class
 */
class TestModelVersionablePost extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\Versionable;

    /**
     * @var array versionable attributes
     */
    protected $versionable = ['title', 'content'];

    /**
     * @var string table
     */
    protected $table = 'test_versionable_posts';

    /**
     * @var array fillable
     */
    protected $fillable = ['title', 'content', 'slug'];
}

/**
 * TestModelVersionableDraftPost example class
 */
class TestModelVersionableDraftPost extends TestModelVersionablePost
{
    use \October\Rain\Database\Traits\Draftable;
}

/**
 * TestModelVersionableUniquePost example class, where a versionable attribute is unique
 */
class TestModelVersionableUniquePost extends TestModelVersionablePost
{
    use \October\Rain\Database\Traits\Validation;

    /**
     * @var array rules for validation
     */
    public $rules = [
        'title' => 'unique',
    ];
}

/**
 * TestModelVersionableBarePost example class, without the versionable attributes
 */
class TestModelVersionableBarePost extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\Versionable;

    /**
     * @var string table
     */
    protected $table = 'test_versionable_posts';

    /**
     * @var array fillable
     */
    protected $fillable = ['title'];
}
