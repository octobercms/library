<?php

/**
 * NullableTest
 */
class NullableTest extends TestCase
{
    /**
     * @var Illuminate\Database\Capsule\Manager capsule shared across tests so a single
     * :memory: connection is reused, keeping table drops and creates reliable
     */
    protected static $capsule;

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

        self::$capsule->setAsGlobal();
        self::$capsule->bootEloquent();

        TestModelNullable::flushEventListeners();

        self::$capsule->schema()->dropIfExists('test_nullable');
        self::$capsule->schema()->create('test_nullable', function ($table) {
            $table->increments('id');
            $table->string('name')->nullable();
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->integer('priority')->nullable()->default(5);
            $table->timestamps();
        });
    }

    /**
     * testEmptyStringOnNumericCastIsNullified confirms the cast does not hide an empty string as a zero
     */
    public function testEmptyStringOnNumericCastIsNullified()
    {
        $model = TestModelNullable::create(['tax_rate' => '']);
        $this->assertNull($this->getRawValue($model, 'tax_rate'));

        $model->update(['tax_rate' => '20']);
        $this->assertEquals(20, $this->getRawValue($model, 'tax_rate'));

        $model->update(['tax_rate' => '']);
        $this->assertNull($this->getRawValue($model, 'tax_rate'));
    }

    /**
     * testZeroChangedToEmptyStringIsNullified confirms the change is saved when nothing else is dirty
     */
    public function testZeroChangedToEmptyStringIsNullified()
    {
        $model = TestModelNullable::create(['tax_rate' => '0']);
        $this->assertNotNull($this->getRawValue($model, 'tax_rate'));
        $this->assertEquals(0, $this->getRawValue($model, 'tax_rate'));

        $model->update(['tax_rate' => '']);
        $this->assertNull($this->getRawValue($model, 'tax_rate'));
    }

    /**
     * testEmptyStringOnCreateUsesColumnDefault confirms a cast attribute falls back to the SQL default
     */
    public function testEmptyStringOnCreateUsesColumnDefault()
    {
        $model = TestModelNullable::create(['priority' => '']);

        $this->assertEquals(5, $this->getRawValue($model, 'priority'));
    }

    /**
     * getRawValue returns the stored value without casts
     */
    protected function getRawValue($model, string $column)
    {
        return self::$capsule->getConnection()->table('test_nullable')->where('id', $model->id)->value($column);
    }
}

/**
 * TestModelNullable example class
 */
class TestModelNullable extends \October\Rain\Database\Model
{
    use \October\Rain\Database\Traits\Nullable;

    protected $table = 'test_nullable';

    protected $fillable = ['name', 'tax_rate', 'priority'];

    protected $nullable = ['name', 'tax_rate', 'priority'];

    protected $casts = [
        'tax_rate' => 'float',
        'priority' => 'integer',
    ];
}
