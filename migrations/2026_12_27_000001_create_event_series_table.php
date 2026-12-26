<?php
/**
 * Migration: repeating events
 *
 * sp_event_series holds the rule ("every week on Friday, create it 7 days before");
 * sp_events.series_id says which rule an event came from.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Migration_Create_Event_Series_Table {

    public function up() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $table = $wpdb->prefix . 'sp_event_series';

        if (!$wpdb->get_var("SHOW TABLES LIKE '$table'")) {
            $wpdb->query("CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                source_event_id bigint(20) unsigned NOT NULL,
                frequency varchar(10) NOT NULL DEFAULT 'weekly',
                interval_n int(11) NOT NULL DEFAULT 1,
                weekdays varchar(20) NOT NULL DEFAULT '',
                month_day tinyint(3) unsigned NOT NULL DEFAULT 0,
                starts_on date NOT NULL,
                ends_on date DEFAULT NULL,
                lead_days int(11) NOT NULL DEFAULT 7,
                copy_buses tinyint(1) NOT NULL DEFAULT 1,
                is_active tinyint(1) NOT NULL DEFAULT 1,
                last_date date NOT NULL,
                created_by bigint(20) unsigned DEFAULT NULL,
                created_at datetime NOT NULL,
                updated_at datetime DEFAULT NULL,
                PRIMARY KEY (id),
                KEY active (is_active),
                KEY source_event (source_event_id)
            ) $charset_collate ENGINE=InnoDB");

            if (!$wpdb->get_var("SHOW TABLES LIKE '$table'")) {
                throw new Exception('Could not create ' . $table . ': ' . $wpdb->last_error);
            }
        }

        $events = $wpdb->prefix . 'sp_events';
        if ($wpdb->get_var("SHOW TABLES LIKE '$events'") && !$wpdb->get_results("SHOW COLUMNS FROM $events LIKE 'series_id'")) {
            $wpdb->query("ALTER TABLE $events ADD COLUMN series_id bigint(20) unsigned DEFAULT NULL, ADD KEY series_id (series_id)");
            $error = $wpdb->last_error;
            if (!$wpdb->get_results("SHOW COLUMNS FROM $events LIKE 'series_id'")) {
                throw new Exception('Could not add series_id to ' . $events . ': ' . $error);
            }
        }
    }

    public function down() {
        global $wpdb;
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}sp_event_series");
    }
}
