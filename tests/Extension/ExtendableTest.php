<?php

use October\Rain\Extension\Extendable;
use October\Rain\Extension\ExtensionBase;

class ExtendableTest extends TestCase
{
    public function testExtendingExtendableClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $this->assertNull($subject->classAttribute);

        ExtendableTestExampleExtendableClass::extend(function ($extension) {
            $extension->classAttribute = 'bar';
        });

        $subject = new ExtendableTestExampleExtendableClass;
        $this->assertEquals('bar', $subject->classAttribute);
    }

    public function testSettingDeclaredPropertyOnClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->classAttribute = 'Test';
        $this->assertEquals('Test', $subject->classAttribute);
    }

    // public function testSettingUndeclaredPropertyOnClass()
    // {
    //     $this->expectException(\BadMethodCallException::class);
    //     $this->expectExceptionMessage("Call to undefined property ExtendableTestExampleExtendableClass::newAttribute");

    //     $subject = new ExtendableTestExampleExtendableClass;
    //     $subject->newAttribute = 'Test';
    // }

    public function testSettingDeclaredPropertyOnBehavior()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $behavior = $subject->getClassExtension('ExtendableTestExampleBehaviorClass1');

        $subject->behaviorAttribute = 'Test';
        $this->assertEquals('Test', $subject->behaviorAttribute);
        $this->assertEquals('Test', $behavior->behaviorAttribute);
        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass1'));
    }

    public function testDynamicPropertyOnClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $this->assertFalse($subject->propertyExists('newAttribute'));
        $subject->addDynamicProperty('dynamicAttribute', 'Test');
        $this->assertEquals('Test', $subject->dynamicAttribute);
        $this->assertTrue($subject->propertyExists('dynamicAttribute'));
    }

    public function testDynamicallyImplementingClass()
    {
        ExtendableTestExampleImplementableClass::extend(function($obj) {
            $obj->implementClassWith('ExtendableTestExampleBehaviorClass2');
            $obj->implementClassWith('ExtendableTestExampleBehaviorClass2');
            $obj->implementClassWith('ExtendableTestExampleBehaviorClass2');
        });

        $subject = new ExtendableTestExampleImplementableClass;
        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass1'));
        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass2'));
    }

    public function testDynamicallyExtendingClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->extendClassWith('ExtendableTestExampleBehaviorClass2');

        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass1'));
        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass2'));
    }

    public function testDynamicMethodOnClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->addDynamicMethod('getFooAnotherWay', 'getFoo', 'ExtendableTestExampleBehaviorClass1');

        $this->assertEquals('foo', $subject->getFoo());
        $this->assertEquals('foo', $subject->getFooAnotherWay());
    }

    public function testDynamicExtendAndMethodOnClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->extendClassWith('ExtendableTestExampleBehaviorClass2');
        $subject->addDynamicMethod('getOriginalFoo', 'getFoo', 'ExtendableTestExampleBehaviorClass1');

        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass1'));
        $this->assertTrue($subject->isClassExtendedWith('ExtendableTestExampleBehaviorClass2'));
        $this->assertEquals('bar', $subject->getFoo());
        $this->assertEquals('foo', $subject->getOriginalFoo());
    }

    public function testDynamicClosureOnClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->addDynamicMethod('sayHello', function () {
            return 'Hello world';
        });

        $this->assertEquals('Hello world', $subject->sayHello());
    }

    public function testDynamicCallableOnClass()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->addDynamicMethod('getAppName', ['ExtendableTestExampleClass', 'getName']);

        $this->assertEquals('october', $subject->getAppName());
    }

    public function testCallingStaticMethod()
    {
        $result = ExtendableTestExampleExtendableClass::getStaticBar();
        $this->assertEquals('bar', $result);

        $result = ExtendableTestExampleExtendableClass::vanillaIceIce();
        $this->assertEquals('baby', $result);
    }

    public function testCallingUndefinedStaticMethod()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Call to undefined method ExtendableTestExampleExtendableClass::undefinedMethod()');

        $result = ExtendableTestExampleExtendableClass::undefinedMethod();
        $this->assertEquals('bar', $result);
    }

    // public function testAccessingProtectedProperty()
    // {
    //     $this->expectException(BadMethodCallException::class);
    //     $this->expectExceptionMessage('Call to undefined property ExtendableTestExampleExtendableClass::protectedFoo');

    //     $subject = new ExtendableTestExampleExtendableClass;
    //     $this->assertEmpty($subject->protectedFoo);

    //     $subject->protectedFoo = 'snickers';
    //     $this->assertEquals('bar', $subject->getProtectedFooAttribute());
    // }

    public function testAccessingProtectedMethod()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Call to undefined method ExtendableTestExampleExtendableClass::protectedBar()');

        $subject = new ExtendableTestExampleExtendableClass;
        echo $subject->protectedBar();
    }

    public function testAccessingProtectedStaticMethod()
    {
        $this->expectException(BadMethodCallException::class);
        $this->expectExceptionMessage('Call to undefined method ExtendableTestExampleExtendableClass::protectedMars()');

        echo ExtendableTestExampleExtendableClass::protectedMars();
    }

    public function testInvalidImplementValue()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Class ExtendableTestInvalidExtendableClass contains an invalid $implement value');

        $result = new ExtendableTestInvalidExtendableClass;
    }

    public function testSoftImplementFake()
    {
        $result = new ExtendableTestExampleExtendableSoftImplementFakeClass;
        $this->assertFalse($result->isClassExtendedWith('RabbleRabbleRabble'));
        $this->assertEquals('working', $result->getStatus());
    }

    public function testSoftImplementReal()
    {
        $result = new ExtendableTestExampleExtendableSoftImplementRealClass;
        $this->assertTrue($result->isClassExtendedWith('ExtendableTestExampleBehaviorClass1'));
        $this->assertEquals('foo', $result->getFoo());
    }

    public function testSoftImplementCombo()
    {
        $result = new ExtendableTestExampleExtendableSoftImplementComboClass;
        $this->assertFalse($result->isClassExtendedWith('RabbleRabbleRabble'));
        $this->assertTrue($result->isClassExtendedWith('ExtendableTestExampleBehaviorClass1'));
        $this->assertTrue($result->isClassExtendedWith('ExtendableTestExampleBehaviorClass2'));
        $this->assertEquals('bar', $result->getFoo()); // ExtendableTestExampleBehaviorClass2 takes priority, defined last
    }

    public function testDotNotation()
    {
        $subject = new ExtendableTestExampleExtendableClassDotNotation();
        $subject->extendClassWith('ExtendableTest.ExampleBehaviorClass2');

        $this->assertTrue($subject->isClassExtendedWith('ExtendableTest.ExampleBehaviorClass1'));
        $this->assertTrue($subject->isClassExtendedWith('ExtendableTest.ExampleBehaviorClass2'));
    }

    public function testMethodExists()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $this->assertTrue($subject->methodExists('extend'));
    }

    public function testMethodNotExists()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $this->assertFalse($subject->methodExists('missingFunction'));
    }

    public function testDynamicMethodExists()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->addDynamicMethod('getFooAnotherWay', 'getFoo', 'ExtendableTestExampleBehaviorClass1');

        $this->assertTrue($subject->methodExists('getFooAnotherWay'));
    }

    public function testGetClassMethods()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->addDynamicMethod('getFooAnotherWay', 'getFoo', 'ExtendableTestExampleBehaviorClass1');
        $methods = $subject->getClassMethods();

        $this->assertContains('extend', $methods);
        $this->assertContains('getFoo', $methods);
        $this->assertContains('getFooAnotherWay', $methods);
        $this->assertNotContains('missingFunction', $methods);
    }

    public function testIsInstanceOf()
    {
        $subject1 = new ExtendableTestExampleExtendableClass;
        $subject2 = new ExtendableTestExampleExtendableSoftImplementFakeClass;
        $subject3 = new ExtendableTestExampleExtendableSoftImplementRealClass;

        $this->assertTrue($subject1->isClassInstanceOf(ExampleExtendableInterface::class));
        $this->assertFalse($subject2->isClassInstanceOf(ExampleExtendableInterface::class));
        $this->assertTrue($subject3->isClassInstanceOf(ExampleExtendableInterface::class));
    }

    public function testDynamicExtendOverridesMethod()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $this->assertEquals('foo', $subject->getFoo());

        $subject->extendClassWith('ExtendableTestExampleBehaviorClass2');
        $this->assertEquals('bar', $subject->getFoo());
    }

    public function testDynamicExtendOverrideAsExtension()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $subject->extendClassWith('ExtendableTestExampleBehaviorClass2');

        // Default call resolves to the last registered behavior
        $this->assertEquals('bar', $subject->getFoo());

        // asExtension can still reach the original behavior
        $this->assertEquals('foo', $subject->asExtension('ExtendableTestExampleBehaviorClass1')->getFoo());
        $this->assertEquals('bar', $subject->asExtension('ExtendableTestExampleBehaviorClass2')->getFoo());
    }

    public function testMultipleBehaviorsMethodPriority()
    {
        $subject = new ExtendableTestExampleExtendableMultiBehaviorClass;

        // BehaviorClass2 is last in $implement, so it wins
        $this->assertEquals('bar', $subject->getFoo());

        // Both behaviors are still accessible directly
        $this->assertEquals('foo', $subject->asExtension('ExtendableTestExampleBehaviorClass1')->getFoo());
        $this->assertEquals('bar', $subject->asExtension('ExtendableTestExampleBehaviorClass2')->getFoo());
    }

    public function testDynamicExtendOverridesImplementMethod()
    {
        $subject = new ExtendableTestExampleExtendableMultiBehaviorClass;
        $this->assertEquals('bar', $subject->getFoo());

        // Dynamic extension overrides both implemented behaviors
        $subject->extendClassWith('ExtendableTestExampleBehaviorClass3');
        $this->assertEquals('baz', $subject->getFoo());

        // All three behaviors remain accessible via asExtension
        $this->assertEquals('foo', $subject->asExtension('ExtendableTestExampleBehaviorClass1')->getFoo());
        $this->assertEquals('bar', $subject->asExtension('ExtendableTestExampleBehaviorClass2')->getFoo());
        $this->assertEquals('baz', $subject->asExtension('ExtendableTestExampleBehaviorClass3')->getFoo());
    }

    public function testSetProtectedExtensionPropertyThrowsBadMethodCall()
    {
        $subject = new ExtendableTestExampleExtendableClass;
        $this->expectException(BadMethodCallException::class);
        $subject->extensionHidden = [];
    }
}

//
// Test classes
//

interface ExampleExtendableInterface
{
    public function hasPanda();
}

/**
 * Example behavior classes
 */
class ExtendableTestExampleBehaviorClass1 extends ExtensionBase
{
    public $behaviorAttribute;

    public function getFoo()
    {
        return 'foo';
    }

    public static function getStaticBar()
    {
        return 'bar';
    }

    public static function vanillaIceIce()
    {
        return 'cream';
    }

    public function hasPanda()
    {
        return true;
    }
}

class ExtendableTestExampleBehaviorClass2 extends ExtensionBase
{
    public $behaviorAttribute;

    public function getFoo()
    {
        return 'bar';
    }
}

/*
 * Example class that has an invalid implementation
 */
class ExtendableTestInvalidExtendableClass extends Extendable
{
    public $implement = 24;

    public $classAttribute;
}

/*
 * Example class that has extensions enabled
 */
class ExtendableTestExampleExtendableClass extends Extendable
{
    public $implement = ['ExtendableTestExampleBehaviorClass1'];

    public $classAttribute;

    protected $protectedFoo = 'bar';

    public static function vanillaIceIce()
    {
        return 'baby';
    }

    protected function protectedBar()
    {
        return 'foo';
    }

    protected static function protectedMars()
    {
        return 'bar';
    }

    public function getProtectedFooAttribute()
    {
        return $this->protectedFoo;
    }
}

/**
 * ExtendableTestExampleImplementableClass
 */
class ExtendableTestExampleImplementableClass extends Extendable
{
    public $implement = ['ExtendableTestExampleBehaviorClass1'];
}

/**
 * A normal class without extensions enabled
 */
class ExtendableTestExampleClass
{
    public static function getName()
    {
        return 'october';
    }
}

/*
 * Example class with soft implement failure
 */
class ExtendableTestExampleExtendableSoftImplementFakeClass extends Extendable
{
    public $implement = ['@RabbleRabbleRabble'];

    public static function getStatus()
    {
        return 'working';
    }
}

/*
 * Example class with soft implement success
 */
class ExtendableTestExampleExtendableSoftImplementRealClass extends Extendable
{
    public $implement = ['@ExtendableTestExampleBehaviorClass1'];
}

/*
 * Example class with soft implement hybrid
 */
class ExtendableTestExampleExtendableSoftImplementComboClass extends Extendable
{
    public $implement = [
        'ExtendableTestExampleBehaviorClass1',
        '@ExtendableTestExampleBehaviorClass2',
        '@RabbleRabbleRabble'
    ];
}

/*
 * Example class that has extensions enabled using dot notation
 */
class ExtendableTestExampleExtendableClassDotNotation extends Extendable
{
    public $implement = ['ExtendableTest.ExampleBehaviorClass1'];

    public $classAttribute;

    protected $protectedFoo = 'bar';

    public static function vanillaIceIce()
    {
        return 'baby';
    }

    protected function protectedBar()
    {
        return 'foo';
    }

    protected static function protectedMars()
    {
        return 'bar';
    }

    public function getProtectedFooAttribute()
    {
        return $this->protectedFoo;
    }
}

class ExtendableTestExampleBehaviorClass3 extends ExtensionBase
{
    public function getFoo()
    {
        return 'baz';
    }
}

/*
 * Example class with multiple behaviors that define the same method
 */
class ExtendableTestExampleExtendableMultiBehaviorClass extends Extendable
{
    public $implement = [
        'ExtendableTestExampleBehaviorClass1',
        'ExtendableTestExampleBehaviorClass2',
    ];
}

/*
 * Add namespaced aliases for dot notation test
 */
class_alias('ExtendableTestExampleBehaviorClass1', 'ExtendableTest\\ExampleBehaviorClass1');
class_alias('ExtendableTestExampleBehaviorClass2', 'ExtendableTest\\ExampleBehaviorClass2');
