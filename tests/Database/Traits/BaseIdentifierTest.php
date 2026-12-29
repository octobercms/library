<?php

/**
 * BaseIdentifierTest
 */
class BaseIdentifierTest extends TestCase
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
        $app->instance('app', $app);
        Illuminate\Support\Facades\Facade::clearResolvedInstances();
        Illuminate\Support\Facades\Facade::setFacadeApplication($app);

        TestModelBaseIdentifier::$baseIdentifierEnabled = true;

        $capsule->schema()->dropIfExists('test_base_identifier');
        $capsule->schema()->create('test_base_identifier', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->string('baseid')->nullable()->index();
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
     * testSaveGeneratesIdentifier confirms a saved model gets a url safe random identifier
     */
    public function testSaveGeneratesIdentifier()
    {
        $model = TestModelBaseIdentifier::create(['name' => 'First']);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{11}$/', $model->baseid);
        $this->assertEquals($model->baseid, $this->findStoredIdentifier($model->id));
    }

    /**
     * testSaveKeepsExistingIdentifier confirms an existing identifier is never replaced
     */
    public function testSaveKeepsExistingIdentifier()
    {
        $model = TestModelBaseIdentifier::create(['name' => 'First']);
        $baseid = $model->baseid;

        $model->name = 'Renamed';
        $model->save();

        $this->assertEquals($baseid, $this->findStoredIdentifier($model->id));
    }

    /**
     * testSaveSkipsIdentifierWhenDisabled confirms no identifier is generated when the model turns the feature off
     */
    public function testSaveSkipsIdentifierWhenDisabled()
    {
        TestModelBaseIdentifier::$baseIdentifierEnabled = false;

        $model = TestModelBaseIdentifier::create(['name' => 'First']);

        $this->assertNull($model->baseid);
        $this->assertNull($this->findStoredIdentifier($model->id));
    }

    /**
     * findStoredIdentifier returns the identifier stored in the table for a row
     */
    protected function findStoredIdentifier(int $id): ?string
    {
        return self::$capsule->getConnection()->table('test_base_identifier')->where('id', $id)->value('baseid');
    }
}

/**
 * TestModelBaseIdentifier example class
 */
class TestModelBaseIdentifier extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\BaseIdentifier;

    /**
     * @var bool baseIdentifierEnabled switches the identifier on and off
     */
    public static $baseIdentifierEnabled = true;

    protected $table = 'test_base_identifier';

    protected $fillable = ['name'];

    /**
     * isBaseIdentifierEnabled
     */
    public function isBaseIdentifierEnabled()
    {
        return static::$baseIdentifierEnabled;
    }
}
