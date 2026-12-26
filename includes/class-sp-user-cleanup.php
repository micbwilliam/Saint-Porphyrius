<?php
/**
 * Saint Porphyrius - Deleted accounts leave nothing behind
 *
 * Deleting a member removed the WordPress user but left their rows in the
 * plugin's own tables: points, attendance, bus seats, quiz attempts, profile...
 * So a deleted account kept its place on the leaderboard (as a nameless row),
 * kept holding a bus seat, and kept being counted. This removes a user's data
 * when the user is deleted, and can sweep up what earlier deletions left.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_User_Cleanup {

    /**
     * Tables whose rows belong to one member, by their user_id column.
     * Audit trails (sp_bus_audit_log, sp_lesson_ai_log) are deliberately not here:
     * they record what happened, and are not shown as a member anywhere.
     */
    private static function tables() {
        return array(
            'sp_points_log',
            'sp_attendance',
            'sp_expected_attendance',
            'sp_qr_attendance_tokens',
            'sp_excuses',
            'sp_appeals',
            'sp_forbidden_status',
            'sp_forbidden_history',
            'sp_bus_seat_bookings',
            'sp_bus_seat_offers',
            'sp_bus_waiting_list',
            'sp_quiz_attempts',
            'sp_lesson_quiz_attempts',
            'sp_lesson_preparations',
            'sp_lesson_access',
            'sp_social_profiles',
            'sp_birthday_gift_claims',
            'sp_profile_edit_requests',
            'sp_user_notifications',
            'sp_push_subscribers',
            'sp_webpush_subscriptions',
        );
    }

    public static function init() {
        add_action('deleted_user', array(__CLASS__, 'purge_user'), 20);
    }

    /** Only tables that exist and really have a user_id column. */
    private static function existing_tables() {
        global $wpdb;

        $found = array();
        foreach (self::tables() as $name) {
            $table = $wpdb->prefix . $name;
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                continue;
            }
            if (!$wpdb->get_results("SHOW COLUMNS FROM `$table` LIKE 'user_id'")) {
                continue;
            }
            $found[] = $table;
        }

        return $found;
    }

    /**
     * Remove everything the plugin stored about one user.
     *
     * @return int Rows removed.
     */
    public static function purge_user($user_id) {
        global $wpdb;

        $user_id = (int) $user_id;
        if ($user_id <= 0) {
            return 0;
        }

        // Called from the deleted_user hook the account is already gone. Called any
        // other way, refuse to touch a member who still exists.
        if (!did_action('deleted_user') && get_userdata($user_id)) {
            return 0;
        }

        $removed = 0;
        foreach (self::existing_tables() as $table) {
            $removed += (int) $wpdb->delete($table, array('user_id' => $user_id), array('%d'));
        }

        self::flush_standings();

        return $removed;
    }

    /**
     * Sweep up after accounts that were deleted before this existed.
     *
     * @return array table => rows removed
     */
    public static function purge_orphans() {
        global $wpdb;

        $report = array();
        foreach (self::existing_tables() as $table) {
            // user_id 0 is "everyone" in the notifications table, never a member.
            $rows = $wpdb->query(
                "DELETE t FROM `$table` t
                 LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id
                 WHERE u.ID IS NULL AND t.user_id > 0"
            );
            if ($rows) {
                $report[$table] = (int) $rows;
            }
        }

        self::flush_standings();

        return $report;
    }

    private static function flush_standings() {
        if (class_exists('SP_Points')) {
            SP_Points::get_instance()->flush_standings();
        }
    }
}
