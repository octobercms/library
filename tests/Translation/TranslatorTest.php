<?php

use Illuminate\Filesystem\Filesystem;
use October\Rain\Translation\FileLoader;
use October\Rain\Translation\Translator;

class TranslatorTest extends TestCase
{
    /**
     * @var Translator
     */
    protected $translator;

    public function setUp(): void
    {
        parent::setUp();

        $path = __DIR__ . '/../fixtures/lang';
        $fileLoader = new FileLoader(new Filesystem(), $path);
        $translator = new Translator($fileLoader, 'en');
        $this->translator = $translator;
    }

    public function testSimilarWordsParsing()
    {
        $this->assertEquals(
            'Displayed records: 1-100 of 10',
            $this->translator->get('lang.test.pagination', ['from' => 1, 'to' => 100, 'total' => 10])
        );
    }

    public function testOverrideWithSet()
    {
        $this->assertEquals('lang.test.hello_override', $this->translator->get('lang.test.hello_override'));
        $this->translator->set('lang.test.hello_override', 'Hello Override!');
        $this->assertEquals('Hello Override!', $this->translator->get('lang.test.hello_override'));
    }

    public function testMissingKeyHandlerIsCalled()
    {
        $missing = [];
        $this->translator->handleMissingKeysUsing(function ($key) use (&$missing) {
            $missing[] = $key;
        });

        $this->translator->get('lang.test.pagination', ['from' => 1, 'to' => 100, 'total' => 10]);
        $this->assertSame([], $missing);

        $this->assertEquals('lang.test.not_here', $this->translator->get('lang.test.not_here'));
        $this->assertSame(['lang.test.not_here'], $missing);
    }

    public function testMissingKeyHandlerSkipsSystemValidationLookup()
    {
        $missing = [];
        $this->translator->handleMissingKeysUsing(function ($key) use (&$missing) {
            $missing[] = $key;

            return 'Missing translation';
        });

        $this->translator->set('validation.custom_rule', 'Custom rule failed');
        $this->assertSame('Custom rule failed', $this->translator->get('validation.custom_rule'));
        $this->assertSame([], $missing);

        $this->assertSame('Missing translation', $this->translator->get('validation.not_here'));
        $this->assertSame(['validation.not_here'], $missing);
    }

    public function testDetermineLocalesUsingIsApplied()
    {
        $seen = null;
        $this->translator->determineLocalesUsing(function ($locales) use (&$seen) {
            $seen = $locales;

            return $locales;
        });

        $this->translator->get('lang.test.not_here');

        $this->assertContains('en', $seen);
    }

    public function testRegionalLocaleFallsBackToBaseLanguage()
    {
        $this->assertSame('Bonjour October !', $this->translator->get('lang.test.hello_october', [], 'fr-ca'));
        $this->assertSame('Bonjour October !', $this->translator->get('lang.test.hello_october', [], 'fr_CA'));
        $this->assertSame('Displayed records: 1-2 of 3', $this->translator->get('lang.test.pagination', ['from' => 1, 'to' => 2, 'total' => 3], 'fr-ca'));

        $this->assertTrue($this->translator->has('lang.test.hello_october', 'fr-ca'));
        $this->assertFalse($this->translator->hasForLocale('lang.test.hello_october', 'fr-ca'));
        $this->assertSame('lang.test.hello_october', $this->translator->get('lang.test.hello_october', [], 'fr-ca', false));
    }

    public function testRegionalLocaleFallsBackToBaseLanguageForJson()
    {
        $loader = $this->translator->getLoader();
        $loader->addJsonLines('fr', ['Cancel' => 'Annuler', 'Color' => 'Couleur']);
        $loader->addJsonLines('fr-ca', ['Color' => 'Couleur (Canada)']);

        $this->assertSame('Annuler', $this->translator->get('Cancel', [], 'fr-ca'));
        $this->assertSame('Couleur (Canada)', $this->translator->get('Color', [], 'fr-ca'));
        $this->assertSame('Couleur', $this->translator->get('Color', [], 'fr'));
        $this->assertSame('Cancel', $this->translator->get('Cancel', [], 'fr-ca', false));
    }

    public function testRegionalLocaleChoiceUsesBaseLanguageRules()
    {
        // French treats zero as singular, English as plural
        $this->assertSame('pomme', $this->translator->choice('lang.test.apples', 0, [], 'fr-ca'));
        $this->assertSame('pommes', $this->translator->choice('lang.test.apples', 2, [], 'fr-ca'));
        $this->assertSame('apples', $this->translator->choice('lang.test.apples', 0, [], 'en-ca'));
    }

    public function testLocaleArrayOrder()
    {
        $this->translator->setFallback('de');

        $seen = null;
        $this->translator->determineLocalesUsing(function ($locales) use (&$seen) {
            return $seen = $locales;
        });

        $this->translator->get('lang.test.not_here', [], 'fr-ca');

        $this->assertSame(['fr-ca', 'fr', 'de', 'en'], array_values($seen));
    }
}
