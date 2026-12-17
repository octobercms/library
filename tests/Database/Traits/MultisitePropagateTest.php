<?php

/**
 * MultisitePropagateTest
 */
class MultisitePropagateTest extends TestCase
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
     * @var MultisitePropagateTestSiteManager sites resolved by the Site facade
     */
    protected $sites;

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

        // Wire a real container as the facade root so the Site facade and the replicator resolve
        $this->savedFacadeApp = Illuminate\Support\Facades\Facade::getFacadeApplication();
        $this->sites = new MultisitePropagateTestSiteManager;

        $app = new Illuminate\Container\Container;
        $app->singleton('db', fn () => $capsule->getDatabaseManager());
        $app->singleton('db.dongle', fn () => new October\Rain\Database\Dongle('sqlite', $capsule->getDatabaseManager()));
        $app->instance('system.sites', $this->sites);
        $app->bind('db.replicator', October\Rain\Database\Replicator::class);
        $app->instance('app', $app);
        Illuminate\Support\Facades\Facade::clearResolvedInstances();
        Illuminate\Support\Facades\Facade::setFacadeApplication($app);

        // Re-register model events against the dispatcher so the tree events fire
        TestModelMultisitePropagatePage::flushEventListeners();
        TestModelMultisitePropagateItem::flushEventListeners();

        $capsule->schema()->dropIfExists('test_multisite_propagate_pages');
        $capsule->schema()->create('test_multisite_propagate_pages', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->integer('site_id')->nullable();
            $table->integer('site_root_id')->nullable();
            $table->integer('parent_id')->nullable();
            $table->integer('nest_left')->nullable();
            $table->integer('nest_right')->nullable();
            $table->integer('nest_depth')->nullable();
            $table->timestamps();
        });

        $capsule->schema()->dropIfExists('test_multisite_propagate_items');
        $capsule->schema()->create('test_multisite_propagate_items', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->integer('page_id')->nullable();
            $table->integer('site_id')->nullable();
            $table->integer('site_root_id')->nullable();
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
     * testCreatedRecordGetsSyncedItems confirms a record created for another site gets a copy of each synced item
     */
    public function testCreatedRecordGetsSyncedItems()
    {
        $page = TestModelMultisitePropagatePage::create(['name' => 'Page']);
        $first = $page->items()->create(['name' => 'First']);
        $second = $page->items()->create(['name' => 'Second']);

        $copy = $this->sites->withContext(2, fn () => $page->findOrCreateForSite(2));

        $this->assertEquals(
            [[$first->id, 'First'], [$second->id, 'Second']],
            $this->getItemRows($copy->id, 2)
        );
        $this->assertEquals(
            [[$first->id, 'First'], [$second->id, 'Second']],
            $this->getItemRows($page->id, 1)
        );
    }

    /**
     * testFoundRecordKeepsItsItems confirms a record that already exists in the other site is returned as it is
     */
    public function testFoundRecordKeepsItsItems()
    {
        $page = TestModelMultisitePropagatePage::create(['name' => 'Page']);
        $page->items()->create(['name' => 'First']);

        $copy = $this->sites->withContext(2, function () use ($page) {
            return TestModelMultisitePropagatePage::create(['name' => 'Page', 'site_root_id' => $page->id]);
        });

        $found = $this->sites->withContext(2, fn () => $page->findOrCreateForSite(2));

        $this->assertEquals($copy->id, $found->id);
        $this->assertEquals([], $this->getItemRows($copy->id, 2));
    }

    /**
     * testCreatedRecordSitsUnderParentCopy confirms a tree record copied from a site that holds copies is placed under the copy of its parent
     */
    public function testCreatedRecordSitsUnderParentCopy()
    {
        $parent = TestModelMultisitePropagatePage::create(['name' => 'Parent']);

        [$sourceParent, $targetParent] = array_map(function ($siteId) use ($parent) {
            return $this->sites->withContext($siteId, function () use ($parent) {
                return TestModelMultisitePropagatePage::create(['name' => 'Parent', 'site_root_id' => $parent->id]);
            });
        }, [2, 3]);

        $child = $this->sites->withContext(2, function () use ($sourceParent) {
            return TestModelMultisitePropagatePage::create(['name' => 'Child', 'parent_id' => $sourceParent->id]);
        });

        $copy = $this->sites->withContext(3, fn () => $child->findOrCreateForSite(3));

        $row = self::$capsule->getConnection()->table('test_multisite_propagate_pages')->find($copy->id);
        $this->assertEquals($targetParent->id, $row->parent_id);
        $this->assertEquals(1, $row->nest_depth);
    }

    /**
     * getItemRows returns the items of a page in a site as their root identifier and name
     */
    protected function getItemRows(int $pageId, int $siteId): array
    {
        return self::$capsule->getConnection()->table('test_multisite_propagate_items')
            ->where('page_id', $pageId)
            ->where('site_id', $siteId)
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => [(int) $row->site_root_id, $row->name])
            ->all();
    }
}

/**
 * MultisitePropagateTestSiteManager resolves three sites in one group for the Site facade
 */
class MultisitePropagateTestSiteManager
{
    /**
     * @var int siteId from the context
     */
    public $siteId = 1;

    /**
     * @var bool globalContext disables the site scope
     */
    public $globalContext = false;

    /**
     * hasGlobalContext
     */
    public function hasGlobalContext()
    {
        return $this->globalContext;
    }

    /**
     * getSiteIdFromContext
     */
    public function getSiteIdFromContext()
    {
        return $this->siteId;
    }

    /**
     * listSiteIdsInGroup
     */
    public function listSiteIdsInGroup($siteId = null)
    {
        return [1, 2, 3];
    }

    /**
     * withContext
     */
    public function withContext($siteId, Closure $callback)
    {
        $previous = [$this->siteId, $this->globalContext];

        $this->siteId = $siteId;
        $this->globalContext = false;

        try {
            return $callback();
        }
        finally {
            [$this->siteId, $this->globalContext] = $previous;
        }
    }

    /**
     * withGlobalContext
     */
    public function withGlobalContext(Closure $callback)
    {
        $previous = $this->globalContext;

        $this->globalContext = true;

        try {
            return $callback();
        }
        finally {
            $this->globalContext = $previous;
        }
    }
}

/**
 * TestModelMultisitePropagatePage example class
 */
class TestModelMultisitePropagatePage extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\Multisite;
    use \October\Rain\Database\Traits\NestedTree;

    protected $table = 'test_multisite_propagate_pages';

    protected $fillable = ['name', 'site_root_id', 'parent_id'];

    protected $propagatable = ['items'];

    protected $propagatableSync = true;

    public $hasMany = [
        'items' => [TestModelMultisitePropagateItem::class, 'key' => 'page_id', 'multisiteSync' => true],
    ];
}

/**
 * TestModelMultisitePropagateItem example class
 */
class TestModelMultisitePropagateItem extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\Multisite;

    protected $table = 'test_multisite_propagate_items';

    protected $fillable = ['name', 'site_root_id'];

    protected $propagatable = [];
}
