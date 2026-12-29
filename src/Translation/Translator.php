<?php namespace October\Rain\Translation;

use Illuminate\Translation\Translator as TranslatorBase;

/**
 * Translator class
 *
 * @package october/translation
 * @author Alexey Bobkov, Samuel Georges
 */
class Translator extends TranslatorBase
{
    /**
     * @var string CORE_LOCALE is the native system language
     */
    const CORE_LOCALE = 'en';

    /**
     * get the translation for the given key. This logic carbon copies the Laravel parent class
     * with an additional check to proxy 'validation' messages to 'system::validation', and adds
     * fallback support to JSON messages.
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        if ($line = $this->getValidationSpecific($key, $replace, $locale)) {
            return $line;
        }

        // This is debug code to determine if language keys are
        // migrated to JSON or translated in the first place
        //
        // $locale = $locale ?: $this->locale;
        // $val = parent::get($key, $replace, $locale, $fallback);
        // if (!isset($this->loaded['*']['*'][$locale][$key])) {
        //     return is_string($val) ? '→'.$val.'←' : $val;
        // }
        // return $val;

        // Begin CC
        $locale = $locale ?: $this->locale;

        $locales = $fallback ? $this->localeArray($locale) : [$locale];

        $line = null;

        // Laravel notes that with JSON translations, there is no usage of a fallback language.
        // The key is the translation. Here we extend the technology to add fallback support.
        foreach ($locales as $jsonLocale) {
            $this->load('*', '*', $jsonLocale);

            if (($line = $this->loaded['*']['*'][$jsonLocale][$key] ?? null) !== null) {
                break;
            }
        }

        if (!isset($line)) {
            [$namespace, $group, $item] = $this->parseKey($key);

            foreach ($locales as $languageLineLocale) {
                if (!is_null($line = $this->getLine(
                    $namespace, $group, $languageLineLocale, $item, $replace
                ))) {
                    return $line;
                }
            }

            $key = $this->handleMissingTranslationKey($key, $replace, $locale, $fallback);
        }

        return $this->makeReplacements($line ?: $key, $replace);
    }

    /**
     * set a given language key value.
     *
     * @param array|string $key
     * @param mixed $value
     * @param string|null $locale
     * @return void
     */
    public function set($key, $value = null, $locale = null)
    {
        if (is_array($key)) {
            foreach ($key as $innerKey => $innerValue) {
                $this->set($innerKey, $innerValue, $locale);
            }
        }
        else {
            $locale = $locale ?: $this->locale;

            $this->loaded['*']['*'][$locale][$key] = $value;
        }
    }

    /**
     * getValidationSpecific checks the system namespace by default for "validation" keys
     */
    protected function getValidationSpecific($key, $replace, $locale)
    {
        if (
            str_starts_with($key, 'validation.') &&
            !str_starts_with($key, 'validation.custom.') &&
            !str_starts_with($key, 'validation.attributes.')
        ) {
            $nativeKey = 'system::'.$key;

            // A miss in the system namespace falls through to the app, so it is not a missing key
            $handleMissingTranslationKeys = $this->handleMissingTranslationKeys;
            $this->handleMissingTranslationKeys = false;
            $line = $this->get($nativeKey, $replace, $locale);
            $this->handleMissingTranslationKeys = $handleMissingTranslationKeys;

            if ($line !== $nativeKey) {
                return $line;
            }
        }

        return null;
    }

    /**
     * trans returns the translation for a given key
     *
     * @param  array|string  $id
     * @param  array   $parameters
     * @param  string  $locale
     * @return string
     */
    public function trans($id, array $parameters = [], $locale = null)
    {
        return $this->get($id, $parameters, $locale);
    }

    /**
     * transChoice gets a translation according to an integer value
     *
     * @param  string  $id
     * @param  int     $number
     * @param  array   $parameters
     * @param  string  $locale
     * @return string
     */
    public function transChoice($id, $number, array $parameters = [], $locale = null)
    {
        return $this->choice($id, $number, $parameters, $locale);
    }

    /**
     * localeForChoice returns the first locale with the key, so the plural rules match
     * the language of the line, such as fr for a fr-ca locale without its own line.
     *
     * @param  string  $key
     * @param  string|null  $locale
     * @return string|null
     */
    protected function localeForChoice($key, $locale)
    {
        foreach ($this->localeArray($locale) as $choiceLocale) {
            if ($this->hasForLocale($key, $choiceLocale)) {
                return $choiceLocale;
            }
        }

        return $this->fallback;
    }

    /**
     * localeArray gets the array of locales to be checked, where a regional locale
     * checks its base language before the fallback, such as fr-ca, fr, then en.
     *
     * @param  string|null  $locale
     * @return array
     */
    protected function localeArray($locale)
    {
        $locale = $locale ?: $this->locale;

        $locales = array_filter([$locale, $this->getBaseLocale($locale), $this->fallback, static::CORE_LOCALE]);

        $determined = $this->determineLocalesUsing
            ? call_user_func($this->determineLocalesUsing, $locales)
            : $locales;

        return array_values(array_unique($determined));
    }

    /**
     * getBaseLocale returns the language of a regional locale, such as fr for fr-ca,
     * or null when the locale has no region.
     */
    protected function getBaseLocale(string $locale): ?string
    {
        $base = explode('-', str_replace('_', '-', $locale))[0];

        return $base !== $locale ? $base : null;
    }
}
