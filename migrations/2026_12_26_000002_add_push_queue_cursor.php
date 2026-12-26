<?php
/**
 * Migration: let a queued push be sent in chunks
 *
 * With native push a broadcast is one HTTP request per subscription instead of
 * one request in total, so a job has to be able to stop and continue:
 *   cursor_id   last subscription id already messaged
 *   sent_count  accepted by the push services so far
 *   fail_count  refused so far
 *   claimed_at  when a worker last touched the job (to spot one that died)
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Migration_Add_Push_Queue_Cursor {

    private $columns = array(
        'cursor_id'  => "bigint(20) unsigned NOT NULL DEFAULT 0",
        'sent_count' => "int(11) NOT NULL DEFAULT 0",
        'fail_count' => "int(11) NOT NULL DEFAULT 0",
        'claimed_at' => "datetime DEFAULT NULL",
    );

    public function up() {
        global $wpdb;

        $table = $wpdb->prefix . 'sp_push_queue';

        if (!$wpdb->get_var("SHOW TABLES LIKE '$table'")) {
            return;
        }

        foreach ($this->columns as $name => $definition) {
            $exists = $wpdb->get_results("SHOW COLUMNS FROM $table LIKE '$name'");
            if (empty($exists)) {
                $wpdb->query("ALTER TABLE $table ADD COLUMN $name $definition");
                $error = $wpdb->last_error;
                if (!$wpdb->get_results("SHOW COLUMNS FROM $table LIKE '$name'")) {
                    throw new Exception('Could not add ' . $name . ' to ' . $table . ': ' . $error);
                }
            }
        }
    }

    public function down() {
        global $wpdb;

        $table = $wpdb->prefix . 'sp_push_queue';

        foreach (array_keys($this->columns) as $name) {
            $exists = $wpdb->get_results("SHOW COLUMNS FROM $table LIKE '$name'");
            if (!empty($exists)) {
                $wpdb->query("ALTER TABLE $table DROP COLUMN $name");
            }
        }
    }
}
