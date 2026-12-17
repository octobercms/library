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
            $table->decimal('price', 8, 2)->nullable();
            $table->boolean('is_active')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->string('status')->nullable();
            $table->timestamps();
        });
    }

    /**
     * testEmptyStringIsNullified confirms the cast does not hide an empty string
     * @dataProvider provideCastAttributes
     */
    public function testEmptyStringIsNullified(string $column, $value)
    {
        $model = TestModelNullable::create([$column => '']);
        $this->assertNull($this->getRawValue($model, $column));

        $model->update([$column => $value]);
        $this->assertNotNull($this->getRawValue($model, $column));

        $model->update([$column => '']);
        $this->assertNull($this->getRawValue($model, $column));
    }

    /**
     * provideCastAttributes returns the cast columns with a value to store first. The zero values
     * are kept, and changing them to an empty string is the only change in that save.
     */
    public function provideCastAttributes(): array
    {
        return [
            'float' => ['tax_rate', '20'],
            'float zero' => ['tax_rate', '0'],
            'decimal' => ['price', '9.90'],
            'decimal zero' => ['price', '0'],
            'boolean' => ['is_active', '1'],
            'boolean false' => ['is_active', '0'],
            'datetime' => ['published_at', '2026-01-01 10:00:00'],
            'date property' => ['expires_at', '2026-01-01 10:00:00'],
        ];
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
     * testEmptyStringFromBeforeSaveIsNullified confirms values assigned late in the save are included
     */
    public function testEmptyStringFromBeforeSaveIsNullified()
    {
        $model = TestModelNullable::create(['tax_rate' => '0']);

        $model->beforeSaveCallback = fn ($model) => $model->tax_rate = '';
        $model->save();

        $this->assertNull($this->getRawValue($model, 'tax_rate'));
    }

    /**
     * testCancelledSaveKeepsEmptyString confirms the model is left alone when the save is cancelled
     */
    public function testCancelledSaveKeepsEmptyString()
    {
        $model = TestModelNullable::create(['tax_rate' => '20']);

        $model->beforeSaveCallback = fn () => false;
        $model->tax_rate = '';

        $this->assertFalse($model->save());
        $this->assertSame('', $model->getAttributes()['tax_rate']);
    }

    /**
     * testEmptyStringIsNotAChangeFromNull confirms saving an empty field again leaves the record clean
     */
    public function testEmptyStringIsNotAChangeFromNull()
    {
        $model = TestModelNullable::find(TestModelNullable::create(['name' => 'First'])->id);
        $model->tax_rate = '';

        $this->assertFalse($model->isDirty());
    }

    /**
     * testEnumWithEmptyCaseIsKept confirms a class cast decides what an empty string means
     */
    public function testEnumWithEmptyCaseIsKept()
    {
        $model = TestModelNullable::create(['status' => TestNullableStatus::None]);

        $this->assertSame('', $this->getRawValue($model, 'status'));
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

    protected $guarded = [];

    protected $nullable = ['name', 'tax_rate', 'priority', 'price', 'is_active', 'published_at', 'expires_at', 'status'];

    protected $dates = ['expires_at'];

    protected $casts = [
        'tax_rate' => 'float',
        'priority' => 'integer',
        'price' => 'decimal:2',
        'is_active' => 'boolean',
        'published_at' => 'datetime',
        'status' => TestNullableStatus::class,
    ];

    /**
     * @var callable|null beforeSaveCallback
     */
    public $beforeSaveCallback;

    /**
     * beforeSave
     */
    public function beforeSave()
    {
        return $this->beforeSaveCallback ? ($this->beforeSaveCallback)($this) : null;
    }
}

/**
 * TestNullableStatus example enum
 */
enum TestNullableStatus: string
{
    case None = '';
    case Active = 'active';
}
