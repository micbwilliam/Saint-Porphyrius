<?php
/**
 * Saint Porphyrius - Bus Booking Handler
 * Manages bus templates, event buses, and seat bookings
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Bus {
    
    private static $instance = null;
    private $templates_table;
    private $event_buses_table;
    private $bookings_table;
    private $waiting_list_table;
    private $offers_table;
    private $audit_table;
    private $offers_ready = null; // memoized "does sp_bus_seat_offers exist?"
    private $audit_ready  = null; // memoized "does sp_bus_audit_log exist?"
    private $layout_cache = array(); // memoized parsed layout per event_bus_id
    private $bus_cache = array();    // memoized bus row per event_bus_id

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        global $wpdb;
        $this->templates_table = $wpdb->prefix . 'sp_bus_templates';
        $this->event_buses_table = $wpdb->prefix . 'sp_event_buses';
        $this->bookings_table = $wpdb->prefix . 'sp_bus_seat_bookings';
        $this->waiting_list_table = $wpdb->prefix . 'sp_bus_waiting_list';
        $this->offers_table = $wpdb->prefix . 'sp_bus_seat_offers';
        $this->audit_table = $wpdb->prefix . 'sp_bus_audit_log';
    }

    /** True when the seat-offers table exists (migration ran). Memoized. */
    private function offers_available() {
        if ($this->offers_ready === null) {
            global $wpdb;
            $this->offers_ready = ($wpdb->get_var("SHOW TABLES LIKE '{$this->offers_table}'") === $this->offers_table);
        }
        return $this->offers_ready;
    }

    /** True when the audit-log table exists (migration ran). Memoized. */
    private function audit_available() {
        if ($this->audit_ready === null) {
            global $wpdb;
            $this->audit_ready = ($wpdb->get_var("SHOW TABLES LIKE '{$this->audit_table}'") === $this->audit_table);
        }
        return $this->audit_ready;
    }

    /**
     * Append one row to the bus audit log. Safe no-op if the table isn't there yet.
     * $action is a short verb: book, cancel, checkin, join_queue, leave_queue,
     * auto_offer, approve, reject, skip, move_seat, admin_move, admin_remove.
     */
    public function log_action($action, $args = array()) {
        if (!$this->audit_available()) {
            return;
        }
        global $wpdb;
        $details = $args['details'] ?? '';
        if (is_array($details)) {
            $details = wp_json_encode($details);
        }
        $wpdb->insert(
            $this->audit_table,
            array(
                'event_id'     => absint($args['event_id'] ?? 0),
                'user_id'      => absint($args['user_id'] ?? 0),
                'actor_id'     => array_key_exists('actor_id', $args) ? absint($args['actor_id']) : (int) get_current_user_id(),
                'action'       => sanitize_key($action),
                'event_bus_id' => absint($args['event_bus_id'] ?? 0),
                'seat_row'     => absint($args['seat_row'] ?? 0),
                'seat_number'  => absint($args['seat_number'] ?? 0),
                'seat_label'   => sanitize_text_field($args['seat_label'] ?? ''),
                'details'      => (string) $details,
            ),
            array('%d','%d','%d','%s','%d','%d','%d','%s','%s')
        );
    }
    
    // ==========================================
    // BUS TEMPLATES METHODS
    // ==========================================
    
    /**
     * Get all bus templates
     */
    public function get_templates($active_only = false) {
        global $wpdb;
        
        $where = $active_only ? "WHERE is_active = 1" : "";
        return $wpdb->get_results("SELECT * FROM {$this->templates_table} $where ORDER BY capacity ASC");
    }
    
    /**
     * Get bus template by ID
     */
    public function get_template($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->templates_table} WHERE id = %d",
            $id
        ));
    }
    
    /**
     * Create bus template
     */
    public function create_template($data) {
        global $wpdb;
        
        $result = $wpdb->insert(
            $this->templates_table,
            array(
                'name_ar' => sanitize_text_field($data['name_ar']),
                'name_en' => sanitize_text_field($data['name_en'] ?? ''),
                'capacity' => absint($data['capacity']),
                'rows' => absint($data['rows'] ?? 10),
                'seats_per_row' => absint($data['seats_per_row'] ?? 4),
                'aisle_position' => absint($data['aisle_position'] ?? 2),
                'layout_config' => isset($data['layout_config']) ? wp_json_encode($data['layout_config']) : null,
                'icon' => sanitize_text_field($data['icon'] ?? '🚌'),
                'color' => sanitize_hex_color($data['color'] ?? '#3B82F6'),
                'is_active' => isset($data['is_active']) ? (int) $data['is_active'] : 1,
            ),
            array('%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%d')
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في إنشاء قالب الباص', 'saint-porphyrius'));
        }
        
        return array(
            'success' => true,
            'id' => $wpdb->insert_id,
            'message' => __('تم إنشاء قالب الباص بنجاح', 'saint-porphyrius')
        );
    }
    
    /**
     * Update bus template
     */
    public function update_template($id, $data) {
        global $wpdb;
        
        $update_data = array();
        $format = array();
        
        $fields = array(
            'name_ar' => '%s',
            'name_en' => '%s',
            'capacity' => '%d',
            'rows' => '%d',
            'seats_per_row' => '%d',
            'aisle_position' => '%d',
            'icon' => '%s',
            'color' => '%s',
            'is_active' => '%d',
        );
        
        foreach ($fields as $field => $field_format) {
            if (isset($data[$field])) {
                $update_data[$field] = $data[$field];
                $format[] = $field_format;
            }
        }
        
        if (isset($data['layout_config'])) {
            $update_data['layout_config'] = is_array($data['layout_config']) ? wp_json_encode($data['layout_config']) : $data['layout_config'];
            $format[] = '%s';
        }
        
        if (empty($update_data)) {
            return new WP_Error('no_data', __('لا توجد بيانات للتحديث', 'saint-porphyrius'));
        }
        
        $result = $wpdb->update(
            $this->templates_table,
            $update_data,
            array('id' => $id),
            $format,
            array('%d')
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في تحديث قالب الباص', 'saint-porphyrius'));
        }
        
        return array('success' => true, 'message' => __('تم تحديث قالب الباص بنجاح', 'saint-porphyrius'));
    }
    
    /**
     * Delete bus template
     */
    public function delete_template($id) {
        global $wpdb;
        
        // Check if template is in use
        $in_use = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->event_buses_table} WHERE bus_template_id = %d",
            $id
        ));
        
        if ($in_use > 0) {
            return new WP_Error('in_use', __('لا يمكن حذف قالب مستخدم في فعاليات', 'saint-porphyrius'));
        }
        
        $result = $wpdb->delete($this->templates_table, array('id' => $id), array('%d'));
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في حذف قالب الباص', 'saint-porphyrius'));
        }
        
        return array('success' => true, 'message' => __('تم حذف قالب الباص بنجاح', 'saint-porphyrius'));
    }
    
    // ==========================================
    // EVENT BUSES METHODS
    // ==========================================
    
    /**
     * Get buses for an event
     */
    public function get_event_buses($event_id, $include_bookings = false) {
        global $wpdb;
        
        $buses = $wpdb->get_results($wpdb->prepare(
            "SELECT eb.*, bt.name_ar as template_name_ar, bt.name_en as template_name_en,
                    bt.capacity, bt.rows, bt.seats_per_row, bt.aisle_position,
                    bt.layout_config, bt.icon, bt.color
             FROM {$this->event_buses_table} eb
             LEFT JOIN {$this->templates_table} bt ON eb.bus_template_id = bt.id
             WHERE eb.event_id = %d AND eb.is_active = 1
             ORDER BY eb.bus_number ASC",
            $event_id
        ));
        
        if ($include_bookings && !empty($buses)) {
            foreach ($buses as &$bus) {
                $bus->bookings = $this->get_bus_bookings($bus->id);
                $bus->booked_seats = array_column($bus->bookings, 'seat_label');
                
                // Derive availability from the actual seat-map walk (single source
                // of truth used by rendering and queue auto-assignment). This is
                // the only way to avoid arithmetic drift from duplicate / stale /
                // non-existent labels in blocked_seats. effective_capacity is then
                // simply available + booked, which always reconciles visually.
                $walked_available = $this->count_available_seats_for_bus($bus);
                $booked_count = count($bus->bookings);
                $bus->available_seats   = $walked_available;
                $bus->effective_capacity = $walked_available + $booked_count;
                $bus->blocked_count      = max(0, (int)$bus->capacity - $bus->effective_capacity);
            }
        }
        
        return $buses;
    }
    
    /**
     * Get single event bus by ID
     */
    public function get_event_bus($id) {
        global $wpdb;
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT eb.*, bt.name_ar as template_name_ar, bt.name_en as template_name_en,
                    bt.capacity, bt.rows, bt.seats_per_row, bt.aisle_position,
                    bt.layout_config, bt.icon, bt.color
             FROM {$this->event_buses_table} eb
             LEFT JOIN {$this->templates_table} bt ON eb.bus_template_id = bt.id
             WHERE eb.id = %d",
            $id
        ));
    }
    
    /**
     * Add bus to event
     */
    public function add_event_bus($data) {
        global $wpdb;
        
        // Get next bus number for this event
        $bus_number = $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(MAX(bus_number), 0) + 1 FROM {$this->event_buses_table} WHERE event_id = %d",
            $data['event_id']
        ));
        
        $result = $wpdb->insert(
            $this->event_buses_table,
            array(
                'event_id' => absint($data['event_id']),
                'bus_template_id' => absint($data['bus_template_id']),
                'bus_name' => sanitize_text_field($data['bus_name'] ?? ''),
                'bus_number' => $bus_number,
                'departure_time' => sanitize_text_field($data['departure_time'] ?? ''),
                'departure_location' => sanitize_text_field($data['departure_location'] ?? ''),
                'return_time' => sanitize_text_field($data['return_time'] ?? ''),
                'notes' => sanitize_textarea_field($data['notes'] ?? ''),
                'is_active' => 1,
            ),
            array('%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%d')
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في إضافة الباص', 'saint-porphyrius'));
        }
        
        return array(
            'success' => true,
            'id' => $wpdb->insert_id,
            'bus_number' => $bus_number,
            'message' => __('تم إضافة الباص بنجاح', 'saint-porphyrius')
        );
    }
    
    /**
     * Update event bus
     */
    public function update_event_bus($id, $data) {
        global $wpdb;
        
        $update_data = array();
        $format = array();
        
        $fields = array(
            'bus_template_id' => '%d',
            'bus_name' => '%s',
            'departure_time' => '%s',
            'departure_location' => '%s',
            'return_time' => '%s',
            'notes' => '%s',
            'is_active' => '%d',
        );
        
        foreach ($fields as $field => $field_format) {
            if (isset($data[$field])) {
                $update_data[$field] = $data[$field];
                $format[] = $field_format;
            }
        }
        
        if (empty($update_data)) {
            return new WP_Error('no_data', __('لا توجد بيانات للتحديث', 'saint-porphyrius'));
        }
        
        $result = $wpdb->update(
            $this->event_buses_table,
            $update_data,
            array('id' => $id),
            $format,
            array('%d')
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في تحديث الباص', 'saint-porphyrius'));
        }
        
        return array('success' => true, 'message' => __('تم تحديث الباص بنجاح', 'saint-porphyrius'));
    }
    
    /**
     * Remove bus from event
     */
    public function remove_event_bus($id) {
        global $wpdb;
        
        // Delete all bookings first
        $wpdb->delete($this->bookings_table, array('event_bus_id' => $id), array('%d'));
        
        $result = $wpdb->delete($this->event_buses_table, array('id' => $id), array('%d'));
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في حذف الباص', 'saint-porphyrius'));
        }
        
        return array('success' => true, 'message' => __('تم حذف الباص بنجاح', 'saint-porphyrius'));
    }
    
    // ==========================================
    // SEAT BOOKING METHODS
    // ==========================================
    
    /**
     * Get bookings for a bus
     */
    public function get_bus_bookings($event_bus_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT sb.*, u.display_name, um.meta_value as name_ar,
                    um_fn.meta_value as first_name, um_mn.meta_value as middle_name
             FROM {$this->bookings_table} sb
             LEFT JOIN {$wpdb->users} u ON sb.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} um ON sb.user_id = um.user_id AND um.meta_key = 'sp_name_ar'
             LEFT JOIN {$wpdb->usermeta} um_fn ON sb.user_id = um_fn.user_id AND um_fn.meta_key = 'first_name'
             LEFT JOIN {$wpdb->usermeta} um_mn ON sb.user_id = um_mn.user_id AND um_mn.meta_key = 'sp_middle_name'
             WHERE sb.event_bus_id = %d AND sb.status != 'cancelled'
             ORDER BY sb.seat_row ASC, sb.seat_number ASC",
            $event_bus_id
        ));
    }
    
    /**
     * Get user's booking for an event
     */
    public function get_user_event_booking($event_id, $user_id) {
        global $wpdb;
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT sb.*, eb.bus_number, eb.bus_name, eb.departure_time, eb.departure_location,
                    bt.name_ar as template_name, bt.icon, bt.color
             FROM {$this->bookings_table} sb
             JOIN {$this->event_buses_table} eb ON sb.event_bus_id = eb.id
             JOIN {$this->templates_table} bt ON eb.bus_template_id = bt.id
             WHERE eb.event_id = %d AND sb.user_id = %d AND sb.status != 'cancelled'",
            $event_id,
            $user_id
        ));
    }
    
    /**
     * The booking fee this member actually owes: nothing for a points-free member.
     */
    private function fee_for_user($user_id, $booking_fee) {
        return SP_Points::is_exempt($user_id) ? 0 : (int) $booking_fee;
    }

    /**
     * Book a seat
     */
    public function book_seat($event_bus_id, $user_id, $seat_row, $seat_number) {
        global $wpdb;
        
        // Get bus info
        $bus = $this->get_event_bus($event_bus_id);
        if (!$bus) {
            return new WP_Error('not_found', __('الباص غير موجود', 'saint-porphyrius'));
        }
        
        // Generate seat label (e.g., "3B")
        $seat_label = $this->generate_seat_label($seat_row, $seat_number, $bus->aisle_position);
        
        // Check if seat is blocked by admin
        $layout = $this->parse_layout_config($bus->layout_config);
        $blocked_seats = array();
        if (isset($layout['blocked_seats'])) {
            if (is_array($layout['blocked_seats'])) {
                $blocked_seats = $layout['blocked_seats'];
            } elseif (is_string($layout['blocked_seats']) && !empty($layout['blocked_seats'])) {
                $blocked_seats = array_filter(array_map('trim', explode(',', $layout['blocked_seats'])));
            }
        }
        if (in_array($seat_label, $blocked_seats)) {
            return new WP_Error('seat_blocked', __('هذا المقعد غير متاح للحجز', 'saint-porphyrius'));
        }

        // Seat held for a pending waiting-list offer awaiting admin approval — not bookable.
        if ($this->offers_available()) {
            $is_held = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->offers_table}
                 WHERE event_bus_id = %d AND seat_row = %d AND seat_number = %d AND status = 'pending'",
                $event_bus_id, $seat_row, $seat_number
            ));
            if ($is_held > 0) {
                return new WP_Error('seat_held', __('هذا المقعد محجوز مؤقتاً بانتظار موافقة المسؤول.', 'saint-porphyrius'));
            }
        }

        // Gender seating validation: males and females cannot sit in the same row pair
        $gender_check = $this->validate_gender_seating($event_bus_id, $user_id, $seat_row, $seat_number, $bus->aisle_position);
        if (is_wp_error($gender_check)) {
            return $gender_check;
        }
        
        // Check if seat is already booked (active booking)
        $existing_active = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->bookings_table} 
             WHERE event_bus_id = %d AND seat_row = %d AND seat_number = %d AND status != 'cancelled'",
            $event_bus_id, $seat_row, $seat_number
        ));
        
        if ($existing_active) {
            return new WP_Error('seat_taken', __('هذا المقعد محجوز بالفعل', 'saint-porphyrius'));
        }
        
        // Check if user already has a booking for this event
        $event_id = $bus->event_id ?? $wpdb->get_var($wpdb->prepare(
            "SELECT event_id FROM {$this->event_buses_table} WHERE id = %d",
            $event_bus_id
        ));
        
        $user_booking = $this->get_user_event_booking($event_id, $user_id);
        if ($user_booking) {
            return new WP_Error('already_booked', __('لديك حجز بالفعل في هذه الفعالية. الغِ حجزك الحالي أولاً.', 'saint-porphyrius'));
        }
        
        // Get booking fee from event
        $events_table = $wpdb->prefix . 'sp_events';
        $booking_fee = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT bus_booking_fee FROM $events_table WHERE id = %d",
            $event_id
        ));

        // Points-free members book without a fee and without a balance check.
        $booking_fee = $this->fee_for_user($user_id, $booking_fee);
        
        // Check if user has enough points
        if ($booking_fee > 0) {
            $points_handler = SP_Points::get_instance();
            $user_points = $points_handler->get_balance($user_id);
            
            if ($user_points < $booking_fee) {
                return new WP_Error('insufficient_points', sprintf(
                    __('رصيدك غير كافٍ. تحتاج %d نقطة لحجز المقعد. رصيدك الحالي: %d نقطة', 'saint-porphyrius'),
                    $booking_fee,
                    $user_points
                ));
            }
        }
        
        // Check if there's a cancelled booking for this seat (due to UNIQUE KEY constraint)
        $cancelled_booking_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->bookings_table} 
             WHERE event_bus_id = %d AND seat_row = %d AND seat_number = %d AND status = 'cancelled'",
            $event_bus_id, $seat_row, $seat_number
        ));
        
        if ($cancelled_booking_id) {
            // Reactivate cancelled booking with new user
            $result = $wpdb->update(
                $this->bookings_table,
                array(
                    'user_id' => $user_id,
                    'seat_label' => $seat_label,
                    'status' => 'booked',
                    'booked_at' => current_time('mysql'),
                    'cancelled_at' => null,
                    'checked_in_at' => null,
                ),
                array('id' => $cancelled_booking_id),
                array('%d', '%s', '%s', '%s', '%s', '%s'),
                array('%d')
            );
            
            if ($result === false) {
                return new WP_Error('db_error', __('فشل في حجز المقعد', 'saint-porphyrius'));
            }
            
            $booking_id = $cancelled_booking_id;
        } else {
            // Create new booking
            $result = $wpdb->insert(
                $this->bookings_table,
                array(
                    'event_bus_id' => $event_bus_id,
                    'user_id' => $user_id,
                    'seat_row' => $seat_row,
                    'seat_number' => $seat_number,
                    'seat_label' => $seat_label,
                    'status' => 'booked',
                ),
                array('%d', '%d', '%d', '%d', '%s', '%s')
            );
            
            if ($result === false) {
                return new WP_Error('db_error', __('فشل في حجز المقعد', 'saint-porphyrius'));
            }
            
            $booking_id = $wpdb->insert_id;
        }
        
        // Deduct booking fee from user points
        if ($booking_fee > 0) {
            $points_handler = SP_Points::get_instance();
            $points_handler->add(
                $user_id,
                -$booking_fee,
                'bus_booking_fee',
                $event_id,
                sprintf(__('رسوم حجز مقعد الباص للفعالية', 'saint-porphyrius')),
                // Cancelling forfeits the fee, so a later re-book must be charged again.
                // A one-minute window absorbs double-taps without making re-books free.
                SP_Points::make_dedupe_key('bus_fee', $event_id, $user_id, (int) floor(time() / 60))
            );
        }

        // Send booking confirmation notification
        $notifications = SP_Notifications::get_instance();
        $event_url = home_url('/app/events/' . $event_id);
        
        $notifications->create_inbox_notification(array(
            'user_id' => $user_id,
            'title' => '🚌 ' . __('ابن/بنت برفوريوس! تم حجز مقعدك!', 'saint-porphyrius'),
            'message' => sprintf(
                __('تم تأكيد حجز المقعد %s في باص %d. لا تنسَ الوصول في الموعد! 🙏', 'saint-porphyrius'),
                $seat_label,
                $bus->bus_number
            ),
            'icon' => '🚌',
            'type' => 'system',
            'link_type' => 'event',
            'link_id' => $event_id,
            'url' => $event_url,
        ));
        
        $notifications->queue_to_users(
            array($user_id),
            '🚌 ' . __('ابن/بنت برفوريوس! تم حجز مقعدك!', 'saint-porphyrius'),
            sprintf(__('المقعد %s - باص %d', 'saint-porphyrius'), $seat_label, $bus->bus_number),
            $event_url,
            'bus_booking'
        );
        
        // If user was on waiting list, mark as resolved
        global $wpdb;
        $wpdb->update(
            $this->waiting_list_table,
            array('status' => 'booked', 'resolved_at' => current_time('mysql')),
            array('event_id' => $event_id, 'user_id' => $user_id, 'status' => 'waiting'),
            array('%s', '%s'),
            array('%d', '%d', '%s')
        );

        // Audit: who booked which seat.
        $this->log_action('book', array(
            'event_id' => $event_id, 'user_id' => $user_id, 'event_bus_id' => $event_bus_id,
            'seat_row' => $seat_row, 'seat_number' => $seat_number, 'seat_label' => $seat_label,
            'details' => $booking_fee > 0 ? sprintf('fee %d pts', $booking_fee) : 'no fee',
        ));

        return array(
            'success' => true,
            'booking_id' => $booking_id,
            'seat_label' => $seat_label,
            'bus_number' => $bus->bus_number,
            'fee_deducted' => $booking_fee,
            'message' => $booking_fee > 0 
                ? sprintf(__('ابن/بنت برفوريوس! تم حجز مقعدك! 🚌 المقعد %s (تم خصم %d نقطة — بترجع لما تحضر!). لا تنسَ الوصول في الموعد 🙏', 'saint-porphyrius'), $seat_label, $booking_fee)
                : sprintf(__('ابن/بنت برفوريوس! تم حجز مقعدك! 🚌 المقعد %s — لا تنسَ الوصول في الموعد 🙏', 'saint-porphyrius'), $seat_label)
        );
    }
    
    /**
     * Cancel a booking
     */
    public function cancel_booking($booking_id, $user_id = null) {
        global $wpdb;
        
        // Get booking info before cancelling (for waiting list processing)
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT sb.*, eb.event_id 
             FROM {$this->bookings_table} sb
             JOIN {$this->event_buses_table} eb ON sb.event_bus_id = eb.id
             WHERE sb.id = %d AND sb.status != 'cancelled'",
            $booking_id
        ));
        
        if (!$booking) {
            return new WP_Error('not_found', __('الحجز غير موجود', 'saint-porphyrius'));
        }
        
        // Block cancellation if passenger already checked in on the bus
        if ($booking->status === 'checked_in') {
            return new WP_Error('already_checked_in', __('لا يمكن إلغاء الحجز بعد تسجيل الركوب', 'saint-porphyrius'));
        }
        
        // Block cancellation if user already attended the event
        $booking_user_id = $user_id ?: $booking->user_id;
        $attendance_table = $wpdb->prefix . 'sp_attendance';
        $attended = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $attendance_table 
             WHERE event_id = %d AND user_id = %d AND status IN ('attended', 'late')",
            $booking->event_id, $booking_user_id
        ));
        if ($attended) {
            return new WP_Error('already_attended', __('لا يمكن إلغاء الحجز بعد تسجيل الحضور', 'saint-porphyrius'));
        }
        
        $where = array('id' => $booking_id);
        $where_format = array('%d');
        
        // If user_id provided, ensure they own the booking (unless admin)
        if ($user_id && !current_user_can('manage_options')) {
            $where['user_id'] = $user_id;
            $where_format[] = '%d';
        }
        
        $result = $wpdb->update(
            $this->bookings_table,
            array('status' => 'cancelled', 'cancelled_at' => current_time('mysql')),
            $where,
            array('%s', '%s'),
            $where_format
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في إلغاء الحجز', 'saint-porphyrius'));
        }
        
        if ($result === 0) {
            return new WP_Error('not_found', __('الحجز غير موجود', 'saint-porphyrius'));
        }
        
        // Send cancellation notification
        if ($booking) {
            $notifications = SP_Notifications::get_instance();
            $event_url = home_url('/app/events/' . $booking->event_id);
            $cancel_user_id = $user_id ?: $booking->user_id;
            
            $notifications->create_inbox_notification(array(
                'user_id' => $cancel_user_id,
                'title' => '🚌 ' . __('تم إلغاء حجز الباص', 'saint-porphyrius'),
                'message' => __('تم إلغاء حجز مقعدك في الباص بنجاح.', 'saint-porphyrius'),
                'icon' => '🚌',
                'type' => 'system',
                'link_type' => 'event',
                'link_id' => $booking->event_id,
                'url' => $event_url,
            ));
        }
        
        // Audit: who cancelled which seat (and whether it was the owner or an admin).
        $this->log_action('cancel', array(
            'event_id' => $booking->event_id, 'user_id' => $booking->user_id,
            'event_bus_id' => $booking->event_bus_id, 'seat_row' => $booking->seat_row,
            'seat_number' => $booking->seat_number, 'seat_label' => $booking->seat_label,
            'details' => (current_user_can('manage_options') && (int) get_current_user_id() !== (int) $booking->user_id) ? 'cancelled by admin' : 'cancelled by member',
        ));

        // Process waiting list - offer the freed seat to the next eligible person for admin review.
        if ($booking && !empty($booking->event_id)) {
            $this->process_waiting_list($booking->event_id, $booking->event_bus_id, $booking->seat_row, $booking->seat_number);
        }

        return array('success' => true, 'message' => __('تم إلغاء الحجز بنجاح', 'saint-porphyrius'));
    }
    
    /**
     * Check in passenger
     */
    public function checkin_booking($booking_id) {
        global $wpdb;

        $result = $wpdb->update(
            $this->bookings_table,
            array('status' => 'checked_in', 'checked_in_at' => current_time('mysql')),
            array('id' => $booking_id),
            array('%s', '%s'),
            array('%d')
        );

        if ($result === false) {
            return new WP_Error('db_error', __('فشل في تسجيل الركوب', 'saint-porphyrius'));
        }

        // Audit the check-in (fetch the row + its event for the log).
        $b = $wpdb->get_row($wpdb->prepare(
            "SELECT sb.*, eb.event_id FROM {$this->bookings_table} sb
             JOIN {$this->event_buses_table} eb ON sb.event_bus_id = eb.id
             WHERE sb.id = %d",
            $booking_id
        ));
        if ($b) {
            $this->log_action('checkin', array(
                'event_id' => $b->event_id, 'user_id' => $b->user_id, 'event_bus_id' => $b->event_bus_id,
                'seat_row' => $b->seat_row, 'seat_number' => $b->seat_number, 'seat_label' => $b->seat_label,
                'details' => 'passenger checked in',
            ));
        }

        return array('success' => true, 'message' => __('تم تسجيل الركوب بنجاح', 'saint-porphyrius'));
    }
    
    /**
     * Move a booking to a different seat (Admin only)
     * If target seat is occupied, performs a swap
     */
    public function move_seat($booking_id, $new_row, $new_seat_number) {
        global $wpdb;
        
        // Admins only
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            return new WP_Error('unauthorized', __('غير مصرح لك بنقل الحجوزات', 'saint-porphyrius'));
        }
        
        // Get current booking with simpler query first
        $booking = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->bookings_table} WHERE id = %d AND status != 'cancelled'",
            $booking_id
        ));
        
        if (!$booking) {
            return new WP_Error('not_found', __('الحجز غير موجود - الرقم: ', 'saint-porphyrius') . $booking_id);
        }
        
        // Get bus info
        $bus = $this->get_event_bus($booking->event_bus_id);
        if (!$bus) {
            return new WP_Error('bus_not_found', __('الباص غير موجود', 'saint-porphyrius'));
        }
        
        // Generate new seat label
        $new_seat_label = $this->generate_seat_label($new_row, $new_seat_number, $bus->aisle_position);
        
        // Check if new seat is blocked
        $layout = $this->parse_layout_config($bus->layout_config);
        $blocked_seats = array();
        if (isset($layout['blocked_seats'])) {
            if (is_array($layout['blocked_seats'])) {
                $blocked_seats = $layout['blocked_seats'];
            } elseif (is_string($layout['blocked_seats']) && !empty($layout['blocked_seats'])) {
                $blocked_seats = array_filter(array_map('trim', explode(',', $layout['blocked_seats'])));
            }
        }
        if (in_array($new_seat_label, $blocked_seats)) {
            return new WP_Error('seat_blocked', __('هذا المقعد محظور', 'saint-porphyrius'));
        }
        
        // Check if new seat is already taken (for swap)
        $existing_booking = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->bookings_table} 
             WHERE event_bus_id = %d AND seat_row = %d AND seat_number = %d AND status != 'cancelled' AND id != %d",
            $booking->event_bus_id, $new_row, $new_seat_number, $booking_id
        ));
        
        $old_seat_label = $booking->seat_label;
        $old_row = $booking->seat_row;
        $old_seat_number = $booking->seat_number;
        
        // Delete any cancelled bookings at target seat (to avoid UNIQUE KEY conflict)
        $wpdb->delete(
            $this->bookings_table,
            array(
                'event_bus_id' => $booking->event_bus_id,
                'seat_row' => $new_row,
                'seat_number' => $new_seat_number,
                'status' => 'cancelled'
            ),
            array('%d', '%d', '%d', '%s')
        );
        
        if ($existing_booking) {
            // SWAP: We need to use a temporary seat for one booking to avoid Unique Key violation
            // unique_seat (event_bus_id, seat_row, seat_number)
            
            // Also delete any cancelled bookings at source seat (for swap back)
            $wpdb->delete(
                $this->bookings_table,
                array(
                    'event_bus_id' => $booking->event_bus_id,
                    'seat_row' => $old_row,
                    'seat_number' => $old_seat_number,
                    'status' => 'cancelled'
                ),
                array('%d', '%d', '%d', '%s')
            );
            
            // 1. Move existing booking (Target) to temporary location
            // Use negative values which valid seats won't use
            $temp_row = -1 * $existing_booking->id;
            $temp_seat = -1 * $existing_booking->id;
            
            $temp_result = $wpdb->update(
                $this->bookings_table,
                array(
                    'seat_row' => $temp_row,
                    'seat_number' => $temp_seat
                ),
                array('id' => $existing_booking->id),
                array('%d', '%d'),
                array('%d')
            );
            
            if ($temp_result === false) {
                 return new WP_Error('db_error', __('فشل في بدء عملية التبديل', 'saint-porphyrius'));
            }
            
            // 2. Move original booking (Source) to new seat (Target location)
            $result = $wpdb->update(
                $this->bookings_table,
                array(
                    'seat_row' => $new_row,
                    'seat_number' => $new_seat_number,
                    'seat_label' => $new_seat_label
                ),
                array('id' => $booking_id),
                array('%d', '%d', '%s'),
                array('%d')
            );
            
            if ($result === false) {
                // Rollback: Move Target back to original location
                $wpdb->update(
                    $this->bookings_table,
                    array(
                        'seat_row' => $new_row,
                        'seat_number' => $new_seat_number
                    ),
                    array('id' => $existing_booking->id),
                    array('%d', '%d'),
                    array('%d')
                );
                return new WP_Error('db_error', __('فشل في نقل الحجز الأول', 'saint-porphyrius'));
            }
            
            // 3. Move existing booking (Target) from Temp to old seat (Source location)
            $swap_result = $wpdb->update(
                $this->bookings_table,
                array(
                    'seat_row' => $old_row,
                    'seat_number' => $old_seat_number,
                    'seat_label' => $old_seat_label
                ),
                array('id' => $existing_booking->id),
                array('%d', '%d', '%s'),
                array('%d')
            );
            
            if ($swap_result === false) {
                 // Detailed error logging would be good here, state is inconsistent
                 return new WP_Error('db_error', __('فشل في نقل الحجز الثاني (حالة غير متناسقة)', 'saint-porphyrius'));
            }
            
            // Success
        } else {
            // Update the original booking to new seat (Normal Move)
            $result = $wpdb->update(
                $this->bookings_table,
                array(
                    'seat_row' => $new_row,
                    'seat_number' => $new_seat_number,
                    'seat_label' => $new_seat_label
                ),
                array('id' => $booking_id),
                array('%d', '%d', '%s'),
                array('%d')
            );
            
            if ($result === false) {
                return new WP_Error('db_error', __('فشل في نقل الحجز', 'saint-porphyrius'));
            }
        }

        // Audit the move/swap.
        $this->log_action('move_seat', array(
            'event_id' => $bus->event_id ?? 0, 'user_id' => $booking->user_id,
            'event_bus_id' => $booking->event_bus_id, 'seat_row' => $new_row, 'seat_number' => $new_seat_number,
            'seat_label' => $new_seat_label,
            'details' => $existing_booking ? sprintf('swapped %s ↔ %s', $old_seat_label, $new_seat_label) : sprintf('moved %s → %s', $old_seat_label, $new_seat_label),
        ));

        if ($existing_booking) {
            return array(
                'success' => true,
                'is_swap' => true,
                'old_seat_label' => $old_seat_label,
                'new_seat_label' => $new_seat_label,
                'message' => sprintf(__('تم تبديل المقاعد: %s ↔ %s', 'saint-porphyrius'), $old_seat_label, $new_seat_label)
            );
        }
        
        return array(
            'success' => true,
            'is_swap' => false,
            'old_seat_label' => $old_seat_label,
            'new_seat_label' => $new_seat_label,
            'message' => sprintf(__('تم نقل الحجز من %s إلى %s بنجاح', 'saint-porphyrius'), $old_seat_label, $new_seat_label)
        );
    }
    
    // ==========================================
    // HELPER METHODS
    // ==========================================
    
    /**
     * Generate seat label from row and seat number
     */
    public function generate_seat_label($row, $seat_number, $aisle_position = 2) {
        // Letters: A, B for window/aisle on left, C, D for aisle/window on right
        $letters = array('A', 'B', 'C', 'D', 'E');
        
        // Adjust for aisle
        if ($seat_number > $aisle_position) {
            // Right side of aisle
            $letter_index = $seat_number - 1;
        } else {
            // Left side of aisle
            $letter_index = $seat_number - 1;
        }
        
        $letter = isset($letters[$letter_index]) ? $letters[$letter_index] : chr(64 + $seat_number);
        
        return $row . $letter;
    }
    
    /**
     * Parse layout config
     */
    public function parse_layout_config($config) {
        if (empty($config)) {
            return array();
        }
        if (is_string($config)) {
            $decoded = json_decode($config, true);
            return is_array($decoded) ? $decoded : array();
        }
        return is_array($config) ? $config : array();
    }

    /**
     * Get seat map for a bus
     */
    public function get_seat_map($event_bus_id) {
        $bus = $this->get_event_bus($event_bus_id);
        if (!$bus) {
            return null;
        }
        
        $bookings = $this->get_bus_bookings($event_bus_id);
        $booked_seats = array();
        foreach ($bookings as $booking) {
            $key = $booking->seat_row . '_' . $booking->seat_number;
            $first_middle = trim(($booking->first_name ?? '') . ' ' . ($booking->middle_name ?? ''));
            $gender = sp_get_user_gender($booking->user_id);
            if ($gender === '') { $gender = 'unknown'; }
            $booked_seats[$key] = array(
                'booking_id' => $booking->id,
                'user_id' => $booking->user_id,
                'user_name' => $booking->name_ar ?: $booking->display_name,
                'user_name_short' => $first_middle ?: ($booking->name_ar ?: $booking->display_name),
                'seat_label' => $booking->seat_label,
                'status' => $booking->status,
                'gender' => $gender,
            );
        }
        
        $layout = $this->parse_layout_config($bus->layout_config);
        $disabled_seats = isset($layout['disabled_seats']) && is_array($layout['disabled_seats']) ? $layout['disabled_seats'] : array('1A');
        
        // Ensure blocked_seats is always an array
        $blocked_seats = array();
        if (isset($layout['blocked_seats'])) {
            if (is_array($layout['blocked_seats'])) {
                $blocked_seats = $layout['blocked_seats'];
            } elseif (is_string($layout['blocked_seats']) && !empty($layout['blocked_seats'])) {
                // Handle case where blocked_seats might be stored as comma-separated string
                $blocked_seats = array_filter(array_map('trim', explode(',', $layout['blocked_seats'])));
            }
        }
        
        $driver_seats = isset($layout['driver_seats']) ? intval($layout['driver_seats']) : 1;
        $back_row_extra = isset($layout['back_row_extra']) ? intval($layout['back_row_extra']) : 1;

        // Calculate total rows (driver row + regular rows + back row)
        $total_rows = $bus->rows + 2; // +1 for driver, +1 for back
        $back_row_seats = $bus->seats_per_row + $back_row_extra;

        // Seats held by a pending admin-approval offer — neither bookable nor "available".
        $held_raw = $this->get_held_seats($event_bus_id);
        $held_seats = array();
        foreach ($held_raw as $hkey => $h) {
            $hgender = sp_get_user_gender($h->user_id);
            if ($hgender === '') { $hgender = 'unknown'; }
            $held_seats[$hkey] = array(
                'offer_id'   => $h->id,
                'user_id'    => $h->user_id,
                'user_name'  => $h->name_ar ?: $h->display_name,
                'seat_label' => $h->seat_label,
                'gender'     => $hgender,
            );
        }

        $seat_map = array(
            'bus_id' => $bus->id,
            'bus_number' => $bus->bus_number,
            'bus_name' => $bus->bus_name,
            'template_name' => $bus->template_name_ar,
            'capacity' => $bus->capacity,
            'rows' => $bus->rows,
            'total_rows' => $total_rows,
            'seats_per_row' => $bus->seats_per_row,
            'aisle_position' => $bus->aisle_position,
            'driver_seats' => $driver_seats,
            'back_row_extra' => $back_row_extra,
            'back_row_seats' => $back_row_seats,
            'icon' => $bus->icon,
            'color' => $bus->color,
            'layout' => $layout,
            'booked_seats' => $booked_seats,
            'held_seats' => $held_seats,
            'disabled_seats' => $disabled_seats,
            'blocked_seats' => $blocked_seats,
            'seat_genders' => (isset($layout['seat_genders']) && is_array($layout['seat_genders'])) ? $layout['seat_genders'] : array(),
            'departure_time' => $bus->departure_time,
            'departure_location' => $bus->departure_location,
            'return_time' => $bus->return_time,
        );
        
        return $seat_map;
    }
    
    /**
     * Get event bus statistics
     */
    public function get_event_bus_stats($event_id) {
        global $wpdb;
        
        $stats = $wpdb->get_row($wpdb->prepare(
            "SELECT 
                COUNT(DISTINCT eb.id) as total_buses,
                SUM(bt.capacity) as total_capacity,
                COUNT(sb.id) as total_booked,
                SUM(CASE WHEN sb.status = 'checked_in' THEN 1 ELSE 0 END) as total_checked_in
             FROM {$this->event_buses_table} eb
             LEFT JOIN {$this->templates_table} bt ON eb.bus_template_id = bt.id
             LEFT JOIN {$this->bookings_table} sb ON eb.id = sb.event_bus_id AND sb.status != 'cancelled'
             WHERE eb.event_id = %d AND eb.is_active = 1",
            $event_id
        ));
        
        if ($stats) {
            $stats->available = ($stats->total_capacity ?? 0) - ($stats->total_booked ?? 0);
        }
        
        return $stats;
    }
    
    /**
     * Check if event has bus booking enabled
     */
    public function is_bus_booking_enabled($event_id) {
        global $wpdb;
        $events_table = $wpdb->prefix . 'sp_events';
        
        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT bus_booking_enabled FROM $events_table WHERE id = %d",
            $event_id
        ));
    }
    
    // ==========================================
    // GENDER SEATING VALIDATION
    // ==========================================
    
    /**
     * Validate that male and female passengers don't sit in the same row pair.
     * In a 2|2 layout, seats 1-2 are a pair (left side) and seats 3-4 are a pair (right side).
     * Each pair must be same gender.
     *
     * Uses sp_normalize_gender() so stored values like 'Male', 'M', 'ذكر',
     * leading/trailing whitespace, etc. are all compared correctly. If the
     * booking user — or any neighbor in the target pair — has unknown/empty
     * gender, the booking is rejected with a clear message instead of
     * silently defaulting to 'male' (which previously allowed mixed-gender
     * pairs and falsely rejected same-gender ones).
     */
    public function validate_gender_seating($event_bus_id, $user_id, $seat_row, $seat_number, $aisle_position) {
        global $wpdb;
        
        // Determine which pair this seat belongs to (left or right of aisle)
        if ($seat_number <= $aisle_position) {
            // Left side pair: seats 1 to aisle_position
            $pair_start = 1;
            $pair_end = $aisle_position;
        } else {
            // Right side pair: seats aisle_position+1 to end
            $pair_start = $aisle_position + 1;
            $pair_end = 99; // High number, query will filter by actual seats
        }
        
        // Get the current user's gender (normalized)
        $user_gender = sp_get_user_gender($user_id);
        if ($user_gender === '') {
            return new WP_Error(
                'gender_missing',
                __('بيانات النوع (ذكر/أنثى) غير محددة في ملفك الشخصي. الرجاء تحديثها قبل حجز مقعد في الباص.', 'saint-porphyrius')
            );
        }

        // Admin pre-designation: if the admin assigned this seat's pair to a specific
        // gender in the bus layout, it is reserved for that gender. (Pairs the admin
        // left unassigned fall through to the emergent "same as neighbor" rule below.)
        $designated = $this->get_seat_designated_gender($event_bus_id, $seat_row, $seat_number);
        if ($designated !== '' && $designated !== $user_gender) {
            return new WP_Error(
                'seat_gender_reserved',
                $designated === 'male'
                    ? __('هذا المقعد مخصّص للشباب فقط 👨 — الرجاء اختيار مقعد آخر 🙏', 'saint-porphyrius')
                    : __('هذا المقعد مخصّص للبنات فقط 👩 — الرجاء اختيار مقعد آخر 🙏', 'saint-porphyrius')
            );
        }

        // Check if any other seat in the same pair (same row, same side) is booked by someone of different gender
        $pair_bookings = $wpdb->get_results($wpdb->prepare(
            "SELECT sb.user_id, sb.seat_number
             FROM {$this->bookings_table} sb
             WHERE sb.event_bus_id = %d 
               AND sb.seat_row = %d 
               AND sb.seat_number >= %d 
               AND sb.seat_number <= %d
               AND sb.seat_number != %d
               AND sb.status != 'cancelled'",
            $event_bus_id, $seat_row, $pair_start, $pair_end, $seat_number
        ));
        
        foreach ($pair_bookings as $booking) {
            $neighbor_gender = sp_get_user_gender($booking->user_id);
            if ($neighbor_gender === '') {
                // Dirty data on the neighbor side — refuse rather than guess.
                return new WP_Error(
                    'neighbor_gender_missing',
                    __('عذراً! بيانات النوع لأحد الركاب المجاورين غير مكتملة. الرجاء التواصل مع المسؤول أو اختيار مقعد آخر.', 'saint-porphyrius')
                );
            }
            if ($neighbor_gender !== $user_gender) {
                return new WP_Error(
                    'gender_seating_conflict',
                    __('ابن/بنت برفوريوس! عذراً! 🙏 الرجاء اختيار مقعد بجانب شخص من نفس الجنس — شكراً لتفهمك!', 'saint-porphyrius')
                );
            }
        }
        
        return true;
    }
    
    /**
     * Get the gender of a seat's neighbor(s) in the same pair for UI hints
     */
    public function get_seat_pair_gender($event_bus_id, $seat_row, $seat_number, $aisle_position) {
        global $wpdb;
        
        if ($seat_number <= $aisle_position) {
            $pair_start = 1;
            $pair_end = $aisle_position;
        } else {
            $pair_start = $aisle_position + 1;
            $pair_end = 99;
        }
        
        $pair_bookings = $wpdb->get_results($wpdb->prepare(
            "SELECT sb.user_id
             FROM {$this->bookings_table} sb
             WHERE sb.event_bus_id = %d 
               AND sb.seat_row = %d 
               AND sb.seat_number >= %d 
               AND sb.seat_number <= %d
               AND sb.seat_number != %d
               AND sb.status != 'cancelled'",
            $event_bus_id, $seat_row, $pair_start, $pair_end, $seat_number
        ));
        
        if (empty($pair_bookings)) {
            return null; // No neighbor, any gender can sit
        }
        
        // Return the normalized gender of the first neighbor (may be '' if unknown)
        foreach ($pair_bookings as $b) {
            $g = sp_get_user_gender($b->user_id);
            if ($g !== '') {
                return $g;
            }
        }
        return '';
    }

    /**
     * Parsed layout config for a bus, memoized per event_bus_id (cheap repeated lookups
     * during waiting-list/offer passes).
     */
    private function get_cached_bus($event_bus_id) {
        if (!array_key_exists($event_bus_id, $this->bus_cache)) {
            $this->bus_cache[$event_bus_id] = $this->get_event_bus($event_bus_id);
        }
        return $this->bus_cache[$event_bus_id];
    }

    private function get_bus_layout($event_bus_id) {
        if (!array_key_exists($event_bus_id, $this->layout_cache)) {
            $bus = $this->get_cached_bus($event_bus_id);
            $this->layout_cache[$event_bus_id] = $bus ? $this->parse_layout_config($bus->layout_config) : array();
        }
        return $this->layout_cache[$event_bus_id];
    }

    /**
     * The gender a seat is pre-designated for by the admin ('male' | 'female' | '').
     * Stored in layout_config.seat_genders keyed by seat label (e.g. "2A" => "male").
     * Empty string means the seat/pair was left unassigned (emergent rule applies).
     */
    public function get_seat_designated_gender($event_bus_id, $seat_row, $seat_number) {
        $layout = $this->get_bus_layout($event_bus_id);
        if (empty($layout['seat_genders']) || !is_array($layout['seat_genders'])) {
            return '';
        }
        // The aisle position drives label generation; pull it from the cached bus.
        $bus = $this->get_cached_bus($event_bus_id);
        $aisle = $bus ? (int) $bus->aisle_position : 2;
        $label = $this->generate_seat_label($seat_row, $seat_number, $aisle);
        $g = isset($layout['seat_genders'][$label]) ? sp_normalize_gender($layout['seat_genders'][$label]) : '';
        return $g;
    }

    /**
     * Whether a specific user has at least one free seat they could actually book
     * under the gender-pair rules.
     *
     * A bus can be physically NOT full yet effectively full for one gender: every
     * remaining free seat sits next to an opposite-gender passenger, so gender
     * validation rejects them all. Without this check such a user sees open seats
     * but every booking attempt fails — and the waiting-list UI (which keys off the
     * gender-blind is_event_fully_booked()) never appears, leaving them stuck.
     *
     * Note: a user whose own gender is unknown returns TRUE here on purpose — we do
     * NOT push them into a queue they could never clear (the engine would reject them
     * too). The normal booking flow will instead show them the "complete your profile"
     * message via validate_gender_seating().
     */
    public function user_has_bookable_seat($event_id, $user_id) {
        // Unknown gender → not treated as gender-locked (see note above).
        if (sp_get_user_gender($user_id) === '') {
            return true;
        }

        $available = $this->get_available_seats_for_event($event_id);
        foreach ($available as $seat) {
            $ok = $this->validate_gender_seating(
                $seat['event_bus_id'], $user_id,
                $seat['seat_row'], $seat['seat_number'], $seat['aisle_position']
            );
            if (!is_wp_error($ok)) {
                return true; // found at least one seat this user could book
            }
        }

        return false; // gender-locked: seats exist, but none are valid for this user
    }

    // ==========================================
    // WAITING LIST METHODS
    // ==========================================
    
    /**
     * Check if all buses for an event are fully booked (no available seats)
     */
    public function is_event_fully_booked($event_id) {
        $buses = $this->get_event_buses($event_id, true);
        if (empty($buses)) {
            return true;
        }
        
        // get_event_buses(, true) now sets $bus->available_seats using the same
        // overlap-aware logic (blocked-not-booked), so this just checks that.
        foreach ($buses as $bus) {
            if ((int) $bus->available_seats > 0) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Add user to waiting list for an event
     */
    public function join_waiting_list($event_id, $user_id) {
        global $wpdb;
        
        // Check if user already has a booking
        $existing_booking = $this->get_user_event_booking($event_id, $user_id);
        if ($existing_booking) {
            return new WP_Error('already_booked', __('لديك حجز بالفعل في هذه الفعالية', 'saint-porphyrius'));
        }
        
        // Check if user is already actively on the waiting list
        $existing_waiting = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->waiting_list_table} WHERE event_id = %d AND user_id = %d AND status = 'waiting'",
            $event_id, $user_id
        ));
        
        if ($existing_waiting) {
            return new WP_Error('already_waiting', __('أنت مسجل بالفعل في قائمة الانتظار', 'saint-porphyrius'));
        }
        
        // Defensive cleanup: remove any non-active prior rows for this user/event
        // (UNIQUE KEY (event_id, user_id) would otherwise block a fresh re-join after a previous cancel/skip).
        $wpdb->delete(
            $this->waiting_list_table,
            array('event_id' => absint($event_id), 'user_id' => absint($user_id)),
            array('%d', '%d')
        );
        
        // Recompute next position after cleanup
        $position = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COALESCE(MAX(position), 0) + 1 FROM {$this->waiting_list_table} WHERE event_id = %d AND status = 'waiting'",
            $event_id
        ));
        
        $result = $wpdb->insert(
            $this->waiting_list_table,
            array(
                'event_id' => absint($event_id),
                'user_id' => absint($user_id),
                'position' => $position,
                'status' => 'waiting',
            ),
            array('%d', '%d', '%d', '%s')
        );
        
        if ($result === false) {
            return new WP_Error('db_error', __('فشل في التسجيل في قائمة الانتظار', 'saint-porphyrius'));
        }

        $this->log_action('join_queue', array(
            'event_id' => $event_id, 'user_id' => $user_id,
            'details' => sprintf('joined waiting list at #%d', $position),
        ));

        // Try to immediately offer a seat in case one has been freed since the page loaded
        // (e.g., another booking was cancelled but cron hadn't run yet for an empty queue).
        $this->process_waiting_list($event_id);
        
        return array(
            'success' => true,
            'position' => $position,
            'waiting_id' => $wpdb->insert_id,
            'message' => sprintf(__('ابن/بنت برفوريوس! تم تسجيلك في قائمة الانتظار (#%d)! 🔔 هنبلغك فوراً لو مقعد فضي — متقلقش! 🙏', 'saint-porphyrius'), $position)
        );
    }
    
    /**
     * Leave the waiting list
     *
     * Deletes the row outright (rather than soft-cancel) so the user can re-join later
     * — the table has a UNIQUE KEY (event_id, user_id) which would otherwise block a re-insert.
     * We also re-sequence the remaining positions to keep the queue contiguous.
     */
    public function leave_waiting_list($event_id, $user_id) {
        global $wpdb;
        
        // Only remove an active "waiting" entry; skipped rows can be cleared too as cleanup.
        $deleted = $wpdb->delete(
            $this->waiting_list_table,
            array('event_id' => absint($event_id), 'user_id' => absint($user_id), 'status' => 'waiting'),
            array('%d', '%d', '%s')
        );
        
        if ($deleted === false || $deleted === 0) {
            return new WP_Error('not_found', __('لست مسجلاً في قائمة الانتظار', 'saint-porphyrius'));
        }
        
        // Resequence remaining waiting entries (1..N) so positions stay tidy.
        $this->resequence_waiting_list($event_id);

        $this->log_action('leave_queue', array(
            'event_id' => $event_id, 'user_id' => $user_id,
            'details' => (current_user_can('manage_options') && (int) get_current_user_id() !== (int) $user_id) ? 'removed by admin' : 'left the waiting list',
        ));

        return array('success' => true, 'message' => __('تم إلغاء تسجيلك من قائمة الانتظار', 'saint-porphyrius'));
    }
    
    /**
     * Re-number waiting list positions to be contiguous (1..N) ordered by current position then created_at.
     */
    public function resequence_waiting_list($event_id) {
        global $wpdb;
        
        $entries = $wpdb->get_results($wpdb->prepare(
            "SELECT id FROM {$this->waiting_list_table}
             WHERE event_id = %d AND status = 'waiting'
             ORDER BY position ASC, created_at ASC, id ASC",
            $event_id
        ));
        
        $i = 1;
        foreach ($entries as $row) {
            $wpdb->update(
                $this->waiting_list_table,
                array('position' => $i++),
                array('id' => $row->id),
                array('%d'),
                array('%d')
            );
        }
    }
    
    /**
     * Whether there is at least one user actively waiting for a seat for this event.
     * Used to lock direct seat selection while a queue exists.
     */
    public function has_active_waiting_list($event_id) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->waiting_list_table} WHERE event_id = %d AND status = 'waiting'",
            $event_id
        )) > 0;
    }
    
    /**
     * Admin: move a waiting-list entry to a specific position (1-based).
     * Other entries are shifted to keep order contiguous.
     */
    public function admin_move_waiting_entry($entry_id, $new_position) {
        global $wpdb;
        
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            return new WP_Error('unauthorized', __('غير مصرح', 'saint-porphyrius'));
        }
        
        $entry = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->waiting_list_table} WHERE id = %d AND status = 'waiting'",
            $entry_id
        ));
        if (!$entry) {
            return new WP_Error('not_found', __('السجل غير موجود', 'saint-porphyrius'));
        }
        
        $entries = $wpdb->get_results($wpdb->prepare(
            "SELECT id FROM {$this->waiting_list_table}
             WHERE event_id = %d AND status = 'waiting'
             ORDER BY position ASC, created_at ASC, id ASC",
            $entry->event_id
        ));
        
        // Build ordered list of IDs without the moved entry
        $ids = array();
        foreach ($entries as $r) {
            if ((int) $r->id !== (int) $entry_id) {
                $ids[] = (int) $r->id;
            }
        }
        
        // Clamp target position
        $target = max(1, min((int) $new_position, count($ids) + 1));
        array_splice($ids, $target - 1, 0, array((int) $entry_id));
        
        // Write back contiguous positions
        $i = 1;
        foreach ($ids as $id) {
            $wpdb->update(
                $this->waiting_list_table,
                array('position' => $i++),
                array('id' => $id),
                array('%d'),
                array('%d')
            );
        }
        
        return array('success' => true, 'message' => __('تم تحديث الترتيب', 'saint-porphyrius'));
    }
    
    /**
     * Admin: remove a waiting-list entry entirely and resequence.
     */
    public function admin_remove_waiting_entry($entry_id) {
        global $wpdb;
        
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            return new WP_Error('unauthorized', __('غير مصرح', 'saint-porphyrius'));
        }
        
        $entry = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->waiting_list_table} WHERE id = %d",
            $entry_id
        ));
        if (!$entry) {
            return new WP_Error('not_found', __('السجل غير موجود', 'saint-porphyrius'));
        }
        
        $wpdb->delete(
            $this->waiting_list_table,
            array('id' => $entry_id),
            array('%d')
        );

        $this->resequence_waiting_list($entry->event_id);

        $this->log_action('admin_remove', array(
            'event_id' => $entry->event_id, 'user_id' => $entry->user_id,
            'details' => 'admin removed entry from the waiting list',
        ));

        return array('success' => true, 'message' => __('تم حذف السجل من قائمة الانتظار', 'saint-porphyrius'));
    }
    
    /**
     * Cron: process every event that has people waiting and at least one free seat.
     * Safe no-op when there is nothing to do.
     */
    public function cron_process_waiting_lists() {
        global $wpdb;
        
        $events_table = $wpdb->prefix . 'sp_events';
        // Only consider events whose date is today or in the future to avoid endless work on archived events.
        $event_ids = $wpdb->get_col(
            "SELECT DISTINCT wl.event_id
             FROM {$this->waiting_list_table} wl
             INNER JOIN {$events_table} e ON e.id = wl.event_id
             WHERE wl.status = 'waiting'
               AND e.event_date >= CURDATE()"
        );
        
        if (empty($event_ids)) {
            return 0;
        }
        
        $processed = 0;
        foreach ($event_ids as $event_id) {
            // process_waiting_list() now creates pending admin-approval offers for every
            // free seat in one pass (it no longer books one-at-a-time), so a single call
            // per event is enough. It's a safe no-op when there's nothing to offer.
            $created = $this->process_waiting_list($event_id);
            if (is_numeric($created)) {
                $processed += (int) $created;
            }
            // Tidy positions after any movement
            $this->resequence_waiting_list($event_id);
        }
        return $processed;
    }
    
    /**
     * Get waiting list for an event
     */
    public function get_waiting_list($event_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT wl.*, u.display_name, 
                    um.meta_value as name_ar,
                    um_fn.meta_value as first_name
             FROM {$this->waiting_list_table} wl
             LEFT JOIN {$wpdb->users} u ON wl.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} um ON wl.user_id = um.user_id AND um.meta_key = 'sp_name_ar'
             LEFT JOIN {$wpdb->usermeta} um_fn ON wl.user_id = um_fn.user_id AND um_fn.meta_key = 'first_name'
             WHERE wl.event_id = %d AND wl.status = 'waiting'
             ORDER BY wl.position ASC",
            $event_id
        ));
    }
    
    /**
     * Get user's waiting list entry for an event
     */
    public function get_user_waiting_entry($event_id, $user_id) {
        global $wpdb;
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->waiting_list_table} WHERE event_id = %d AND user_id = %d AND status = 'waiting'",
            $event_id, $user_id
        ));
    }
    
    // ==========================================
    // SEAT OFFERS — ADMIN APPROVAL WORKFLOW
    // ==========================================

    /**
     * Public entry point used by cancel / join / cron / admin "process" button.
     *
     * Instead of auto-booking the next person, it now creates PENDING OFFERS that an
     * admin reviews (Accept / Reject / Skip). While the offers table doesn't exist yet
     * (brief window before the upgrade migration runs) we fall back to the legacy
     * direct auto-booking so the queue keeps working.
     */
    public function process_waiting_list($event_id, $freed_bus_id = null, $freed_row = null, $freed_seat = null) {
        if (!$this->offers_available()) {
            return $this->legacy_auto_book_waiting_list($event_id, $freed_bus_id, $freed_row, $freed_seat);
        }
        return $this->create_pending_offers($event_id);
    }

    /**
     * Walk the free seats and, for each, create a pending offer for the first waiting
     * user who is eligible for THAT seat: not already holding an offer, can afford the
     * fee, not previously skipped for this exact seat, and gender-compatible with it.
     * Creating an offer HOLDS the seat (held seats are excluded from availability), so
     * no two offers ever target the same seat and no user holds two offers at once.
     * Returns the number of offers created.
     */
    public function create_pending_offers($event_id) {
        global $wpdb;
        if (!$this->offers_available()) {
            return 0;
        }

        $waiting = $this->get_waiting_list($event_id); // status='waiting', ordered by position
        if (empty($waiting)) {
            return 0;
        }

        // Available seats already EXCLUDE held seats (see walk_bus_seats), so a seat that
        // already has a pending offer won't be offered again.
        $available_seats = $this->get_available_seats_for_event($event_id);
        if (empty($available_seats)) {
            return 0;
        }

        $booking_fee = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT bus_booking_fee FROM {$wpdb->prefix}sp_events WHERE id = %d",
            $event_id
        ));

        // Users who already hold a pending offer — one live offer per user.
        $offered_user_ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT user_id FROM {$this->offers_table} WHERE event_id = %d AND status = 'pending'",
            $event_id
        )));

        $points_handler = SP_Points::get_instance();
        $created = 0;

        foreach ($available_seats as $seat) {
            foreach ($waiting as $entry) {
                $uid = (int) $entry->user_id;

                if (in_array($uid, $offered_user_ids, true)) {
                    continue; // already holds an offer
                }
                // Points: keep them waiting (non-destructive) if they can't afford yet.
                $uid_fee = $this->fee_for_user($uid, $booking_fee);
                if ($uid_fee > 0 && $points_handler->get_balance($uid) < $uid_fee) {
                    continue;
                }
                // Don't re-offer a seat the admin already skipped this user for.
                if ($this->user_skipped_for_seat($event_id, $uid, $seat['event_bus_id'], $seat['seat_row'], $seat['seat_number'])) {
                    continue;
                }
                // Gender compatibility with this specific seat.
                $g_ok = $this->validate_gender_seating(
                    $seat['event_bus_id'], $uid,
                    $seat['seat_row'], $seat['seat_number'], $seat['aisle_position']
                );
                if (is_wp_error($g_ok)) {
                    continue;
                }

                $label = $this->generate_seat_label($seat['seat_row'], $seat['seat_number'], $seat['aisle_position']);
                $wpdb->insert(
                    $this->offers_table,
                    array(
                        'event_id'     => $event_id,
                        'waiting_id'   => (int) $entry->id,
                        'user_id'      => $uid,
                        'event_bus_id' => (int) $seat['event_bus_id'],
                        'seat_row'     => (int) $seat['seat_row'],
                        'seat_number'  => (int) $seat['seat_number'],
                        'seat_label'   => $label,
                        'status'       => 'pending',
                    ),
                    array('%d','%d','%d','%d','%d','%d','%s','%s')
                );

                $offered_user_ids[] = $uid;
                $created++;

                $this->log_action('auto_offer', array(
                    'event_id'     => $event_id,
                    'user_id'      => $uid,
                    'actor_id'     => 0, // system
                    'event_bus_id' => (int) $seat['event_bus_id'],
                    'seat_row'     => (int) $seat['seat_row'],
                    'seat_number'  => (int) $seat['seat_number'],
                    'seat_label'   => $label,
                    'details'      => 'auto-offered from waiting list — awaiting admin approval',
                ));

                $this->notify_admins_offer_pending($event_id, $uid, $label);
                break; // seat is now held; move to next seat
            }
        }

        return $created;
    }

    /** Has the admin already skipped this exact (user, seat)? Prevents re-offer loops. */
    private function user_skipped_for_seat($event_id, $user_id, $bus_id, $row, $seat) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->offers_table}
             WHERE event_id = %d AND user_id = %d AND event_bus_id = %d
               AND seat_row = %d AND seat_number = %d AND status = 'skipped'",
            $event_id, $user_id, $bus_id, $row, $seat
        )) > 0;
    }

    /** Fetch a single offer row. */
    public function get_offer($offer_id) {
        global $wpdb;
        if (!$this->offers_available()) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->offers_table} WHERE id = %d",
            $offer_id
        ));
    }

    /** Pending offers (optionally for one event) with passenger + bus info for the admin UI. */
    public function get_pending_offers($event_id = null) {
        global $wpdb;
        if (!$this->offers_available()) {
            return array();
        }
        $sql = "SELECT o.*, eb.bus_number,
                       u.display_name, um.meta_value AS name_ar, umf.meta_value AS first_name
                FROM {$this->offers_table} o
                LEFT JOIN {$this->event_buses_table} eb ON o.event_bus_id = eb.id
                LEFT JOIN {$wpdb->users} u ON o.user_id = u.ID
                LEFT JOIN {$wpdb->usermeta} um ON o.user_id = um.user_id AND um.meta_key = 'sp_name_ar'
                LEFT JOIN {$wpdb->usermeta} umf ON o.user_id = umf.user_id AND umf.meta_key = 'first_name'
                WHERE o.status = 'pending'";
        if ($event_id) {
            return $wpdb->get_results($wpdb->prepare($sql . " AND o.event_id = %d ORDER BY o.created_at ASC", $event_id));
        }
        return $wpdb->get_results($sql . " ORDER BY o.created_at ASC");
    }

    /** Seats currently held by a pending offer for a bus, keyed "row_seat" (with holder info). */
    public function get_held_seats($event_bus_id) {
        global $wpdb;
        if (!$this->offers_available()) {
            return array();
        }
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT o.id, o.seat_row, o.seat_number, o.seat_label, o.user_id,
                    u.display_name, um.meta_value AS name_ar
             FROM {$this->offers_table} o
             LEFT JOIN {$wpdb->users} u ON o.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} um ON o.user_id = um.user_id AND um.meta_key = 'sp_name_ar'
             WHERE o.event_bus_id = %d AND o.status = 'pending'",
            $event_bus_id
        ));
        $out = array();
        foreach ($rows as $r) {
            $out[$r->seat_row . '_' . $r->seat_number] = $r;
        }
        return $out;
    }

    /** Mark an offer resolved (accepted/rejected/skipped/expired) by the current admin. */
    private function resolve_offer($offer_id, $status) {
        global $wpdb;
        $wpdb->update(
            $this->offers_table,
            array('status' => $status, 'resolved_at' => current_time('mysql'), 'resolved_by' => (int) get_current_user_id()),
            array('id' => $offer_id),
            array('%s', '%s', '%d'),
            array('%d')
        );
    }

    /**
     * ACCEPT: confirm the held seat for the offered user. Re-validates seat/gender/points
     * at approval time (the board may have changed while pending), books the seat, deducts
     * the fee, resolves the waiting entry, and notifies the user.
     */
    public function accept_offer($offer_id) {
        global $wpdb;
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            return new WP_Error('unauthorized', __('غير مصرح', 'saint-porphyrius'));
        }
        $offer = $this->get_offer($offer_id);
        if (!$offer || $offer->status !== 'pending') {
            return new WP_Error('not_found', __('الطلب غير موجود أو تمت معالجته', 'saint-porphyrius'));
        }

        // Seat still free?
        $taken = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->bookings_table}
             WHERE event_bus_id = %d AND seat_row = %d AND seat_number = %d AND status != 'cancelled'",
            $offer->event_bus_id, $offer->seat_row, $offer->seat_number
        ));
        if ($taken) {
            $this->resolve_offer($offer_id, 'expired');
            $this->create_pending_offers($offer->event_id);
            return new WP_Error('seat_taken', __('المقعد لم يعد متاحاً — تم إلغاء الطلب وإعادة عرضه.', 'saint-porphyrius'));
        }

        // Gender still valid?
        $bus = $this->get_event_bus($offer->event_bus_id);
        $g_ok = $this->validate_gender_seating($offer->event_bus_id, $offer->user_id, $offer->seat_row, $offer->seat_number, $bus ? $bus->aisle_position : 2);
        if (is_wp_error($g_ok)) {
            return $g_ok;
        }

        // Points still sufficient?
        $booking_fee = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT bus_booking_fee FROM {$wpdb->prefix}sp_events WHERE id = %d",
            $offer->event_id
        ));
        $booking_fee = $this->fee_for_user($offer->user_id, $booking_fee);
        if ($booking_fee > 0 && SP_Points::get_instance()->get_balance($offer->user_id) < $booking_fee) {
            return new WP_Error('insufficient_points', __('رصيد العضو لم يعد كافياً. يمكنك تخطّيه للتالي.', 'saint-porphyrius'));
        }

        // Book the seat (reuse a cancelled row at this slot to satisfy the UNIQUE key).
        $cancelled_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->bookings_table}
             WHERE event_bus_id = %d AND seat_row = %d AND seat_number = %d AND status = 'cancelled'",
            $offer->event_bus_id, $offer->seat_row, $offer->seat_number
        ));
        if ($cancelled_id) {
            $wpdb->update(
                $this->bookings_table,
                array('user_id' => $offer->user_id, 'seat_label' => $offer->seat_label, 'status' => 'booked',
                      'booked_at' => current_time('mysql'), 'cancelled_at' => null, 'checked_in_at' => null),
                array('id' => $cancelled_id),
                array('%d', '%s', '%s', '%s', '%s', '%s'),
                array('%d')
            );
        } else {
            $wpdb->insert(
                $this->bookings_table,
                array('event_bus_id' => $offer->event_bus_id, 'user_id' => $offer->user_id,
                      'seat_row' => $offer->seat_row, 'seat_number' => $offer->seat_number,
                      'seat_label' => $offer->seat_label, 'status' => 'booked'),
                array('%d', '%d', '%d', '%d', '%s', '%s')
            );
        }

        if ($booking_fee > 0) {
            SP_Points::get_instance()->add(
                $offer->user_id, -$booking_fee, 'bus_booking_fee', $offer->event_id,
                __('رسوم حجز مقعد الباص (موافقة المسؤول على قائمة الانتظار)', 'saint-porphyrius'),
                // An offer is accepted exactly once, so a double-clicked accept charges once.
                SP_Points::make_dedupe_key('bus_fee_offer', $offer_id)
            );
        }

        // Resolve the waiting entry + the offer.
        $wpdb->update(
            $this->waiting_list_table,
            array('status' => 'booked', 'resolved_at' => current_time('mysql')),
            array('id' => $offer->waiting_id),
            array('%s', '%s'),
            array('%d')
        );
        $this->resolve_offer($offer_id, 'accepted');
        $this->resequence_waiting_list($offer->event_id);

        $this->log_action('approve', array(
            'event_id' => $offer->event_id, 'user_id' => $offer->user_id,
            'event_bus_id' => $offer->event_bus_id, 'seat_row' => $offer->seat_row,
            'seat_number' => $offer->seat_number, 'seat_label' => $offer->seat_label,
            'details' => 'admin approved the seat offer',
        ));

        // Notify the lucky passenger.
        $notifications = SP_Notifications::get_instance();
        $event_url = home_url('/app/events/' . $offer->event_id);
        $bus_number = $bus ? $bus->bus_number : '';
        $notifications->create_inbox_notification(array(
            'user_id' => $offer->user_id,
            'title'   => '🎉 ' . __('ابن/بنت برفوريوس! تمت الموافقة على مقعدك!', 'saint-porphyrius'),
            'message' => sprintf(__('تمت الموافقة وحجز المقعد %s في باص %d 🚌 — لا تنسَ الوصول في الموعد! 🙏', 'saint-porphyrius'), $offer->seat_label, $bus_number),
            'icon' => '🚌', 'type' => 'system', 'link_type' => 'event', 'link_id' => $offer->event_id, 'url' => $event_url,
        ));
        $notifications->queue_to_users(
            array($offer->user_id),
            '🎉 ' . __('تمت الموافقة على مقعدك!', 'saint-porphyrius'),
            sprintf(__('المقعد %s - باص %d', 'saint-porphyrius'), $offer->seat_label, $bus_number),
            $event_url, 'bus_booking'
        );

        return array('success' => true, 'message' => sprintf(__('تمت الموافقة وحجز المقعد %s', 'saint-porphyrius'), $offer->seat_label));
    }

    /**
     * REJECT: decline the offer AND remove the user from the waiting list. The seat is
     * freed and re-offered to the next eligible person.
     */
    public function reject_offer($offer_id) {
        global $wpdb;
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            return new WP_Error('unauthorized', __('غير مصرح', 'saint-porphyrius'));
        }
        $offer = $this->get_offer($offer_id);
        if (!$offer || $offer->status !== 'pending') {
            return new WP_Error('not_found', __('الطلب غير موجود أو تمت معالجته', 'saint-porphyrius'));
        }

        $this->resolve_offer($offer_id, 'rejected');
        // Remove the user from the waiting list entirely.
        $wpdb->delete($this->waiting_list_table, array('id' => $offer->waiting_id), array('%d'));
        $this->resequence_waiting_list($offer->event_id);

        $this->log_action('reject', array(
            'event_id' => $offer->event_id, 'user_id' => $offer->user_id,
            'event_bus_id' => $offer->event_bus_id, 'seat_row' => $offer->seat_row,
            'seat_number' => $offer->seat_number, 'seat_label' => $offer->seat_label,
            'details' => 'admin rejected the offer and removed user from the waiting list',
        ));

        // Tell the user.
        $notifications = SP_Notifications::get_instance();
        $event_url = home_url('/app/events/' . $offer->event_id);
        $notifications->create_inbox_notification(array(
            'user_id' => $offer->user_id,
            'title'   => 'ℹ️ ' . __('تحديث بخصوص حجز الباص', 'saint-porphyrius'),
            'message' => __('عذراً، لم تتم الموافقة على طلب المقعد وتمت إزالتك من قائمة الانتظار. للاستفسار تواصل مع المسؤول 🙏', 'saint-porphyrius'),
            'icon' => '🚌', 'type' => 'system', 'link_type' => 'event', 'link_id' => $offer->event_id, 'url' => $event_url,
        ));

        // Offer the freed seat to the next eligible person.
        $this->create_pending_offers($offer->event_id);

        return array('success' => true, 'message' => __('تم رفض الطلب وإزالة العضو من قائمة الانتظار', 'saint-porphyrius'));
    }

    /**
     * SKIP: pass over this user for THIS seat but keep them in the queue (they stay in
     * line for a future seat). The 'skipped' offer row records the (user, seat) pair so
     * create_pending_offers won't re-offer the same seat to them; the seat is offered to
     * the next eligible person instead.
     */
    public function skip_offer($offer_id) {
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            return new WP_Error('unauthorized', __('غير مصرح', 'saint-porphyrius'));
        }
        $offer = $this->get_offer($offer_id);
        if (!$offer || $offer->status !== 'pending') {
            return new WP_Error('not_found', __('الطلب غير موجود أو تمت معالجته', 'saint-porphyrius'));
        }

        $this->resolve_offer($offer_id, 'skipped'); // keeps waiting entry intact

        $this->log_action('skip', array(
            'event_id' => $offer->event_id, 'user_id' => $offer->user_id,
            'event_bus_id' => $offer->event_bus_id, 'seat_row' => $offer->seat_row,
            'seat_number' => $offer->seat_number, 'seat_label' => $offer->seat_label,
            'details' => 'admin skipped this user for this seat; user stays in the queue',
        ));

        // Offer the now-free seat to the next eligible person (this user is excluded for this seat).
        $this->create_pending_offers($offer->event_id);

        return array('success' => true, 'message' => __('تم تخطّي العضو لهذا المقعد — لا يزال في قائمة الانتظار', 'saint-porphyrius'));
    }

    /** Notify all administrators that a seat offer is awaiting approval. */
    private function notify_admins_offer_pending($event_id, $user_id, $seat_label) {
        if (!class_exists('SP_Notifications')) {
            return;
        }
        $admin_ids = get_users(array('role__in' => array('administrator'), 'fields' => 'ID'));
        if (empty($admin_ids)) {
            return;
        }
        $u = get_userdata($user_id);
        $uname = $u ? $u->display_name : ('#' . $user_id);
        $notifications = SP_Notifications::get_instance();
        foreach ($admin_ids as $aid) {
            $notifications->create_inbox_notification(array(
                'user_id' => (int) $aid,
                'title'   => '🔔 ' . __('طلب مقعد باص بانتظار موافقتك', 'saint-porphyrius'),
                'message' => sprintf(__('%s بانتظار الموافقة على المقعد %s. افتح "حجوزات الباص" للمراجعة.', 'saint-porphyrius'), $uname, $seat_label),
                'icon' => '🚌', 'type' => 'system', 'link_type' => 'event', 'link_id' => $event_id,
                'url' => home_url('/app/'),
            ));
        }
    }

    /**
     * Full audit history. Filter by event_id, user_id and/or seat_label.
     * Returns newest-first, with subject + actor display names resolved.
     */
    public function get_audit_log($args = array()) {
        global $wpdb;
        if (!$this->audit_available()) {
            return array();
        }
        $where  = '1=1';
        $params = array();
        if (!empty($args['event_id']))   { $where .= ' AND a.event_id = %d'; $params[] = (int) $args['event_id']; }
        if (!empty($args['user_id']))    { $where .= ' AND a.user_id = %d';  $params[] = (int) $args['user_id']; }
        if (!empty($args['seat_label'])) { $where .= ' AND a.seat_label = %s'; $params[] = (string) $args['seat_label']; }
        $limit = isset($args['limit']) ? max(1, min(1000, (int) $args['limit'])) : 300;

        $sql = "SELECT a.*, u.display_name AS subject_name, um.meta_value AS subject_name_ar,
                       act.display_name AS actor_name
                FROM {$this->audit_table} a
                LEFT JOIN {$wpdb->users} u ON a.user_id = u.ID
                LEFT JOIN {$wpdb->usermeta} um ON a.user_id = um.user_id AND um.meta_key = 'sp_name_ar'
                LEFT JOIN {$wpdb->users} act ON a.actor_id = act.ID
                WHERE $where
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT $limit";

        return empty($params) ? $wpdb->get_results($sql) : $wpdb->get_results($wpdb->prepare($sql, $params));
    }

    /**
     * Legacy direct auto-booking — only used as a fallback before the offers table
     * exists (during the brief window before the upgrade migration runs).
     */
    private function legacy_auto_book_waiting_list($event_id, $freed_bus_id = null, $freed_row = null, $freed_seat = null) {
        global $wpdb;

        // Get waiting list in order
        $waiting = $this->get_waiting_list($event_id);
        if (empty($waiting)) {
            return false;
        }
        
        // Get booking fee
        $events_table = $wpdb->prefix . 'sp_events';
        $booking_fee = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT bus_booking_fee FROM $events_table WHERE id = %d",
            $event_id
        ));
        
        // Build list of available seats across all buses for this event
        $available_seats = $this->get_available_seats_for_event($event_id);
        if (empty($available_seats)) {
            return false;
        }
        
        // Put the freed seat first in the list (preferred seat)
        if ($freed_bus_id && $freed_row !== null && $freed_seat !== null) {
            usort($available_seats, function($a, $b) use ($freed_bus_id, $freed_row, $freed_seat) {
                $a_is_freed = ($a['event_bus_id'] == $freed_bus_id && $a['seat_row'] == $freed_row && $a['seat_number'] == $freed_seat) ? 0 : 1;
                $b_is_freed = ($b['event_bus_id'] == $freed_bus_id && $b['seat_row'] == $freed_row && $b['seat_number'] == $freed_seat) ? 0 : 1;
                return $a_is_freed - $b_is_freed;
            });
        }
        
        $notifications = SP_Notifications::get_instance();
        $event_url = home_url('/app/events/' . $event_id);
        
        foreach ($waiting as $entry) {
            // Joining/staying on the waiting list itself is free — points are only required when
            // a seat is actually being booked. If the next user in line can't currently afford the
            // fee, skip them for THIS pass without removing them from the queue; the next eligible
            // user gets the seat, and the user keeps their position for future opportunities.
            // Points-free members owe nothing, so they are never skipped for points.
            $entry_fee = $this->fee_for_user($entry->user_id, $booking_fee);
            if ($entry_fee > 0) {
                $points_handler = SP_Points::get_instance();
                $user_points = $points_handler->get_balance($entry->user_id);
                
                if ($user_points < $entry_fee) {
                    continue; // Try next person — entry stays as 'waiting'
                }
            }
            
            // Eligible user found! Try to find a gender-compatible seat
            // (validate_gender_seating() will refuse if the user's own gender is unknown)
            $user_gender = sp_get_user_gender($entry->user_id);
            $assigned_seat = null;
            
            foreach ($available_seats as $seat) {
                // Check gender compatibility with seat pair neighbor
                $gender_ok = $this->validate_gender_seating(
                    $seat['event_bus_id'], $entry->user_id, 
                    $seat['seat_row'], $seat['seat_number'], 
                    $seat['aisle_position']
                );
                
                if (!is_wp_error($gender_ok)) {
                    $assigned_seat = $seat;
                    break;
                }
            }
            
            if (!$assigned_seat) {
                // No gender-compatible seat is free for this user *right now*.
                // Do NOT mark them 'skipped_gender'/resolved — that drops them from
                // the queue permanently (get_waiting_list() only returns
                // status = 'waiting'), which contradicted the "we'll try again when
                // another seat is free" promise the old notification made. Instead,
                // leave them as 'waiting' so the next freed seat retries them, and
                // move on to the next person in line for the current seat. This also
                // matches the cron progress-guard, which already expects skips to be
                // non-destructive ("everyone skipped due to gender/points → stop").
                //
                // No notification here on purpose: it would re-fire every cron run
                // (every 5 min) while an incompatible seat sits open. The user already
                // got a confirmation when they joined the queue, and they'll be
                // notified for real the moment a compatible seat is actually assigned.
                continue; // keep position, try next person
            }
            
            // Auto-book the seat!
            $seat_label = $this->generate_seat_label($assigned_seat['seat_row'], $assigned_seat['seat_number'], $assigned_seat['aisle_position']);
            
            $insert_result = $wpdb->insert(
                $this->bookings_table,
                array(
                    'event_bus_id' => $assigned_seat['event_bus_id'],
                    'user_id' => $entry->user_id,
                    'seat_row' => $assigned_seat['seat_row'],
                    'seat_number' => $assigned_seat['seat_number'],
                    'seat_label' => $seat_label,
                    'status' => 'booked',
                ),
                array('%d', '%d', '%d', '%d', '%s', '%s')
            );
            
            if ($insert_result === false) {
                continue; // DB error, try next person
            }
            
            // Deduct points if applicable
            if ($entry_fee > 0) {
                $points_handler = SP_Points::get_instance();
                $points_handler->add(
                    $entry->user_id,
                    -$entry_fee,
                    'bus_booking_fee',
                    $event_id,
                    sprintf(__('رسوم حجز مقعد الباص تلقائياً من قائمة الانتظار', 'saint-porphyrius')),
                    // Keyed on the waiting entry: overlapping cron runs (this fires every
                    // 5 minutes, and cancel_booking() calls it too) charge it only once.
                    SP_Points::make_dedupe_key('bus_fee_wl', $entry->id)
                );
            }
            
            // Update waiting list status
            $wpdb->update(
                $this->waiting_list_table,
                array('status' => 'booked', 'resolved_at' => current_time('mysql')),
                array('id' => $entry->id),
                array('%s', '%s'),
                array('%d')
            );
            
            // Get bus info for notification
            $bus = $this->get_event_bus($assigned_seat['event_bus_id']);
            $bus_number = $bus ? $bus->bus_number : '';
            $user_name = $entry->first_name ?: $entry->name_ar ?: $entry->display_name;
            
            // Send booking confirmation notification
            $notifications->create_inbox_notification(array(
                'user_id' => $entry->user_id,
                'title' => '🎉 ' . __('ابن/بنت برفوريوس! تم حجز مقعدك تلقائياً!', 'saint-porphyrius'),
                'message' => sprintf(
                    __('ابن/بنت برفوريوس %s! 🎉 تم حجز المقعد %s في باص %d تلقائياً — لا تنسَ الوصول في الموعد! بركة شفيعنا تكون معاك 🙏', 'saint-porphyrius'),
                    $user_name,
                    $seat_label,
                    $bus_number
                ),
                'icon' => '🚌',
                'type' => 'system',
                'link_type' => 'event',
                'link_id' => $event_id,
                'url' => $event_url,
            ));
            
            $notifications->queue_to_users(
                array($entry->user_id),
                '🎉 ' . __('ابن/بنت برفوريوس! تم حجز مقعدك تلقائياً!', 'saint-porphyrius'),
                sprintf(__('المقعد %s في باص %d - من قائمة الانتظار', 'saint-porphyrius'), $seat_label, $bus_number),
                $event_url,
                'bus_waiting_list'
            );
            
            // Remove the assigned seat from available list so next person doesn't get it
            $available_seats = array_filter($available_seats, function($s) use ($assigned_seat) {
                return !($s['event_bus_id'] == $assigned_seat['event_bus_id'] 
                    && $s['seat_row'] == $assigned_seat['seat_row'] 
                    && $s['seat_number'] == $assigned_seat['seat_number']);
            });
            
            // Only book one person per cancellation
            break;
        }
        
        return true;
    }
    
    /**
     * Get all available (unbooked, unblocked) seats across all buses for an event
     */
    private function get_available_seats_for_event($event_id) {
        global $wpdb;
        
        $buses = $this->get_event_buses($event_id, true);
        if (empty($buses)) {
            return array();
        }
        
        $available = array();
        
        foreach ($buses as $bus) {
            $walked = $this->walk_bus_seats($bus, /*only_available=*/true);
            foreach ($walked as $seat) {
                $available[] = $seat;
            }
        }
        
        return $available;
    }
    
    /**
     * Count actually-available (unbooked, unblocked, existing) seats for a single bus.
     * Single source of truth for "free seats" — used by stats, fully-booked check, and
     * queue auto-assignment so all three never disagree.
     */
    public function count_available_seats_for_bus($bus) {
        return count($this->walk_bus_seats($bus, /*only_available=*/true));
    }
    
    /**
     * Walk every seat slot of a bus and return them as an array.
     * If $only_available is true, skip booked and blocked seats.
     */
    private function walk_bus_seats($bus, $only_available = true) {
        $seats = array();
        $seat_map = $this->get_seat_map($bus->id);
        if (!$seat_map) return $seats;
        
        $layout = $this->parse_layout_config($bus->layout_config);
        $blocked_seats = array();
        if (isset($layout['blocked_seats'])) {
            if (is_array($layout['blocked_seats'])) {
                $blocked_seats = $layout['blocked_seats'];
            } elseif (is_string($layout['blocked_seats']) && !empty($layout['blocked_seats'])) {
                $blocked_seats = array_filter(array_map('trim', explode(',', $layout['blocked_seats'])));
            }
        }
        
        $driver_seats   = isset($layout['driver_seats'])   ? intval($layout['driver_seats'])   : 1;
        $back_row_extra = isset($layout['back_row_extra']) ? intval($layout['back_row_extra']) : 1;
        $back_row       = $bus->rows + 2;
        $back_row_count = $bus->seats_per_row + $back_row_extra;
        $passenger_count = max(0, $driver_seats - 1);
        
        // Seats held by a pending admin-approval offer count as taken for availability.
        $held_seats = isset($seat_map['held_seats']) && is_array($seat_map['held_seats']) ? $seat_map['held_seats'] : array();

        $push = function($r, $s) use (&$seats, $bus, $seat_map, $blocked_seats, $held_seats, $only_available) {
            $key   = $r . '_' . $s;
            $label = $this->generate_seat_label($r, $s, $bus->aisle_position);
            $is_booked  = isset($seat_map['booked_seats'][$key]);
            $is_blocked = in_array($label, $blocked_seats, true);
            $is_held    = isset($held_seats[$key]);
            if ($only_available && ($is_booked || $is_blocked || $is_held)) return;
            $seats[] = array(
                'event_bus_id'   => $bus->id,
                'seat_row'       => $r,
                'seat_number'    => $s,
                'aisle_position' => $bus->aisle_position,
                'seat_label'     => $label,
                'is_booked'      => $is_booked,
                'is_blocked'     => $is_blocked,
                'is_held'        => $is_held,
            );
        };
        
        // Driver row
        for ($s = 1; $s <= $passenger_count; $s++) { $push(1, $s); }
        // Regular rows
        for ($r = 2; $r <= $bus->rows + 1; $r++) {
            for ($s = 1; $s <= $bus->seats_per_row; $s++) { $push($r, $s); }
        }
        // Back row
        for ($s = 1; $s <= $back_row_count; $s++) { $push($back_row, $s); }
        
        return $seats;
    }
    
    /**
     * Get all bus passengers for an event (with user details)
     */
    public function get_event_passengers($event_id) {
        global $wpdb;
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT sb.*, eb.bus_number, eb.bus_name,
                    bt.name_ar as template_name, bt.icon, bt.color,
                    u.display_name,
                    um.meta_value as name_ar,
                    um_fn.meta_value as first_name,
                    um_mn.meta_value as middle_name,
                    um_g.meta_value as gender
             FROM {$this->bookings_table} sb
             JOIN {$this->event_buses_table} eb ON sb.event_bus_id = eb.id
             JOIN {$this->templates_table} bt ON eb.bus_template_id = bt.id
             LEFT JOIN {$wpdb->users} u ON sb.user_id = u.ID
             LEFT JOIN {$wpdb->usermeta} um ON sb.user_id = um.user_id AND um.meta_key = 'sp_name_ar'
             LEFT JOIN {$wpdb->usermeta} um_fn ON sb.user_id = um_fn.user_id AND um_fn.meta_key = 'first_name'
             LEFT JOIN {$wpdb->usermeta} um_mn ON sb.user_id = um_mn.user_id AND um_mn.meta_key = 'sp_middle_name'
             LEFT JOIN {$wpdb->usermeta} um_g ON sb.user_id = um_g.user_id AND um_g.meta_key = 'sp_gender'
             WHERE eb.event_id = %d AND eb.is_active = 1 AND sb.status != 'cancelled'
             ORDER BY eb.bus_number ASC, sb.seat_row ASC, sb.seat_number ASC",
            $event_id
        ));
    }
}
