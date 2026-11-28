<?php
/**
 * Bundled translations (since 2.4.5): every French locale (fr_CA, fr_BE, fr_CH…) uses the bundled
 * fr_FR file unless the plugin ships one for that exact locale.
 *
 * @package ConvertyBot
 */

if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_I18n {

    /**
     * Locale whose bundled file should be loaded.
     *
     * @param string   $locale    Site or user locale, e.g. fr_CA.
     * @param string[] $available Locales the plugin ships a .mo file for.
     * @return string
     */
    public static function fallback_locale($locale, $available) {
        $locale = (string) $locale;
        if (in_array($locale, $available, true)) {
            return $locale;
        }
        $language = strtok($locale, '_');
        foreach ($available as $candidate) {
            if (strtok($candidate, '_') === $language) {
                return $candidate;
            }
        }
        return $locale;
    }

    /**
     * plugin_locale filter: only for this plugin's text domain.
     *
     * @param string $locale Locale.
     * @param string $domain Text domain.
     * @return string
     */
    public static function filter_plugin_locale($locale, $domain) {
        if ('convertybot' !== $domain) {
            return $locale;
        }
        $available = array();
        foreach ((array) glob(CONVERTYBOT_PLUGIN_PATH . 'languages/convertybot-*.mo') as $file) {
            $available[] = substr(basename($file, '.mo'), strlen('convertybot-'));
        }
        return self::fallback_locale($locale, $available);
    }
}
