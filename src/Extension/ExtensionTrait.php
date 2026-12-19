<?php namespace October\Rain\Extension;

/**
 * ExtensionTrait allows for "private traits"
 *
 * @package october\extension
 * @see October\Rain\Extension\ExtensionBase
 * @author Alexey Bobkov, Samuel Georges
 */
trait ExtensionTrait
{
    /**
     * @var string extendableStaticCalledClass is the calling class when using a static method.
     */
    public static $extendableStaticCalledClass = null;

    /**
     * @var array extensionHidden are properties and methods that cannot be accessed.
     */
    protected $extensionHidden = [
        'methods' => ['extensionIsHiddenProperty', 'extensionIsHiddenMethod', 'extensionGetHiddenMethods'],
        'properties' => []
    ];

    /**
     * @var array extensionClassParents caches class_parents() per extension class
     */
    protected static $extensionClassParents = [];

    /**
     * extensionApplyInitCallbacks
     */
    public function extensionApplyInitCallbacks()
    {
        if (empty(Container::$extensionCallbacks)) {
            return;
        }

        $classes = self::$extensionClassParents[static::class]
            ??= array_merge([static::class], class_parents($this));

        foreach ($classes as $class) {
            if (isset(Container::$extensionCallbacks[$class]) && is_array(Container::$extensionCallbacks[$class])) {
                foreach (Container::$extensionCallbacks[$class] as $callback) {
                    call_user_func($callback, $this);
                }
            }
        }
    }

    /**
     * extensionExtendCallback is a helper method for `::extend()` static method
     * @param  callable $callback
     * @return void
     */
    public static function extensionExtendCallback($callback)
    {
        $class = get_called_class();
        if (
            !isset(Container::$extensionCallbacks[$class]) ||
            !is_array(Container::$extensionCallbacks[$class])
        ) {
            Container::$extensionCallbacks[$class] = [];
        }

        Container::$extensionCallbacks[$class][] = $callback;
    }

    /**
     * extensionHideMethod
     */
    protected function extensionHideMethod($name)
    {
        $this->extensionHidden['methods'][] = $name;
    }

    /**
     * extensionHideProperty
     */
    protected function extensionHideProperty($name)
    {
        $this->extensionHidden['properties'][] = $name;
    }

    /**
     * extensionGetHiddenMethods returns the list of hidden method names
     */
    public function extensionGetHiddenMethods(): array
    {
        return $this->extensionHidden['methods'];
    }

    /**
     * extensionIsHiddenMethod
     */
    public function extensionIsHiddenMethod($name)
    {
        return in_array($name, $this->extensionHidden['methods']);
    }

    /**
     * extensionIsHiddenProperty
     */
    public function extensionIsHiddenProperty($name)
    {
        return in_array($name, $this->extensionHidden['properties']);
    }

    /**
     * getCalledExtensionClass
     */
    public static function getCalledExtensionClass()
    {
        return self::$extendableStaticCalledClass;
    }
}
