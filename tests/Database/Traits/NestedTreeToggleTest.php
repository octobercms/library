<?php

/**
 * NestedTreeToggleTest covers disabled nodes, deleting the children as models and
 * reading nodes that a global scope hides
 */
class NestedTreeToggleTest extends TestCase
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

        // Wire a real container as the facade root so the facades resolve
        $this->savedFacadeApp = Illuminate\Support\Facades\Facade::getFacadeApplication();

        $app = new Illuminate\Container\Container;
        $app->singleton('db', fn () => $capsule->getDatabaseManager());
        $app->singleton('db.dongle', fn () => new October\Rain\Database\Dongle('sqlite', $capsule->getDatabaseManager()));
        $app->instance('app', $app);
        Illuminate\Support\Facades\Facade::clearResolvedInstances();
        Illuminate\Support\Facades\Facade::setFacadeApplication($app);

        // Re-register model events against the dispatcher so the tree events fire
        TestModelNestedTreeToggle::flushEventListeners();
        TestModelNestedTreeDeleteModels::flushEventListeners();
        TestModelNestedTreeTrashModels::flushEventListeners();

        // The restore events are registered once at boot, so the flush above removes them
        TestModelNestedTreeTrashModels::bootSoftDelete();

        TestModelNestedTreeToggle::$deletedIds = [];

        $capsule->schema()->dropIfExists('test_nested_tree_toggle');
        $capsule->schema()->create('test_nested_tree_toggle', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->integer('parent_id')->nullable();
            $table->integer('nest_left')->nullable();
            $table->integer('nest_right')->nullable();
            $table->integer('nest_depth')->nullable();
            $table->boolean('is_draft')->default(false);
            $table->boolean('is_hidden')->default(false);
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
     * testDisabledNodeIsCreatedOutsideTree confirms a disabled node gets no slot and keeps away from its parent
     */
    public function testDisabledNodeIsCreatedOutsideTree()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 4],
            [2, 'Child', 1, 2, 3],
            [3, 'Sibling', null, 5, 6],
        ]);

        $tree = $this->getTree();

        $draft = new TestModelNestedTreeToggle;
        $draft->name = 'Draft';
        $draft->is_draft = true;
        $draft->parent_id = 1;
        $draft->save();

        $this->assertNull($draft->nest_left);
        $this->assertEquals($tree, $this->getTree(true));
    }

    /**
     * testDisabledNodeDeleteKeepsTree confirms deleting a disabled node that carries the slot of another node leaves the tree alone
     */
    public function testDisabledNodeDeleteKeepsTree()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 4],
            [2, 'Child', 1, 2, 3],
            [3, 'Sibling', null, 5, 6],
            [4, 'Draft of Parent', null, 1, 4, ['is_draft' => true]],
        ]);

        $tree = $this->getTree(true);

        TestModelNestedTreeToggle::find(4)->delete();

        $this->assertEquals($tree, $this->getTree());
    }

    /**
     * testDeleteModelsRunsChildEvents confirms each descendant is deleted as a model, deepest first
     */
    public function testDeleteModelsRunsChildEvents()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 6],
            [2, 'Child', 1, 2, 5],
            [3, 'Grandchild', 2, 3, 4],
            [4, 'Sibling', null, 7, 8],
        ]);

        TestModelNestedTreeDeleteModels::find(1)->delete();

        $this->assertEquals([3, 2, 1], TestModelNestedTreeToggle::$deletedIds);
        $this->assertEquals([[4, null, 1, 2]], $this->getTree());
    }

    /**
     * testDeleteWithoutModelsSkipsChildEvents confirms the descendants are removed in one query by default
     */
    public function testDeleteWithoutModelsSkipsChildEvents()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 6],
            [2, 'Child', 1, 2, 5],
            [3, 'Grandchild', 2, 3, 4],
            [4, 'Sibling', null, 7, 8],
        ]);

        TestModelNestedTreeToggle::find(1)->delete();

        $this->assertEquals([1], TestModelNestedTreeToggle::$deletedIds);
        $this->assertEquals([[4, null, 1, 2]], $this->getTree());
    }

    /**
     * testDeleteModelsOfHiddenNodeKeepsSiblings confirms a node hidden by a global scope reads its edges again after its children are deleted
     */
    public function testDeleteModelsOfHiddenNodeKeepsSiblings()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 6, ['is_hidden' => true]],
            [2, 'First Child', 1, 2, 3],
            [3, 'Second Child', 1, 4, 5],
            [4, 'Sibling', null, 7, 8],
        ]);

        TestModelNestedTreeDeleteModels::withoutGlobalScope('visible')->find(1)->delete();

        $this->assertEquals([2, 3, 1], TestModelNestedTreeToggle::$deletedIds);
        $this->assertEquals([[4, null, 1, 2]], $this->getTree());
    }

    /**
     * testTrashWithModelsKeepsChildrenWithNode confirms trashing still takes the children along, so the restore brings them back
     */
    public function testTrashWithModelsKeepsChildrenWithNode()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 4],
            [2, 'Child', 1, 2, 3],
            [3, 'Sibling', null, 5, 6],
        ]);

        $tree = $this->getTree();

        TestModelNestedTreeTrashModels::find(1)->delete();

        $this->assertEquals([1], TestModelNestedTreeToggle::$deletedIds);
        $this->assertEquals([[3, null, 1, 2]], $this->getTree());

        TestModelNestedTreeTrashModels::withTrashed()->find(1)->restore();

        $this->assertEquals($tree, $this->getTree());
    }

    /**
     * testForceDeleteWithModelsRemovesChildren confirms force deleting a live node force deletes its children as models
     */
    public function testForceDeleteWithModelsRemovesChildren()
    {
        $this->makeTree([
            [1, 'Parent', null, 1, 4],
            [2, 'Child', 1, 2, 3],
            [3, 'Sibling', null, 5, 6],
        ]);

        TestModelNestedTreeTrashModels::find(1)->forceDelete();

        $this->assertEquals([2, 1], TestModelNestedTreeToggle::$deletedIds);
        $this->assertEquals([[3, null, 1, 2]], $this->getTree(true));
    }

    /**
     * testMoveReloadsHiddenNodes confirms the node and its target read their new edges after a move, though a global scope hides them
     */
    public function testMoveReloadsHiddenNodes()
    {
        $this->makeTree([
            [1, 'Target', null, 1, 2, ['is_hidden' => true]],
            [2, 'Node', null, 3, 4, ['is_hidden' => true]],
        ]);

        $target = TestModelNestedTreeToggle::withoutGlobalScope('visible')->find(1);
        $node = TestModelNestedTreeToggle::withoutGlobalScope('visible')->find(2);

        $node->makeChildOf($target);

        $this->assertEquals([1, 4], [$target->getLeft(), $target->getRight()]);
        $this->assertEquals([1, 2, 3, 1], [$node->getParentId(), $node->getLeft(), $node->getRight(), $node->getDepth()]);
    }

    /**
     * makeTree inserts nodes as their id, name, parent, left, right and extra columns
     */
    protected function makeTree(array $nodes): void
    {
        foreach ($nodes as $node) {
            [$id, $name, $parentId, $left, $right] = $node;

            self::$capsule->getConnection()->table('test_nested_tree_toggle')->insert(($node[5] ?? []) + [
                'id' => $id,
                'name' => $name,
                'parent_id' => $parentId,
                'nest_left' => $left,
                'nest_right' => $right,
                'nest_depth' => $parentId ? 1 : 0,
            ]);
        }
    }

    /**
     * getTree returns the live nodes in the tree as their id, parent, left and right, pass withTrashed to include every row
     */
    protected function getTree(bool $withTrashed = false): array
    {
        $query = self::$capsule->getConnection()->table('test_nested_tree_toggle')
            ->where('is_draft', false)
            ->orderBy('nest_left');

        if (!$withTrashed) {
            $query->whereNull('deleted_at');
        }

        return $query
            ->get()
            ->map(fn ($row) => [(int) $row->id, $row->parent_id, (int) $row->nest_left, (int) $row->nest_right])
            ->all();
    }
}

/**
 * TestModelNestedTreeToggle example class, where drafts stay out of the tree and hidden rows need the nested tree query
 */
class TestModelNestedTreeToggle extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\NestedTree;

    /**
     * @var array deletedIds of every model that ran its delete event
     */
    public static $deletedIds = [];

    /**
     * @var string table
     */
    protected $table = 'test_nested_tree_toggle';

    /**
     * booted
     */
    protected static function booted()
    {
        static::addGlobalScope('visible', function ($query) {
            $query->where('is_hidden', false);
        });
    }

    /**
     * afterDelete
     */
    public function afterDelete()
    {
        static::$deletedIds[] = $this->getKey();
    }

    /**
     * isNestedTreeEnabled
     */
    public function isNestedTreeEnabled()
    {
        return !$this->is_draft;
    }

    /**
     * newNestedTreeQuery
     */
    protected function newNestedTreeQuery()
    {
        return $this->newQuery()->withoutGlobalScope('visible');
    }
}

/**
 * TestModelNestedTreeDeleteModels example class
 */
class TestModelNestedTreeDeleteModels extends TestModelNestedTreeToggle
{
    /**
     * @var bool nestedTreeDeleteModels
     */
    public $nestedTreeDeleteModels = true;
}

/**
 * TestModelNestedTreeTrashModels example class
 */
class TestModelNestedTreeTrashModels extends TestModelNestedTreeDeleteModels
{
    use \October\Rain\Database\Traits\SoftDelete;
}
