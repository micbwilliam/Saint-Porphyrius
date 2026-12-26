<?php
/**
 * Saint Porphyrius - Push Notifications Handler
 *
 * Native Web Push: subscriptions are stored in our own table and messages go
 * straight to the browsers' push services through SP_WebPush. No third-party
 * provider is involved.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Notifications {
    
    /** Give up on a queued push after this many failed sends. */
    const MAX_PUSH_ATTEMPTS = 3;

    /** Subscriptions messaged per parallel batch. */
    const SEND_CHUNK = 100;

    /** Seconds one cron run may spend sending before it hands the rest to the next run. */
    const DRAIN_TIME_BUDGET = 20;

    /** Seconds an admin's "send now" may spend before the remainder is queued. */
    const INLINE_TIME_BUDGET = 15;

    private static $instance = null;
    private $subscribers_table;
    private $log_table;
    private $inbox_table;
    private $queue_table;

    /**
     * Open notification batch, or null when not batching.
     * See begin_batch() -- this is what stops a 200-member award from sending 200 pushes.
     */
    private $batch = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        global $wpdb;
        $this->subscribers_table = $wpdb->prefix . 'sp_webpush_subscriptions';
        $this->log_table = $wpdb->prefix . 'sp_push_notifications_log';
        $this->inbox_table = $wpdb->prefix . 'sp_user_notifications';
        $this->queue_table = $wpdb->prefix . 'sp_push_queue';

        // Auto-trigger hooks
        $this->init_auto_triggers();

        // A removed member must stop receiving notifications on their devices.
        add_action('deleted_user', array($this, 'forget_user_subscriptions'));
    }

    /**
     * Delete every push subscription of a user that was just deleted.
     */
    public function forget_user_subscriptions($user_id) {
        global $wpdb;
        $wpdb->delete($this->subscribers_table, array('user_id' => (int) $user_id), array('%d'));
    }

    /**
     * Initialize automatic notification triggers
     */
    private function init_auto_triggers() {
        // Auto-triggers ALWAYS register for inbox notifications.
        // The push part is conditioned inside each handler.
        add_action('sp_event_created',  array($this, 'notify_new_event'),        10, 1);
        add_action('sp_user_approved',  array($this, 'notify_user_approved'),     10, 1);
        add_action('sp_quiz_published', array($this, 'notify_new_quiz'),          10, 1);
        add_action('sp_points_milestone', array($this, 'notify_points_milestone'), 10, 2);

        // Event reminders via cron (only if enabled in settings)
        $settings = $this->get_settings();
        if (!empty($settings['auto_event_reminder'])) {
            add_action('sp_event_reminder_cron', array($this, 'send_event_reminders'));
            if (!wp_next_scheduled('sp_event_reminder_cron')) {
                wp_schedule_event(time(), 'hourly', 'sp_event_reminder_cron');
            }
        }
    }
    
    // ==========================================
    // SETTINGS
    // ==========================================
    
    /**
     * Get notification settings
     */
    public function get_settings() {
        $defaults = array(
            'enabled' => 0,
            'subscription_points' => 100,
            'subscription_points_enabled' => 1,
            'auto_new_event' => 1,
            'auto_registration_approved' => 1,
            'auto_new_quiz' => 1,
            'auto_points_milestone' => 0,
            'auto_event_reminder' => 1,
            'event_reminder_hours' => 24,
            'welcome_message_enabled' => 1,
            'welcome_title' => 'مرحباً بيك! 🎉',
            'welcome_message' => 'ابن/بنت برفوريوس! تمام! 🔔 هيوصلك كل جديد عن أسرتك — فعاليات ونقاط وأخبار!',
            'prompt_delay_seconds' => 10,
            'prompt_message' => 'ابن/بنت برفوريوس! 📲 ثبّت التطبيق على موبايلك علشان توصلك أخبار أسرتك دايماً 🔔⛪',
        );
        
        $settings = get_option('sp_push_settings', array());
        return wp_parse_args($settings, $defaults);
    }
    
    /**
     * Update notification settings
     */
    public function update_settings($new_settings) {
        $current = $this->get_settings();
        $settings = wp_parse_args($new_settings, $current);
        
        // Sanitize
        $settings['enabled'] = !empty($settings['enabled']) ? 1 : 0;
        // The retired OneSignal credentials (app_id, api_key) are deliberately left in
        // the option untouched: nothing reads them, but a rollback to 6.10 would.
        $settings['subscription_points'] = absint($settings['subscription_points']);
        $settings['subscription_points_enabled'] = !empty($settings['subscription_points_enabled']) ? 1 : 0;
        $settings['auto_new_event'] = !empty($settings['auto_new_event']) ? 1 : 0;
        $settings['auto_registration_approved'] = !empty($settings['auto_registration_approved']) ? 1 : 0;
        $settings['auto_new_quiz'] = !empty($settings['auto_new_quiz']) ? 1 : 0;
        $settings['auto_points_milestone'] = !empty($settings['auto_points_milestone']) ? 1 : 0;
        $settings['auto_event_reminder'] = !empty($settings['auto_event_reminder']) ? 1 : 0;
        $settings['event_reminder_hours'] = absint($settings['event_reminder_hours']);
        $settings['welcome_message_enabled'] = !empty($settings['welcome_message_enabled']) ? 1 : 0;
        $settings['welcome_title'] = sanitize_text_field($settings['welcome_title']);
        $settings['welcome_message'] = sanitize_textarea_field($settings['welcome_message']);
        $settings['prompt_delay_seconds'] = absint($settings['prompt_delay_seconds']);
        $settings['prompt_message'] = sanitize_text_field($settings['prompt_message']);
        
        update_option('sp_push_settings', $settings);
        return $settings;
    }
    
    /**
     * Is native push usable? Needs the switch on, OpenSSL with P-256, and our VAPID keys.
     */
    public function is_configured() {
        $settings = $this->get_settings();
        if (empty($settings['enabled']) || !class_exists('SP_WebPush') || !SP_WebPush::is_supported()) {
            return false;
        }
        return (bool) SP_WebPush::get_keys(true);
    }

    // ==========================================
    // SUBSCRIBER MANAGEMENT
    // ==========================================

    /**
     * Store a browser's push subscription.
     *
     * The 100-point bonus is only paid once a push service has actually accepted
     * a message for this subscription: the endpoint and keys come from the client,
     * so "the browser said it subscribed" is not proof of anything.
     *
     * @param int   $user_id
     * @param array $subscription endpoint, p256dh, auth (as PushSubscription.toJSON() gives them)
     */
    public function register_subscriber($user_id, $subscription, $device_type = 'web', $browser = '') {
        global $wpdb;

        $user_id  = absint($user_id);
        $endpoint = isset($subscription['endpoint']) ? trim((string) $subscription['endpoint']) : '';
        $p256dh   = isset($subscription['p256dh']) ? trim((string) $subscription['p256dh']) : '';
        $auth     = isset($subscription['auth']) ? trim((string) $subscription['auth']) : '';

        if (!$user_id) {
            return new WP_Error('no_user', 'User is required');
        }
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Push notifications are not enabled');
        }

        $valid = SP_WebPush::validate_subscription($endpoint, $p256dh, $auth);
        if (is_wp_error($valid)) {
            return $valid;
        }

        $hash = hash('sha256', $endpoint);
        $now  = current_time('mysql');
        $device_type = substr(sanitize_key($device_type), 0, 20);
        $browser     = substr(sanitize_text_field($browser), 0, 50);

        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT id, user_id, is_active FROM {$this->subscribers_table} WHERE endpoint_hash = %s",
            $hash
        ));

        if ($existing) {
            $wpdb->update(
                $this->subscribers_table,
                array(
                    'user_id'     => $user_id,
                    'p256dh'      => $p256dh,
                    'auth'        => $auth,
                    'device_type' => $device_type,
                    'browser'     => $browser,
                    'last_active' => $now,
                    'is_active'   => 1,
                    'fail_count'  => 0,
                ),
                array('id' => $existing->id),
                array('%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d'),
                array('%d')
            );
            $subscriber_id = (int) $existing->id;
            $is_new = false;
        } else {
            // INSERT IGNORE: two tabs registering the same endpoint at once must not error.
            $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO {$this->subscribers_table}
                    (user_id, endpoint, endpoint_hash, p256dh, auth, device_type, browser, subscribed_at, last_active, fail_count, is_active)
                 VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, 0, 1)",
                $user_id, $endpoint, $hash, $p256dh, $auth, $device_type, $browser, $now, $now
            ));
            $inserted = (int) $wpdb->rows_affected;
            $subscriber_id = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$this->subscribers_table} WHERE endpoint_hash = %s",
                $hash
            ));
            if (!$subscriber_id) {
                return new WP_Error('db_error', 'Could not save the subscription');
            }
            $is_new = $inserted > 0;
        }

        $settings     = $this->get_settings();
        $bonus_due    = $this->is_subscription_bonus_due($user_id);
        $send_welcome = $is_new && !empty($settings['welcome_message_enabled']);
        $points       = false;
        $delivered    = null;

        // One real push, used both as the welcome and as the delivery proof.
        if ($send_welcome || $bonus_due) {
            if (!empty($settings['welcome_message_enabled']) && $settings['welcome_title'] !== '') {
                $title   = $settings['welcome_title'];
                $message = $settings['welcome_message'];
            } else {
                $title   = __('تم تفعيل الإشعارات ✅', 'saint-porphyrius');
                $message = __('هيوصلك كل جديد عن أسرتك هنا.', 'saint-porphyrius');
            }

            $outcome = $this->deliver(
                array((object) array('id' => $subscriber_id, 'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth)),
                $title,
                $message,
                home_url('/app/dashboard'),
                array('urgency' => 'high', 'tag' => 'sp-welcome', 'timeout' => 10)
            );
            $delivered = $outcome['sent'] > 0;

            if ($delivered && $bonus_due) {
                $points = $this->award_subscription_points($user_id);
            }
        }

        return array(
            'success'        => true,
            'is_new'         => $is_new,
            'subscriber_id'  => $subscriber_id,
            'delivered'      => $delivered,
            'points_awarded' => $points,
        );
    }

    /**
     * Deactivate a subscription. With $user_id, only that user's own subscription.
     */
    public function unsubscribe($endpoint, $user_id = null) {
        global $wpdb;

        $hash = hash('sha256', trim((string) $endpoint));

        if ($user_id !== null) {
            return $wpdb->query($wpdb->prepare(
                "UPDATE {$this->subscribers_table} SET is_active = 0 WHERE endpoint_hash = %s AND user_id = %d",
                $hash,
                absint($user_id)
            ));
        }

        return $wpdb->query($wpdb->prepare(
            "UPDATE {$this->subscribers_table} SET is_active = 0 WHERE endpoint_hash = %s",
            $hash
        ));
    }

    /**
     * Has this member still got the one-time subscription bonus coming?
     */
    public function is_subscription_bonus_due($user_id) {
        $settings = $this->get_settings();
        if (empty($settings['subscription_points_enabled']) || (int) $settings['subscription_points'] <= 0) {
            return false;
        }
        return !get_user_meta($user_id, 'sp_push_bonus_awarded', true);
    }

    /**
     * Pay the one-time bonus for turning notifications on.
     *
     * The dedupe key is new on purpose: members who were paid for the old
     * OneSignal subscription are paid again for moving to native push.
     *
     * @return int|false Points actually credited by this call.
     */
    private function award_subscription_points($user_id) {
        $settings = $this->get_settings();
        $points   = (int) $settings['subscription_points'];

        if (empty($settings['subscription_points_enabled']) || $points <= 0) {
            return false;
        }

        $result = SP_Points::get_instance()->add(
            $user_id,
            $points,
            'push_subscription',
            null,
            'ابن/بنت برفوريوس! مكافأة تفعيل الإشعارات — خليك متابع! 🔔',
            SP_Points::make_dedupe_key('push_native_bonus', $user_id)
        );

        if (is_wp_error($result)) {
            return false;
        }

        // Paid now, or already paid by an earlier request: either way it is settled.
        update_user_meta($user_id, 'sp_push_bonus_awarded', current_time('mysql'));

        return empty($result['duplicate']) ? $points : false;
    }
    
    /**
     * Get subscriber count
     */
    public function get_subscriber_count($active_only = true) {
        global $wpdb;
        
        $where = $active_only ? "WHERE is_active = 1" : "";
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->subscribers_table} $where");
    }
    
    /**
     * Get all subscribers with user info
     */
    public function get_subscribers($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'active_only' => true,
            'limit' => 50,
            'offset' => 0,
            'search' => '',
        );
        $args = wp_parse_args($args, $defaults);
        
        $where = array("1=1");
        $where_values = array();
        
        if ($args['active_only']) {
            $where[] = "s.is_active = 1";
        }
        
        if (!empty($args['search'])) {
            $where[] = "(u.display_name LIKE %s OR u.user_email LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($args['search']) . '%';
            $where_values[] = $search_term;
            $where_values[] = $search_term;
        }
        
        $where_clause = implode(' AND ', $where);
        
        $query = "SELECT s.*, u.display_name, u.user_email,
                    (SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = s.user_id AND meta_key = 'first_name' LIMIT 1) as first_name,
                    (SELECT meta_value FROM {$wpdb->usermeta} WHERE user_id = s.user_id AND meta_key = 'sp_name_ar' LIMIT 1) as name_ar
                  FROM {$this->subscribers_table} s 
                  LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID 
                  WHERE $where_clause 
                  ORDER BY s.subscribed_at DESC 
                  LIMIT %d OFFSET %d";
        
        $where_values[] = $args['limit'];
        $where_values[] = $args['offset'];
        
        return $wpdb->get_results($wpdb->prepare($query, $where_values));
    }
    
    /**
     * Check if a user is subscribed
     */
    public function is_user_subscribed($user_id) {
        global $wpdb;
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->subscribers_table} WHERE user_id = %d AND is_active = 1",
            $user_id
        ));
    }
    
    /**
     * Get subscriber stats
     */
    public function get_stats() {
        global $wpdb;
        
        $stats = new stdClass();
        $stats->total_subscribers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->subscribers_table} WHERE is_active = 1");
        $stats->total_unsubscribed = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->subscribers_table} WHERE is_active = 0");
        $stats->subscribed_today = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->subscribers_table} WHERE is_active = 1 AND DATE(subscribed_at) = %s",
            current_time('Y-m-d')
        ));
        $stats->total_notifications_sent = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->log_table}");
        $stats->total_delivered = (int) $wpdb->get_var("SELECT SUM(delivered_count) FROM {$this->log_table}");
        $stats->total_clicked = (int) $wpdb->get_var("SELECT SUM(clicked_count) FROM {$this->log_table}");
        $stats->recent_notifications = $wpdb->get_results(
            "SELECT * FROM {$this->log_table} ORDER BY sent_at DESC LIMIT 10"
        );
        
        // Subscription rate vs total members
        $total_members = count(get_users(array('role__in' => array('sp_member', 'sp_church_admin'))));
        $stats->total_members = $total_members;
        $stats->subscription_rate = $total_members > 0 ? round(($stats->total_subscribers / $total_members) * 100, 1) : 0;
        
        // Device breakdown
        $stats->device_breakdown = $wpdb->get_results(
            "SELECT device_type, COUNT(*) as count FROM {$this->subscribers_table} WHERE is_active = 1 GROUP BY device_type"
        );
        
        // Browser breakdown
        $stats->browser_breakdown = $wpdb->get_results(
            "SELECT browser, COUNT(*) as count FROM {$this->subscribers_table} WHERE is_active = 1 AND browser != '' GROUP BY browser ORDER BY count DESC"
        );
        
        return $stats;
    }
    
    // ==========================================
    // NATIVE WEB PUSH DELIVERY
    // ==========================================

    /**
     * Active subscriptions, in id order, starting after $after_id.
     *
     * @param array|null $user_ids Null means everybody.
     */
    private function get_subscription_rows($user_ids, $after_id = 0, $limit = 100) {
        global $wpdb;

        $where  = 'is_active = 1 AND id > %d';
        $values = array((int) $after_id);

        if (is_array($user_ids)) {
            $user_ids = array_values(array_unique(array_filter(array_map('absint', $user_ids))));
            if (empty($user_ids)) {
                return array();
            }
            $where .= ' AND user_id IN (' . implode(',', array_fill(0, count($user_ids), '%d')) . ')';
            $values = array_merge($values, $user_ids);
        }

        $values[] = max(1, (int) $limit);

        return $wpdb->get_results($wpdb->prepare(
            "SELECT id, user_id, endpoint, p256dh, auth
             FROM {$this->subscribers_table}
             WHERE $where
             ORDER BY id ASC
             LIMIT %d",
            $values
        ));
    }

    /**
     * Push one message to a set of subscription rows and record what happened
     * to each of them.
     *
     * @return array sent, failed, gone, transport_down, last_error
     */
    private function deliver($subs, $title, $message, $url = '', $options = array()) {
        $empty = array('sent' => 0, 'failed' => 0, 'gone' => 0, 'transport_down' => false, 'last_error' => '');

        if (empty($subs)) {
            return $empty;
        }

        // A text that says "ابن/بنت" is sent as "ابن" to boys and "بنت" to girls:
        // one message for many members becomes up to three, by gender.
        if (!SP_Gender::has_phrase($title) && !SP_Gender::has_phrase($message)) {
            return $this->deliver_same($subs, $title, $message, $url, $options);
        }

        $groups = array('male' => array(), 'female' => array(), '' => array());
        foreach ($subs as $sub) {
            $groups[SP_Gender::get(isset($sub->user_id) ? $sub->user_id : 0)][] = $sub;
        }

        $outcome  = $empty;
        $all_down = true;
        foreach ($groups as $gender => $group) {
            if (empty($group)) {
                continue;
            }
            // 'split' => a small group that fails as a whole still gets its second
            // try: the queue only retries a chunk when every group in it was down.
            $part = $this->deliver_same(
                $group,
                SP_Gender::apply_for_gender($title, $gender),
                SP_Gender::apply_for_gender($message, $gender),
                $url,
                array_merge($options, array('split' => true))
            );
            foreach (array('sent', 'failed', 'gone') as $key) {
                $outcome[$key] += $part[$key];
            }
            if (empty($part['transport_down'])) {
                $all_down = false;
            }
            if (!empty($part['last_error'])) {
                $outcome['last_error'] = $part['last_error'];
            }
        }

        // "Try the whole chunk again later" only when nobody in it was reached;
        // otherwise a retry would repeat the message for those who got it.
        $outcome['transport_down'] = $all_down && !$outcome['sent'] && !$outcome['gone'];

        return $outcome;
    }

    /** Send one identical message to these subscriptions. */
    private function deliver_same($subs, $title, $message, $url = '', $options = array()) {
        global $wpdb;

        $outcome = array('sent' => 0, 'failed' => 0, 'gone' => 0, 'transport_down' => false, 'last_error' => '');

        if (empty($subs)) {
            return $outcome;
        }

        $payload = SP_WebPush::build_payload($title, $message, $url ? $url : home_url('/app/'), array(
            'icon'  => SP_PLUGIN_URL . 'assets/icons/icon-192x192.png',
            'badge' => SP_PLUGIN_URL . 'assets/icons/icon-72x72.png',
            'tag'   => !empty($options['tag']) ? $options['tag'] : 'sp-' . substr(md5($title . '|' . $message), 0, 12),
        ));

        $send_options = array(
            'ttl'     => isset($options['ttl']) ? (int) $options['ttl'] : 86400,
            'urgency' => isset($options['urgency']) ? $options['urgency'] : 'normal',
            'timeout' => isset($options['timeout']) ? (int) $options['timeout'] : 15,
        );

        $results = SP_WebPush::send_many($subs, $payload, $send_options);

        // One immediate second try for answers that say "not now" rather than "no".
        $by_id = array();
        foreach ($subs as $sub) {
            $by_id[$sub->id] = $sub;
        }
        $retry = array();
        foreach ($results as $id => $res) {
            if ($this->is_transient_status($res['status']) && isset($by_id[$id])) {
                $retry[] = $by_id[$id];
            }
        }
        if (!empty($retry) && (count($retry) < count($subs) || !empty($options['split']))) {
            usleep(400000);
            $results = SP_WebPush::send_many($retry, $payload, $send_options) + $results;
        }

        $ok_ids = array();
        $gone_ids = array();
        $failed_ids = array();
        $transient = 0;

        foreach ($results as $id => $res) {
            if (SP_WebPush::is_success($res['status'])) {
                $ok_ids[] = (int) $id;
            } elseif (SP_WebPush::is_gone($res['status'])) {
                $gone_ids[] = (int) $id;
            } else {
                $failed_ids[] = (int) $id;
                $outcome['last_error'] = $res['status'] . ' ' . $res['error'];
                if ($this->is_transient_status($res['status'])) {
                    $transient++;
                }
            }
        }

        $now = current_time('mysql');
        if (!empty($ok_ids)) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$this->subscribers_table} SET last_active = %s, fail_count = 0 WHERE id IN (" . implode(',', $ok_ids) . ")",
                $now
            ));
        }
        if (!empty($gone_ids)) {
            // The browser dropped this subscription (uninstalled, permission revoked, expired).
            $wpdb->query("UPDATE {$this->subscribers_table} SET is_active = 0 WHERE id IN (" . implode(',', $gone_ids) . ")");
        }
        if (!empty($failed_ids)) {
            $wpdb->query("UPDATE {$this->subscribers_table} SET fail_count = fail_count + 1 WHERE id IN (" . implode(',', $failed_ids) . ")");
            $this->debug_log(count($failed_ids) . ' deliveries failed, last: ' . $outcome['last_error']);
        }

        $outcome['sent']   = count($ok_ids);
        $outcome['gone']   = count($gone_ids);
        $outcome['failed'] = count($failed_ids);
        // Nothing got through and every failure was a network/5xx/429 one: the
        // problem is on the wire, not with the subscriptions. Worth a later retry.
        $outcome['transport_down'] = !$outcome['sent'] && !$outcome['gone'] && $transient > 0 && $transient === $outcome['failed'];

        return $outcome;
    }

    private function is_transient_status($status) {
        $status = (int) $status;
        return $status === 0 || $status === 408 || $status === 429 || $status >= 500;
    }

    /**
     * Send a notification to every subscriber, now.
     *
     * For the admin's manual "send": they are waiting to be told how many people
     * it reached. If the list is too long to finish inside one request, what is
     * left is handed to the queue so nobody is skipped.
     */
    public function send_to_all($title, $message, $url = '', $data = array(), $trigger_type = 'manual') {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Push notifications are not enabled');
        }

        $deadline = microtime(true) + self::INLINE_TIME_BUDGET;
        $cursor = 0;
        $sent = 0;
        $failed = 0;
        $queued = false;

        while (true) {
            $subs = $this->get_subscription_rows(null, $cursor, self::SEND_CHUNK);
            if (empty($subs)) {
                break;
            }

            $outcome = $this->deliver($subs, $title, $message, $url);
            $sent   += $outcome['sent'];
            $failed += $outcome['failed'];
            $last    = end($subs);
            $cursor  = (int) $last->id;

            if (count($subs) < self::SEND_CHUNK) {
                break;
            }

            if (microtime(true) > $deadline) {
                $this->enqueue_push('all', array(), $title, $message, $url, $trigger_type, array(
                    'cursor_id'  => $cursor,
                    'sent_count' => $sent,
                    'fail_count' => $failed,
                ));
                $queued = true;
                break;
            }
        }

        if (!$queued) {
            $this->log_notification($title, $message, $url, 'all', null, $sent, $trigger_type);
        }

        return array('success' => true, 'recipients' => $sent, 'failed' => $failed, 'queued' => $queued);
    }

    /**
     * Send a notification to specific members (by WP user IDs), now.
     */
    public function send_to_users($user_ids, $title, $message, $url = '', $trigger_type = 'manual') {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Push notifications are not enabled');
        }

        $user_ids = array_values(array_unique(array_filter(array_map('absint', (array) $user_ids))));
        if (empty($user_ids)) {
            return new WP_Error('no_targets', 'No user IDs provided');
        }

        $subs = $this->get_subscription_rows($user_ids, 0, 2000);
        if (empty($subs)) {
            return new WP_Error('no_subscribers', 'None of the target users are subscribed to push notifications');
        }

        $outcome = $this->deliver($subs, $title, $message, $url);

        $this->log_notification($title, $message, $url, 'specific_users', $user_ids, $outcome['sent'], $trigger_type);

        return array('success' => true, 'recipients' => $outcome['sent'], 'failed' => $outcome['failed']);
    }

    /**
     * Send a test push to one member's own devices and report plainly what happened.
     */
    public function send_test_to_user($user_id) {
        if (!$this->is_configured()) {
            return new WP_Error('not_configured', __('الإشعارات غير مفعّلة', 'saint-porphyrius'));
        }

        $subs = $this->get_subscription_rows(array(absint($user_id)), 0, 50);
        if (empty($subs)) {
            return new WP_Error('no_subscribers', __('لا يوجد جهاز مشترك لهذا الحساب. فعّل الإشعارات من صفحة الملف الشخصي أولاً.', 'saint-porphyrius'));
        }

        $outcome = $this->deliver(
            $subs,
            __('🔔 إشعار تجريبي', 'saint-porphyrius'),
            __('تمام! الإشعارات شغالة على جهازك.', 'saint-porphyrius'),
            home_url('/app/notifications'),
            array('urgency' => 'high', 'tag' => 'sp-test')
        );

        if (!$outcome['sent']) {
            return new WP_Error('send_failed', sprintf(
                /* translators: %s: push service error */
                __('لم يتم التسليم: %s', 'saint-porphyrius'),
                $outcome['gone'] ? __('الاشتراك منتهي على الجهاز', 'saint-porphyrius') : $outcome['last_error']
            ));
        }

        return array('success' => true, 'recipients' => $outcome['sent'], 'devices' => count($subs));
    }
    
    // ================================================================ push queue
    //
    // Pushes used to be sent inline, from the request that triggered them: a
    // blocking HTTP call with a 30-second timeout, reached from
    // SP_Points::add(). Since process_event_points() calls add() once per attendance
    // record, completing a 200-member event fired up to 200 sequential blocking HTTP
    // calls -- which runs out of max_execution_time long before it finishes, leaving
    // points awarded to some members and not others.
    //
    // Now a send is one INSERT, and cron does the talking.

    /**
     * Queue a push instead of sending it. Returns the queue row id.
     *
     * @param string $target  'all' or 'users'
     */
    public function enqueue_push($target, $user_ids, $title, $message, $url = '', $trigger_type = 'manual', $resume = array()) {
        global $wpdb;

        if (!$this->is_configured()) {
            return new WP_Error('not_configured', 'Push notifications are not enabled');
        }

        $user_ids = array_values(array_unique(array_filter(array_map('absint', (array) $user_ids))));

        if ($target === 'users' && empty($user_ids)) {
            return new WP_Error('no_targets', 'No user IDs provided');
        }

        $wpdb->insert(
            $this->queue_table,
            array(
                'title'        => sanitize_text_field($title),
                'message'      => sanitize_textarea_field($message),
                'url'          => esc_url_raw($url),
                'target'       => ($target === 'all') ? 'all' : 'users',
                'user_ids'     => ($target === 'all') ? null : wp_json_encode($user_ids),
                'trigger_type' => sanitize_text_field($trigger_type),
                'status'       => 'pending',
                'created_at'   => current_time('mysql'),
                // A send that ran out of time inline continues from where it stopped.
                // Written in the same INSERT: a job must never be claimable with cursor 0
                // after part of it has already gone out.
                'cursor_id'    => isset($resume['cursor_id']) ? (int) $resume['cursor_id'] : 0,
                'sent_count'   => isset($resume['sent_count']) ? (int) $resume['sent_count'] : 0,
                'fail_count'   => isset($resume['fail_count']) ? (int) $resume['fail_count'] : 0,
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d')
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Drop-in replacements for send_to_users()/send_to_all() that queue instead of
     * sending. Same argument order, so an automatic trigger only has to change its verb.
     *
     * Use these anywhere a notification is a side effect of someone else's request. Keep
     * send_to_*() for the admin's manual "send now", where they are sitting in front of
     * the screen waiting to be told how many people it reached.
     */
    public function queue_to_users($user_ids, $title, $message, $url = '', $trigger_type = 'manual') {
        return $this->enqueue_push('users', $user_ids, $title, $message, $url, $trigger_type);
    }

    public function queue_to_all($title, $message, $url = '', $data = array(), $trigger_type = 'manual') {
        return $this->enqueue_push('all', array(), $title, $message, $url, $trigger_type);
    }

    /**
     * Cron worker: send what's waiting.
     *
     * Claims each job before sending, so two overlapping cron runs cannot send the
     * same notification twice. The claim is a conditional UPDATE -- if it reports
     * zero rows changed, another worker got there first and we skip it.
     *
     * A job is one message for many subscriptions, and native push is one HTTP
     * request per subscription, so a job is worked through in chunks with a
     * cursor. A broadcast too big for one run goes back to 'pending' with its
     * cursor saved and carries on from there next minute.
     */
    public function drain_push_queue($limit = 20) {
        global $wpdb;

        if (!$this->is_configured()) {
            return 0;
        }

        $deadline = microtime(true) + self::DRAIN_TIME_BUDGET;

        $this->recover_stuck_jobs();
        $this->maybe_prune_queue();

        $jobs = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->queue_table}
             WHERE status = 'pending' AND attempts < %d
             ORDER BY id ASC
             LIMIT %d",
            self::MAX_PUSH_ATTEMPTS,
            (int) $limit
        ));

        $sent = 0;

        foreach ($jobs as $job) {
            if (microtime(true) > $deadline) {
                break;
            }

            $claimed = $wpdb->query($wpdb->prepare(
                "UPDATE {$this->queue_table}
                 SET status = 'sending', attempts = attempts + 1, claimed_at = %s
                 WHERE id = %d AND status = 'pending'",
                current_time('mysql', true), // UTC: a clock change must not make a live job look stale
                $job->id
            ));

            if (!$claimed) {
                continue; // another worker took it
            }

            // Read the row again now that it is ours: another worker may have sent part
            // of it and handed it back since the list above was loaded.
            $fresh = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$this->queue_table} WHERE id = %d",
                $job->id
            ));
            if ($fresh) {
                $job = $fresh;
            }

            if ($this->process_queue_job($job, $deadline) === 'sent') {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Work one claimed job. Returns 'sent', 'partial' (more to do next run) or 'error'.
     */
    private function process_queue_job($job, $deadline) {
        global $wpdb;

        $cursor = isset($job->cursor_id) ? (int) $job->cursor_id : 0;
        $sent   = isset($job->sent_count) ? (int) $job->sent_count : 0;
        $failed = isset($job->fail_count) ? (int) $job->fail_count : 0;

        $user_ids = null;
        if ($job->target !== 'all') {
            $user_ids = json_decode((string) $job->user_ids, true);
            if (empty($user_ids) || !is_array($user_ids)) {
                $wpdb->update(
                    $this->queue_table,
                    array('status' => 'failed', 'last_error' => 'Queued job has no recipients'),
                    array('id' => $job->id),
                    array('%s', '%s'),
                    array('%d')
                );
                return 'error';
            }
        }

        while (true) {
            $subs = $this->get_subscription_rows($user_ids, $cursor, self::SEND_CHUNK);
            if (empty($subs)) {
                break;
            }

            $outcome = $this->deliver($subs, $job->title, $job->message, $job->url);

            if ($outcome['transport_down']) {
                // The push services could not be reached at all. Keep the cursor where
                // it was and try the same chunk again later; give up after the cap so a
                // dead job stays visible on the Performance tab instead of looping forever.
                $attempts = (int) $job->attempts + 1;
                $wpdb->update(
                    $this->queue_table,
                    array(
                        'status'     => ($attempts >= self::MAX_PUSH_ATTEMPTS) ? 'failed' : 'pending',
                        'last_error' => substr($outcome['last_error'], 0, 500),
                        'cursor_id'  => $cursor,
                        'sent_count' => $sent,
                        'fail_count' => $failed,
                    ),
                    array('id' => $job->id),
                    array('%s', '%s', '%d', '%d', '%d'),
                    array('%d')
                );
                return 'error';
            }

            $sent   += $outcome['sent'];
            $failed += $outcome['failed'];
            $last    = end($subs);
            $cursor  = (int) $last->id;

            // Save progress after every chunk: if this process dies, the job resumes
            // from here rather than messaging the first chunk a second time.
            $wpdb->update(
                $this->queue_table,
                array(
                    'cursor_id'  => $cursor,
                    'sent_count' => $sent,
                    'fail_count' => $failed,
                    'claimed_at' => current_time('mysql', true),
                ),
                array('id' => $job->id),
                array('%d', '%d', '%d', '%s'),
                array('%d')
            );

            if (count($subs) < self::SEND_CHUNK) {
                break;
            }

            if (microtime(true) > $deadline) {
                // Out of time but making progress: hand it back without spending an attempt.
                $wpdb->query($wpdb->prepare(
                    "UPDATE {$this->queue_table}
                     SET status = 'pending', attempts = GREATEST(attempts, 1) - 1
                     WHERE id = %d",
                    $job->id
                ));
                return 'partial';
            }
        }

        // Finished. Nobody subscribed is not a failure -- there was simply no one to tell.
        $wpdb->update(
            $this->queue_table,
            array('status' => 'sent', 'sent_at' => current_time('mysql'), 'last_error' => null),
            array('id' => $job->id),
            array('%s', '%s', '%s'),
            array('%d')
        );

        $this->log_notification(
            $job->title,
            $job->message,
            $job->url,
            $job->target === 'all' ? 'all' : 'specific_users',
            $user_ids,
            $sent,
            $job->trigger_type
        );

        return 'sent';
    }

    /**
     * A worker that died mid-send leaves its job in 'sending' forever. Put those back.
     */
    private function recover_stuck_jobs() {
        global $wpdb;

        // claimed_at is stored in UTC, created_at in site time.
        $claimed_cutoff = gmdate('Y-m-d H:i:s', time() - 10 * MINUTE_IN_SECONDS);
        $created_cutoff = date('Y-m-d H:i:s', current_time('timestamp') - 10 * MINUTE_IN_SECONDS);

        $wpdb->query($wpdb->prepare(
            "UPDATE {$this->queue_table}
             SET status = IF(attempts >= %d, 'failed', 'pending'),
                 last_error = IF(attempts >= %d, 'Worker stopped while sending', last_error)
             WHERE status = 'sending' AND (claimed_at IS NULL OR claimed_at < %s) AND created_at < %s",
            self::MAX_PUSH_ATTEMPTS,
            self::MAX_PUSH_ATTEMPTS,
            $claimed_cutoff,
            $created_cutoff
        ));
    }

    /**
     * Finished jobs are only useful for a while. Clear them out once a day.
     */
    private function maybe_prune_queue() {
        global $wpdb;

        if (get_transient('sp_push_queue_pruned')) {
            return;
        }
        set_transient('sp_push_queue_pruned', 1, DAY_IN_SECONDS);

        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$this->queue_table} WHERE status IN ('sent', 'failed') AND created_at < %s",
            date('Y-m-d H:i:s', current_time('timestamp') - 30 * DAY_IN_SECONDS)
        ));
    }

    // ---------------------------------------------------------------- batching

    /**
     * Collect notifications instead of sending them one at a time.
     *
     * Awarding points to 200 members produced 200 inbox INSERTs and 200 pushes. While a
     * batch is open, notify_points_change() buffers instead, and end_batch() writes the
     * inbox rows as one statement and queues ONE push for everybody.
     *
     * The push body is necessarily generic -- 200 personalised bodies cannot be a single
     * queued job -- but the per-member detail is already in their inbox row and on
     * /app/points. The push is the nudge, not the record.
     */
    public function begin_batch() {
        $this->batch = array(
            'user_ids' => array(),
            'inbox'    => array(),
        );
    }

    public function is_batching() {
        return $this->batch !== null;
    }

    /**
     * Drop a batch without writing or sending anything. For a caller that replaces the
     * automatic per-member notices with one message of its own.
     */
    public function cancel_batch() {
        $this->batch = null;
    }

    /**
     * Flush a batch. $summary_title/$summary_message are the single push everyone gets;
     * pass an empty title to write the inbox rows but send no push.
     */
    public function end_batch($summary_title = '', $summary_message = '', $url = '', $trigger_type = 'auto_points') {
        if ($this->batch === null) {
            return;
        }

        $batch       = $this->batch;
        $this->batch = null; // reset first: the writes below must not re-enter the buffer

        // One statement, not one per member. Each member's message differs ("+10, your
        // balance is 340"), so this cannot reuse create_inbox_for_users().
        $this->insert_inbox_rows($batch['inbox']);

        $user_ids = array_values(array_unique($batch['user_ids']));

        if (!empty($user_ids) && $summary_title !== '' && $this->is_configured()) {
            $this->enqueue_push('users', $user_ids, $summary_title, $summary_message, $url, $trigger_type);
        }
    }

    /**
     * Write many inbox rows -- with different content each -- in one INSERT.
     *
     * Nullable columns are emitted as a literal NULL. prepare() coerces null to '' for
     * %s and 0 for %d, which would quietly write empty strings into columns whose
     * schema says "absent".
     */
    private function insert_inbox_rows($entries) {
        global $wpdb;

        if (empty($entries)) {
            return 0;
        }

        $nullable = function ($value, $format) use ($wpdb) {
            if ($value === null || $value === '') {
                return 'NULL';
            }

            return $wpdb->prepare($format, $value);
        };

        $now  = current_time('mysql');
        $rows = array();

        foreach ($entries as $entry) {
            $entry = wp_parse_args($entry, array(
                'user_id'     => 0,
                'title'       => '',
                'message'     => '',
                'body_html'   => null,
                'icon'        => '🔔',
                'type'        => 'custom',
                'link_type'   => null,
                'link_id'     => null,
                'url'         => '',
                'push_log_id' => null,
                'created_by'  => null,
            ));

            $rows[] = '(' . implode(', ', array(
                $wpdb->prepare('%d', absint($entry['user_id'])),
                $wpdb->prepare('%s', sanitize_text_field($entry['title'])),
                $wpdb->prepare('%s', sanitize_textarea_field($entry['message'])),
                $nullable(!empty($entry['body_html']) ? wp_kses_post($entry['body_html']) : null, '%s'),
                $wpdb->prepare('%s', sanitize_text_field($entry['icon'])),
                $wpdb->prepare('%s', sanitize_text_field($entry['type'])),
                $nullable($entry['link_type'] ? sanitize_text_field($entry['link_type']) : null, '%s'),
                $nullable($entry['link_id'] ? absint($entry['link_id']) : null, '%d'),
                $wpdb->prepare('%s', esc_url_raw($entry['url'])),
                $nullable($entry['push_log_id'] ? absint($entry['push_log_id']) : null, '%d'),
                '0', // is_read
                $nullable($entry['created_by'] ? absint($entry['created_by']) : null, '%d'),
                $wpdb->prepare('%s', $now),
            )) . ')';
        }

        $sql = "INSERT INTO {$this->inbox_table}
                (user_id, title, message, body_html, icon, type, link_type, link_id, url, push_log_id, is_read, created_by, created_at)
                VALUES " . implode(', ', $rows);

        return (int) $wpdb->query($sql);
    }

    /**
     * Diagnostic logging for push delivery.
     *
     * Only under WP_DEBUG, and never the payload, an endpoint or a key: on a busy
     * event that would be a lot of disk I/O and a lot of member data sitting in a
     * log file nobody reads.
     */
    private function debug_log($message) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('SP Push: ' . $message);
        }
    }

    /**
     * Log a sent notification
     *
     * @param int $sent_count Subscriptions the push services accepted it for.
     */
    private function log_notification($title, $message, $url, $segment, $target_users, $sent_count, $trigger_type = 'manual') {
        global $wpdb;

        $wpdb->insert(
            $this->log_table,
            array(
                'title' => sanitize_text_field($title),
                'message' => sanitize_textarea_field($message),
                'url' => esc_url_raw($url),
                'segment' => $segment,
                'target_users' => $target_users ? wp_json_encode($target_users) : null,
                'sent_count' => (int) $sent_count,
                'trigger_type' => $trigger_type,
                'sent_by' => get_current_user_id(),
                'sent_at' => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s')
        );

        return $wpdb->insert_id;
    }
    
    /**
     * Get notification log
     */
    public function get_notification_log($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'limit' => 20,
            'offset' => 0,
            'trigger_type' => '',
        );
        $args = wp_parse_args($args, $defaults);
        
        $where = "1=1";
        $values = array();
        
        if (!empty($args['trigger_type'])) {
            $where .= " AND trigger_type = %s";
            $values[] = $args['trigger_type'];
        }
        
        $values[] = $args['limit'];
        $values[] = $args['offset'];
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, u.display_name as sent_by_name 
             FROM {$this->log_table} l 
             LEFT JOIN {$wpdb->users} u ON l.sent_by = u.ID 
             WHERE $where 
             ORDER BY l.sent_at DESC 
             LIMIT %d OFFSET %d",
            $values
        ));
    }
    
    // ==========================================
    // IN-APP NOTIFICATION INBOX
    // ==========================================
    
    /**
     * Create an in-app notification for specific user or all users
     */
    public function create_inbox_notification($args) {
        global $wpdb;
        
        $defaults = array(
            'user_id'    => 0, // 0 = broadcast to all
            'title'      => '',
            'message'    => '',
            'body_html'  => null,
            'icon'       => '🔔',
            'type'       => 'custom', // custom, event, quiz, system, registration, points, reminder
            'link_type'  => null,     // event, quiz, page, url
            'link_id'    => null,     // event_id or quiz content_id
            'url'        => '',
            'push_log_id' => null,
            'created_by' => get_current_user_id(),
        );
        $args = wp_parse_args($args, $defaults);
        
        $wpdb->insert(
            $this->inbox_table,
            array(
                'user_id'     => absint($args['user_id']),
                'title'       => sanitize_text_field($args['title']),
                'message'     => sanitize_textarea_field($args['message']),
                'body_html'   => !empty($args['body_html']) ? wp_kses_post($args['body_html']) : null,
                'icon'        => sanitize_text_field($args['icon']),
                'type'        => sanitize_text_field($args['type']),
                'link_type'   => $args['link_type'] ? sanitize_text_field($args['link_type']) : null,
                'link_id'     => $args['link_id'] ? absint($args['link_id']) : null,
                'url'         => esc_url_raw($args['url']),
                'push_log_id' => $args['push_log_id'] ? absint($args['push_log_id']) : null,
                'is_read'     => 0,
                'created_by'  => $args['created_by'] ? absint($args['created_by']) : null,
                'created_at'  => current_time('mysql'),
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s')
        );
        
        return $wpdb->insert_id;
    }
    
    /**
     * Create inbox notifications for multiple specific users.
     *
     * One multi-row INSERT rather than one INSERT per member. Announcing something to
     * 200 members was 200 round-trips; now it is one statement.
     *
     * Returns the number of rows written (the old per-row insert ids are not available
     * from a batched insert, and no caller used them).
     */
    public function create_inbox_for_users($user_ids, $args) {
        global $wpdb;

        $user_ids = array_values(array_unique(array_filter(array_map('absint', (array) $user_ids))));

        if (empty($user_ids)) {
            return 0;
        }

        $defaults = array(
            'title'      => '',
            'message'    => '',
            'body_html'  => null,
            'icon'       => '🔔',
            'type'       => 'custom',
            'link_type'  => null,
            'link_id'    => null,
            'url'        => '',
            'push_log_id' => null,
            'created_by' => get_current_user_id(),
        );
        $args = wp_parse_args($args, $defaults);

        // Every member gets an identical row apart from user_id, so sanitise and escape
        // the shared columns exactly once and reuse the literal.
        //
        // These columns are DEFAULT NULL and $wpdb->insert() stored real NULLs. prepare()
        // would coerce null to '' for %s and 0 for %d, so nullable columns are emitted as
        // a literal NULL instead -- otherwise this "optimisation" would quietly start
        // writing empty strings where the schema means "absent".
        $nullable = function ($value, $format) use ($wpdb) {
            if ($value === null || $value === '') {
                return 'NULL';
            }

            return $wpdb->prepare($format, $value);
        };

        $shared = implode(', ', array(
            $wpdb->prepare('%s', sanitize_text_field($args['title'])),
            $wpdb->prepare('%s', sanitize_textarea_field($args['message'])),
            $nullable(!empty($args['body_html']) ? wp_kses_post($args['body_html']) : null, '%s'),
            $wpdb->prepare('%s', sanitize_text_field($args['icon'])),
            $wpdb->prepare('%s', sanitize_text_field($args['type'])),
            $nullable($args['link_type'] ? sanitize_text_field($args['link_type']) : null, '%s'),
            $nullable($args['link_id'] ? absint($args['link_id']) : null, '%d'),
            $wpdb->prepare('%s', esc_url_raw($args['url'])),
            $nullable($args['push_log_id'] ? absint($args['push_log_id']) : null, '%d'),
            '0', // is_read
            $nullable($args['created_by'] ? absint($args['created_by']) : null, '%d'),
            $wpdb->prepare('%s', current_time('mysql')),
        ));

        $rows = array();
        foreach ($user_ids as $user_id) {
            $rows[] = '(' . $wpdb->prepare('%d', $user_id) . ', ' . $shared . ')';
        }

        $sql = "INSERT INTO {$this->inbox_table}
                (user_id, title, message, body_html, icon, type, link_type, link_id, url, push_log_id, is_read, created_by, created_at)
                VALUES " . implode(', ', $rows);

        return (int) $wpdb->query($sql);
    }
    
    /**
     * Get notifications for a specific user (their personal + broadcasts)
     */
    public function get_user_notifications($user_id, $args = array()) {
        global $wpdb;
        
        $defaults = array(
            'limit'  => 30,
            'offset' => 0,
            'unread_only' => false,
        );
        $args = wp_parse_args($args, $defaults);
        
        $where = "WHERE (user_id = %d OR user_id = 0)";
        $values = array($user_id);
        
        if ($args['unread_only']) {
            $where .= " AND is_read = 0";
        }
        
        $values[] = $args['limit'];
        $values[] = $args['offset'];
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->inbox_table} $where ORDER BY created_at DESC LIMIT %d OFFSET %d",
            $values
        ));
    }
    
    /**
     * Get single notification by ID
     */
    public function get_notification($notification_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->inbox_table} WHERE id = %d",
            $notification_id
        ));
    }
    
    /**
     * Get unread notification count for a user
     */
    public function get_unread_count($user_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->inbox_table} WHERE (user_id = %d OR user_id = 0) AND is_read = 0",
            $user_id
        ));
    }
    
    /**
     * Check if a specific broadcast notification was read by user
     * For broadcast (user_id=0) notifications, we track reads in usermeta
     */
    public function get_user_read_broadcast_ids($user_id) {
        $read_ids = get_user_meta($user_id, 'sp_read_broadcast_notifs', true);
        return is_array($read_ids) ? $read_ids : array();
    }
    
    /**
     * Get accurate unread count considering broadcast reads
     */
    public function get_accurate_unread_count($user_id) {
        global $wpdb;
        
        // Personal unread
        $personal_unread = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->inbox_table} WHERE user_id = %d AND is_read = 0",
            $user_id
        ));
        
        // Broadcast unread (not in user's read list)
        $read_broadcast_ids = $this->get_user_read_broadcast_ids($user_id);
        
        if (!empty($read_broadcast_ids)) {
            $placeholders = implode(',', array_fill(0, count($read_broadcast_ids), '%d'));
            $broadcast_unread = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->inbox_table} WHERE user_id = 0 AND id NOT IN ($placeholders)",
                $read_broadcast_ids
            ));
        } else {
            $broadcast_unread = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$this->inbox_table} WHERE user_id = 0"
            );
        }
        
        return $personal_unread + $broadcast_unread;
    }
    
    /**
     * Mark a notification as read
     */
    public function mark_as_read($notification_id, $user_id) {
        global $wpdb;
        
        $notif = $this->get_notification($notification_id);
        if (!$notif) return false;
        
        // If broadcast, track in usermeta
        if ($notif->user_id == 0) {
            $read_ids = $this->get_user_read_broadcast_ids($user_id);
            if (!in_array($notification_id, $read_ids)) {
                $read_ids[] = $notification_id;
                update_user_meta($user_id, 'sp_read_broadcast_notifs', $read_ids);
            }
            return true;
        }
        
        // Personal notification - update directly
        if ($notif->user_id == $user_id) {
            return $wpdb->update(
                $this->inbox_table,
                array('is_read' => 1),
                array('id' => $notification_id),
                array('%d'),
                array('%d')
            );
        }
        
        return false;
    }
    
    /**
     * Mark all notifications as read for a user
     */
    public function mark_all_read($user_id) {
        global $wpdb;
        
        // Mark personal notifications
        $wpdb->query($wpdb->prepare(
            "UPDATE {$this->inbox_table} SET is_read = 1 WHERE user_id = %d AND is_read = 0",
            $user_id
        ));
        
        // Mark all broadcasts as read
        $broadcast_ids = $wpdb->get_col(
            "SELECT id FROM {$this->inbox_table} WHERE user_id = 0"
        );
        if (!empty($broadcast_ids)) {
            update_user_meta($user_id, 'sp_read_broadcast_notifs', array_map('intval', $broadcast_ids));
        }
        
        return true;
    }
    
    /**
     * Check if a notification is read by a specific user
     */
    public function is_notification_read($notification_id, $user_id) {
        $notif = $this->get_notification($notification_id);
        if (!$notif) return true;
        
        if ($notif->user_id == 0) {
            $read_ids = $this->get_user_read_broadcast_ids($user_id);
            return in_array($notification_id, $read_ids);
        }
        
        return (bool) $notif->is_read;
    }
    
    /**
     * Build the URL for a notification based on its link type
     */
    public function get_notification_url($notification) {
        if (!empty($notification->link_type) && !empty($notification->link_id)) {
            switch ($notification->link_type) {
                case 'event':
                    return home_url('/app/events/' . intval($notification->link_id));
                case 'quiz':
                    return home_url('/app/quizzes?quiz_id=' . $notification->link_id);
            }
        }
        
        // If has body_html, link to notification detail page
        if (!empty($notification->body_html)) {
            return home_url('/app/notifications?view=' . $notification->id);
        }
        
        // Fallback to stored URL
        if (!empty($notification->url)) {
            return $notification->url;
        }
        
        return home_url('/app/notifications');
    }
    
    // ==========================================
    // AUTO NOTIFICATION TRIGGERS
    // ==========================================
    
    /**
     * Should this automatic trigger also push? (The inbox row is always written.)
     */
    private function is_auto_push_on($setting_key) {
        $settings = $this->get_settings();
        return !empty($settings[$setting_key]) && $this->is_configured();
    }

    /**
     * Notify about new event
     */
    public function notify_new_event($event) {
        $title = '📅 فعالية جديدة';
        $message = sprintf('أبناء وبنات برفوريوس! 📅 فعالية جديدة: %s — يوم %s. سجّلوا حضوركم!', 
            $event->title_ar ?: $event->title,
            date_i18n('j F Y', strtotime($event->event_date))
        );
        $url = home_url('/app/events/' . intval($event->id));
        
        // Create in-app inbox notification (broadcast to all)
        $this->create_inbox_notification(array(
            'user_id'   => 0,
            'title'     => $title,
            'message'   => $message,
            'icon'      => '📅',
            'type'      => 'event',
            'link_type' => 'event',
            'link_id'   => $event->id,
            'url'       => $url,
        ));
        
        // Send push notification
        if ($this->is_auto_push_on('auto_new_event')) {
            $this->queue_to_all($title, $message, $url, array(), 'auto_event');
        }
    }
    
    /**
     * Notify a user that their registration was approved
     */
    public function notify_user_approved($user_id) {
        $user = get_userdata($user_id);
        if (!$user) return;
        
        $title = '🎉 تم قبول طلبك!';
        $gender = get_user_meta($user_id, 'sp_gender', true) ?: 'male';
        $first_name = $user->first_name ?: $user->display_name;
        if ($gender === 'female') {
            $message = sprintf('بنت برفوريوس! مرحباً! 🎉 تم قبول طلب انضمامك لأسرة القديس برفوريوس — نورتينا %s وأهلاً بيكي وسطينا! ⛪', $first_name);
        } else {
            $message = sprintf('ابن برفوريوس! مرحباً! 🎉 تم قبول طلب انضمامك لأسرة القديس برفوريوس — نورتنا %s وأهلاً بيك وسطينا! ⛪', $first_name);
        }
        $url = home_url('/app/dashboard');
        
        // Create in-app inbox notification
        $this->create_inbox_notification(array(
            'user_id'  => $user_id,
            'title'    => $title,
            'message'  => $message,
            'icon'     => '🎉',
            'type'     => 'registration',
            'url'      => $url,
        ));
        
        // Send push notification
        if ($this->is_auto_push_on('auto_registration_approved')) {
            $this->queue_to_users(array($user_id), $title, $message, $url, 'auto_registration');
        }
    }
    
    /**
     * Notify about a new quiz
     */
    public function notify_new_quiz($content) {
        $title = '📝 اختبار جديد';
        $message = sprintf('أبناء برفوريوس! 📝 اختبار جديد: %s — جاوبوا واكسبوا نقاط! 🏆', $content->title_ar);
        $url = home_url('/app/quizzes?quiz_id=' . $content->id);
        
        // Create in-app inbox notification (broadcast to all)
        $this->create_inbox_notification(array(
            'user_id'   => 0,
            'title'     => $title,
            'message'   => $message,
            'icon'      => '📝',
            'type'      => 'quiz',
            'link_type' => 'quiz',
            'link_id'   => $content->id,
            'url'       => $url,
        ));
        
        // Send push notification
        if ($this->is_auto_push_on('auto_new_quiz')) {
            $this->queue_to_all($title, $message, $url, array(), 'auto_quiz');
        }
    }
    
    /**
     * Notify user about points milestone
     */
    public function notify_points_milestone($user_id, $milestone) {
        $title = '🏆 ابن/بنت برفوريوس! مبروك!';
        $message = sprintf('ابن/بنت برفوريوس! مبروك! 🏆 وصلت لـ %d نقطة — أسرة برفوريوس فخورة بيك! استمر 💪', $milestone);
        $url = home_url('/app/points');
        
        // Create in-app inbox notification
        $this->create_inbox_notification(array(
            'user_id'  => $user_id,
            'title'    => $title,
            'message'  => $message,
            'icon'     => '🏆',
            'type'     => 'points',
            'url'      => $url,
        ));
        
        // Send push notification
        if ($this->is_configured()) {
            $this->queue_to_users(array($user_id), $title, $message, $url, 'auto_points');
        }
    }

    /**
     * Notify user about points added or deducted
     */
    public function notify_points_change($user_id, $points, $new_balance, $reason = '') {
        if ($points == 0) return;

        $url = home_url('/app/points');

        if ($points > 0) {
            $icon = '⭐';
            $title = sprintf('⭐ +%d نقطة', $points);
            $message = $reason
                ? sprintf('ابن/بنت برفوريوس! أحسنت! ⭐ +%d نقطة (%s). رصيدك دلوقتي %d نقطة — استمر! 💪', $points, $reason, $new_balance)
                : sprintf('ابن/بنت برفوريوس! أحسنت! ⭐ +%d نقطة! رصيدك دلوقتي %d نقطة — استمر! 💪', $points, $new_balance);
        } else {
            $icon = '📉';
            $abs = abs($points);
            $title = sprintf('📉 -%d نقطة', $abs);
            $message = $reason
                ? sprintf('📉 ابن/بنت برفوريوس! تم خصم %d نقطة (%s). رصيدك %d نقطة — وحشتنا! مستنينك المرة الجاية 🙏', $abs, $reason, $new_balance)
                : sprintf('📉 ابن/بنت برفوريوس! تم خصم %d نقطة. رصيدك %d نقطة — وحشتنا! 🙏', $abs, $new_balance);
        }

        $entry = array(
            'user_id'  => $user_id,
            'title'    => $title,
            'message'  => $message,
            'icon'     => $icon,
            'type'     => 'points',
            'url'      => $url,
        );

        // Inside a batch (completing an event awards every attendee at once), buffer
        // instead of writing and sending per member. end_batch() writes the inbox rows
        // in one statement and queues a single push for everyone.
        if ($this->batch !== null) {
            $this->batch['inbox'][]    = $entry;
            $this->batch['user_ids'][] = (int) $user_id;

            return;
        }

        $this->create_inbox_notification($entry);

        // Queued, not sent. This used to be a blocking wp_remote_post() with a 30s
        // timeout, sitting on the request path of whoever triggered the award.
        if ($this->is_configured()) {
            $this->enqueue_push('users', array($user_id), $title, $message, $url, 'auto_points');
        }
    }

    /**
     * Send event reminders for upcoming events
     */
    public function send_event_reminders() {
        $settings = $this->get_settings();
        $reminder_hours = !empty($settings['event_reminder_hours']) ? $settings['event_reminder_hours'] : 24;
        
        $events_handler = SP_Events::get_instance();
        $upcoming_events = $events_handler->get_upcoming(10);
        
        foreach ($upcoming_events as $event) {
            $event_time = strtotime($event->event_date . ' ' . $event->start_time);
            $now = current_time('timestamp');
            $diff_hours = ($event_time - $now) / 3600;
            
            // Send reminder if within the reminder window (and not past)
            if ($diff_hours > 0 && $diff_hours <= $reminder_hours) {
                // Check if reminder already sent for this event
                $already_sent = get_post_meta($event->id, '_sp_reminder_sent', true);
                if ($already_sent) continue;
                
                $title = '⛏️ أبناء وبنات برفوريوس — تذكير!';
                $message = sprintf('%s - %s الساعة %s', 
                    $event->title_ar ?: $event->title,
                    date_i18n('j F', strtotime($event->event_date)),
                    $event->start_time
                );
                $url = home_url('/app/events/' . intval($event->id));
                
                // Create in-app inbox notification (broadcast to all)
                $this->create_inbox_notification(array(
                    'user_id'   => 0,
                    'title'     => $title,
                    'message'   => $message,
                    'icon'      => '⏰',
                    'type'      => 'reminder',
                    'link_type' => 'event',
                    'link_id'   => $event->id,
                    'url'       => $url,
                ));
                
                // Send push notification
                // Queued: cron is already the one running this, and the queue
                // writes the log row itself (it used to be logged twice).
                if ($this->is_configured()) {
                    $this->queue_to_all($title, $message, $url, array(), 'auto_event_reminder');
                }
                
                // Mark reminder as sent
                update_post_meta($event->id, '_sp_reminder_sent', 1);
            }
        }
    }
    
    // ==========================================
    // ADMIN: SEND CUSTOM NOTIFICATION
    // ==========================================
    
    /**
     * Send a manual notification from admin (push + inbox)
     */
    public function send_admin_notification($title, $message, $url = '', $segment = 'all', $user_ids = array(), $extra = array()) {
        $defaults = array(
            'body_html' => '',
            'link_type' => null,
            'link_id'   => null,
            'icon'      => '🔔',
        );
        $extra = wp_parse_args($extra, $defaults);
        
        // Determine notification type from link_type
        $type = 'custom';
        if ($extra['link_type'] === 'event') $type = 'event';
        if ($extra['link_type'] === 'quiz') $type = 'quiz';
        
        // Build the URL based on link_type if not manually set
        $notif_url = $url;
        if (!empty($extra['link_type']) && !empty($extra['link_id'])) {
            if ($extra['link_type'] === 'event') {
                $notif_url = home_url('/app/events/' . intval($extra['link_id']));
            } elseif ($extra['link_type'] === 'quiz') {
                $notif_url = home_url('/app/quizzes?quiz_id=' . $extra['link_id']);
            }
        }
        
        // Create in-app inbox notifications
        if ($segment === 'specific_users' && !empty($user_ids)) {
            foreach ((array) $user_ids as $uid) {
                $inbox_id = $this->create_inbox_notification(array(
                    'user_id'   => $uid,
                    'title'     => $title,
                    'message'   => $message,
                    'body_html' => $extra['body_html'],
                    'icon'      => $extra['icon'],
                    'type'      => $type,
                    'link_type' => $extra['link_type'],
                    'link_id'   => $extra['link_id'],
                    'url'       => $notif_url,
                ));
                
                // If body_html provided and no specific URL, auto-link to notification page
                if (!empty($extra['body_html']) && empty($url) && empty($extra['link_type'])) {
                    global $wpdb;
                    $wpdb->update(
                        $this->inbox_table,
                        array('url' => home_url('/app/notifications?view=' . $inbox_id)),
                        array('id' => $inbox_id)
                    );
                    $notif_url = home_url('/app/notifications?view=' . $inbox_id);
                }
            }
        } else {
            // Broadcast to all
            $inbox_id = $this->create_inbox_notification(array(
                'user_id'   => 0,
                'title'     => $title,
                'message'   => $message,
                'body_html' => $extra['body_html'],
                'icon'      => $extra['icon'],
                'type'      => $type,
                'link_type' => $extra['link_type'],
                'link_id'   => $extra['link_id'],
                'url'       => $notif_url,
            ));
            
            // If body_html provided and no specific URL, auto-link to notification page
            if (!empty($extra['body_html']) && empty($url) && empty($extra['link_type'])) {
                global $wpdb;
                $wpdb->update(
                    $this->inbox_table,
                    array('url' => home_url('/app/notifications?view=' . $inbox_id)),
                    array('id' => $inbox_id)
                );
                $notif_url = home_url('/app/notifications?view=' . $inbox_id);
            }
        }
        
        // Send the push
        if (!$this->is_configured()) {
            // Return success even without push - inbox notification was created
            return array('success' => true, 'recipients' => 0, 'inbox_only' => true);
        }
        
        if (empty($title) || empty($message)) {
            return new WP_Error('missing_data', 'العنوان والرسالة مطلوبان');
        }
        
        if ($segment === 'specific_users' && !empty($user_ids)) {
            return $this->send_to_users($user_ids, $title, $message, $notif_url ?: $url, 'manual');
        }
        
        // Send to all subscribers
        return $this->send_to_all($title, $message, $notif_url ?: $url);
    }
    
    /**
     * Health check of the native push setup (nothing is sent).
     */
    public function test_connection() {
        if (!class_exists('SP_WebPush') || !SP_WebPush::is_supported()) {
            return new WP_Error('unsupported', __('السيرفر لا يدعم Web Push: يلزم امتداد OpenSSL مع منحنى P-256.', 'saint-porphyrius'));
        }

        $keys = SP_WebPush::get_keys(true);
        if (!$keys) {
            return new WP_Error('no_keys', __('تعذّر إنشاء مفاتيح VAPID.', 'saint-porphyrius'));
        }

        // Prove the stored pair still works by signing with it.
        $jwt = SP_WebPush::sign_jwt(array('aud' => home_url(), 'exp' => time() + 60), $keys['private_pem']);
        if (is_wp_error($jwt)) {
            return $jwt;
        }

        return array(
            'success'     => true,
            'public_key'  => $keys['public'],
            'subscribers' => $this->get_subscriber_count(true),
            'https'       => is_ssl() || strpos(home_url('/'), 'https://') === 0,
            'message'     => __('الإشعارات الأصلية جاهزة ✅', 'saint-porphyrius'),
        );
    }
}

// Initialize
SP_Notifications::get_instance();

