<?php
/**
 * Saint Porphyrius - "ابن" for a boy, "بنت" for a girl
 *
 * Texts all over the app address the member as "ابن/بنت برفوريوس". The member's
 * gender is known, so the right word is chosen for them: in every member page,
 * every answer the app gives, and every push notification. A member with no
 * gender recorded keeps the neutral "ابن/بنت".
 *
 * It is done where text leaves the server rather than in each of the ~50 places
 * that write the phrase, so new texts are covered without anyone remembering to.
 * Admin screens are left alone: there the phrase is a template the admin edits.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Gender {

    const NEUTRAL = 'ابن/بنت';
    const MALE    = 'ابن';
    const FEMALE  = 'بنت';

    private static $cache = array();

    public static function init() {
        add_action('init', array(__CLASS__, 'maybe_filter_ajax'), 1);
    }

    /** 'male', 'female' or '' when unknown. */
    public static function get($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return '';
        }
        if (!isset(self::$cache[$user_id])) {
            $gender = strtolower(trim((string) get_user_meta($user_id, 'sp_gender', true)));
            self::$cache[$user_id] = in_array($gender, array('male', 'female'), true) ? $gender : '';
        }
        return self::$cache[$user_id];
    }

    public static function word($gender) {
        if ($gender === 'male') {
            return self::MALE;
        }
        if ($gender === 'female') {
            return self::FEMALE;
        }
        return self::NEUTRAL;
    }

    /** Does this text address the member with the neutral phrase? */
    public static function has_phrase($text) {
        return is_string($text) && strpos($text, self::MALE) !== false && preg_match('/ابن\s*\\\\?\/\s*بنت/u', $text) === 1;
    }

    /** Plain text, for one member. */
    public static function apply($text, $user_id) {
        return self::apply_for_gender($text, self::get($user_id));
    }

    public static function apply_for_gender($text, $gender) {
        if (!is_string($text) || $text === '' || ($gender !== 'male' && $gender !== 'female')) {
            return $text;
        }
        if (strpos($text, self::MALE) === false) {
            return $text;
        }
        $out = preg_replace('/ابن\s*\/\s*بنت/u', self::word($gender), $text);
        return $out === null ? $text : $out;
    }

    /**
     * A whole response body (HTML or JSON) for the member who is logged in. JSON
     * writes Arabic as \uXXXX and the slash as \/, so those spellings are handled too.
     */
    public static function filter_output($output) {
        if (!is_string($output) || $output === '') {
            return $output;
        }

        $gender = self::get(get_current_user_id());
        if ($gender === '') {
            return $output;
        }
        $word = self::word($gender);

        if (strpos($output, self::MALE) !== false) {
            $replaced = preg_replace('/ابن\s*\\\\?\/\s*بنت/u', $word, $output);
            if ($replaced !== null) {
                $output = $replaced;
            }
        }

        $esc = function ($text) {
            return trim((string) wp_json_encode($text), '"');
        };
        $male   = $esc(self::MALE);
        $female = $esc(self::FEMALE);
        if (strpos($output, $male) !== false) {
            $output = str_replace(
                array($male . '\\/' . $female, $male . '/' . $female),
                $esc($word),
                $output
            );
        }

        return $output;
    }

    /** Member-facing app pages only: on admin screens the phrase is editable text. */
    public static function filter_app_page($html) {
        $page = (string) get_query_var('sp_app');
        if ($page === '' || strpos($page, 'admin') === 0 || !is_user_logged_in()) {
            return $html;
        }
        return self::filter_output($html);
    }

    /** The app's own AJAX answers (messages, lists of notifications...). */
    public static function maybe_filter_ajax() {
        if (!wp_doing_ajax() || !is_user_logged_in()) {
            return;
        }
        $action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? sanitize_key($_REQUEST['action']) : '';
        if (strpos($action, 'sp_') !== 0 || strpos($action, 'admin') !== false || strpos($action, 'custom_text') !== false) {
            return;
        }
        if (self::get(get_current_user_id()) === '') {
            return;
        }
        ob_start(array(__CLASS__, 'filter_output'));
    }
}
