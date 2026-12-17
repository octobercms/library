<?php

use October\Rain\Resize\Resizer;

/**
 * ResizerTest
 */
class ResizerTest extends TestCase
{
    /**
     * @var string tempPath holds the source and resized images
     */
    protected $tempPath;

    /**
     * setUp creates a 100 x 50 source image
     */
    public function setUp(): void
    {
        $this->tempPath = sys_get_temp_dir() . '/october-resizer-test-' . uniqid();
        mkdir($this->tempPath);

        imagepng(imagecreatetruecolor(100, 50), $this->tempPath . '/source.png');
    }

    /**
     * tearDown removes the images
     */
    public function tearDown(): void
    {
        array_map('unlink', glob($this->tempPath . '/*'));
        rmdir($this->tempPath);
    }

    /**
     * testUpscale enlarges an image smaller than the dimensions by default
     * @dataProvider provideModes
     */
    public function testUpscale(string $mode, array $upscaled)
    {
        $this->assertEquals($upscaled, $this->resize($mode, 400, 400, []));
    }

    /**
     * testUpscaleDisabled leaves an image smaller than the dimensions at its size
     * @dataProvider provideModes
     */
    public function testUpscaleDisabled(string $mode, array $upscaled, array $kept)
    {
        $this->assertEquals($kept, $this->resize($mode, 400, 400, ['upscale' => false]));
    }

    /**
     * testUpscaleDisabledStillShrinks resizes an image larger than the dimensions as usual
     * @dataProvider provideModes
     */
    public function testUpscaleDisabledStillShrinks(string $mode, array $upscaled, array $kept, array $shrunk)
    {
        $this->assertEquals($shrunk, $this->resize($mode, 50, 50, ['upscale' => false]));
        $this->assertEquals($shrunk, $this->resize($mode, 50, 50, []));
    }

    /**
     * provideModes as the mode with the 400 x 400 size by default and without upscale, then the 50 x 50 size
     */
    public function provideModes(): array
    {
        return [
            'auto' => ['auto', [400, 200], [100, 50], [50, 25]],
            'fit' => ['fit', [400, 200], [100, 50], [50, 25]],
            'exact' => ['exact', [400, 400], [100, 50], [50, 50]],
            'portrait' => ['portrait', [800, 400], [100, 50], [100, 50]],
            'landscape' => ['landscape', [400, 200], [100, 50], [50, 25]],
            'cover' => ['cover', [400, 400], [50, 50], [50, 50]],
            'crop' => ['crop', [400, 400], [50, 50], [50, 50]],
        ];
    }

    /**
     * resize the source image and return the width and height of the result
     */
    protected function resize(string $mode, int $width, int $height, array $options): array
    {
        $targetPath = $this->tempPath . '/resized.png';

        Resizer::open($this->tempPath . '/source.png')
            ->resize($width, $height, ['mode' => $mode] + $options)
            ->save($targetPath);

        return array_slice(getimagesize($targetPath), 0, 2);
    }
}
