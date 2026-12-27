<?php
/**
 * Saint Porphyrius - Seasonal celebration (Christmas & New Year)
 *
 * Two independent things:
 *   - A festive look (colours, snow, banner) that the admin switches on and off.
 *     Off means the stylesheet and script are simply not loaded: the normal
 *     design is untouched, not "reset".
 *   - Feast gifts: each member opens a gift once and gets points. A gift has its
 *     own dates and does not depend on the look being on.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Seasonal {

    const OPTION = 'sp_seasonal_settings';
    const PREVIEW_META = 'sp_theme_preview';

    /** The looks the app can wear. */
    private static $themes = array(
        'original'  => array('class' => '',                    'color' => '#6C9BCF'),
        'premium'   => array('class' => 'sp-theme-premium',    'color' => '#FBF7EF'),
        'christmas' => array('class' => 'sp-season-christmas', 'color' => '#7F1D1D'),
    );

    private static $instance = null;
    private $settings = null;
    private $claimed_cache = array();

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Piggy-back on the per-minute push cron to announce a gift the moment it opens.
        add_action('sp_drain_push_queue', array($this, 'maybe_announce_gifts'), 5);
    }

    /* ------------------------------------------------------------------
     * Settings
     * ---------------------------------------------------------------- */

    public function get_default_gifts() {
        return array(
            'new_year' => array(
                'enabled' => 1,
                'icon'    => '🎆',
                'title'   => 'هدية السنة الجديدة',
                'message' => 'كل سنة وأنت طيب! افتح هديتك وابدأ السنة الجديدة بنقاط زيادة 🎉',
                'points'  => 100,
                'starts'  => '2026-12-31',
                'ends'    => '2027-01-06',
            ),
            'christmas' => array(
                'enabled' => 1,
                'icon'    => '🎄',
                'title'   => 'هدية عيد الميلاد المجيد',
                'message' => 'المسيح وُلد فمجّدوه! افتح هدية العيد من أسرة القديس برفوريوس 🌟',
                'points'  => 100,
                'starts'  => '2027-01-06',
                'ends'    => '2027-01-14',
            ),
        );
    }

    public function get_settings() {
        if ($this->settings !== null) {
            return $this->settings;
        }

        $defaults = array(
            'theme_enabled'  => 0,
            'snow_enabled'   => 1,
            'banner_enabled' => 1,
            'banner_title'   => 'كل سنة وأنتم طيبين 🎄',
            'banner_text'    => 'عيد ميلاد مجيد وسنة جديدة سعيدة لكل أسرة القديس برفوريوس ✨',
            'gifts'          => array(),
        );

        $stored = get_option(self::OPTION, array());
        $settings = wp_parse_args(is_array($stored) ? $stored : array(), $defaults);

        $gifts = array();
        foreach ($this->get_default_gifts() as $key => $gift_defaults) {
            $stored_gift = isset($settings['gifts'][$key]) && is_array($settings['gifts'][$key]) ? $settings['gifts'][$key] : array();
            $gifts[$key] = wp_parse_args($stored_gift, $gift_defaults);
        }
        $settings['gifts'] = $gifts;

        // One look at a time. Sites saved before the third look existed only have the
        // Christmas switch, so the look is read from it.
        if (empty($settings['theme']) || !isset(self::$themes[$settings['theme']])) {
            $settings['theme'] = !empty($settings['theme_enabled']) ? 'christmas' : 'original';
        }
        $settings['theme_enabled'] = $settings['theme'] === 'christmas' ? 1 : 0;

        $this->settings = $settings;
        return $settings;
    }

    public function update_settings($input) {
        $current = $this->get_settings();

        if (isset($input['theme']) && isset(self::$themes[$input['theme']])) {
            $theme = $input['theme'];
        } elseif (array_key_exists('theme_enabled', $input)) {
            // The old on/off switch: on is Christmas, off goes back to the everyday look.
            $theme = !empty($input['theme_enabled']) ? 'christmas' : ($current['theme'] === 'christmas' ? 'original' : $current['theme']);
        } else {
            $theme = $current['theme'];
        }

        $settings = array(
            'theme'          => $theme,
            'theme_enabled'  => $theme === 'christmas' ? 1 : 0,
            'snow_enabled'   => !empty($input['snow_enabled']) ? 1 : 0,
            'banner_enabled' => !empty($input['banner_enabled']) ? 1 : 0,
            'banner_title'   => sanitize_text_field(isset($input['banner_title']) ? $input['banner_title'] : $current['banner_title']),
            'banner_text'    => sanitize_text_field(isset($input['banner_text']) ? $input['banner_text'] : $current['banner_text']),
            'gifts'          => array(),
        );

        foreach ($current['gifts'] as $key => $gift) {
            $in = isset($input['gifts'][$key]) && is_array($input['gifts'][$key]) ? $input['gifts'][$key] : array();

            $starts = $this->sanitize_date(isset($in['starts']) ? $in['starts'] : '', $gift['starts']);
            $ends   = $this->sanitize_date(isset($in['ends']) ? $in['ends'] : '', $gift['ends']);
            if ($ends < $starts) {
                $ends = $starts;
            }

            $settings['gifts'][$key] = array(
                'enabled' => !empty($in['enabled']) ? 1 : 0,
                'icon'    => $gift['icon'],
                'title'   => sanitize_text_field(isset($in['title']) && $in['title'] !== '' ? $in['title'] : $gift['title']),
                'message' => sanitize_text_field(isset($in['message']) ? $in['message'] : $gift['message']),
                'points'  => min(100000, absint(isset($in['points']) ? $in['points'] : $gift['points'])),
                'starts'  => $starts,
                'ends'    => $ends,
                // The edition is fixed while a season is being edited, and only moves on
                // when the gift is rescheduled to a window that starts after the old one ended.
                'edition' => ($starts > $gift['ends']) ? substr($ends, 0, 4) : $this->get_edition($gift),
            );
        }

        update_option(self::OPTION, $settings);
        $this->settings = null;

        return $this->get_settings();
    }

    private function sanitize_date($value, $fallback) {
        $value = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $parts = explode('-', $value);
            if (checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
                return $value;
            }
        }
        return $fallback;
    }

    /* ------------------------------------------------------------------
     * Look
     * ---------------------------------------------------------------- */

    /** The look every member sees. */
    public function get_saved_theme() {
        $settings = $this->get_settings();
        return $settings['theme'];
    }

    /**
     * The look for the person looking. The same as get_saved_theme(), except for an
     * admin who is trying a look out on their own screen first.
     */
    public function get_theme() {
        $preview = $this->get_preview();
        return $preview !== '' ? $preview : $this->get_saved_theme();
    }

    /** The look an admin is trying out for themselves, or ''. */
    public function get_preview($user_id = 0) {
        $user_id = $user_id ? (int) $user_id : get_current_user_id();
        if (!$user_id || !user_can($user_id, 'manage_options')) {
            return '';
        }
        $preview = (string) get_user_meta($user_id, self::PREVIEW_META, true);
        return isset(self::$themes[$preview]) ? $preview : '';
    }

    public function set_preview($user_id, $theme) {
        if (!user_can($user_id, 'manage_options')) {
            return false;
        }
        if ($theme === '' || !isset(self::$themes[$theme]) || $theme === $this->get_saved_theme()) {
            delete_user_meta($user_id, self::PREVIEW_META);
            return true;
        }
        update_user_meta($user_id, self::PREVIEW_META, $theme);
        return true;
    }

    public function set_theme($theme) {
        if (!isset(self::$themes[$theme])) {
            return false;
        }
        $settings = $this->get_settings();
        $settings['theme'] = $theme;
        $this->update_settings($settings);
        return true;
    }

    /** Is the Christmas look showing? */
    public function is_theme_on() {
        return $this->get_theme() === 'christmas';
    }

    public function is_premium_on() {
        return $this->get_theme() === 'premium';
    }

    public function is_snow_on() {
        $settings = $this->get_settings();
        return $this->is_theme_on() && !empty($settings['snow_enabled']);
    }

    /** Colour of the phone's status bar for the look showing. */
    public function theme_color() {
        return self::$themes[$this->get_theme()]['color'];
    }

    /** Class added to <body> for the look showing. */
    public function body_class() {
        return self::$themes[$this->get_theme()]['class'];
    }

    /* ------------------------------------------------------------------
     * Gifts
     * ---------------------------------------------------------------- */

    /**
     * 'upcoming', 'open' or 'closed' (also 'closed' when switched off or worth nothing).
     */
    public function get_gift_state($gift) {
        if (empty($gift['enabled']) || (int) $gift['points'] <= 0) {
            return 'closed';
        }
        $today = current_time('Y-m-d');
        if ($today < $gift['starts']) {
            return 'upcoming';
        }
        return $today <= $gift['ends'] ? 'open' : 'closed';
    }

    /** Is any gift open or about to open? (No database work: safe on every page.) */
    public function has_visible_gifts() {
        $settings = $this->get_settings();
        foreach ($settings['gifts'] as $gift) {
            if ($this->get_gift_state($gift) !== 'closed') {
                return true;
            }
        }
        return false;
    }

    /**
     * One edition per year the gift ends in: changing the dates inside a season
     * cannot make a gift claimable a second time, and next year's is a new one.
     */
    private function get_edition($gift) {
        if (!empty($gift['edition']) && preg_match('/^\d{4}$/', (string) $gift['edition'])) {
            return (string) $gift['edition'];
        }
        return substr($gift['ends'], 0, 4);
    }

    private function dedupe_key($key, $gift, $user_id) {
        return SP_Points::make_dedupe_key('seasonal_gift', $key, $this->get_edition($gift), (int) $user_id);
    }

    /**
     * Gifts are for members. Admins and servants sit outside the points economy
     * (they are never ranked), so there is nothing for them to open.
     */
    public function is_eligible($user_id) {
        $user_id = (int) $user_id;
        if ($user_id <= 0 || !get_userdata($user_id)) {
            return false;
        }
        $unranked = SP_Points::get_instance()->get_unranked_user_ids();
        return !in_array($user_id, array_map('intval', (array) $unranked), true);
    }

    public function has_claimed($user_id, $key) {
        global $wpdb;

        $settings = $this->get_settings();
        if (!isset($settings['gifts'][$key])) {
            return false;
        }

        $dedupe = $this->dedupe_key($key, $settings['gifts'][$key], $user_id);
        if (!isset($this->claimed_cache[$dedupe])) {
            $this->claimed_cache[$dedupe] = (bool) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}sp_points_log WHERE dedupe_key = %s LIMIT 1",
                $dedupe
            ));
        }
        return $this->claimed_cache[$dedupe];
    }

    /**
     * What to show this member on the dashboard: gifts that are open (claimed or
     * not) and ones opening within the next two weeks.
     */
    public function get_gifts_for_user($user_id) {
        if (!$this->is_eligible($user_id)) {
            return array();
        }

        $settings = $this->get_settings();
        $soon = date('Y-m-d', current_time('timestamp') + 14 * DAY_IN_SECONDS);
        $out = array();

        foreach ($settings['gifts'] as $key => $gift) {
            $state = $this->get_gift_state($gift);
            if ($state === 'closed' || ($state === 'upcoming' && $gift['starts'] > $soon)) {
                continue;
            }
            $gift['key']     = $key;
            $gift['state']   = $state;
            $gift['claimed'] = $state === 'open' ? $this->has_claimed($user_id, $key) : false;
            $out[] = $gift;
        }

        return $out;
    }

    /**
     * Open a gift. Once per member per edition, enforced by the unique dedupe key
     * on the points log -- two taps at the same instant still credit once.
     *
     * @return array|WP_Error
     */
    public function claim_gift($user_id, $key) {
        $user_id  = (int) $user_id;
        $key      = sanitize_key($key);
        $settings = $this->get_settings();

        if (!isset($settings['gifts'][$key])) {
            return new WP_Error('unknown_gift', __('الهدية غير موجودة', 'saint-porphyrius'));
        }

        $gift = $settings['gifts'][$key];

        if (!$this->is_eligible($user_id)) {
            return new WP_Error('not_eligible', __('الهدايا للأعضاء فقط', 'saint-porphyrius'));
        }

        $state = $this->get_gift_state($gift);
        if ($state === 'upcoming') {
            return new WP_Error('not_open', __('الهدية لسه ما اتفتحتش — استنى ميعادها 🎁', 'saint-porphyrius'));
        }
        if ($state !== 'open') {
            return new WP_Error('closed', __('انتهى وقت هذه الهدية', 'saint-porphyrius'));
        }

        $points = (int) $gift['points'];
        $dedupe = $this->dedupe_key($key, $gift, $user_id);

        $result = SP_Points::get_instance()->add(
            $user_id,
            $points,
            'seasonal_gift',
            null,
            sprintf('%s %s', $gift['icon'], $gift['title']),
            $dedupe
        );

        if (is_wp_error($result)) {
            return $result;
        }

        $this->claimed_cache[$dedupe] = true;

        if (!empty($result['duplicate'])) {
            return new WP_Error('already_claimed', __('أنت فتحت الهدية دي قبل كده 🎁', 'saint-porphyrius'));
        }

        return array(
            'success'     => true,
            'points'      => $points,
            'new_balance' => isset($result['new_balance']) ? (int) $result['new_balance'] : SP_Points::get_instance()->get_balance($user_id),
            'title'       => $gift['title'],
        );
    }

    public function get_claim_count($key) {
        global $wpdb;

        $settings = $this->get_settings();
        if (!isset($settings['gifts'][$key])) {
            return 0;
        }

        // Same prefix dedupe_key() builds: seasonal_gift:<key>:<edition>:<user id>
        $prefix = SP_Points::make_dedupe_key('seasonal_gift', $key, $this->get_edition($settings['gifts'][$key])) . ':';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}sp_points_log WHERE dedupe_key LIKE %s",
            $wpdb->esc_like($prefix) . '%'
        ));
    }

    /**
     * Announcements go out between 09:00 and 22:00 in the congregation's timezone.
     */
    private function is_announcement_hour() {
        $zone = apply_filters('sp_seasonal_announce_timezone', 'Africa/Cairo');
        try {
            $now = new DateTime('now', new DateTimeZone($zone));
        } catch (Exception $e) {
            return true;
        }
        $hour = (int) $now->format('G');
        return $hour >= 9 && $hour < 22;
    }

    /**
     * Tell everyone, once, when a gift opens: an inbox notice and a push.
     */
    public function maybe_announce_gifts() {
        $settings = $this->get_settings();

        foreach ($settings['gifts'] as $key => $gift) {
            if ($this->get_gift_state($gift) !== 'open') {
                continue;
            }

            // A gift opens at midnight, but nobody wants a notification then. The
            // announcement waits for the morning (Egypt time by default, whatever the
            // site clock is set to); the gift itself is claimable from midnight.
            if (!$this->is_announcement_hour()) {
                continue;
            }

            // add_option() only succeeds for the first caller, so overlapping cron
            // runs cannot announce the same gift twice.
            $flag = 'sp_seasonal_announced_' . $key . '_' . $this->get_edition($gift);
            if (get_option($flag) || !add_option($flag, 1, '', 'no')) {
                continue;
            }

            $title   = sprintf('%s %s', $gift['icon'], $gift['title']);
            $message = sprintf(
                /* translators: %d: points */
                __('هديتك مستنياك! افتح التطبيق وخد %d نقطة هدية 🎁', 'saint-porphyrius'),
                (int) $gift['points']
            );
            $url = home_url('/app/dashboard');

            $notifications = SP_Notifications::get_instance();
            $notifications->create_inbox_notification(array(
                'user_id' => 0,
                'title'   => $title,
                'message' => $message,
                'icon'    => '🎁',
                'type'    => 'custom',
                'url'     => $url,
            ));

            if ($notifications->is_configured()) {
                $notifications->queue_to_all($title, $message, $url, array(), 'seasonal_gift');
            }
        }
    }
}

// Initialize
SP_Seasonal::get_instance();
