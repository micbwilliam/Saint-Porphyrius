<?php
/**
 * Migration: Native Web Push subscriptions
 *
 * Push no longer goes through OneSignal. A browser subscription is an endpoint
 * URL plus two keys, and it is ours to store. The old sp_push_subscribers table
 * (OneSignal ids, which cannot be converted) is left alone as history.
 *
 * The endpoint can be longer than an index allows, so uniqueness is enforced on
 * its SHA-256.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Migration_Create_Webpush_Subscriptions_Table {

    public function up() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . 'sp_webpush_subscriptions';

        if (!$wpdb->get_var("SHOW TABLES LIKE '$table'")) {
            $wpdb->query("CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                user_id bigint(20) unsigned NOT NULL,
                endpoint text NOT NULL,
                endpoint_hash char(64) NOT NULL,
                p256dh varchar(191) NOT NULL,
                auth varchar(64) NOT NULL,
                device_type varchar(20) NOT NULL DEFAULT 'web',
                browser varchar(50) NOT NULL DEFAULT '',
                subscribed_at datetime NOT NULL,
                last_active datetime DEFAULT NULL,
                fail_count int(11) NOT NULL DEFAULT 0,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (id),
                UNIQUE KEY endpoint_hash (endpoint_hash),
                KEY user_active (user_id, is_active),
                KEY active_id (is_active, id)
            ) $charset_collate ENGINE=InnoDB");

            if (!$wpdb->get_var("SHOW TABLES LIKE '$table'")) {
                throw new Exception('Could not create ' . $table . ': ' . $wpdb->last_error);
            }
        }

        // The bonus for turning notifications on is now 100 points. Done once, here,
        // so a value the admin picks later is never overwritten again.
        $settings = get_option('sp_push_settings', array());
        if (!is_array($settings)) {
            $settings = array();
        }
        $settings['subscription_points'] = 100;
        $settings['subscription_points_enabled'] = 1;
        update_option('sp_push_settings', $settings);
    }

    public function down() {
        global $wpdb;
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sp_webpush_subscriptions");
    }
}
