<?php
declare(strict_types=1);

namespace App\Cms;

use HTMLPurifier;
use HTMLPurifier_Config;

/**
 * Cleans rich text from the page builder (Phase 06, P6-D4, plan §9) with HTMLPurifier.
 *
 * The allowlist matches the admin's TipTap toolbar: paragraphs, line breaks, headings H2–H4,
 * bold, italic, underline, strike, links, bulleted and numbered lists, quotes, horizontal rules.
 * No style, class, id or event attributes; link targets only https:, mailto:, tel: or site-relative,
 * and links opening in a new tab get rel="noopener noreferrer". The cleaned HTML is what is stored
 * and rendered, so templates can print it without escaping.
 */
final class RichText
{
    /** Bumped when the allowlist changes (cache key for HTMLPurifier's definitions). */
    public const DEFINITION_REV = 1;

    private const ALLOWED = 'p,br,h2,h3,h4,strong,b,em,i,u,s,a[href|target],ul,ol,li,blockquote,hr';

    private static ?HTMLPurifier $purifier = null;

    /**
     * @param string $html Untrusted HTML.
     * @return string Clean HTML.
     */
    public static function clean(string $html): string
    {
        $clean = self::purifier()->purify($html);
        // TipTap writes an empty paragraph for an empty editor.
        $clean = trim((string)preg_replace('#^(<p>(\s|&nbsp;|<br\s*/?>)*</p>\s*)+$#', '', $clean));

        return $clean;
    }

    /**
     * Visible text (for length checks and audit summaries).
     *
     * @param string $html HTML.
     * @return string
     */
    public static function text(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return \HTMLPurifier
     */
    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier !== null) {
            return self::$purifier;
        }
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('HTML.Doctype', 'HTML 4.01 Transitional');
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('HTML.DefinitionID', 'storefront-richtext');
        $config->set('HTML.DefinitionRev', self::DEFINITION_REV);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);
        $config->set('HTML.TargetNoopener', true);
        $config->set('HTML.TargetNoreferrer', true);
        $config->set('URI.AllowedSchemes', ['https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('URI.DisableExternalResources', true);
        $config->set('AutoFormat.RemoveEmpty', false);
        $config->set('Output.Newline', "\n");
        $cache = defined('TMP') ? TMP . 'htmlpurifier' : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'htmlpurifier';
        if (!is_dir($cache)) {
            set_error_handler(fn(): bool => true);
            try {
                mkdir($cache, 0775, true);
            } finally {
                restore_error_handler();
            }
        }
        if (is_dir($cache) && is_writable($cache)) {
            $config->set('Cache.SerializerPath', $cache);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }

        return self::$purifier = new HTMLPurifier($config);
    }
}
