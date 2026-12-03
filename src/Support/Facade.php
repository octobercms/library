<?php namespace October\Rain\Support;

use Illuminate\Support\Facades\Facade as FacadeParent;

/**
 * Facade base class
 *
 * @package october\support
 * @author Alexey Bobkov, Samuel Georges
 */
class Facade extends FacadeParent
{
    /**
     * defaultAliases gets the application default aliases.
     * @return \Illuminate\Support\Collection
     */
    public static function defaultAliases()
    {
        return parent::defaultAliases()->merge([
            'Model' => \October\Rain\Database\Model::class,
            'Event' => \October\Rain\Support\Facades\Event::class,
            'Mail' => \October\Rain\Support\Facades\Mail::class,
            'File' => \October\Rain\Support\Facades\File::class,
            'Config' => \October\Rain\Support\Facades\Config::class,
            'Seeder' => \October\Rain\Database\Updates\Seeder::class,
            'Input' => \October\Rain\Support\Facades\Input::class,
            'Str' => \October\Rain\Support\Str::class,
        ]);
    }
}
