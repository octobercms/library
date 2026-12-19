<?php namespace October\Rain\Extension;

use ReflectionClass;
use ReflectionMethod;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use BadMethodCallException;
use Exception;

/**
 * ExtendableTrait trait is used when access to the underlying base class
 * is not available, such as classes that belong to the foundation
 * framework (Laravel). It is currently used by the Controller and
 * Model classes.
 *
 * @package october\extension
 * @see \October\Rain\Extension\Extendable
 * @author Alexey Bobkov, Samuel Georges
 */
trait ExtendableTrait
{
    /**
     * @var array extensionData contains class reflection information, including behaviors
     */
    protected $extensionData = [
        'extensions' => [],
        'methods' => [],
        'dynamicMethods' => [],
        'dynamicProperties' => []
    ];

    /**
     * @var array extendableStaticMethods is a collection of static methods used by behaviors
     */
    protected static $extendableStaticMethods = [];

    /**
     * @var array extendableClassParents caches class_parents() results per class
     */
    protected static $extendableClassParents = [];

    /**
     * @var array extendableClassMethods caches public method maps per extension class
     */
    protected static $extendableClassMethods = [];

    /**
     * @var array extendableAccessibleProperties caches property visibility per class and name
     */
    protected static $extendableAccessibleProperties = [];

    /**
     * @var array extendableParentMagic caches parent magic method availability per class
     */
    protected static $extendableParentMagic = [];

    /**
     * extendableConstruct should be called as part of the constructor
     */
    public function extendableConstruct()
    {
        // Apply init callbacks
        if (!empty(Container::$classCallbacks)) {
            $classes = self::$extendableClassParents[static::class]
                ??= array_merge([static::class], class_parents(static::class));

            foreach ($classes as $class) {
                if (isset(Container::$classCallbacks[$class]) && is_array(Container::$classCallbacks[$class])) {
                    foreach (Container::$classCallbacks[$class] as $callback) {
                        call_user_func($callback, $this);
                    }
                }
            }
        }

        // Apply extensions
        foreach ($this->extensionExtractImplements() as $useClass) {
            // Previously soft implemented behaviors started with @ (backward compatibility)
            if (substr($useClass, 0, 1) === '@') {
                $useClass = substr($useClass, 1);
            }

            if (!class_exists($useClass)) {
                continue;
            }

            $this->extendClassWith($useClass);
        }
    }

    /**
     * extendableDestruct should be called when serializing the object
     */
    public function extendableDestruct()
    {
        $this->extensionData = [
            'extensions' => [],
            'methods' => [],
            'dynamicMethods' => [],
            'dynamicProperties' => []
        ];
    }

    /**
     * extendableExtendCallback is a helper method for `::extend()` static method
     * @param  callable $callback
     * @return void
     */
    public static function extendableExtendCallback($callback)
    {
        $class = get_called_class();
        if (
            !isset(Container::$classCallbacks[$class]) ||
            !is_array(Container::$classCallbacks[$class])
        ) {
            Container::$classCallbacks[$class] = [];
        }

        Container::$classCallbacks[$class][] = $callback;
    }

    /**
     * extensionExtractImplements will return classes to implement.
     */
    protected function extensionExtractImplements(): array
    {
        if (!$this->implement) {
            return [];
        }

        if (is_string($this->implement)) {
            $uses = explode(',', $this->implement);
        }
        elseif (is_array($this->implement)) {
            $uses = $this->implement;
        }
        else {
            throw new Exception(sprintf('Class %s contains an invalid $implement value', static::class));
        }

        foreach ($uses as &$use) {
            $use = str_replace('.', '\\', trim($use));
        }

        return $uses;
    }

    /**
     * extensionExtractMethods extracts the available methods from a behavior and adds it
     * to the list of callable methods
     * @param  string $extensionName
     * @param  object $extensionObject
     * @return void
     */
    protected function extensionExtractMethods($extensionName, $extensionObject)
    {
        if (!method_exists($extensionObject, 'extensionIsHiddenMethod')) {
            throw new Exception(sprintf(
                'Extension %s should inherit October\Rain\Extension\ExtensionBase or implement October\Rain\Extension\ExtensionTrait.',
                $extensionName
            ));
        }

        if (!isset(self::$extendableClassMethods[$extensionName])) {
            $map = [];
            foreach (get_class_methods($extensionName) as $methodName) {
                if ($methodName !== '__construct') {
                    $map[$methodName] = $extensionName;
                }
            }
            self::$extendableClassMethods[$extensionName] = $map;
        }

        $methods = self::$extendableClassMethods[$extensionName];

        if (method_exists($extensionObject, 'extensionGetHiddenMethods')) {
            foreach ($extensionObject->extensionGetHiddenMethods() as $hiddenMethod) {
                unset($methods[$hiddenMethod]);
            }
        }
        else {
            foreach ($methods as $methodName => $_) {
                if ($extensionObject->extensionIsHiddenMethod($methodName)) {
                    unset($methods[$methodName]);
                }
            }
        }

        if ($methods) {
            $this->extensionData['methods'] = $this->extensionData['methods']
                ? array_merge($this->extensionData['methods'], $methods)
                : $methods;
        }
    }

    /**
     * addDynamicMethod programmatically adds a method to the extendable class
     * @param string   $dynamicName
     * @param callable $method
     * @param string   $extension
     */
    public function addDynamicMethod($dynamicName, $method, $extension = null)
    {
        if (
            is_string($method) &&
            $extension &&
            ($extensionObj = $this->getClassExtension($extension))
        ) {
            $method = [$extensionObj, $method];
        }

        $this->extensionData['dynamicMethods'][$dynamicName] = $method;
    }

    /**
     * addDynamicProperty programmatically adds a property to the extendable class
     * @param string $dynamicName
     * @param string $value
     */
    public function addDynamicProperty($dynamicName, $value = null)
    {
        if (
            property_exists($this, $dynamicName) ||
            array_key_exists($dynamicName, $this->extensionData['dynamicProperties'])
        ) {
            return;
        }

        $this->extensionData['dynamicProperties'][$dynamicName] = $value;
    }

    /**
     * extendClassWith dynamically extends a class with a specified behavior
     * @param  string $extensionName
     * @return void
     */
    public function extendClassWith($extensionName)
    {
        if (!strlen($extensionName)) {
            return;
        }

        $extensionName = str_replace('.', '\\', trim($extensionName));

        if (isset($this->extensionData['extensions'][$extensionName])) {
            throw new Exception(sprintf(
                'Class %s has already been extended with %s',
                static::class,
                $extensionName
            ));
        }

        $this->extensionData['extensions'][$extensionName] = $extensionObject = new $extensionName($this);
        $this->extensionExtractMethods($extensionName, $extensionObject);
        $extensionObject->extensionApplyInitCallbacks();
    }

    /**
     * isClassExtendedWith checks if extendable class is extended with a behavior object
     * @param  string $name Fully qualified behavior name
     * @return boolean
     */
    public function isClassExtendedWith($name)
    {
        $name = str_replace('.', '\\', trim($name));
        return isset($this->extensionData['extensions'][$name]);
    }

    /**
     * implementClassWith will implement an extension using non-interference and should
     * be used with the static extend() method.
     */
    public function implementClassWith($extensionName)
    {
        $extensionName = str_replace('.', '\\', trim($extensionName));

        if (in_array($extensionName, $this->extensionExtractImplements())) {
            return;
        }

        $this->implement[] = $extensionName;
    }

    /**
     * isClassInstanceOf checks if the class implements the supplied interface methods.
     */
    public function isClassInstanceOf($interface): bool
    {
        $classMethods = $this->getClassMethods();

        if (is_string($interface) && !interface_exists($interface)) {
            throw new Exception(sprintf(
                'Interface %s does not exist',
                $interface
            ));
        }

        $interfaceMethods = (array) get_class_methods($interface);
        foreach ($interfaceMethods as $methodName) {
            if (!in_array($methodName, $classMethods)) {
                return false;
            }
        }

        return true;
    }

    /**
     * getClassExtension returns a behavior object from an extendable class, example:
     *
     *     $this->getClassExtension('Backend.Behaviors.FormController')
     *
     * @param  string $name Fully qualified behavior name
     * @return mixed
     */
    public function getClassExtension($name)
    {
        $name = str_replace('.', '\\', trim($name));
        return $this->extensionData['extensions'][$name] ?? null;
    }

    /**
     * asExtension is short hand for `getClassExtension()` method, except takes the short
     * extension name, example:
     *
     *     $this->asExtension('FormController')
     *
     * @param  string $shortName
     * @return mixed
     */
    public function asExtension($shortName)
    {
        foreach ($this->extensionData['extensions'] as $class => $obj) {
            $pos = strrpos($class, '\\');
            if ($pos !== false && substr($class, $pos + 1) === $shortName) {
                return $obj;
            }
        }

        return $this->getClassExtension($shortName);
    }

    /**
     * methodExists checks if a method exists, extension equivalent of method_exists()
     * @param  string $name
     * @return boolean
     */
    public function methodExists($name)
    {
        return (
            method_exists($this, $name) ||
            isset($this->extensionData['methods'][$name]) ||
            isset($this->extensionData['dynamicMethods'][$name])
        );
    }

    /**
     * getClassMethods gets a list of class methods, extension equivalent of get_class_methods()
     * @return array
     */
    public function getClassMethods()
    {
        return array_values(array_unique(array_merge(
            get_class_methods($this),
            array_keys($this->extensionData['methods']),
            array_keys($this->extensionData['dynamicMethods'])
        )));
    }

    /**
     * getClassMethodAsReflector
     */
    public function getClassMethodAsReflector(string $name): ReflectionFunctionAbstract
    {
        $extendableMethod = $this->getExtendableMethodFromExtensions($name);
        if ($extendableMethod !== null) {
            return new ReflectionMethod($extendableMethod[0], $extendableMethod[1]);
        }

        $extendableDynamicMethod = $this->getExtendableMethodFromDynamicMethods($name);
        if ($extendableDynamicMethod !== null) {
            return new ReflectionFunction($extendableDynamicMethod);
        }

        return new ReflectionMethod($this, $name);
    }

    /**
     * getDynamicProperties returns all dynamic properties and their values
     * @return array ['property' => 'value']
     */
    public function getDynamicProperties()
    {
        return $this->extensionData['dynamicProperties'];
    }

    /**
     * propertyExists checks if a property exists, extension equivalent of `property_exists()`
     * @param  string $name
     * @return boolean
     */
    public function propertyExists($name)
    {
        if (property_exists($this, $name)) {
            return true;
        }

        foreach ($this->extensionData['extensions'] as $extensionObject) {
            if (
                property_exists($extensionObject, $name) &&
                $this->extendableIsAccessible($extensionObject, $name)
            ) {
                return true;
            }
        }

        if (array_key_exists($name, $this->extensionData['dynamicProperties'])) {
            return true;
        }

        return false;
    }

    /**
     * extendableIsAccessible checks if a property is accessible, property equivalent
     * of `is_callable()`
     * @param  mixed  $class
     * @param  string $propertyName
     * @return boolean
     */
    protected function extendableIsAccessible($class, $propertyName)
    {
        $className = is_object($class) ? $class::class : $class;

        if (!isset(self::$extendableAccessibleProperties[$className][$propertyName])) {
            $reflector = new ReflectionClass($className);
            $property = $reflector->getProperty($propertyName);
            self::$extendableAccessibleProperties[$className][$propertyName] = $property->isPublic();
        }

        return self::$extendableAccessibleProperties[$className][$propertyName];
    }

    /**
     * extendableHasParentMagic checks if the parent class defines a magic method, cached per class
     */
    protected static function extendableHasParentMagic(string $method): bool
    {
        if (!isset(self::$extendableParentMagic[self::class][$method])) {
            $parent = get_parent_class(self::class);
            self::$extendableParentMagic[self::class][$method] = ($parent !== false && method_exists($parent, $method));
        }

        return self::$extendableParentMagic[self::class][$method];
    }

    /**
     * extendableGet magic method for `__get()`
     * @param  string $name
     * @return string
     */
    public function extendableGet($name)
    {
        if ($this->extensionData['extensions']) {
            foreach ($this->extensionData['extensions'] as $extensionObject) {
                if (
                    property_exists($extensionObject, $name) &&
                    $this->extendableIsAccessible($extensionObject, $name)
                ) {
                    return $extensionObject->{$name};
                }
            }
        }

        // Getting a dynamic property
        if (
            $this->extensionData['dynamicProperties'] &&
            array_key_exists($name, $this->extensionData['dynamicProperties'])
        ) {
            return $this->extensionData['dynamicProperties'][$name];
        }

        if (self::extendableHasParentMagic('__get')) {
            return parent::__get($name);
        }
    }

    /**
     * extendableSet magic method for `__set()`
     * @param  string $name
     * @param  string $value
     * @return string
     */
    public function extendableSet($name, $value)
    {
        $found = false;

        // Spin over each extension to find it
        if ($this->extensionData['extensions']) {
            foreach ($this->extensionData['extensions'] as $extensionObject) {
                if (
                    !property_exists($extensionObject, $name) ||
                    !$this->extendableIsAccessible($extensionObject, $name)
                ) {
                    continue;
                }

                $extensionObject->{$name} = $value;
                $found = true;
            }
        }

        // Setting a dynamic property
        if (
            $this->extensionData['dynamicProperties'] &&
            array_key_exists($name, $this->extensionData['dynamicProperties'])
        ) {
            $this->extensionData['dynamicProperties'][$name] = $value;
            return;
        }

        // This targets trait usage in particular
        if (self::extendableHasParentMagic('__set')) {
            parent::__set($name, $value);
            $found = true;
        }

        // Undefined property, throw an exception to catch it
        if (!$found) {
            throw new BadMethodCallException(sprintf(
                'Call to undefined property %s::%s',
                static::class,
                $name
            ));
        }
    }

    /**
     * extendableCall magic method for `__call()`
     * @param  string $name
     * @param  array  $params
     * @return mixed
     */
    public function extendableCall($name, $params = null)
    {
        $callable = $this->getExtendableMethodFromExtensions($name);

        if ($callable === null) {
            $callable = $this->getExtendableMethodFromDynamicMethods($name);
        }

        if ($callable !== null) {
            return call_user_func_array($callable, $params);
        }

        if (self::extendableHasParentMagic('__call')) {
            return parent::__call($name, $params);
        }

        throw new BadMethodCallException(sprintf(
            'Call to undefined method %s::%s()',
            static::class,
            $name
        ));
    }

    /**
     * extendableCallStatic magic method for `__callStatic()`
     * @param  string $name
     * @param  array  $params
     * @return mixed
     */
    public static function extendableCallStatic($name, $params = null)
    {
        $className = get_called_class();

        if (!array_key_exists($className, self::$extendableStaticMethods)) {
            self::$extendableStaticMethods[$className] = [];

            $class = new ReflectionClass($className);
            $defaultProperties = $class->getDefaultProperties();
            if (
                array_key_exists('implement', $defaultProperties) &&
                ($implement = $defaultProperties['implement'])
            ) {
                // Apply extensions
                if (is_string($implement)) {
                    $uses = explode(',', $implement);
                }
                elseif (is_array($implement)) {
                    $uses = $implement;
                }
                else {
                    throw new Exception(sprintf('Class %s contains an invalid $implement value', $className));
                }

                foreach ($uses as $use) {
                    $useClassName = str_replace('.', '\\', trim($use));

                    $useClass = new ReflectionClass($useClassName);
                    $staticMethods = $useClass->getMethods(ReflectionMethod::IS_STATIC);
                    foreach ($staticMethods as $method) {
                        self::$extendableStaticMethods[$className][$method->getName()] = $useClassName;
                    }
                }
            }
        }

        if (isset(self::$extendableStaticMethods[$className][$name])) {
            $extension = self::$extendableStaticMethods[$className][$name];

            if (method_exists($extension, $name) && is_callable([$extension, $name])) {
                $extension::$extendableStaticCalledClass = $className;
                $result = forward_static_call_array(array($extension, $name), $params);
                $extension::$extendableStaticCalledClass = null;
                return $result;
            }
        }

        // $parent = get_parent_class($className);
        // if ($parent !== false && method_exists($parent, '__callStatic')) {
        //    return parent::__callStatic($name, $params);
        // }

        throw new BadMethodCallException(sprintf(
            'Call to undefined method %s::%s()',
            $className,
            $name
        ));
    }

    /**
     * getExtendableMethodFromExtensions
     */
    protected function getExtendableMethodFromExtensions(string $name): ?array
    {
        if (!isset($this->extensionData['methods'][$name])) {
            return null;
        }

        $extension = $this->extensionData['methods'][$name];
        $extensionObject = $this->extensionData['extensions'][$extension];

        if (!method_exists($extension, $name) || !is_callable([$extensionObject, $name])) {
            return null;
        }

        return [$extensionObject, $name];
    }

    /**
     * getExtendableMethodFromDynamicMethods
     */
    protected function getExtendableMethodFromDynamicMethods(string $name): ?callable
    {
        if (!isset($this->extensionData['dynamicMethods'][$name])) {
            return null;
        }

        $dynamicCallable = $this->extensionData['dynamicMethods'][$name];

        if (!is_callable($dynamicCallable)) {
            return null;
        }

        return $dynamicCallable;
    }

    /**
     * @deprecated use \October\Rain\Extension\Container::clearExtensions()
     */
    public static function clearExtendedClasses()
    {
        Container::clearExtensions();
    }
}
