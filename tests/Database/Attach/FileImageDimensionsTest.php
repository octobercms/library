<?php

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;
use October\Rain\Database\Attach\File;
use October\Rain\Database\Model;

class FileImageDimensionsTest extends TestCase
{
    protected $path;
    protected $files;
    protected $container;
    protected $facadeApplication;
    protected $dispatcher;
    protected $resolver;
    protected $savedStatics = [];

    public function setUp(): void
    {
        parent::setUp();
        if (!class_exists('File')) {
            class_alias(\October\Rain\Support\Facades\File::class, 'File');
        }
        if (!class_exists('Cache')) {
            class_alias(\Illuminate\Support\Facades\Cache::class, 'Cache');
        }
        $this->container = Container::getInstance();
        $this->facadeApplication = Facade::getFacadeApplication();
        $this->dispatcher = Model::getEventDispatcher();
        $this->resolver = Model::getConnectionResolver();
        foreach ([[Facade::class, 'resolvedInstance'], [Model::class, 'booted'], [Model::class, 'eventsBooted']] as [$class, $name]) {
            $property = new ReflectionProperty($class, $name);
            $this->savedStatics[] = [$property, $property->getValue()];
            $property->setValue(null, []);
        }

        $this->path = sys_get_temp_dir().'/rain-file-dimensions-'.uniqid();
        $this->files = new Filesystem;
        $this->files->makeDirectory($this->path.'/uploads', 0755, true);
        $app = new Container;
        Container::setInstance($app);
        Facade::setFacadeApplication($app);
        $app->instance('files', $this->files);
        $app->instance('cache', new FileImageDimensionsCache);
        $capsule = new Manager($app);
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $capsule->setEventDispatcher(new Dispatcher($app));
        $capsule->bootEloquent();
    }

    public function tearDown(): void
    {
        $this->files->deleteDirectory($this->path);
        Container::setInstance($this->container);
        Facade::setFacadeApplication($this->facadeApplication);
        if ($this->resolver) {
            Model::setConnectionResolver($this->resolver);
        }
        else {
            Model::unsetConnectionResolver();
        }
        if ($this->dispatcher) {
            Model::setEventDispatcher($this->dispatcher);
        }
        else {
            Model::unsetEventDispatcher();
        }
        foreach ($this->savedStatics as [$property, $value]) {
            $property->setValue(null, $value);
        }
        parent::tearDown();
    }

    public function testMissingLocalAndRemoteImagesReturnNullDimensions()
    {
        foreach ([true, false] as $local) {
            $file = $this->makeFile($local);
            $this->assertNull($file->width);
            $this->assertNull($file->height);
        }
    }

    public function testExistingLocalImageReturnsDimensions()
    {
        $file = $this->makeFile(true);
        $target = $file->root.'/'.$file->getDiskPath();
        $this->files->makeDirectory(dirname($target), 0755, true);
        imagepng(imagecreatetruecolor(4, 3), $target);

        $this->assertSame(4, $file->width);
        $this->assertSame(3, $file->height);
    }

    protected function makeFile($local)
    {
        $file = new FileImageDimensionsEntry;
        $file->local = $local;
        $file->root = $this->path.'/uploads';
        $file->disk = new FileImageDimensionsDisk;
        $file->file_name = 'photo.png';
        $file->disk_name = 'abc123def456ghi.png';
        return $file;
    }
}

class FileImageDimensionsEntry extends File
{
    public $local;
    public $root;
    public $disk;

    protected function isLocalStorage()
    {
        return $this->local;
    }

    protected function getLocalRootPath()
    {
        return $this->root;
    }

    public function getDisk()
    {
        return $this->disk;
    }
}

class FileImageDimensionsDisk
{
    public function exists($path)
    {
        return false;
    }

    public function __call($method, $args)
    {
        throw new RuntimeException("Remote disk {$method}() called for a missing file.");
    }
}

class FileImageDimensionsCache
{
    public function memo()
    {
        return $this;
    }

    public function rememberForever($key, $callback)
    {
        return $callback();
    }
}
