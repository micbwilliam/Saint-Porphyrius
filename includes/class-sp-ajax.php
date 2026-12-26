<?php
/**
 * Saint Porphyrius - AJAX Handler
 * Handles all AJAX requests
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Ajax {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_hooks();
    }
    
    private function init_hooks() {
        // Public AJAX actions (no login required)
        add_action('wp_ajax_nopriv_sp_register_user', array($this, 'ajax_register_user'));
        add_action('wp_ajax_nopriv_sp_login_user', array($this, 'ajax_login_user'));
        
        // Private AJAX actions (login required)
        add_action('wp_ajax_sp_register_user', array($this, 'ajax_register_user'));
        add_action('wp_ajax_sp_login_user', array($this, 'ajax_login_user'));
        add_action('wp_ajax_sp_logout_user', array($this, 'ajax_logout_user'));
        add_action('wp_ajax_sp_get_profile', array($this, 'ajax_get_profile'));
        add_action('wp_ajax_sp_update_profile', array($this, 'ajax_update_profile'));
        
        // Admin AJAX actions
        add_action('wp_ajax_sp_approve_user', array($this, 'ajax_approve_user'));
        add_action('wp_ajax_sp_reject_user', array($this, 'ajax_reject_user'));
        add_action('wp_ajax_sp_get_pending_users', array($this, 'ajax_get_pending_users'));
        add_action('wp_ajax_sp_get_points_history', array($this, 'ajax_get_points_history'));
        add_action('wp_ajax_sp_generate_reset_link', array($this, 'ajax_generate_reset_link'));
        add_action('wp_ajax_sp_admin_update_member', array($this, 'ajax_admin_update_member'));
        add_action('wp_ajax_sp_block_member', array($this, 'ajax_block_member'));
        add_action('wp_ajax_sp_admin_toggle_points_exempt', array($this, 'ajax_toggle_points_exempt'));
        add_action('wp_ajax_sp_delete_member', array($this, 'ajax_delete_member'));
        add_action('wp_ajax_sp_manage_forbidden_status', array($this, 'ajax_manage_forbidden_status'));
        
        // Excuse AJAX actions
        add_action('wp_ajax_sp_submit_excuse', array($this, 'ajax_submit_excuse'));
        
        // QR Attendance AJAX actions
        add_action('wp_ajax_sp_generate_qr_token', array($this, 'ajax_generate_qr_token'));
        add_action('wp_ajax_sp_validate_qr_attendance', array($this, 'ajax_validate_qr_attendance'));
        add_action('wp_ajax_sp_get_qr_status', array($this, 'ajax_get_qr_status'));
        
        // Expected Attendance AJAX actions
        add_action('wp_ajax_sp_register_expected_attendance', array($this, 'ajax_register_expected_attendance'));
        add_action('wp_ajax_sp_unregister_expected_attendance', array($this, 'ajax_unregister_expected_attendance'));
        add_action('wp_ajax_sp_get_expected_attendance', array($this, 'ajax_get_expected_attendance'));
        add_action('wp_ajax_nopriv_sp_get_expected_attendance', array($this, 'ajax_get_expected_attendance'));
        
        // Quiz AJAX actions
        add_action('wp_ajax_sp_submit_quiz', array($this, 'ajax_submit_quiz'));
        add_action('wp_ajax_sp_submit_service_quiz', array($this, 'ajax_submit_service_quiz'));
        
        // Bus Booking AJAX actions
        add_action('wp_ajax_sp_get_bus_seat_map', array($this, 'ajax_get_bus_seat_map'));
        add_action('wp_ajax_sp_book_bus_seat', array($this, 'ajax_book_bus_seat'));
        add_action('wp_ajax_sp_cancel_bus_booking', array($this, 'ajax_cancel_bus_booking'));
        add_action('wp_ajax_sp_get_event_buses', array($this, 'ajax_get_event_buses'));
        add_action('wp_ajax_sp_add_event_bus', array($this, 'ajax_add_event_bus'));
        add_action('wp_ajax_sp_remove_event_bus', array($this, 'ajax_remove_event_bus'));
        add_action('wp_ajax_sp_load_past_events', array($this, 'ajax_load_past_events'));
        add_action('wp_ajax_sp_checkin_bus_passenger', array($this, 'ajax_checkin_bus_passenger'));
        add_action('wp_ajax_sp_move_bus_seat', array($this, 'ajax_move_bus_seat'));
        add_action('wp_ajax_sp_join_bus_waiting_list', array($this, 'ajax_join_bus_waiting_list'));
        add_action('wp_ajax_sp_leave_bus_waiting_list', array($this, 'ajax_leave_bus_waiting_list'));
        add_action('wp_ajax_sp_admin_move_waiting_entry', array($this, 'ajax_admin_move_waiting_entry'));
        add_action('wp_ajax_sp_admin_remove_waiting_entry', array($this, 'ajax_admin_remove_waiting_entry'));
        add_action('wp_ajax_sp_admin_process_waiting_list', array($this, 'ajax_admin_process_waiting_list'));
        add_action('wp_ajax_sp_admin_accept_offer', array($this, 'ajax_admin_accept_offer'));
        add_action('wp_ajax_sp_admin_reject_offer', array($this, 'ajax_admin_reject_offer'));
        add_action('wp_ajax_sp_admin_skip_offer', array($this, 'ajax_admin_skip_offer'));
        add_action('wp_ajax_sp_admin_get_bus_audit_log', array($this, 'ajax_admin_get_bus_audit_log'));

        // Point Sharing AJAX actions
        add_action('wp_ajax_sp_search_members_for_sharing', array($this, 'ajax_search_members_for_sharing'));
        add_action('wp_ajax_sp_preview_share_points', array($this, 'ajax_preview_share_points'));
        add_action('wp_ajax_sp_share_points', array($this, 'ajax_share_points'));

        // Christian Quiz System AJAX actions
        // Admin actions
        add_action('wp_ajax_sp_quiz_save_category', array($this, 'ajax_quiz_save_category'));
        add_action('wp_ajax_sp_quiz_delete_category', array($this, 'ajax_quiz_delete_category'));
        add_action('wp_ajax_sp_quiz_save_content', array($this, 'ajax_quiz_save_content'));
        add_action('wp_ajax_sp_quiz_delete_content', array($this, 'ajax_quiz_delete_content'));
        add_action('wp_ajax_sp_quiz_ai_generate', array($this, 'ajax_quiz_ai_generate'));
        add_action('wp_ajax_sp_quiz_ai_regenerate', array($this, 'ajax_quiz_ai_regenerate'));
        add_action('wp_ajax_sp_quiz_ai_generate_more', array($this, 'ajax_quiz_ai_generate_more'));
        add_action('wp_ajax_sp_quiz_approve', array($this, 'ajax_quiz_approve'));
        add_action('wp_ajax_sp_quiz_publish', array($this, 'ajax_quiz_publish'));
        add_action('wp_ajax_sp_quiz_update_question', array($this, 'ajax_quiz_update_question'));
        add_action('wp_ajax_sp_quiz_delete_question', array($this, 'ajax_quiz_delete_question'));
        add_action('wp_ajax_sp_quiz_update_settings', array($this, 'ajax_quiz_update_settings'));
        add_action('wp_ajax_sp_quiz_get_youtube_info', array($this, 'ajax_quiz_get_youtube_info'));
        // User actions
        add_action('wp_ajax_sp_quiz_submit_attempt', array($this, 'ajax_quiz_submit_attempt'));
        add_action('wp_ajax_sp_quiz_get_content', array($this, 'ajax_quiz_get_content'));

        // Push Notification AJAX actions
        add_action('wp_ajax_sp_push_subscribe', array($this, 'ajax_push_subscribe'));
        add_action('wp_ajax_sp_push_unsubscribe', array($this, 'ajax_push_unsubscribe'));
        add_action('wp_ajax_sp_push_send', array($this, 'ajax_push_send'));
        add_action('wp_ajax_sp_push_test', array($this, 'ajax_push_test'));
        add_action('wp_ajax_sp_push_test_self', array($this, 'ajax_push_test_self'));
        
        // In-App Notification Inbox AJAX actions
        add_action('wp_ajax_sp_get_unread_notif_count', array($this, 'ajax_get_unread_notif_count'));
        add_action('wp_ajax_sp_mark_notification_read', array($this, 'ajax_mark_notification_read'));
        add_action('wp_ajax_sp_mark_all_notifications_read', array($this, 'ajax_mark_all_notifications_read'));

        // Social Profile AJAX actions
        add_action('wp_ajax_sp_social_upload_image', array($this, 'ajax_social_upload_image'));
        add_action('wp_ajax_sp_save_social_settings', array($this, 'ajax_save_social_settings'));
        add_action('wp_ajax_sp_get_social_profile', array($this, 'ajax_get_social_profile'));

        // Appeals AJAX actions
        add_action('wp_ajax_sp_submit_appeal', array($this, 'ajax_submit_appeal'));
        add_action('wp_ajax_sp_get_appealable_events', array($this, 'ajax_get_appealable_events'));

        // Birthday Gift AJAX actions
        add_action('wp_ajax_sp_claim_birthday_gift', array($this, 'ajax_claim_birthday_gift'));
        add_action('wp_ajax_sp_claim_seasonal_gift', array($this, 'ajax_claim_seasonal_gift'));

        // Birthday Congratulations AJAX actions
        add_action('wp_ajax_sp_send_birthday_congrats', array($this, 'ajax_send_birthday_congrats'));

        // ── Lesson Preparation System AJAX (v6.3.0) ──
        // Admin: Lesson CRUD
        add_action('wp_ajax_sp_lesson_create', array($this, 'ajax_lesson_create'));
        add_action('wp_ajax_sp_lesson_update', array($this, 'ajax_lesson_update'));
        add_action('wp_ajax_sp_lesson_delete', array($this, 'ajax_lesson_delete'));
        add_action('wp_ajax_sp_lesson_get', array($this, 'ajax_lesson_get'));
        add_action('wp_ajax_sp_lessons_list', array($this, 'ajax_lessons_list'));
        // Admin: PDF upload
        add_action('wp_ajax_sp_lesson_pdf_upload', array($this, 'ajax_lesson_pdf_upload'));
        // Admin: Manual text input (fallback when PDF extraction fails)
        add_action('wp_ajax_sp_lesson_text_save', array($this, 'ajax_lesson_text_save'));
        // Admin: Quiz generation
        add_action('wp_ajax_sp_lesson_quiz_generate', array($this, 'ajax_lesson_quiz_generate'));
        add_action('wp_ajax_sp_lesson_quiz_save', array($this, 'ajax_lesson_quiz_save'));
        add_action('wp_ajax_sp_lesson_quiz_get', array($this, 'ajax_lesson_quiz_get'));
        // Admin: Access management
        add_action('wp_ajax_sp_lesson_access_set', array($this, 'ajax_lesson_access_set'));
        add_action('wp_ajax_sp_lesson_access_get', array($this, 'ajax_lesson_access_get'));
        add_action('wp_ajax_sp_lesson_users_by_grade', array($this, 'ajax_lesson_users_by_grade'));
        // Admin: Review
        add_action('wp_ajax_sp_lesson_review_approve', array($this, 'ajax_lesson_review_approve'));
        add_action('wp_ajax_sp_lesson_review_revision', array($this, 'ajax_lesson_review_revision'));
        add_action('wp_ajax_sp_lesson_review_list', array($this, 'ajax_lesson_review_list'));
        // Admin: Settings
        add_action('wp_ajax_sp_lesson_config_update', array($this, 'ajax_lesson_config_update'));
        // User: Quiz
        add_action('wp_ajax_sp_lesson_quiz_submit', array($this, 'ajax_lesson_quiz_submit'));
        // User: Preparation
        add_action('wp_ajax_sp_lesson_prep_save', array($this, 'ajax_lesson_prep_save'));
        add_action('wp_ajax_sp_lesson_prep_get', array($this, 'ajax_lesson_prep_get'));
        add_action('wp_ajax_sp_lesson_prep_my_list', array($this, 'ajax_lesson_prep_my_list'));
        // User: Run AI detection
        add_action('wp_ajax_sp_lesson_ai_detect', array($this, 'ajax_lesson_ai_detect'));
    }
    
    /**
     * Register user AJAX handler
     */
    public function ajax_register_user() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $registration = SP_Registration::get_instance();
        
        $result = $registration->register_user($_POST);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Login user AJAX handler
     */
    public function ajax_login_user() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $email_or_username = sanitize_text_field($_POST['email']);
        $password = $_POST['password'];
        
        $user_handler = SP_User::get_instance();
        $result = $user_handler->login_user($email_or_username, $password);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Logout user AJAX handler
     */
    public function ajax_logout_user() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_handler = SP_User::get_instance();
        $result = $user_handler->logout_user();
        
        wp_send_json_success($result);
    }
    
    /**
     * Get user profile AJAX handler
     */
    public function ajax_get_profile() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول', 'saint-porphyrius')));
        }
        
        $user_handler = SP_User::get_instance();
        $result = $user_handler->get_user_profile($user_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Update user profile AJAX handler
     */
    public function ajax_update_profile() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_update_profile')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();

        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول', 'saint-porphyrius')));
        }

        // Staff (admins / member managers) keep direct editing. Approved members can
        // no longer change their own profile directly — every change is submitted as
        // a request that an admin must review and approve before it is applied.
        if (current_user_can('manage_options') || current_user_can('sp_manage_members')) {
            $registration = SP_Registration::get_instance();
            $result = $registration->update_user_profile($user_id, $_POST, false);

            if (is_wp_error($result)) {
                wp_send_json_error(array('message' => $result->get_error_message()));
            }

            wp_send_json_success($result);
        }

        $profile_edits = SP_Profile_Edits::get_instance();
        $result = $profile_edits->submit($user_id, $_POST);

        if (empty($result['success'])) {
            wp_send_json_error(array('message' => $result['message'] ?? __('حدث خطأ', 'saint-porphyrius')));
        }

        wp_send_json_success($result);
    }
    
    /**
     * Admin update member AJAX handler
     */
    public function ajax_admin_update_member() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_update_member')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $member_id = intval($_POST['member_id']);
        
        if (!$member_id) {
            wp_send_json_error(array('message' => __('معرف العضو غير صحيح', 'saint-porphyrius')));
        }
        
        $registration = SP_Registration::get_instance();
        $result = $registration->update_user_profile($member_id, $_POST, true);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Approve user AJAX handler (Admin only)
     */
    public function ajax_approve_user() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_approve_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $pending_id = intval($_POST['pending_id']);
        
        $registration = SP_Registration::get_instance();
        $result = $registration->approve_user($pending_id, get_current_user_id());
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Reject user AJAX handler (Admin only)
     */
    public function ajax_reject_user() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_approve_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $pending_id = intval($_POST['pending_id']);
        $reason = sanitize_textarea_field($_POST['reason'] ?? '');
        
        $registration = SP_Registration::get_instance();
        $result = $registration->reject_user($pending_id, get_current_user_id(), $reason);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Get pending users AJAX handler (Admin only)
     */
    public function ajax_get_pending_users() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_approve_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $registration = SP_Registration::get_instance();
        $users = $registration->get_pending_users();
        
        wp_send_json_success(array('users' => $users));
    }
    
    /**
     * Get points history AJAX handler (Admin only)
     */
    public function ajax_get_points_history() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied', 'saint-porphyrius')));
        }
        
        $user_id = absint($_POST['user_id']);
        if (!$user_id) {
            wp_send_json_error(array('message' => __('Invalid user', 'saint-porphyrius')));
        }
        
        $user = get_user_by('id', $user_id);
        if (!$user) {
            wp_send_json_error(array('message' => __('User not found', 'saint-porphyrius')));
        }
        
        $points_handler = SP_Points::get_instance();
        $history = $points_handler->get_history($user_id, array('limit' => 100));
        
        // Format for display
        $formatted_history = array();
        $reason_types = SP_Points::get_reason_types();
        foreach ($history as $entry) {
            // Handle null/empty type - infer from points value
            $entry_type = $entry->type;
            if (empty($entry_type)) {
                // Infer type from points: positive = reward, negative = penalty
                $entry_type = $entry->points >= 0 ? 'reward' : 'penalty';
            }
            
            $type_info = isset($reason_types[$entry_type]) ? $reason_types[$entry_type] : null;
            $formatted_history[] = array(
                'id' => $entry->id,
                'points' => $entry->points,
                'type' => $entry_type,
                'type_label' => $type_info ? $type_info['label_en'] : ucfirst($entry_type ?: 'Unknown'),
                'type_label_ar' => $type_info ? $type_info['label_ar'] : ($entry_type ?: 'غير معروف'),
                'type_color' => $type_info && isset($type_info['color']) ? $type_info['color'] : '#6B7280',
                'reason' => $entry->reason,
                'balance_after' => $entry->balance_after,
                'created_at' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($entry->created_at)),
            );
        }
        
        wp_send_json_success(array(
            'user_name' => get_user_meta($user_id, 'sp_name_ar', true) ?: $user->display_name,
            'current_balance' => $points_handler->get_balance($user_id),
            'history' => $formatted_history,
        ));
    }
    
    /**
     * Submit excuse AJAX handler
     */
    public function ajax_submit_excuse() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['sp_excuse_nonce'], 'sp_submit_excuse')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Must be logged in
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $event_id = absint($_POST['event_id'] ?? 0);
        $excuse_text = sanitize_textarea_field($_POST['excuse_text'] ?? '');
        
        if (!$event_id) {
            wp_send_json_error(array('message' => __('فعالية غير صالحة', 'saint-porphyrius')));
        }
        
        if (empty($excuse_text)) {
            wp_send_json_error(array('message' => __('يرجى كتابة سبب الاعتذار', 'saint-porphyrius')));
        }
        
        $excuses_handler = SP_Excuses::get_instance();
        $result = $excuses_handler->submit($event_id, get_current_user_id(), $excuse_text);
        
        if ($result['success']) {
            wp_send_json_success(array('message' => $result['message']));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }

    /**
     * Generate password reset link AJAX handler
     */
    public function ajax_generate_reset_link() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_reset_password')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        // Check if user is admin
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $user_id = absint($_POST['user_id']);
        $user = get_user_by('ID', $user_id);

        if (!$user) {
            wp_send_json_error(array('message' => __('المستخدم غير موجود', 'saint-porphyrius')));
        }

        // Generate password reset key
        $reset_key = get_password_reset_key($user);
        if (is_wp_error($reset_key)) {
            wp_send_json_error(array('message' => __('حدث خطأ في إنشاء رابط إعادة التعيين', 'saint-porphyrius')));
        }

        // Build reset URL
        $reset_url = network_site_url("wp-login.php?action=rp&key=$reset_key&login=" . rawurlencode($user->user_login), 'login');

        wp_send_json_success(array(
            'reset_url' => $reset_url,
            'user_login' => $user->user_login,
            'user_email' => $user->user_email,
        ));
    }

    /**
     * Generate QR token for attendance AJAX handler
     */
    public function ajax_generate_qr_token() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        // Must be logged in
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $event_id = absint($_POST['event_id'] ?? 0);
        $user_id = get_current_user_id();

        if (!$event_id) {
            wp_send_json_error(array('message' => __('فعالية غير صالحة', 'saint-porphyrius')));
        }

        $qr_handler = SP_QR_Attendance::get_instance();
        $result = $qr_handler->generate_token($event_id, $user_id);

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Validate QR code and mark attendance AJAX handler (Admin only)
     */
    public function ajax_validate_qr_attendance() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        // Check permissions
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }

        $qr_content = isset($_POST['qr_content']) ? stripslashes($_POST['qr_content']) : '';
        $status = sanitize_text_field($_POST['status'] ?? 'attended');

        if (empty($qr_content)) {
            wp_send_json_error(array('message' => __('لم يتم قراءة رمز QR', 'saint-porphyrius')));
        }

        $qr_handler = SP_QR_Attendance::get_instance();
        $result = $qr_handler->validate_and_mark($qr_content, $status, get_current_user_id());

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Get QR token status AJAX handler
     */
    public function ajax_get_qr_status() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        // Must be logged in
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $event_id = absint($_POST['event_id'] ?? 0);
        $user_id = get_current_user_id();

        if (!$event_id) {
            wp_send_json_error(array('message' => __('فعالية غير صالحة', 'saint-porphyrius')));
        }

        // Check if user already has attendance marked
        $attendance = SP_Attendance::get_instance();
        $existing = $attendance->get($event_id, $user_id);
        if ($existing && in_array($existing->status, array('attended', 'late'))) {
            wp_send_json_success(array(
                'status' => 'already_attended',
                'attendance_status' => $existing->status,
                'message' => __('ابن/بنت برفوريوس! حضورك مسجل بالفعل! ✅', 'saint-porphyrius')
            ));
        }

        // Check for active token
        $qr_handler = SP_QR_Attendance::get_instance();
        $active_token = $qr_handler->get_active_token($event_id, $user_id);

        if ($active_token) {
            $expires_in = strtotime($active_token->expires_at) - time();
            wp_send_json_success(array(
                'status' => 'active',
                'expires_in' => max(0, $expires_in),
                'expires_at' => $active_token->expires_at
            ));
        } else {
            wp_send_json_success(array(
                'status' => 'none',
                'message' => __('لا يوجد رمز نشط', 'saint-porphyrius')
            ));
        }
    }

    /**
     * Register expected attendance AJAX handler
     */
    public function ajax_register_expected_attendance() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        // Must be logged in
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $event_id = absint($_POST['event_id'] ?? 0);
        $user_id = get_current_user_id();

        if (!$event_id) {
            wp_send_json_error(array('message' => __('فعالية غير صالحة', 'saint-porphyrius')));
        }

        $expected_attendance = SP_Expected_Attendance::get_instance();
        $result = $expected_attendance->register($event_id, $user_id);

        if ($result['success']) {
            // Get updated list
            $registrations = $expected_attendance->get_event_registrations($event_id);
            $result['registrations'] = $registrations;
            $result['count'] = count($registrations);
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Unregister expected attendance AJAX handler
     */
    public function ajax_unregister_expected_attendance() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        // Must be logged in
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $event_id = absint($_POST['event_id'] ?? 0);
        $user_id = get_current_user_id();

        if (!$event_id) {
            wp_send_json_error(array('message' => __('فعالية غير صالحة', 'saint-porphyrius')));
        }

        $expected_attendance = SP_Expected_Attendance::get_instance();
        $result = $expected_attendance->unregister($event_id, $user_id);

        if ($result['success']) {
            // Get updated list
            $registrations = $expected_attendance->get_event_registrations($event_id);
            $result['registrations'] = $registrations;
            $result['count'] = count($registrations);
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Get expected attendance list AJAX handler
     */
    public function ajax_get_expected_attendance() {
        $event_id = absint($_POST['event_id'] ?? $_GET['event_id'] ?? 0);

        if (!$event_id) {
            wp_send_json_error(array('message' => __('فعالية غير صالحة', 'saint-porphyrius')));
        }

        $expected_attendance = SP_Expected_Attendance::get_instance();
        $registrations = $expected_attendance->get_event_registrations($event_id);
        
        $user_id = get_current_user_id();
        $is_registered = $user_id ? $expected_attendance->is_registered($event_id, $user_id) : false;
        $user_order = $user_id ? $expected_attendance->get_user_order($event_id, $user_id) : null;

        wp_send_json_success(array(
            'registrations' => $registrations,
            'count' => count($registrations),
            'is_registered' => $is_registered,
            'user_order' => $user_order
        ));
    }
    
    /**
     * Submit quiz AJAX handler
     */
    public function ajax_submit_quiz() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['sp_quiz_nonce'], 'sp_quiz_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $gamification = SP_Gamification::get_instance();
        
        // Check if already completed
        if ($gamification->has_completed_story_quiz($user_id)) {
            wp_send_json_error(array('message' => __('لقد أكملت هذا الاختبار من قبل', 'saint-porphyrius')));
        }
        
        // Get question IDs
        $question_ids = explode(',', sanitize_text_field($_POST['question_ids'] ?? ''));
        
        // Collect answers
        $answers = array();
        foreach ($question_ids as $qid) {
            $answer_key = 'answer_' . $qid;
            if (isset($_POST[$answer_key])) {
                $answers[$qid] = absint($_POST[$answer_key]);
            }
        }
        
        // Validate answers
        $result = $gamification->validate_quiz_answers($user_id, $answers);
        
        if ($result['passed']) {
            // Award points
            $award_result = $gamification->award_story_quiz($user_id);
            $settings = $gamification->get_settings();
            
            wp_send_json_success(array(
                'passed' => true,
                'correct' => $result['correct'],
                'total' => $result['total'],
                'percentage' => $result['percentage'],
                'points_awarded' => $settings['story_quiz_points'],
                'message' => sprintf(
                    __('ابن/بنت برفوريوس! أحسنت! 🏆 %d من %d صح — حصلت على %d نقطة! أسرة برفوريوس فخورة بيك ⛪', 'saint-porphyrius'),
                    $result['correct'],
                    $result['total'],
                    $settings['story_quiz_points']
                ),
            ));
        } else {
            wp_send_json_success(array(
                'passed' => false,
                'correct' => $result['correct'],
                'total' => $result['total'],
                'percentage' => $result['percentage'],
                'message' => sprintf(
                    __('ابن/بنت برفوريوس! %d من %d صح — محتاج 3 على الأقل. متيأسش وحاول تاني! 💪', 'saint-porphyrius'),
                    $result['correct'],
                    $result['total']
                ),
            ));
        }
    }
    
    /**
     * Submit service instructions quiz AJAX handler
     */
    public function ajax_submit_service_quiz() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['sp_service_quiz_nonce'], 'sp_service_quiz_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $gamification = SP_Gamification::get_instance();
        
        // Check if max attempts reached
        if ($gamification->has_completed_service_instructions($user_id)) {
            wp_send_json_error(array('message' => __('لقد أكملت هذا الاختبار الحد الأقصى من المرات', 'saint-porphyrius')));
        }
        
        // Get question IDs
        $question_ids = explode(',', sanitize_text_field($_POST['question_ids'] ?? ''));
        
        // Collect answers
        $answers = array();
        foreach ($question_ids as $qid) {
            $answer_key = 'answer_' . $qid;
            if (isset($_POST[$answer_key])) {
                $answers[$qid] = absint($_POST[$answer_key]);
            }
        }
        
        // Validate answers
        $result = $gamification->validate_service_instructions_answers($user_id, $answers);
        
        if ($result['passed']) {
            // Award points
            $award_result = $gamification->award_service_instructions($user_id);
            $settings = $gamification->get_settings();
            
            wp_send_json_success(array(
                'passed' => true,
                'correct' => $result['correct'],
                'total' => $result['total'],
                'percentage' => $result['percentage'],
                'points_awarded' => $settings['service_instructions_points'],
                'message' => sprintf(
                    __('ابن/بنت برفوريوس! أحسنت! 🏆 %d من %d صح — حصلت على %d نقطة! أسرة برفوريوس فخورة بيك ⛪', 'saint-porphyrius'),
                    $result['correct'],
                    $result['total'],
                    $settings['service_instructions_points']
                ),
            ));
        } else {
            wp_send_json_success(array(
                'passed' => false,
                'correct' => $result['correct'],
                'total' => $result['total'],
                'percentage' => $result['percentage'],
                'message' => sprintf(
                    __('ابن/بنت برفوريوس! %d من %d صح — محتاج 3 على الأقل. متيأسش وحاول تاني! 💪', 'saint-porphyrius'),
                    $result['correct'],
                    $result['total']
                ),
            ));
        }
    }
    
    /**
     * Mark / unmark a member as points-free (Admin only).
     *
     * Deliberately its own action and not a field of the member edit form: that
     * form's save routine also serves members editing their own profile, and this
     * flag must never be reachable from there.
     */
    public function ajax_toggle_points_exempt() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }

        $member_id = isset($_POST['member_id']) ? absint($_POST['member_id']) : 0;
        $member = $member_id ? get_userdata($member_id) : false;

        if (!$member) {
            wp_send_json_error(array('message' => __('معرف العضو غير صحيح', 'saint-porphyrius')));
        }

        $exempt = !empty($_POST['exempt']);
        SP_Points::set_exempt($member_id, $exempt);

        $total = count(get_users(array(
            'role__in' => array('sp_member', 'sp_church_admin'),
            'meta_key' => SP_Points::EXEMPT_META,
            'meta_value' => '1',
            'fields' => 'ID',
        )));

        wp_send_json_success(array(
            'exempt' => SP_Points::is_exempt($member_id),
            'total' => $total,
            'message' => $exempt
                ? __('العضو الآن يحجز ويعتذر بدون نقاط', 'saint-porphyrius')
                : __('تم إرجاع العضو لنظام النقاط العادي', 'saint-porphyrius'),
        ));
    }

    /**
     * Block member AJAX handler (Admin only)
     */
    public function ajax_block_member() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $member_id = intval($_POST['member_id']);
        
        if (!$member_id) {
            wp_send_json_error(array('message' => __('معرف العضو غير صحيح', 'saint-porphyrius')));
        }
        
        // Use forbidden system to block the user
        $forbidden = SP_Forbidden::get_instance();
        
        global $wpdb;
        $status_table = $wpdb->prefix . 'sp_forbidden_status';
        
        // Set red card status
        $wpdb->replace(
            $status_table,
            array(
                'user_id' => $member_id,
                'forbidden_remaining' => 99,
                'consecutive_absences' => 99,
                'card_status' => 'red',
                'blocked_at' => current_time('mysql'),
                'unblocked_at' => null,
            ),
            array('%d', '%d', '%d', '%s', '%s', '%s')
        );

        // This writes sp_forbidden_status directly instead of going through
        // SP_Forbidden, so its per-request cache has to be told by hand.
        SP_Forbidden::flush_status_cache($member_id);

        wp_send_json_success(array(
            'message' => __('تم حظر العضو بنجاح', 'saint-porphyrius')
        ));
    }
    
    /**
     * Delete member AJAX handler (Admin only)
     */
    public function ajax_delete_member() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $member_id = intval($_POST['member_id']);
        
        if (!$member_id) {
            wp_send_json_error(array('message' => __('معرف العضو غير صحيح', 'saint-porphyrius')));
        }
        
        // Don't allow deleting yourself
        if ($member_id === get_current_user_id()) {
            wp_send_json_error(array('message' => __('لا يمكن حذف حسابك الخاص', 'saint-porphyrius')));
        }
        
        // Delete user and all their data
        require_once(ABSPATH . 'wp-admin/includes/user.php');
        
        $deleted = wp_delete_user($member_id);
        
        if (!$deleted) {
            wp_send_json_error(array('message' => __('فشل حذف العضو', 'saint-porphyrius')));
        }
        
        wp_send_json_success(array(
            'message' => __('تم حذف العضو بنجاح', 'saint-porphyrius')
        ));
    }
    
    /**
     * Manage forbidden status AJAX handler
     */
    public function ajax_manage_forbidden_status() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'], 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        // Check permissions
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $member_id = intval($_POST['member_id']);
        $forbidden_action = sanitize_text_field($_POST['forbidden_action']);
        
        if (!$member_id) {
            wp_send_json_error(array('message' => __('معرف العضو غير صحيح', 'saint-porphyrius')));
        }
        
        $forbidden_handler = SP_Forbidden::get_instance();
        $admin_id = get_current_user_id();
        
        try {
            if ($forbidden_action === 'unblock') {
                $forbidden_handler->unblock_user($member_id, $admin_id);
                $message = __('تم إزالة الحظر بنجاح', 'saint-porphyrius');
            } elseif ($forbidden_action === 'reset') {
                $forbidden_handler->reset_user_status($member_id, $admin_id);
                $message = __('تم إزالة الإنذار بنجاح', 'saint-porphyrius');
            } elseif ($forbidden_action === 'remove_forbidden') {
                $forbidden_handler->remove_forbidden_penalty($member_id, $admin_id);
                $message = __('تم إزالة عقوبة الحرمان بنجاح', 'saint-porphyrius');
            } else {
                wp_send_json_error(array('message' => __('إجراء غير معروف', 'saint-porphyrius')));
            }
            
            wp_send_json_success(array('message' => $message));
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        }
    }
    
    // ==========================================
    // BUS BOOKING AJAX HANDLERS
    // ==========================================
    
    /**
     * Get bus seat map AJAX handler
     */
    public function ajax_get_bus_seat_map() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $event_bus_id = absint($_POST['event_bus_id']);
        if (!$event_bus_id) {
            wp_send_json_error(array('message' => __('معرف الباص غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $seat_map = $bus_handler->get_seat_map($event_bus_id);
        
        if (!$seat_map) {
            wp_send_json_error(array('message' => __('الباص غير موجود', 'saint-porphyrius')));
        }
        
        // Add current user booking info
        $user_id = get_current_user_id();
        $seat_map['current_user_id'] = $user_id;
        
        // Get event_id from bus
        $bus = $bus_handler->get_event_bus($event_bus_id);
        if ($bus) {
            $seat_map['event_id'] = $bus->event_id;
            $user_booking = $bus_handler->get_user_event_booking($bus->event_id, $user_id);
            $seat_map['user_booking'] = $user_booking;
        }
        
        wp_send_json_success($seat_map);
    }
    
    /**
     * Book bus seat AJAX handler
     */
    public function ajax_book_bus_seat() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $event_bus_id = absint($_POST['event_bus_id']);
        $seat_row = absint($_POST['seat_row']);
        $seat_number = absint($_POST['seat_number']);
        
        if (!$event_bus_id || !$seat_row || !$seat_number) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->book_seat($event_bus_id, $user_id, $seat_row, $seat_number);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Cancel bus booking AJAX handler
     */
    public function ajax_cancel_bus_booking() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $booking_id = absint($_POST['booking_id']);
        if (!$booking_id) {
            wp_send_json_error(array('message' => __('معرف الحجز غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->cancel_booking($booking_id, $user_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Join bus waiting list AJAX handler
     */
    public function ajax_join_bus_waiting_list() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $event_id = absint($_POST['event_id']);
        if (!$event_id) {
            wp_send_json_error(array('message' => __('معرف الفعالية غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->join_waiting_list($event_id, $user_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Leave bus waiting list AJAX handler
     */
    public function ajax_leave_bus_waiting_list() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }
        
        $event_id = absint($_POST['event_id']);
        if (!$event_id) {
            wp_send_json_error(array('message' => __('معرف الفعالية غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->leave_waiting_list($event_id, $user_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Admin: move a waiting list entry to a new position
     */
    public function ajax_admin_move_waiting_entry() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $entry_id = absint($_POST['entry_id'] ?? 0);
        $new_position = absint($_POST['new_position'] ?? 0);
        if (!$entry_id || $new_position < 1) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        $result = SP_Bus::get_instance()->admin_move_waiting_entry($entry_id, $new_position);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }
    
    /**
     * Admin: remove a waiting list entry
     */
    public function ajax_admin_remove_waiting_entry() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $entry_id = absint($_POST['entry_id'] ?? 0);
        if (!$entry_id) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        $result = SP_Bus::get_instance()->admin_remove_waiting_entry($entry_id);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }
    
    /**
     * Admin: manually run waiting-list processor for a specific event.
     */
    public function ajax_admin_process_waiting_list() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $event_id = absint($_POST['event_id'] ?? 0);
        if (!$event_id) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        // process_waiting_list() now creates pending admin-approval offers for all free
        // seats in one pass (no longer books directly), so a single call is enough.
        $created = (int) $bus_handler->process_waiting_list($event_id);
        $bus_handler->resequence_waiting_list($event_id);

        wp_send_json_success(array(
            'offers_created' => $created,
            'message' => $created > 0
                ? sprintf(__('تم إنشاء %d عرض مقعد بانتظار موافقتك.', 'saint-porphyrius'), $created)
                : __('لا توجد عروض جديدة (لا مقاعد متاحة أو لا أحد مؤهّل حالياً).', 'saint-porphyrius'),
        ));
    }

    /**
     * Admin: ACCEPT a pending seat offer (books the held seat for the offered user).
     */
    public function ajax_admin_accept_offer() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $offer_id = absint($_POST['offer_id'] ?? 0);
        if (!$offer_id) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        $result = SP_Bus::get_instance()->accept_offer($offer_id);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }

    /**
     * Admin: REJECT a pending seat offer and remove the user from the waiting list.
     */
    public function ajax_admin_reject_offer() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $offer_id = absint($_POST['offer_id'] ?? 0);
        if (!$offer_id) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        $result = SP_Bus::get_instance()->reject_offer($offer_id);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }

    /**
     * Admin: SKIP a pending seat offer (keep user in queue, offer the seat to the next person).
     */
    public function ajax_admin_skip_offer() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $offer_id = absint($_POST['offer_id'] ?? 0);
        if (!$offer_id) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        $result = SP_Bus::get_instance()->skip_offer($offer_id);
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }

    /**
     * Admin: fetch the bus audit log (optionally filtered by event, user, or seat).
     */
    public function ajax_admin_get_bus_audit_log() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce') &&
            !wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مصرح', 'saint-porphyrius')));
        }
        $args = array(
            'event_id'   => absint($_POST['event_id'] ?? 0),
            'user_id'    => absint($_POST['user_id'] ?? 0),
            'seat_label' => sanitize_text_field($_POST['seat_label'] ?? ''),
            'limit'      => absint($_POST['limit'] ?? 300),
        );
        $rows = SP_Bus::get_instance()->get_audit_log($args);
        wp_send_json_success(array('log' => $rows));
    }

    public function ajax_load_past_events() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('غير مسموح', 'saint-porphyrius')));
        }
        
        $offset = absint($_POST['offset'] ?? 0);
        $limit = 5;
        
        $events_handler = SP_Events::get_instance();
        $events = $events_handler->get_all(array(
            'past_only' => true,
            'limit' => $limit,
            'offset' => $offset,
            'orderby' => 'event_date',
            'order' => 'DESC',
        ));
        
        $status_labels = array(
            'draft' => __('مسودة', 'saint-porphyrius'),
            'published' => __('منشور', 'saint-porphyrius'),
            'completed' => __('مكتمل', 'saint-porphyrius'),
            'cancelled' => __('ملغي', 'saint-porphyrius'),
        );
        
        $html = '';
        foreach ($events as $event) {
            ob_start();
            ?>
            <div class="sp-event-admin-card">
                <div class="sp-event-admin-header">
                    <div class="sp-event-admin-date">
                        <span class="day"><?php echo esc_html(date_i18n('j', strtotime($event->event_date))); ?></span>
                        <span class="month"><?php echo esc_html(date_i18n('M', strtotime($event->event_date))); ?></span>
                    </div>
                    <div class="sp-event-admin-info">
                        <div class="sp-event-admin-type" style="color: <?php echo esc_attr($event->type_color); ?>;">
                            <?php echo esc_html($event->type_icon . ' ' . $event->type_name_ar); ?>
                        </div>
                        <h4><?php echo esc_html($event->title_ar); ?></h4>
                        <div class="sp-event-admin-meta">
                            <span><?php echo esc_html($event->start_time); ?></span>
                            <?php if ($event->location_name): ?>
                            <span>• <?php echo esc_html($event->location_name); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="sp-event-admin-status">
                        <span class="sp-status-badge sp-status-<?php echo esc_attr($event->status); ?>">
                            <?php echo esc_html($status_labels[$event->status] ?? $event->status); ?>
                        </span>
                        <?php if ($event->is_mandatory): ?>
                        <span class="sp-mandatory-badge"><?php _e('إلزامي', 'saint-porphyrius'); ?></span>
                        <?php endif; ?>
                        <?php if (!empty($event->forbidden_enabled)): ?>
                        <span class="sp-forbidden-badge">⛔ <?php _e('محروم', 'saint-porphyrius'); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="sp-event-admin-actions">
                    <a href="<?php echo home_url('/app/admin/attendance?event_id=' . $event->id); ?>" class="sp-btn sp-btn-sm sp-btn-primary">
                        ✓ <?php _e('الحضور', 'saint-porphyrius'); ?>
                    </a>
                    <a href="<?php echo home_url('/app/admin/events?action=edit&event_id=' . $event->id); ?>" class="sp-btn sp-btn-sm sp-btn-outline">
                        ✏️ <?php _e('تعديل', 'saint-porphyrius'); ?>
                    </a>
                    <?php if ($event->status === 'published'): ?>
                    <form method="post" style="display:inline;" onsubmit="return confirm('<?php _e('هل تريد إكمال الفعالية ومعالجة نقاط الحضور؟', 'saint-porphyrius'); ?>');">
                        <?php wp_nonce_field('sp_event_action'); ?>
                        <input type="hidden" name="sp_event_action" value="complete">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event->id); ?>">
                        <button type="submit" class="sp-btn sp-btn-sm sp-btn-success">
                            ✅ <?php _e('إكمال', 'saint-porphyrius'); ?>
                        </button>
                    </form>
                    <?php endif; ?>
                    <form method="post" style="display:inline;" onsubmit="return confirm('<?php _e('هل أنت متأكد من حذف هذه الفعالية؟', 'saint-porphyrius'); ?>');">
                        <?php wp_nonce_field('sp_event_action'); ?>
                        <input type="hidden" name="sp_event_action" value="delete">
                        <input type="hidden" name="event_id" value="<?php echo esc_attr($event->id); ?>">
                        <button type="submit" class="sp-btn sp-btn-sm sp-btn-danger">
                            🗑️
                        </button>
                    </form>
                </div>
            </div>
            <?php
            $html .= ob_get_clean();
        }
        
        wp_send_json_success(array(
            'html' => $html,
            'has_more' => count($events) === $limit,
        ));
    }

    /**
     * Get event buses AJAX handler
     */
    public function ajax_get_event_buses() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        $event_id = absint($_POST['event_id']);
        if (!$event_id) {
            wp_send_json_error(array('message' => __('معرف الفعالية غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $buses = $bus_handler->get_event_buses($event_id, true);
        $stats = $bus_handler->get_event_bus_stats($event_id);
        
        wp_send_json_success(array(
            'buses' => $buses,
            'stats' => $stats,
        ));
    }
    
    /**
     * Add event bus AJAX handler (Admin only)
     */
    public function ajax_add_event_bus() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->add_event_bus($_POST);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Remove event bus AJAX handler (Admin only)
     */
    public function ajax_remove_event_bus() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $event_bus_id = absint($_POST['event_bus_id']);
        if (!$event_bus_id) {
            wp_send_json_error(array('message' => __('معرف الباص غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->remove_event_bus($event_bus_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Check in bus passenger AJAX handler (Admin only)
     */
    public function ajax_checkin_bus_passenger() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $booking_id = absint($_POST['booking_id']);
        if (!$booking_id) {
            wp_send_json_error(array('message' => __('معرف الحجز غير صحيح', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->checkin_booking($booking_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * Move bus seat booking AJAX handler (Admin only)
     */
    public function ajax_move_bus_seat() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        
        if (!current_user_can('sp_manage_members') && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك الصلاحية', 'saint-porphyrius')));
        }
        
        $booking_id = absint($_POST['booking_id']);
        $new_row = absint($_POST['new_row']);
        $new_seat = absint($_POST['new_seat']);
        
        if (!$booking_id || !$new_row || !$new_seat) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }
        
        $bus_handler = SP_Bus::get_instance();
        $result = $bus_handler->move_seat($booking_id, $new_row, $new_seat);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }

    // ==========================================
    // POINT SHARING AJAX HANDLERS
    // ==========================================

    /**
     * Search members for point sharing
     */
    public function ajax_search_members_for_sharing() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $search = sanitize_text_field($_POST['search'] ?? '');
        if (mb_strlen($search) < 2) {
            wp_send_json_error(array('message' => __('أدخل حرفين على الأقل للبحث', 'saint-porphyrius')));
        }

        global $wpdb;

        // Search by WP user fields
        $wp_users = get_users(array(
            'role__in' => array('sp_member', 'sp_church_admin'),
            'search' => '*' . $search . '*',
            'search_columns' => array('user_login', 'display_name'),
            'number' => 15,
            'exclude' => array($user_id),
        ));

        $found_ids = array();
        foreach ($wp_users as $u) {
            $found_ids[] = $u->ID;
        }

        // Also search by Arabic meta fields
        $meta_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT user_id FROM {$wpdb->usermeta}
             WHERE meta_key IN ('first_name', 'sp_middle_name', 'sp_name_ar')
             AND meta_value LIKE %s
             AND user_id != %d
             LIMIT 15",
            '%' . $wpdb->esc_like($search) . '%',
            $user_id
        ));

        $all_ids = array_unique(array_merge($found_ids, $meta_ids));

        $results = array();
        $points_handler = SP_Points::get_instance();

        foreach (array_slice($all_ids, 0, 10) as $mid) {
            $member = get_userdata($mid);
            if (!$member) continue;

            // Only include sp_member or sp_church_admin roles
            $roles = $member->roles;
            if (!in_array('sp_member', $roles) && !in_array('sp_church_admin', $roles)) {
                continue;
            }

            $first = $member->first_name;
            $middle = get_user_meta($mid, 'sp_middle_name', true);
            $name = trim($first . ' ' . $middle) ?: $member->display_name;

            $results[] = array(
                'id' => $mid,
                'name' => $name,
                'initial' => mb_substr($first ?: $name, 0, 1),
                'profile_image' => SP_Social_Profile::get_instance()->get_profile_image_url($mid),
                'gender' => get_user_meta($mid, 'sp_gender', true) ?: 'male',
                'points' => $points_handler->get_balance($mid),
            );
        }

        wp_send_json_success($results);
    }

    /**
     * Preview point share (rank/balance impact)
     */
    public function ajax_preview_share_points() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $recipient_id = absint($_POST['recipient_id'] ?? 0);
        $points = absint($_POST['points'] ?? 0);

        if (!$recipient_id || !$points) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }

        $sharing_handler = SP_Point_Sharing::get_instance();
        $preview = $sharing_handler->preview_share($user_id, $recipient_id, $points);

        wp_send_json_success($preview);
    }

    /**
     * Execute point share
     */
    public function ajax_share_points() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $recipient_id = absint($_POST['recipient_id'] ?? 0);
        $points = absint($_POST['points'] ?? 0);
        $message = sanitize_text_field($_POST['message'] ?? '');

        if (!$recipient_id || !$points) {
            wp_send_json_error(array('message' => __('بيانات غير صحيحة', 'saint-porphyrius')));
        }

        $sharing_handler = SP_Point_Sharing::get_instance();
        $result = $sharing_handler->share_points($user_id, $recipient_id, $points, $message);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success($result);
    }
    // =========================================================================
    // CHRISTIAN QUIZ SYSTEM HANDLERS
    // =========================================================================

    /**
     * Save quiz category (create or update)
     */
    public function ajax_quiz_save_category() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $quiz = SP_Quiz::get_instance();
        $id = absint($_POST['id'] ?? 0);

        $data = array(
            'name_ar'        => sanitize_text_field($_POST['name_ar'] ?? ''),
            'name_en'        => sanitize_text_field($_POST['name_en'] ?? ''),
            'description_ar' => sanitize_textarea_field($_POST['description_ar'] ?? ''),
            'icon'           => sanitize_text_field($_POST['icon'] ?? '📖'),
            'color'          => sanitize_hex_color($_POST['color'] ?? '#3B82F6'),
            'sort_order'     => absint($_POST['sort_order'] ?? 0),
        );

        if ($id) {
            $result = $quiz->update_category($id, $data);
        } else {
            $result = $quiz->create_category($data);
        }

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array('message' => 'تم الحفظ بنجاح', 'id' => $id ?: $result));
    }

    /**
     * Delete quiz category
     */
    public function ajax_quiz_delete_category() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $id = absint($_POST['id'] ?? 0);
        if (!$id) {
            wp_send_json_error(array('message' => 'معرف غير صالح'));
        }

        $quiz = SP_Quiz::get_instance();
        $quiz->delete_category($id);
        wp_send_json_success(array('message' => 'تم الحذف بنجاح'));
    }

    /**
     * Save quiz content (create or update)
     */
    public function ajax_quiz_save_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $quiz = SP_Quiz::get_instance();
        $id = absint($_POST['content_id'] ?? 0);

        $data = array(
            'category_id'  => absint($_POST['category_id'] ?? 0),
            'title_ar'     => sanitize_text_field($_POST['title_ar'] ?? ''),
            'title_en'     => sanitize_text_field($_POST['title_en'] ?? ''),
            'content_type' => sanitize_text_field($_POST['content_type'] ?? 'text'),
            'raw_input'    => wp_kses_post($_POST['raw_input'] ?? ''),
            'youtube_url'  => esc_url_raw($_POST['youtube_url'] ?? ''),
            'youtube_transcript' => wp_kses_post($_POST['youtube_transcript'] ?? ''),
            'max_points'   => absint($_POST['max_points'] ?? 100),
            'admin_notes'  => sanitize_textarea_field($_POST['admin_notes'] ?? ''),
        );

        if ($id) {
            $result = $quiz->update_content($id, $data);
            $content_id = $id;
        } else {
            $result = $quiz->create_content($data);
            $content_id = $result;
        }

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array('message' => 'تم الحفظ بنجاح', 'content_id' => $content_id));
    }

    /**
     * Delete quiz content
     */
    public function ajax_quiz_delete_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $id = absint($_POST['content_id'] ?? 0);
        if (!$id) {
            wp_send_json_error(array('message' => 'معرف غير صالح'));
        }

        $quiz = SP_Quiz::get_instance();
        $quiz->delete_content($id);
        wp_send_json_success(array('message' => 'تم الحذف بنجاح'));
    }

    /**
     * Trigger AI generation (format content + generate questions)
     */
    public function ajax_quiz_ai_generate() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $admin_notes = sanitize_textarea_field($_POST['admin_notes'] ?? '');
        $num_questions = absint($_POST['num_questions'] ?? 50);

        if (!$content_id) {
            wp_send_json_error(array('message' => 'معرف المحتوى غير صالح'));
        }

        $ai = SP_Quiz_AI::get_instance();
        $result = $ai->process_and_generate($content_id, $admin_notes, $num_questions);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message'         => sprintf('تم إنشاء %d سؤال بنجاح', $result['questions_saved']),
            'questions_count'  => $result['questions_saved'],
            'total_tokens'    => $result['total_tokens'],
        ));
    }

    /**
     * Regenerate questions with updated instructions
     */
    public function ajax_quiz_ai_regenerate() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $admin_instructions = sanitize_textarea_field($_POST['admin_instructions'] ?? '');
        $num_questions = absint($_POST['num_questions'] ?? 50);

        $ai = SP_Quiz_AI::get_instance();
        $result = $ai->regenerate_questions($content_id, $admin_instructions, $num_questions);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message'         => sprintf('تم إعادة إنشاء %d سؤال بنجاح', $result['questions_saved']),
            'questions_count'  => $result['questions_saved'],
            'tokens_used'     => $result['tokens_used'],
        ));
    }

    /**
     * Generate additional questions (append to existing)
     */
    public function ajax_quiz_ai_generate_more() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $num_additional = absint($_POST['num_questions'] ?? 20);
        $admin_instructions = sanitize_textarea_field($_POST['admin_instructions'] ?? '');

        if (!$content_id) {
            wp_send_json_error(array('message' => 'معرف المحتوى غير صالح'));
        }

        $ai = SP_Quiz_AI::get_instance();
        $result = $ai->generate_more_questions($content_id, $num_additional, $admin_instructions);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array(
            'message'          => sprintf('تم إضافة %d سؤال جديد (المجموع: %d)', $result['questions_saved'], $result['total_questions']),
            'questions_added'  => $result['questions_saved'],
            'total_questions'  => $result['total_questions'],
            'tokens_used'      => $result['tokens_used'],
        ));
    }

    /**
     * Approve AI-generated content and questions
     */
    public function ajax_quiz_approve() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $quiz = SP_Quiz::get_instance();
        $quiz->update_content($content_id, array('status' => 'approved'));
        wp_send_json_success(array('message' => 'تم الموافقة بنجاح'));
    }

    /**
     * Publish approved content
     */
    public function ajax_quiz_publish() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $quiz = SP_Quiz::get_instance();
        $content = $quiz->get_content($content_id);

        if (!$content || !in_array($content->status, array('approved', 'published'))) {
            wp_send_json_error(array('message' => 'يجب الموافقة على المحتوى أولاً'));
        }

        $quiz->update_content($content_id, array('status' => 'published'));
        
        // Fire notification trigger for quiz publish
        $updated_content = $quiz->get_content($content_id);
        if ($updated_content) {
            do_action('sp_quiz_published', $updated_content);
        }
        
        wp_send_json_success(array('message' => 'تم النشر بنجاح'));
    }

    /**
     * Update a single question
     */
    public function ajax_quiz_update_question() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $question_id = absint($_POST['question_id'] ?? 0);
        if (!$question_id) {
            wp_send_json_error(array('message' => 'معرف السؤال غير صالح'));
        }

        $options = json_decode(stripslashes($_POST['options'] ?? '[]'), true);

        $data = array(
            'question_text'        => sanitize_text_field($_POST['question_text'] ?? ''),
            'options'              => $options,
            'correct_answer_index' => absint($_POST['correct_answer_index'] ?? 0),
            'explanation'          => sanitize_text_field($_POST['explanation'] ?? ''),
            'difficulty'           => sanitize_text_field($_POST['difficulty'] ?? 'medium'),
            'is_active'            => !empty($_POST['is_active']) ? 1 : 0,
        );

        $quiz = SP_Quiz::get_instance();
        $quiz->update_question($question_id, $data);
        wp_send_json_success(array('message' => 'تم تحديث السؤال بنجاح'));
    }

    /**
     * Delete a question
     */
    public function ajax_quiz_delete_question() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $question_id = absint($_POST['question_id'] ?? 0);
        $quiz = SP_Quiz::get_instance();
        $quiz->delete_question($question_id);
        wp_send_json_success(array('message' => 'تم حذف السؤال'));
    }

    /**
     * Update quiz system settings
     */
    public function ajax_quiz_update_settings() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $quiz = SP_Quiz::get_instance();
        $settings = array(
            'openai_api_key'        => sanitize_text_field($_POST['openai_api_key'] ?? ''),
            'ai_model'              => sanitize_text_field($_POST['ai_model'] ?? 'gpt-4o'),
            'questions_per_quiz'    => absint($_POST['questions_per_quiz'] ?? 50),
            'questions_per_attempt' => absint($_POST['questions_per_attempt'] ?? 10),
            'min_points_percentage' => absint($_POST['min_points_percentage'] ?? 50),
            'default_max_points'    => absint($_POST['default_max_points'] ?? 100),
            'passing_percentage'    => absint($_POST['passing_percentage'] ?? 60),
            'enabled'               => !empty($_POST['enabled']) ? 1 : 0,
            // Penalty settings
            'penalty_enabled'         => !empty($_POST['penalty_enabled']) ? 1 : 0,
            'penalty_min_seconds'     => absint($_POST['penalty_min_seconds'] ?? 3),
            'penalty_fast_threshold'  => absint($_POST['penalty_fast_threshold'] ?? 60),
            'penalty_same_answer_pct' => absint($_POST['penalty_same_answer_pct'] ?? 70),
            'penalty_score_threshold' => absint($_POST['penalty_score_threshold'] ?? 40),
            'penalty_points'          => absint($_POST['penalty_points'] ?? 50),
        );

        $quiz->update_settings($settings);
        wp_send_json_success(array('message' => 'تم حفظ الإعدادات بنجاح'));
    }

    /**
     * Get YouTube video info
     */
    public function ajax_quiz_get_youtube_info() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $url = esc_url_raw($_POST['youtube_url'] ?? '');
        $ai = SP_Quiz_AI::get_instance();
        $info = $ai->get_youtube_transcript($url);

        if (is_wp_error($info)) {
            wp_send_json_error(array('message' => $info->get_error_message()));
        }

        wp_send_json_success($info);
    }

    /**
     * Submit quiz attempt (user-facing)
     */
    public function ajax_quiz_submit_attempt() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول أولاً'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $raw_answers = json_decode(stripslashes($_POST['answers'] ?? '{}'), true);
        $raw_timings = json_decode(stripslashes($_POST['timings'] ?? '{}'), true);

        if (!$content_id || empty($raw_answers)) {
            wp_send_json_error(array('message' => 'بيانات غير مكتملة'));
        }

        // Convert string keys to int
        $answers = array();
        foreach ($raw_answers as $qid => $answer) {
            $answers[absint($qid)] = intval($answer);
        }
        
        // Convert timing keys to int
        $timings = array();
        if (is_array($raw_timings)) {
            foreach ($raw_timings as $qid => $seconds) {
                $timings[absint($qid)] = floatval($seconds);
            }
        }

        $quiz = SP_Quiz::get_instance();
        $result = $quiz->submit_attempt($user_id, $content_id, $answers, $timings);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success($result);
    }

    /**
     * Get quiz content details for user
     */
    public function ajax_quiz_get_content() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول أولاً'));
        }

        $content_id = absint($_POST['content_id'] ?? 0);
        $quiz = SP_Quiz::get_instance();
        $content = $quiz->get_content($content_id);

        if (!$content || $content->status !== 'published') {
            wp_send_json_error(array('message' => 'هذا الاختبار غير متاح'));
        }

        $questions = $quiz->get_questions($content_id);
        $best_attempt = $quiz->get_best_attempt($user_id, $content_id);
        $attempt_count = $quiz->get_attempt_count($user_id, $content_id);

        // Strip correct answers for the user view
        $safe_questions = array();
        foreach ($questions as $q) {
            $options = json_decode($q->options, true);
            $safe_options = array();
            foreach ($options as $opt) {
                $safe_options[] = array('text' => $opt['text']);
            }
            $safe_questions[] = array(
                'id'       => $q->id,
                'question' => $q->question_text,
                'type'     => $q->question_type,
                'options'  => $safe_options,
            );
        }

        wp_send_json_success(array(
            'content'       => array(
                'id'        => $content->id,
                'title'     => $content->title_ar,
                'formatted' => $content->ai_formatted_content,
                'youtube'   => $content->youtube_url,
                'max_points'=> $content->max_points,
                'category'  => $content->category_name,
            ),
            'questions'     => $safe_questions,
            'best_attempt'  => $best_attempt ? array(
                'score'      => $best_attempt->score,
                'total'      => $best_attempt->total_questions,
                'percentage' => $best_attempt->percentage,
                'points'     => $best_attempt->points_awarded,
            ) : null,
            'attempt_count' => $attempt_count,
        ));
    }

    // ==========================================
    // PUSH NOTIFICATION AJAX HANDLERS
    // ==========================================

    /**
     * Store this browser's native push subscription.
     */
    public function ajax_push_subscribe() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول'));
        }

        // Not sanitize_text_field(): an endpoint is a URL with a long opaque token,
        // and the keys are base64url. Both are validated strictly by SP_WebPush.
        $subscription = array(
            'endpoint' => esc_url_raw(trim(isset($_POST['endpoint']) && is_string($_POST['endpoint']) ? wp_unslash($_POST['endpoint']) : ''), array('https')),
            'p256dh'   => preg_replace('/[^A-Za-z0-9_\-+\/=]/', '', isset($_POST['p256dh']) && is_string($_POST['p256dh']) ? wp_unslash($_POST['p256dh']) : ''),
            'auth'     => preg_replace('/[^A-Za-z0-9_\-+\/=]/', '', isset($_POST['auth']) && is_string($_POST['auth']) ? wp_unslash($_POST['auth']) : ''),
        );
        $device_type = sanitize_key($_POST['device_type'] ?? 'web');
        $browser = sanitize_text_field(wp_unslash($_POST['browser'] ?? ''));

        if (empty($subscription['endpoint']) || empty($subscription['p256dh']) || empty($subscription['auth'])) {
            wp_send_json_error(array('message' => 'بيانات الاشتراك ناقصة'));
        }

        // A subscribe is cheap for the browser and costs us a real push: slow down a loop.
        $throttle_key = 'sp_push_sub_' . $user_id;
        $recent = (int) get_transient($throttle_key);
        if ($recent >= 20) {
            wp_send_json_error(array('message' => 'محاولات كثيرة. حاول بعد قليل.'));
        }
        set_transient($throttle_key, $recent + 1, 10 * MINUTE_IN_SECONDS);

        $notifications = SP_Notifications::get_instance();
        $result = $notifications->register_subscriber($user_id, $subscription, $device_type, $browser);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message(), 'code' => $result->get_error_code()));
        }

        wp_send_json_success($result);
    }

    /**
     * Turn off this browser's subscription. Only the member's own.
     */
    public function ajax_push_unsubscribe() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول'));
        }

        $endpoint = esc_url_raw(trim(isset($_POST['endpoint']) && is_string($_POST['endpoint']) ? wp_unslash($_POST['endpoint']) : ''), array('https'));
        if (empty($endpoint)) {
            wp_send_json_error(array('message' => 'بيانات الاشتراك ناقصة'));
        }

        SP_Notifications::get_instance()->unsubscribe($endpoint, $user_id);

        wp_send_json_success(array('message' => 'تم إلغاء الاشتراك'));
    }

    /**
     * Send a test push to the current member's own devices.
     */
    public function ajax_push_test_self() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }

        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول'));
        }

        $throttle_key = 'sp_push_test_' . $user_id;
        if (get_transient($throttle_key)) {
            wp_send_json_error(array('message' => 'انتظر لحظات قبل إعادة المحاولة'));
        }
        set_transient($throttle_key, 1, 15);

        $result = SP_Notifications::get_instance()->send_test_to_user($user_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success(array('message' => 'تم إرسال إشعار تجريبي ✅', 'recipients' => $result['recipients']));
    }

    /**
     * Send push notification (Admin only)
     */
    public function ajax_push_send() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $title = sanitize_text_field($_POST['title'] ?? '');
        $message = sanitize_textarea_field($_POST['message'] ?? '');
        $url = esc_url_raw($_POST['url'] ?? '');

        $notifications = SP_Notifications::get_instance();
        $result = $notifications->send_admin_notification($title, $message, $url);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        $recipients = isset($result['recipients']) ? (int) $result['recipients'] : 0;
        wp_send_json_success(array(
            'message' => sprintf('تم الإرسال إلى %d مشترك', $recipients),
            'recipients' => $recipients,
        ));
    }

    /**
     * Check the native push setup (Admin only)
     */
    public function ajax_push_test() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }

        $notifications = SP_Notifications::get_instance();
        $result = $notifications->test_connection();

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }

        wp_send_json_success($result);
    }
    
    // ==========================================
    // IN-APP NOTIFICATION INBOX AJAX
    // ==========================================
    
    /**
     * Get unread notification count for current user
     */
    public function ajax_get_unread_notif_count() {
        if (!wp_verify_nonce($_POST['nonce'] ?? $_GET['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'غير مسجل الدخول'));
        }
        
        $notifications = SP_Notifications::get_instance();
        $count = $notifications->get_accurate_unread_count($user_id);
        
        wp_send_json_success(array('count' => $count));
    }
    
    /**
     * Mark a notification as read
     */
    public function ajax_mark_notification_read() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'غير مسجل الدخول'));
        }
        
        $notification_id = absint($_POST['notification_id'] ?? 0);
        if (!$notification_id) {
            wp_send_json_error(array('message' => 'معرف الإشعار مطلوب'));
        }
        
        $notifications = SP_Notifications::get_instance();
        $notifications->mark_as_read($notification_id, $user_id);
        
        $new_count = $notifications->get_accurate_unread_count($user_id);
        
        wp_send_json_success(array('count' => $new_count));
    }
    
    /**
     * Mark all notifications as read
     */
    public function ajax_mark_all_notifications_read() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'غير مسجل الدخول'));
        }
        
        $notifications = SP_Notifications::get_instance();
        $notifications->mark_all_read($user_id);
        
        wp_send_json_success(array('count' => 0));
    }

    /**
     * Upload social profile image (cover or profile)
     */
    public function ajax_social_upload_image() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول'));
        }
        
        $social = SP_Social_Profile::get_instance();
        
        if (!$social->is_enabled()) {
            wp_send_json_error(array('message' => 'الملفات الاجتماعية غير مفعلة'));
        }
        
        $settings = $social->get_settings();
        $image_type = sanitize_text_field($_POST['image_type']);
        
        if ($image_type === 'cover' && !$settings['allow_cover_upload']) {
            wp_send_json_error(array('message' => 'رفع صورة الغلاف غير متاح'));
        }
        
        if ($image_type === 'profile' && !$settings['allow_profile_upload']) {
            wp_send_json_error(array('message' => 'رفع الصورة الشخصية غير متاح'));
        }
        
        if (empty($_FILES['image'])) {
            wp_send_json_error(array('message' => 'لم يتم رفع صورة'));
        }
        
        $result = $social->handle_image_upload($user_id, $_FILES['image'], $image_type);
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }

    /**
     * Save social profile settings (admin only)
     */
    public function ajax_save_social_settings() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'غير مصرح'));
        }
        
        $social = SP_Social_Profile::get_instance();
        $social->save_settings($_POST);
        
        wp_send_json_success(array('message' => 'تم حفظ الإعدادات بنجاح'));
    }

    /**
     * Get social profile data via AJAX
     */
    public function ajax_get_social_profile() {
        if (!wp_verify_nonce($_POST['nonce'], 'sp_nonce')) {
            wp_send_json_error(array('message' => 'خطأ في التحقق'));
        }
        
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_send_json_error(array('message' => 'يجب تسجيل الدخول'));
        }
        
        $social = SP_Social_Profile::get_instance();
        
        if (!$social->is_enabled()) {
            wp_send_json_error(array('message' => 'الملفات الاجتماعية غير مفعلة'));
        }
        
        $target_id = isset($_POST['target_user_id']) ? absint($_POST['target_user_id']) : $user_id;
        $profile = $social->get_full_profile($target_id, $user_id);
        
        if (is_wp_error($profile)) {
            wp_send_json_error(array('message' => $profile->get_error_message()));
        }
        
        wp_send_json_success($profile);
    }
    // ==========================================
    // APPEALS HANDLERS
    // ==========================================

    /**
     * Submit appeal AJAX handler
     */
    public function ajax_submit_appeal() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $event_id = absint($_POST['event_id'] ?? 0);
        $reason = sanitize_textarea_field($_POST['reason'] ?? '');

        if (!$event_id) {
            wp_send_json_error(array('message' => __('يرجى اختيار فعالية', 'saint-porphyrius')));
        }

        if (empty($reason)) {
            wp_send_json_error(array('message' => __('يرجى كتابة سبب الطلب', 'saint-porphyrius')));
        }

        $appeals_handler = SP_Appeals::get_instance();
        $result = $appeals_handler->submit(get_current_user_id(), $event_id, $reason);

        if ($result['success']) {
            wp_send_json_success(array('message' => $result['message']));
        } else {
            wp_send_json_error(array('message' => $result['message']));
        }
    }

    /**
     * Get appealable events for the current user
     */
    public function ajax_get_appealable_events() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $appeals_handler = SP_Appeals::get_instance();
        $events = $appeals_handler->get_appealable_events(get_current_user_id());

        wp_send_json_success(array('events' => $events));
    }

    /**
     * Claim a birthday gift
     */
    public function ajax_claim_birthday_gift() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $gift_id = absint($_POST['gift_id'] ?? 0);
        if (!$gift_id) {
            wp_send_json_error(array('message' => __('يرجى اختيار هدية', 'saint-porphyrius')));
        }

        $gamification = SP_Gamification::get_instance();
        $result = $gamification->claim_birthday_gift(get_current_user_id(), $gift_id);

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    /**
     * Open a feast gift (Christmas / New Year). Once per member.
     */
    public function ajax_claim_seasonal_gift() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $result = SP_Seasonal::get_instance()->claim_gift(
            get_current_user_id(),
            sanitize_key($_POST['gift'] ?? '')
        );

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message(), 'code' => $result->get_error_code()));
        }

        wp_send_json_success($result);
    }

    /**
     * Send birthday congratulation points to another member
     */
    public function ajax_send_birthday_congrats() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $recipient_id = absint($_POST['recipient_id'] ?? 0);
        $points = absint($_POST['points'] ?? 0);
        $message = sanitize_text_field($_POST['message'] ?? '');

        if (!$recipient_id) {
            wp_send_json_error(array('message' => __('يرجى تحديد العضو', 'saint-porphyrius')));
        }

        if (!$points || $points < 1) {
            wp_send_json_error(array('message' => __('يرجى تحديد عدد النقاط', 'saint-porphyrius')));
        }

        $gamification = SP_Gamification::get_instance();
        $result = $gamification->send_birthday_congratulation(get_current_user_id(), $recipient_id, $points, $message);

        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result);
        }
    }

    // =========================================================================
    // LESSON PREPARATION SYSTEM AJAX HANDLERS (v6.3.0)
    // =========================================================================

    /**
     * Create a lesson (Admin)
     */
    public function ajax_lesson_create() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->create_lesson($_POST);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success(array('lesson' => $result));
    }

    /**
     * Update a lesson (Admin)
     */
    public function ajax_lesson_update() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس غير صحيح', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->update_lesson($lesson_id, $_POST);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success(array('lesson' => $result));
    }

    /**
     * Delete a lesson (Admin)
     */
    public function ajax_lesson_delete() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->delete_lesson($lesson_id);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success(array('message' => __('تم حذف الدرس بنجاح', 'saint-porphyrius')));
    }

    /**
     * Get a single lesson
     */
    public function ajax_lesson_get() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? $_GET['lesson_id'] ?? 0);
        $handler = SP_Lesson_Prep::get_instance();
        $lesson = $handler->get_lesson($lesson_id);

        if (!$lesson) {
            wp_send_json_error(array('message' => __('الدرس غير موجود', 'saint-porphyrius')));
        }

        // Check user access
        if (!current_user_can('manage_options')) {
            $user_id = get_current_user_id();
            if (!$handler->user_has_access($user_id, $lesson_id)) {
                wp_send_json_error(array('message' => __('ليس لديك صلاحية الوصول لهذا الدرس', 'saint-porphyrius')));
            }
        }

        $questions = $handler->get_questions($lesson_id, true);
        $lesson->questions = $questions;

        wp_send_json_success(array('lesson' => $lesson));
    }

    /**
     * List lessons
     */
    public function ajax_lessons_list() {
        $nonce = $_POST['nonce'] ?? $_GET['nonce'] ?? '';
        if (!wp_verify_nonce($nonce, 'sp_nonce') && !wp_verify_nonce($nonce, 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();

        $args = array(
            'status'   => sanitize_text_field($_POST['status'] ?? $_GET['status'] ?? ''),
            'event_id' => absint($_POST['event_id'] ?? $_GET['event_id'] ?? 0),
            'limit'    => absint($_POST['limit'] ?? $_GET['limit'] ?? 50),
            'offset'   => absint($_POST['offset'] ?? $_GET['offset'] ?? 0),
        );

        // For non-admin, filter by user access
        if (!current_user_can('manage_options') && is_user_logged_in()) {
            $args['user_id'] = get_current_user_id();
            $args['status'] = 'published';
        }

        $lessons = $handler->get_lessons($args);

        wp_send_json_success(array('lessons' => $lessons));
    }

    /**
     * Upload PDF for a lesson (Admin)
     */
    public function ajax_lesson_pdf_upload() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $grade_key = sanitize_text_field($_POST['grade_key'] ?? 'all');

        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس مطلوب', 'saint-porphyrius')));
        }

        if (empty($_FILES['pdf_file'])) {
            wp_send_json_error(array('message' => __('لم يتم استلام ملف PDF', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->handle_pdf_upload($lesson_id, $_FILES['pdf_file'], $grade_key);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }

    /**
     * Generate quiz questions via AI (Admin)
     */
    public function ajax_lesson_quiz_generate() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $num_questions = absint($_POST['num_questions'] ?? 10);
        $instructions = sanitize_textarea_field($_POST['instructions'] ?? '');
        // Use wp_check_invalid_utf8 to preserve all characters (< > newlines) in lesson text
        $override_text = trim(wp_check_invalid_utf8(wp_unslash($_POST['text_source'] ?? '')));

        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس مطلوب', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->generate_quiz_questions($lesson_id, $num_questions, $instructions, $override_text);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }

    /**
     * Save lesson source text manually (Admin) — fallback when PDF extraction fails
     */
    public function ajax_lesson_text_save() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        // Use wp_check_invalid_utf8 to preserve all characters (< > newlines) in lesson text
        $text = trim(wp_check_invalid_utf8(wp_unslash($_POST['text'] ?? '')));

        if (!$lesson_id || empty($text)) {
            wp_send_json_error(array('message' => __('معرف الدرس والنص مطلوبان', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->save_lesson_text($lesson_id, $text);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success(array(
            'message'      => __('تم حفظ النص بنجاح', 'saint-porphyrius'),
            'text_length'  => mb_strlen($text),
        ));
    }

    /**
     * Save quiz questions (Admin)
     */
    public function ajax_lesson_quiz_save() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $questions_json = stripslashes($_POST['questions'] ?? '[]');
        $questions = json_decode($questions_json, true);

        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس مطلوب', 'saint-porphyrius')));
        }

        if (!is_array($questions)) {
            wp_send_json_error(array('message' => __('بيانات الأسئلة غير صالحة', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $count = $handler->save_questions($lesson_id, $questions);

        // Update quiz config on the lesson
        $quiz_config_updates = array();
        if (isset($_POST['num_questions'])) $quiz_config_updates['num_questions'] = absint($_POST['num_questions']);
        if (isset($_POST['points'])) $quiz_config_updates['points'] = absint($_POST['points']);
        if (isset($_POST['allow_retake'])) $quiz_config_updates['allow_retake'] = (bool) $_POST['allow_retake'];
        if (isset($_POST['passing_percent'])) $quiz_config_updates['passing_percent'] = absint($_POST['passing_percent']);

        if (!empty($quiz_config_updates)) {
            $lesson = $handler->get_lesson($lesson_id);
            $existing_quiz_config = $lesson->quiz_config ?: array();
            $new_quiz_config = array_merge($existing_quiz_config, $quiz_config_updates);
            $handler->update_lesson($lesson_id, array('quiz_config' => $new_quiz_config));
        }

        wp_send_json_success(array(
            'message' => sprintf(__('تم حفظ %d سؤال بنجاح', 'saint-porphyrius'), $count),
            'count'   => $count,
        ));
    }

    /**
     * Get quiz questions for a lesson
     */
    public function ajax_lesson_quiz_get() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? $_GET['lesson_id'] ?? 0);
        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس مطلوب', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();

        // For quiz-taking: return random subset
        $for_taking = !empty($_POST['for_taking']);
        if ($for_taking) {
            $questions = $handler->get_random_questions($lesson_id);
            // Never expose the answer key to the client while taking the quiz.
            // Scoring happens server-side in submit_quiz_attempt().
            foreach ($questions as $q) {
                unset($q->correct_answer_index, $q->explanation);
                if (is_array($q->options)) {
                    $clean = array();
                    foreach ($q->options as $opt) {
                        if (is_array($opt)) {
                            unset($opt['is_correct']);
                        }
                        $clean[] = $opt;
                    }
                    $q->options = $clean;
                }
            }
        } else {
            $questions = $handler->get_questions($lesson_id, true);
        }

        $lesson = $handler->get_lesson($lesson_id);
        $quiz_config = $lesson->quiz_config ?: array();

        wp_send_json_success(array(
            'questions'   => $questions,
            'quiz_config' => $quiz_config,
        ));
    }

    /**
     * Set lesson access (Admin)
     */
    public function ajax_lesson_access_set() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $access_json = stripslashes($_POST['access_data'] ?? '[]');
        $access_data = json_decode($access_json, true);

        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس مطلوب', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $count = $handler->set_lesson_access($lesson_id, $access_data);

        wp_send_json_success(array(
            'message' => sprintf(__('تم تعيين الصلاحية لـ %d عضو', 'saint-porphyrius'), $count),
            'count'   => $count,
        ));
    }

    /**
     * Get lesson access list (Admin)
     */
    public function ajax_lesson_access_get() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $handler = SP_Lesson_Prep::get_instance();
        $access = $handler->get_lesson_access($lesson_id);

        wp_send_json_success(array('access' => $access));
    }

    /**
     * Get users grouped by grade (Admin)
     */
    public function ajax_lesson_users_by_grade() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $users = $handler->get_users_by_grade();

        wp_send_json_success(array('users_by_grade' => $users));
    }

    /**
     * Approve a preparation (Admin review)
     */
    public function ajax_lesson_review_approve() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $prep_id = absint($_POST['prep_id'] ?? 0);
        if (!$prep_id) {
            wp_send_json_error(array('message' => __('معرف التحضير مطلوب', 'saint-porphyrius')));
        }

        // Collect section point adjustments
        $section_adjustments = array();
        $section_keys = array(
            'section_lesson_name_points', 'section_objective_points', 'section_verse_ayah_points',
            'section_training_exercises_points', 'section_explanation_means_points',
            'section_lesson_introduction_points', 'section_lesson_writing_points'
        );
        foreach ($section_keys as $key) {
            if (isset($_POST[$key])) {
                $section_adjustments[$key] = absint($_POST[$key]);
            }
        }

        if (isset($_POST['admin_notes'])) {
            $section_adjustments['admin_notes'] = sanitize_textarea_field($_POST['admin_notes']);
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->review_preparation($prep_id, 'approve', $section_adjustments);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success(array('preparation' => $result, 'message' => __('تم اعتماد التحضير بنجاح', 'saint-porphyrius')));
    }

    /**
     * Request revision for a preparation (Admin review)
     */
    public function ajax_lesson_review_revision() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $prep_id = absint($_POST['prep_id'] ?? 0);
        $admin_notes = sanitize_textarea_field($_POST['admin_notes'] ?? '');

        if (!$prep_id) {
            wp_send_json_error(array('message' => __('معرف التحضير مطلوب', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->review_preparation($prep_id, 'needs_revision', array('admin_notes' => $admin_notes));

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success(array('preparation' => $result, 'message' => __('تم طلب التعديل', 'saint-porphyrius')));
    }

    /**
     * List preparations for review (Admin)
     */
    public function ajax_lesson_review_list() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $preparations = $handler->get_preparations(array(
            'status'  => sanitize_text_field($_POST['status'] ?? 'submitted'),
            'limit'   => absint($_POST['limit'] ?? 50),
            'offset'  => absint($_POST['offset'] ?? 0),
        ));

        wp_send_json_success(array('preparations' => $preparations));
    }

    /**
     * Update lesson prep configuration (Admin)
     */
    public function ajax_lesson_config_update() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_admin_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();

        $config_keys = array('section_points', 'ai_detection', 'quiz_defaults', 'prep_required_quiz', 'prep_max_submissions', 'prep_enabled');

        foreach ($config_keys as $key) {
            if (isset($_POST[$key])) {
                $value = $_POST[$key];
                // Decode JSON strings
                if (is_string($value) && in_array($key, array('section_points', 'ai_detection', 'quiz_defaults'))) {
                    $decoded = json_decode(stripslashes($value), true);
                    if (json_last_error() === JSON_ERROR_NONE) {
                        $value = $decoded;
                    }
                }
                $handler->update_config($key, $value);
            }
        }

        wp_send_json_success(array(
            'message' => __('تم حفظ الإعدادات بنجاح', 'saint-porphyrius'),
            'config'  => $handler->get_config(),
        ));
    }

    /**
     * Submit a lesson quiz (User)
     */
    public function ajax_lesson_quiz_submit() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        $user_id = get_current_user_id();

        if (!$lesson_id) {
            wp_send_json_error(array('message' => __('معرف الدرس مطلوب', 'saint-porphyrius')));
        }

        // Parse answers from POST
        $answers = array();
        foreach ($_POST as $key => $value) {
            if (strpos($key, 'answer_') === 0) {
                $qid = absint(str_replace('answer_', '', $key));
                $answers[$qid] = absint($value);
            }
        }

        if (empty($answers)) {
            wp_send_json_error(array('message' => __('لم يتم استلام إجابات', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->submit_quiz_attempt($lesson_id, $user_id, $answers);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }

    /**
     * Save/Submit lesson preparation (User)
     */
    public function ajax_lesson_prep_save() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->save_preparation($_POST);

        if (is_wp_error($result)) {
            // Carry the code as well as the message. The client can then tell
            // "you are out of attempts" apart from "the database failed" instead of
            // printing whatever string it was handed.
            wp_send_json_error(array(
                'message' => $result->get_error_message(),
                'code'    => $result->get_error_code(),
            ));
        }

        wp_send_json_success(array('preparation' => $result));
    }

    /**
     * Get a single preparation (User or Admin)
     */
    public function ajax_lesson_prep_get() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $prep_id = absint($_POST['prep_id'] ?? $_GET['prep_id'] ?? 0);
        if (!$prep_id) {
            wp_send_json_error(array('message' => __('معرف التحضير مطلوب', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $prep = $handler->get_preparation($prep_id);

        if (!$prep) {
            wp_send_json_error(array('message' => __('التحضير غير موجود', 'saint-porphyrius')));
        }

        // Verify ownership or admin
        if ($prep->user_id != get_current_user_id() && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('ليس لديك صلاحية', 'saint-porphyrius')));
        }

        wp_send_json_success(array('preparation' => $prep));
    }

    /**
     * List user's preparations
     */
    public function ajax_lesson_prep_my_list() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $preparations = $handler->get_preparations(array(
            'user_id' => get_current_user_id(),
            'limit'   => absint($_POST['limit'] ?? 50),
            'offset'  => absint($_POST['offset'] ?? 0),
        ));

        wp_send_json_success(array('preparations' => $preparations));
    }

    /**
     * Run AI detection on a text (User, for preview before submission)
     */
    public function ajax_lesson_ai_detect() {
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'sp_nonce')) {
            wp_send_json_error(array('message' => __('خطأ في التحقق', 'saint-porphyrius')));
        }
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('يجب تسجيل الدخول أولاً', 'saint-porphyrius')));
        }

        $lesson_id = absint($_POST['lesson_id'] ?? 0);
        // wp_unslash() first -- $_POST is slashed, and without this the text handed to
        // the detector (and shown back to the member) grows a backslash per apostrophe.
        $text = wp_kses_post(wp_unslash($_POST['text'] ?? ''));

        if (!$lesson_id || empty($text)) {
            wp_send_json_error(array('message' => __('بيانات غير مكتملة', 'saint-porphyrius')));
        }

        $handler = SP_Lesson_Prep::get_instance();
        $result = $handler->run_ai_detection($lesson_id, get_current_user_id(), $text);

        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        wp_send_json_success($result);
    }
}

// Initialize
SP_Ajax::get_instance();
