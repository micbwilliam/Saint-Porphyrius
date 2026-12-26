<?php
/**
 * Saint Porphyrius - Events Handler
 * Manages events with dates, times, locations
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Events {
    
    private static $instance = null;
    private $table_name;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'sp_events';
    }
    
    /**
     * Get all events with optional filters
     */
    public function get_all($args = array()) {
        global $wpdb;
        
        $defaults = array(
            'status' => null,
            'event_type_id' => null,
            'from_date' => null,
            'to_date' => null,
            'upcoming_only' => false,
            'limit' => 50,
            'offset' => 0,
            'orderby' => 'event_date',
            'order' => 'ASC',
        );
        
        $args = wp_parse_args($args, $defaults);
        
        $types_table = $wpdb->prefix . 'sp_event_types';
        
        $where = array("1=1");
        $params = array();
        
        if ($args['status']) {
            $where[] = "e.status = %s";
            $params[] = $args['status'];
        }
        
        if ($args['event_type_id']) {
            $where[] = "e.event_type_id = %d";
            $params[] = $args['event_type_id'];
        }
        
        if ($args['from_date']) {
            $where[] = "e.event_date >= %s";
            $params[] = $args['from_date'];
        }
        
        if ($args['to_date']) {
            $where[] = "e.event_date <= %s";
            $params[] = $args['to_date'];
        }
        
        if ($args['upcoming_only']) {
            $where[] = "e.event_date >= %s";
            $params[] = current_time('Y-m-d');
            $where[] = "e.status = 'published'";
        }
        
        if (!empty($args['past_only'])) {
            $where[] = "e.event_date < %s";
            $params[] = current_time('Y-m-d');
        }

        // An event set to be hidden N days after its date is no longer listed for
        // members once that day has come. It is not deleted -- attendance and points
        // remain -- and admins go on seeing it.
        if (empty($args['include_removed']) && !current_user_can('manage_options') && $this->has_auto_remove()) {
            $where[] = "(e.auto_remove_days IS NULL OR DATE_ADD(e.event_date, INTERVAL e.auto_remove_days DAY) >= %s)";
            $params[] = current_time('Y-m-d');
        }
        
        $where_sql = implode(' AND ', $where);
        $orderby = sanitize_sql_orderby("{$args['orderby']} {$args['order']}") ?: 'event_date ASC';
        
        $sql = "SELECT e.*, et.name_ar as type_name_ar, et.name_en as type_name_en, 
                       et.icon as type_icon, et.color as type_color,
                       et.attendance_points as type_attendance_points,
                       et.late_points as type_late_points,
                       et.absence_penalty as type_absence_penalty
                FROM {$this->table_name} e
                LEFT JOIN $types_table et ON e.event_type_id = et.id
                WHERE $where_sql
                ORDER BY $orderby
                LIMIT %d OFFSET %d";
        
        $params[] = $args['limit'];
        $params[] = $args['offset'];
        
        if (!empty($params)) {
            $sql = $wpdb->prepare($sql, $params);
        }
        
        return $wpdb->get_results($sql);
    }
    
    /**
     * Get event by ID
     */
    public function get($id) {
        global $wpdb;
        
        $types_table = $wpdb->prefix . 'sp_event_types';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT e.*, et.name_ar as type_name_ar, et.name_en as type_name_en,
                    et.icon as type_icon, et.color as type_color,
                    et.attendance_points as type_attendance_points,
                    et.late_points as type_late_points,
                    et.absence_penalty as type_absence_penalty
             FROM {$this->table_name} e
             LEFT JOIN $types_table et ON e.event_type_id = et.id
             WHERE e.id = %d",
            $id
        ));
    }
    
    /**
     * Get upcoming events
     */
    /** False until the migration that adds the column has run. */
    public function has_auto_remove() {
        global $wpdb;
        static $has = null;
        if ($has === null) {
            $has = (bool) $wpdb->get_results("SHOW COLUMNS FROM {$this->table_name} LIKE 'auto_remove_days'");
        }
        return $has;
    }

    /**
     * Set after how many days past its date an event stops being listed.
     * Null or an empty string means it stays for good.
     */
    public function set_auto_remove($id, $days) {
        global $wpdb;

        if (!$this->has_auto_remove()) {
            return false;
        }
        if ($days === null || $days === '' || (int) $days < 0) {
            return false !== $wpdb->query($wpdb->prepare("UPDATE {$this->table_name} SET auto_remove_days = NULL WHERE id = %d", (int) $id));
        }
        return false !== $wpdb->query($wpdb->prepare(
            "UPDATE {$this->table_name} SET auto_remove_days = %d WHERE id = %d",
            min(3650, (int) $days),
            (int) $id
        ));
    }

    /** Has this event's time in the app run out? */
    public function is_removed($event) {
        if (!$event || !isset($event->auto_remove_days) || $event->auto_remove_days === null || $event->auto_remove_days === '') {
            return false;
        }
        $last_day = gmdate('Y-m-d', strtotime($event->event_date . ' 00:00:00 UTC') + (int) $event->auto_remove_days * DAY_IN_SECONDS);
        return current_time('Y-m-d') > $last_day;
    }

    public function get_upcoming($limit = 10) {
        return $this->get_all(array(
            'upcoming_only' => true,
            'limit' => $limit,
            'orderby' => 'event_date',
            'order' => 'ASC',
        ));
    }
    
    /**
     * Create event
     *
     * Pass $dedupe_key to make the insert idempotent: the UNIQUE index on
     * dedupe_key rejects a replayed submission (refresh, Back, double-tap) and
     * we report it back as ['duplicate' => true] instead of inserting a second
     * event -- and, importantly, without firing sp_event_created again. A null
     * key never dedupes, so callers with nothing to key on keep working.
     */
    public function create($data, $dedupe_key = null) {
        global $wpdb;

        $required = array('event_type_id', 'title_ar', 'event_date', 'start_time');
        foreach ($required as $field) {
            if (empty($data[$field])) {
                return new WP_Error('missing_field', sprintf(__('Field %s is required.', 'saint-porphyrius'), $field));
            }
        }
        
        // Verify event type exists
        $event_types = SP_Event_Types::get_instance();
        $type = $event_types->get($data['event_type_id']);
        if (!$type) {
            return new WP_Error('invalid_type', __('Invalid event type.', 'saint-porphyrius'));
        }
        
        $dedupe_key = ($dedupe_key === null || $dedupe_key === '') ? null : substr((string) $dedupe_key, 0, 64);

        if ($dedupe_key !== null) {
            $existing_id = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM {$this->table_name} WHERE dedupe_key = %s",
                $dedupe_key
            ));

            if ($existing_id) {
                return array(
                    'success'   => true,
                    'duplicate' => true,
                    'id'        => (int) $existing_id,
                    'message'   => __('Event created successfully.', 'saint-porphyrius'),
                );
            }
        }

        $was_suppressed = $wpdb->suppress_errors(true);
        $result = $wpdb->insert(
            $this->table_name,
            array(
                'event_type_id' => absint($data['event_type_id']),
                'title_ar' => sanitize_text_field($data['title_ar']),
                'title_en' => sanitize_text_field($data['title_en'] ?? ''),
                'description' => sanitize_textarea_field($data['description'] ?? ''),
                'event_date' => sanitize_text_field($data['event_date']),
                'start_time' => sanitize_text_field($data['start_time']),
                'end_time' => sanitize_text_field($data['end_time'] ?? ''),
                'location_name' => sanitize_text_field($data['location_name'] ?? ''),
                'location_address' => sanitize_textarea_field($data['location_address'] ?? ''),
                'location_map_url' => esc_url_raw($data['location_map_url'] ?? ''),
                'attendance_points' => isset($data['attendance_points']) ? absint($data['attendance_points']) : null,
                'late_points' => isset($data['late_points']) ? absint($data['late_points']) : null,
                'absence_penalty' => isset($data['absence_penalty']) ? absint($data['absence_penalty']) : null,
                'is_mandatory' => isset($data['is_mandatory']) ? (int) $data['is_mandatory'] : 0,
                'forbidden_enabled' => isset($data['forbidden_enabled']) ? (int) $data['forbidden_enabled'] : 0,
                'expected_attendance_enabled' => isset($data['expected_attendance_enabled']) ? (int) $data['expected_attendance_enabled'] : 1,
                'bus_booking_enabled' => isset($data['bus_booking_enabled']) ? (int) $data['bus_booking_enabled'] : 0,
                'bus_booking_fee' => isset($data['bus_booking_fee']) ? absint($data['bus_booking_fee']) : 0,
                'max_attendees' => !empty($data['max_attendees']) ? absint($data['max_attendees']) : null,
                'status' => sanitize_text_field($data['status'] ?? 'draft'),
                'created_by' => get_current_user_id(),
                'dedupe_key' => $dedupe_key,
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s')
        );
        $insert_error = $wpdb->last_error;
        $wpdb->suppress_errors($was_suppressed);

        if ($result === false) {
            // Lost a race to a concurrent identical submission (double-tap): the
            // event is already in the table, so report it rather than erroring.
            if ($dedupe_key !== null && stripos($insert_error, 'duplicate entry') !== false) {
                return array(
                    'success'   => true,
                    'duplicate' => true,
                    'id'        => (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT id FROM {$this->table_name} WHERE dedupe_key = %s",
                        $dedupe_key
                    )),
                    'message'   => __('Event created successfully.', 'saint-porphyrius'),
                );
            }

            return new WP_Error('db_error', __('Failed to create event.', 'saint-porphyrius'));
        }

        $event_id = $wpdb->insert_id;
        
        // Fire notification trigger for new event
        $event = $this->get($event_id);
        if ($event && $event->status === 'published') {
            do_action('sp_event_created', $event);
        }
        
        return array(
            'success' => true,
            'id' => $event_id,
            'message' => __('Event created successfully.', 'saint-porphyrius')
        );
    }
    
    /**
     * Update event
     */
    public function update($id, $data) {
        global $wpdb;
        
        $existing = $this->get($id);
        if (!$existing) {
            return new WP_Error('not_found', __('Event not found.', 'saint-porphyrius'));
        }
        
        $update_data = array();
        $format = array();
        
        $fields = array(
            'event_type_id' => '%d',
            'title_ar' => '%s',
            'title_en' => '%s',
            'description' => '%s',
            'event_date' => '%s',
            'start_time' => '%s',
            'end_time' => '%s',
            'location_name' => '%s',
            'location_address' => '%s',
            'location_map_url' => '%s',
            'attendance_points' => '%d',
            'late_points' => '%d',
            'absence_penalty' => '%d',
            'is_mandatory' => '%d',
            'forbidden_enabled' => '%d',
            'expected_attendance_enabled' => '%d',
            'bus_booking_enabled' => '%d',
            'bus_booking_fee' => '%d',
            'max_attendees' => '%d',
            'status' => '%s',
        );
        
        // Handle checkbox fields - if not in data, set to 0
        $checkbox_fields = array('is_mandatory', 'forbidden_enabled', 'expected_attendance_enabled', 'bus_booking_enabled');
        foreach ($checkbox_fields as $checkbox) {
            if (!isset($data[$checkbox])) {
                $data[$checkbox] = 0;
            }
        }
        
        foreach ($fields as $field => $field_format) {
            if (isset($data[$field])) {
                $update_data[$field] = $data[$field];
                $format[] = $field_format;
            }
        }
        
        if (empty($update_data)) {
            return new WP_Error('no_data', __('No data to update.', 'saint-porphyrius'));
        }
        
        $result = $wpdb->update(
            $this->table_name,
            $update_data,
            array('id' => $id),
            $format,
            array('%d')
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('Failed to update event.', 'saint-porphyrius'));
        }

        // Fire notification hook when status is being set to published
        // and the event wasn't already published before this update
        if (isset($data['status']) && $data['status'] === 'published' && $existing->status !== 'published') {
            $updated_event = $this->get($id);
            if ($updated_event) {
                do_action('sp_event_created', $updated_event);
            }
        }

        return array(
            'success' => true,
            'message' => __('Event updated successfully.', 'saint-porphyrius')
        );
    }
    
    /**
     * Delete event
     */
    public function delete($id) {
        global $wpdb;
        
        // Delete related attendance records
        $attendance_table = $wpdb->prefix . 'sp_attendance';
        $wpdb->delete($attendance_table, array('event_id' => $id), array('%d'));
        
        $result = $wpdb->delete($this->table_name, array('id' => $id), array('%d'));
        
        if ($result === false) {
            return new WP_Error('db_error', __('Failed to delete event.', 'saint-porphyrius'));
        }
        
        return array(
            'success' => true,
            'message' => __('Event deleted successfully.', 'saint-porphyrius')
        );
    }
    
    /**
     * Get event's effective points (event-specific or type default)
     */
    public function get_event_points($event) {
        $attendance = $event->attendance_points !== null ? $event->attendance_points : $event->type_attendance_points;
        $penalty = $event->absence_penalty !== null ? $event->absence_penalty : $event->type_absence_penalty;
        
        $late = null;
        if (isset($event->late_points) && $event->late_points !== null) {
            $late = (int) $event->late_points;
        } elseif (isset($event->type_late_points) && $event->type_late_points !== null) {
            $late = (int) $event->type_late_points;
        } else {
            // default to half attendance
            $late = (int) floor($attendance / 2);
        }

        return array(
            'attendance' => (int) $attendance,
            'late' => (int) $late,
            'penalty' => (int) $penalty,
        );
    }
    
    /**
     * Mark event as completed and process attendance
     */
    public function complete_event($id) {
        $event = $this->get($id);
        if (!$event) {
            return new WP_Error('not_found', __('Event not found.', 'saint-porphyrius'));
        }

        // Already settled — completing again must not touch points a second time.
        if ($event->status === 'completed') {
            return array(
                'success' => true,
                'message' => __('Event is already completed.', 'saint-porphyrius')
            );
        }

        // Update status
        $this->update($id, array('status' => 'completed'));

        // Process points for all members
        $attendance = SP_Attendance::get_instance();
        $attendance->process_event_points($id);

        return array(
            'success' => true,
            'message' => __('Event completed and points processed.', 'saint-porphyrius')
        );
    }
    
    /**
     * Get event statistics
     */
    public function get_stats($id) {
        global $wpdb;
        
        $attendance_table = $wpdb->prefix . 'sp_attendance';
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(*) as total_records,
                SUM(CASE WHEN status = 'attended' THEN 1 ELSE 0 END) as attended,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
             FROM $attendance_table WHERE event_id = %d",
            $id
        ));
        
        return $stats;
    }
}
