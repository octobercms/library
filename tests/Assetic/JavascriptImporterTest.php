<?php

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Facade;
use October\Rain\Assetic\Asset\FileAsset;
use October\Rain\Assetic\Filter\JavascriptImporter;
use October\Rain\Filesystem\Filesystem;

class JavascriptImporterTest extends TestCase
{
    protected $directory;

    protected $facadeApplication;

    protected function setUp(): void
    {
        parent::setUp();

        if (!class_exists('File')) {
            class_alias(\October\Rain\Support\Facades\File::class, 'File');
        }

        $this->facadeApplication = Facade::getFacadeApplication();
        $app = new Container;
        $app->instance('files', new Filesystem);
        Facade::clearResolvedInstance('files');
        Facade::setFacadeApplication($app);

        $this->directory = sys_get_temp_dir().'/rain-js-import-'.bin2hex(random_bytes(8));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);

        Facade::clearResolvedInstance('files');
        Facade::setFacadeApplication($this->facadeApplication);

        parent::tearDown();
    }

    public function testIncludesScriptsWithAndWithoutExtension()
    {
        $this->writeFile('assets/js/app.js', "/*\n=include lib/first\n=require ../vendor/second.js\n*/\nvar app = 1;\n");
        $this->writeFile('assets/js/lib/first.js', 'var first = 1;');
        $this->writeFile('assets/vendor/second.js', 'var second = 1;');

        $result = $this->asset('assets/js/app.js')->dump();

        $this->assertStringContainsString('var first = 1;', $result);
        $this->assertStringContainsString('var second = 1;', $result);
        $this->assertStringContainsString('var app = 1;', $result);
    }

    public function testIncludesScriptWithUppercaseExtension()
    {
        $this->writeFile('assets/js/app.js', "/*\n=include lib/LEGACY.JS\n*/\n");
        $this->writeFile('assets/js/lib/LEGACY.JS', 'var legacy = 1;');

        $this->assertStringContainsString('var legacy = 1;', $this->asset('assets/js/app.js')->dump());
    }

    public function testIncludeSkipsFilesThatAreNotScripts()
    {
        $this->writeFile('.env', 'APP_KEY=secret-env-value');
        $this->writeFile('config/database.php', '<?php return ["password" => "secret-config-value"];');
        $this->writeFile('assets/js/notes.txt', 'secret-text-value');
        $this->writeFile('assets/js/app.js', implode("\n", [
            '/*',
            '=include ../../.env',
            '=include ../../config/database.php',
            '=include notes.txt',
            '*/',
            'var app = 1;',
            '',
        ]));

        $result = $this->asset('assets/js/app.js')->dump();

        $this->assertStringNotContainsString('secret-env-value', $result);
        $this->assertStringNotContainsString('secret-config-value', $result);
        $this->assertStringNotContainsString('secret-text-value', $result);
        $this->assertStringContainsString("File '../../.env' not found in app.js", $result);
        $this->assertStringContainsString('var app = 1;', $result);
    }

    public function testRequireRejectsFilesThatAreNotScripts()
    {
        $this->writeFile('.env', 'APP_KEY=secret-env-value');
        $this->writeFile('assets/js/app.js', "/*\n=require ../../.env\n*/\n");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("File '../../.env' not found in app.js");
        $this->asset('assets/js/app.js')->dump();
    }

    public function testNestedIncludeSkipsFilesThatAreNotScripts()
    {
        $this->writeFile('.env', 'APP_KEY=secret-env-value');
        $this->writeFile('assets/js/app.js', "/*\n=include lib/nested.js\n*/\n");
        $this->writeFile('assets/js/lib/nested.js', "/*\n=include ../../../.env\n*/\nvar nested = 1;\n");

        $result = $this->asset('assets/js/app.js')->dump();

        $this->assertStringNotContainsString('secret-env-value', $result);
        $this->assertStringContainsString('var nested = 1;', $result);
    }

    public function testIncludeSkipsScriptNamedLinkToAnotherFileType()
    {
        $this->writeFile('.env', 'APP_KEY=secret-env-value');
        $this->writeFile('assets/js/app.js', "/*\n=include linked.js\n*/\n");

        if (!@symlink($this->directory.'/.env', $this->directory.'/assets/js/linked.js')) {
            $this->markTestSkipped('Symbolic links are not available on this system.');
        }

        $this->assertStringNotContainsString('secret-env-value', $this->asset('assets/js/app.js')->dump());
    }

    protected function writeFile($name, $content)
    {
        $path = $this->directory.'/'.$name;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
        return $path;
    }

    protected function asset($name)
    {
        return new FileAsset($this->directory.'/'.$name, [new JavascriptImporter], $this->directory, $name);
    }
}
