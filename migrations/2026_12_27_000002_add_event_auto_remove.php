<?php
/**
 * Migration: events that leave the app by themselves
 *
 * sp_events.auto_remove_days: how many days after its date an event stops being
 * listed. NULL = never. Nothing is deleted: attendance and points stay.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Migration_Add_Event_Auto_Remove {

    public function up() {
        global $wpdb;

        $table = $wpdb->prefix . 'sp_events';
        if (!$wpdb->get_var("SHOW TABLES LIKE '$table'")) {
            return;
        }
        if (!$wpdb->get_results("SHOW COLUMNS FROM $table LIKE 'auto_remove_days'")) {
            $wpdb->query("ALTER TABLE $table ADD COLUMN auto_remove_days int(11) DEFAULT NULL");
            $error = $wpdb->last_error;
            if (!$wpdb->get_results("SHOW COLUMNS FROM $table LIKE 'auto_remove_days'")) {
                throw new Exception('Could not add auto_remove_days to ' . $table . ': ' . $error);
            }
        }
    }

    public function down() {
        global $wpdb;
        $wpdb->query("ALTER TABLE {$wpdb->prefix}sp_events DROP COLUMN auto_remove_days");
    }
}
