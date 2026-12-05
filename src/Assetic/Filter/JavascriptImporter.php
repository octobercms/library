<?php namespace October\Rain\Assetic\Filter;

use File;
use October\Rain\Assetic\Asset\AssetInterface;
use October\Rain\Assetic\Filter\FilterInterface;
use RuntimeException;

/**
 * JavascriptImporter importer JS Filter
 * Class used to import referenced javascript files, inside comments.
 *
 * =include library/jquery.js;
 * =require library/jquery.js;
 *
 * @package october/assetic
 * @author Alexey Bobkov, Samuel Georges
 */
class JavascriptImporter implements FilterInterface
{
    /**
     * @var string Location of where the processed JS script resides.
     */
    protected $scriptPath;

    /**
     * @var string File name for the processed JS script.
     */
    protected $scriptFile;

    /**
     * @var array Cache of required files.
     */
    protected $includedFiles = [];

    /**
     * @var array Variables defined by this script.
     */
    protected $definedVars = [];

    /**
     * filterLoad
     */
    public function filterLoad(AssetInterface $asset): void
    {
    }

    /**
     * filterDump
     */
    public function filterDump(AssetInterface $asset): void
    {
        $this->scriptPath = dirname($asset->getSourceRoot() . '/' . $asset->getSourcePath());
        $this->scriptFile = basename($asset->getSourcePath());

        $asset->setContent($this->parse($asset->getContent()));
    }

    /**
     * Process JS imports inside a string of javascript
     * @param string $content JS code to process.
     * @return string Processed JS.
     */
    protected function parse(string $content): string
    {
        $macros = [];
        $imported = '';

        // Look for: /* comments */
        if (!preg_match_all('@/\*(.*)\*/@msU', $content, $matches)) {
            return $content;
        }

        foreach ($matches[1] as $macro) {
            // Look for: =include something
            if (!preg_match_all('/=([^\\s]*)\\s(.*)\n/', $macro, $matches2)) {
                continue;
            }

            foreach ($matches2[1] as $index => $macroName) {
                $method = 'directive' . ucfirst(strtolower($macroName));

                if (method_exists($this, $method)) {
                    $imported .= $this->$method($matches2[2][$index]);
                }
            }
        }

        return $imported . $content;
    }

    /**
     * Directive to process script includes
     */
    protected function directiveInclude(string $data, bool $required = false): string
    {
        $require = explode(',', $data);
        $result = "";

        foreach ($require as $script) {
            $script = trim($script);

            if (!File::extension($script)) {
                $script = $script . '.js';
            }

            $scriptPath = realpath($this->scriptPath . '/' . $script);
            if (!File::isFile($scriptPath) || strtolower(File::extension($scriptPath)) !== 'js') {
                $errorMsg = sprintf("File '%s' not found in %s", $script, $this->scriptFile);
                if ($required) {
                    throw new RuntimeException($errorMsg);
                }

                $result .= '/* ' . $errorMsg . ' */' . PHP_EOL;
                continue;
            }

            /*
             * Exclude duplicates
             */
            if (in_array($script, $this->includedFiles)) {
                continue;
            }

            $this->includedFiles[] = $script;

            /*
             * Nested parsing
             */
            $oldScriptPath = $this->scriptPath;
            $oldScriptFile = $this->scriptFile;

            $this->scriptPath = dirname($scriptPath);
            $this->scriptFile = basename($scriptPath);

            $content = File::get($scriptPath);
            $content = $this->parse($content) . PHP_EOL;

            $this->scriptPath = $oldScriptPath;
            $this->scriptFile = $oldScriptFile;

            /*
             * Parse in "magic constants"
             */
            $content = str_replace(
                ['__DATE__', '__FILE__'],
                [date("D M j G:i:s T Y"), $script],
                $content
            );

            $result .= $content;
        }

        return $result;
    }

    /**
     * Directive to process mandatory script includes
     */
    protected function directiveRequire(string $data): string
    {
        return $this->directiveInclude($data, true);
    }

    /**
     * Directive to define and replace variables
     */
    protected function directiveDefine(string $data): string
    {
        if (preg_match('@([^\\s]*)\\s+(.*)@', $data, $matches)) {
            // str_replace($matches[1], $matches[2], $context);
            $this->definedVars[] = [$matches[1], $matches[2]];
        }

        return '';
    }
}
