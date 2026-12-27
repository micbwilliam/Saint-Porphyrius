<?php
/**
 * Plugin Name: Saint Porphyrius
 * Plugin URI: https://saintporphyrius.org
 * Description: A mobile-first church community app with Arabic interface
 * Version: 6.15.0
 * Author: Michael B. William
 * Author URI: https://michaelbwilliam.com/
 * Text Domain: saint-porphyrius
 * Domain Path: /languages
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * GitHub Plugin URI: https://github.com/micbwilliam/Saint-Porphyrius
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SP_PLUGIN_VERSION', '6.15.0');
define('SP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SP_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SP_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Normalize a stored gender value to a canonical form.
 *
 * Accepts variations in case, whitespace, English/Arabic words, abbreviations
 * and digits. Returns 'male', 'female', or '' (empty) when the value cannot
 * be confidently classified. Callers MUST treat '' as "unknown" rather than
 * silently defaulting to 'male' — historically that fallback caused mixed
 * gender bookings on the bus seat-pair validation.
 *
 * @param mixed $raw Raw value (string from user meta or anything else).
 * @return string 'male' | 'female' | ''
 */
function sp_normalize_gender($raw) {
    if (!is_scalar($raw)) {
        return '';
    }
    $v = strtolower(trim((string) $raw));
    if ($v === '') {
        return '';
    }
    $male_aliases   = array('male', 'm', 'man', 'boy', '1', 'ذكر', 'ولد', 'رجل');
    $female_aliases = array('female', 'f', 'woman', 'girl', '2', 'أنثى', 'انثى', 'بنت', 'سيدة', 'امرأة', 'إمرأة');
    if (in_array($v, $male_aliases, true)) {
        return 'male';
    }
    if (in_array($v, $female_aliases, true)) {
        return 'female';
    }
    return '';
}

/**
 * Convenience wrapper: read sp_gender for a user and normalize it.
 *
 * @param int $user_id
 * @return string 'male' | 'female' | '' (empty when unknown / unset)
 */
function sp_get_user_gender($user_id) {
    $raw = get_user_meta((int) $user_id, 'sp_gender', true);
    return sp_normalize_gender($raw);
}

/**
 * Main Saint Porphyrius Plugin Class
 */
class Saint_Porphyrius {
    
    private static $instance = null;
    
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }
    
    private function includes() {
        require_once SP_PLUGIN_DIR . 'includes/class-sp-cache.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-form-guard.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-perf.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-registration.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-admin.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-user.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-ajax.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-migrator.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-event-types.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-events.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-attendance.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-points.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-excuses.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-forbidden.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-qr-attendance.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-expected-attendance.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-gamification.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-bus.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-point-sharing.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-quiz.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-quiz-ai.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-webpush.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-notifications.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-seasonal.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-user-cleanup.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-gender.php';
        SP_Gender::init();
        require_once SP_PLUGIN_DIR . 'includes/class-sp-event-series.php';
        SP_Event_Series::get_instance(); // hooks its cron
        SP_User_Cleanup::init();
        require_once SP_PLUGIN_DIR . 'includes/class-sp-social-profile.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-appeals.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-profile-edits.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-custom-texts.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-lesson-prep.php';
        require_once SP_PLUGIN_DIR . 'includes/class-sp-updater.php';
    }
    
    private function init_hooks() {
        // Activation/Deactivation hooks
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        // Init hooks
        add_action('init', array($this, 'init'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_filter('show_admin_bar', array($this, 'maybe_hide_admin_bar'));
        
        // Custom rewrite rules
        add_action('init', array($this, 'add_rewrite_rules'));
        add_filter('query_vars', array($this, 'add_query_vars'));
        
        // Handle app routes FIRST (priority 1) before any redirects
        add_action('template_redirect', array($this, 'handle_app_routes'), 1);
        
        // Redirect front page to /app (runs after app routes are handled)
        add_action('template_redirect', array($this, 'redirect_frontpage_to_app'), 20);
        
        // PWA support
        add_action('wp_head', array($this, 'add_pwa_meta_tags'), 1);
        add_action('init', array($this, 'register_pwa_routes'));
        
        // Add custom user role
        add_action('init', array($this, 'add_custom_roles'));
        
        // One-time flush for new routes
        add_action('admin_init', array($this, 'maybe_flush_rewrite_rules'));
        
        // Bus waiting-list cron processor (every 5 minutes)
        add_filter('cron_schedules', array($this, 'register_cron_schedules'));
        add_action('sp_process_bus_waiting_lists', array($this, 'cron_process_bus_waiting_lists'));
        add_action('init', array($this, 'maybe_schedule_cron'));

        // Push queue drain. Notifications are queued by the request that triggers them
        // and actually sent from here, so nobody waits on the push services.
        add_action('sp_drain_push_queue', array($this, 'cron_drain_push_queue'));

        // Lesson-prep AI detection. Same principle as the push queue: submitting a
        // preparation used to block on a 120s OpenAI call, which is how members ended up
        // staring at "حدث خطأ في الاتصال" whenever the gateway gave up first.
        add_action('sp_lesson_prep_ai_detect', array($this, 'cron_lesson_prep_ai_detect'));

        // Nudge members who still have not submitted a preparation for an imminent lesson.
        add_action('sp_lesson_prep_reminders', array($this, 'cron_lesson_prep_reminders'));

        // Performance sampling. Registered on every request -- it decides for itself
        // whether the request is one it cares about.
        SP_Perf::get_instance()->init();
    }
    
    /**
     * Register custom cron schedule (every 5 minutes).
     */
    public function register_cron_schedules($schedules) {
        if (!isset($schedules['sp_every_five_minutes'])) {
            $schedules['sp_every_five_minutes'] = array(
                'interval' => 5 * MINUTE_IN_SECONDS,
                'display' => __('Every 5 Minutes (Saint Porphyrius)', 'saint-porphyrius'),
            );
        }

        if (!isset($schedules['sp_every_minute'])) {
            $schedules['sp_every_minute'] = array(
                'interval' => MINUTE_IN_SECONDS,
                'display' => __('Every Minute (Saint Porphyrius)', 'saint-porphyrius'),
            );
        }

        return $schedules;
    }
    
    /**
     * Ensure the bus waiting-list cron is scheduled.
     */
    public function maybe_schedule_cron() {
        if (!wp_next_scheduled('sp_process_bus_waiting_lists')) {
            wp_schedule_event(time() + 60, 'sp_every_five_minutes', 'sp_process_bus_waiting_lists');
        }

        // Keep the perf sample table bounded.
        if (!wp_next_scheduled('sp_perf_prune')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'sp_perf_prune');
        }

        if (!wp_next_scheduled('sp_drain_push_queue')) {
            wp_schedule_event(time() + 30, 'sp_every_minute', 'sp_drain_push_queue');
        }

        if (!wp_next_scheduled('sp_lesson_prep_reminders')) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', 'sp_lesson_prep_reminders');
        }

        // Repeating events: create the occurrences that have come due.
        if (!wp_next_scheduled('sp_generate_recurring_events')) {
            wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'hourly', 'sp_generate_recurring_events');
        }
    }

    /**
     * Cron callback: send whatever push notifications are waiting.
     */
    public function cron_drain_push_queue() {
        if (class_exists('SP_Notifications')) {
            SP_Notifications::get_instance()->drain_push_queue();
        }
    }

    /**
     * Cron callback: run the AI check for one submitted preparation.
     */
    public function cron_lesson_prep_ai_detect($prep_id) {
        if (class_exists('SP_Lesson_Prep')) {
            SP_Lesson_Prep::get_instance()->run_queued_ai_detection($prep_id);
        }
    }

    /**
     * Cron callback: remind members about preparations still due.
     */
    public function cron_lesson_prep_reminders() {
        if (class_exists('SP_Lesson_Prep')) {
            SP_Lesson_Prep::get_instance()->send_preparation_reminders();
        }
    }
    
    /**
     * Cron callback: process waiting lists for all upcoming events with active queues.
     */
    public function cron_process_bus_waiting_lists() {
        if (class_exists('SP_Bus')) {
            SP_Bus::get_instance()->cron_process_waiting_lists();
        }
    }
    
    /**
     * Redirect front page to /app
     * Only redirects from the root URL, not from app routes
     */
    public function redirect_frontpage_to_app() {
        // Only redirect if we're at the root URL
        $request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $home_path = parse_url(home_url(), PHP_URL_PATH);
        
        // Remove trailing slashes for comparison
        $request_path = rtrim($request_uri, '/');
        $home_path = rtrim($home_path, '/');
        
        // Only redirect if request is for home/root (not a subpath like /app)
        if ($request_path === $home_path) {
            // Don't redirect if already at /app
            if (strpos($request_uri, '/app') === 0) {
                return;
            }
            
            // Don't redirect if debugging
            if (current_user_can('manage_options') && isset($_GET['no_redirect'])) {
                return;
            }
            
            wp_safe_redirect(home_url('/app/'));
            exit;
        }
    }
    
    /**
     * Add PWA meta tags to app pages
     */
    public function add_pwa_meta_tags() {
        $sp_app = get_query_var('sp_app');
        if (empty($sp_app)) {
            return;
        }
        $pwa = get_option('sp_pwa_settings', array());
        $pwa_name  = !empty($pwa['app_name']) ? $pwa['app_name'] : 'القديس برفوريوس';
        $pwa_theme = !empty($pwa['theme_color']) ? $pwa['theme_color'] : '#D4A12A';
        $pwa_bar   = !empty($pwa['apple_status_bar']) ? $pwa['apple_status_bar'] : 'default';
        ?>
        <!-- PWA Meta Tags -->
        <link rel="manifest" href="<?php echo SP_PLUGIN_URL; ?>assets/manifest.json">
        <link rel="apple-touch-icon" href="<?php echo SP_PLUGIN_URL; ?>assets/icons/apple-touch-icon.png">
        <link rel="apple-touch-icon" sizes="152x152" href="<?php echo SP_PLUGIN_URL; ?>assets/icons/icon-152x152.png">
        <link rel="apple-touch-icon" sizes="180x180" href="<?php echo SP_PLUGIN_URL; ?>assets/icons/icon-192x192.png">
        <link rel="apple-touch-icon" sizes="167x167" href="<?php echo SP_PLUGIN_URL; ?>assets/icons/icon-192x192.png">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="<?php echo esc_attr($pwa_bar); ?>">
        <meta name="apple-mobile-web-app-title" content="<?php echo esc_attr($pwa_name); ?>">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="application-name" content="<?php echo esc_attr($pwa_name); ?>">
        <meta name="msapplication-TileImage" content="<?php echo SP_PLUGIN_URL; ?>assets/icons/icon-144x144.png">
        <meta name="msapplication-TileColor" content="<?php echo esc_attr($pwa_theme); ?>">
        <?php
    }
    
    /**
     * Register PWA-related routes
     */
    public function register_pwa_routes() {
        // Service worker route - serve from root scope
        add_rewrite_rule('^sw\.js$', 'index.php?sp_service_worker=1', 'top');
        
        // Retired OneSignal worker URL: still answered, with a worker that removes itself
        add_rewrite_rule('^OneSignalSDKWorker\.js$', 'index.php?sp_onesignal_worker=1', 'top');
    }
    
    public function activate() {
        // Create custom database tables
        $this->create_tables();
        
        // Run migrations
        $this->run_migrations();
        
        // Add custom roles
        $this->add_custom_roles();
        
        // Create app pages
        $this->create_app_pages();
        
        // Flush rewrite rules
        $this->add_rewrite_rules();
        flush_rewrite_rules();
        
        // Schedule the bus waiting-list cron
        if (!wp_next_scheduled('sp_process_bus_waiting_lists')) {
            wp_schedule_event(time() + 60, 'sp_every_five_minutes', 'sp_process_bus_waiting_lists');
        }
    }
    
    private function run_migrations() {
        $migrator = SP_Migrator::get_instance();
        $migrator->run();
    }
    
    public function deactivate() {
        flush_rewrite_rules();
        
        // Clear scheduled cron
        $timestamp = wp_next_scheduled('sp_process_bus_waiting_lists');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'sp_process_bus_waiting_lists');
        }

        $timestamp = wp_next_scheduled('sp_perf_prune');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'sp_perf_prune');
        }

        $timestamp = wp_next_scheduled('sp_drain_push_queue');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'sp_drain_push_queue');
        }

        wp_clear_scheduled_hook('sp_event_reminder_cron');
        wp_clear_scheduled_hook('sp_generate_recurring_events');

        $timestamp = wp_next_scheduled('sp_lesson_prep_reminders');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'sp_lesson_prep_reminders');
        }

        // Single events carrying a prep id as their argument, so wp_unschedule_hook --
        // wp_clear_scheduled_hook() with no args only matches argument-less events.
        wp_unschedule_hook('sp_lesson_prep_ai_detect');
    }
    
    /**
     * Flush rewrite rules once after adding new routes
     */
    public function maybe_flush_rewrite_rules() {
        // Version this to force flush when new routes are added
        $flush_version = 'v6.14.0_service_instructions';
        if (get_option('sp_flush_rewrite_rules') !== $flush_version) {
            flush_rewrite_rules();
            update_option('sp_flush_rewrite_rules', $flush_version);
        }
    }
    
    public function init() {
        load_plugin_textdomain('saint-porphyrius', false, dirname(SP_PLUGIN_BASENAME) . '/languages');
        
        // Run any pending migrations (important for updates).
        //
        // Not gated on is_admin(): the admin screens that need the new schema live on the
        // frontend under /app/admin, so an admin who only ever uses the mobile app would
        // otherwise run against an un-migrated table.
        if (current_user_can('manage_options')) {
            $migrator = SP_Migrator::get_instance();
            $pending = $migrator->get_pending_migrations();

            if (!empty($pending)) {
                $migrator->run();
            }
        }
    }

    public function maybe_hide_admin_bar($show) {
        if (is_admin()) {
            return $show;
        }

        return current_user_can('manage_options') ? $show : false;
    }
    
    private function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sp_pending_users (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            first_name varchar(100) NOT NULL,
            middle_name varchar(100) NOT NULL,
            last_name varchar(100) NOT NULL,
            email varchar(100) NOT NULL,
            password varchar(255) NOT NULL,
            phone varchar(50) NOT NULL,
            home_address text NOT NULL,
            church_name varchar(255) NOT NULL,
            confession_father varchar(255) NOT NULL,
            job_or_college varchar(255) NOT NULL,
            current_church_service varchar(255) NOT NULL,
            church_family varchar(255) NOT NULL,
            church_family_servant varchar(255) NOT NULL,
            facebook_link varchar(255) DEFAULT '',
            instagram_link varchar(255) DEFAULT '',
            status varchar(20) DEFAULT 'pending',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            approved_at datetime DEFAULT NULL,
            approved_by bigint(20) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY email (email)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
    
    public function add_custom_roles() {
        // Add church member role
        add_role('sp_member', __('Church Member', 'saint-porphyrius'), array(
            'read' => true,
        ));
        
        // Add church admin role
        add_role('sp_church_admin', __('Church Admin', 'saint-porphyrius'), array(
            'read' => true,
            'sp_manage_members' => true,
            'sp_approve_members' => true,
        ));
    }
    
    private function create_app_pages() {
        // Create main app page
        $app_page = get_page_by_path('app');
        if (!$app_page) {
            wp_insert_post(array(
                'post_title' => 'Saint Porphyrius App',
                'post_name' => 'app',
                'post_status' => 'publish',
                'post_type' => 'page',
                'post_content' => '[saint_porphyrius_app]',
            ));
        }
    }
    
    public function add_rewrite_rules() {
        add_rewrite_rule('^app/?$', 'index.php?sp_app=home', 'top');
        add_rewrite_rule('^app/register/?$', 'index.php?sp_app=register', 'top');
        add_rewrite_rule('^app/login/?$', 'index.php?sp_app=login', 'top');
        add_rewrite_rule('^app/logout/?$', 'index.php?sp_app=logout', 'top');
        add_rewrite_rule('^app/pending/?$', 'index.php?sp_app=pending', 'top');
        add_rewrite_rule('^app/dashboard/?$', 'index.php?sp_app=dashboard', 'top');
        add_rewrite_rule('^app/profile/?$', 'index.php?sp_app=profile', 'top');
        add_rewrite_rule('^app/events/?$', 'index.php?sp_app=events', 'top');
        add_rewrite_rule('^app/events/([0-9]+)/?$', 'index.php?sp_app=event-single&sp_event_id=$matches[1]', 'top');
        add_rewrite_rule('^app/points/?$', 'index.php?sp_app=points', 'top');
        add_rewrite_rule('^app/leaderboard/?$', 'index.php?sp_app=leaderboard', 'top');
        add_rewrite_rule('^app/saint-story/?$', 'index.php?sp_app=saint-story', 'top');
        add_rewrite_rule('^app/service-instructions/?$', 'index.php?sp_app=service-instructions', 'top');
        add_rewrite_rule('^app/community/?$', 'index.php?sp_app=community', 'top');
        add_rewrite_rule('^app/member/?$', 'index.php?sp_app=social-profile', 'top');
        add_rewrite_rule('^app/share-points/?$', 'index.php?sp_app=share-points', 'top');
        add_rewrite_rule('^app/quizzes/?$', 'index.php?sp_app=quizzes', 'top');
        add_rewrite_rule('^app/notifications/?$', 'index.php?sp_app=notifications', 'top');
        add_rewrite_rule('^app/appeals/?$', 'index.php?sp_app=appeals', 'top');
        
        // Admin routes
        add_rewrite_rule('^app/admin/?$', 'index.php?sp_app=admin', 'top');
        add_rewrite_rule('^app/admin/dashboard/?$', 'index.php?sp_app=admin/dashboard', 'top');
        add_rewrite_rule('^app/admin/pending/?$', 'index.php?sp_app=admin/pending', 'top');
        add_rewrite_rule('^app/admin/members/?$', 'index.php?sp_app=admin/members', 'top');
        add_rewrite_rule('^app/admin/events/?$', 'index.php?sp_app=admin/events', 'top');
        add_rewrite_rule('^app/admin/event-types/?$', 'index.php?sp_app=admin/event-types', 'top');
        add_rewrite_rule('^app/admin/bus-bookings/?$', 'index.php?sp_app=admin/bus-bookings', 'top');
        add_rewrite_rule('^app/admin/bus-templates/?$', 'index.php?sp_app=admin/bus-templates', 'top');
        add_rewrite_rule('^app/admin/attendance/?$', 'index.php?sp_app=admin/attendance', 'top');
        add_rewrite_rule('^app/admin/excuses/?$', 'index.php?sp_app=admin/excuses', 'top');
        add_rewrite_rule('^app/admin/points/?$', 'index.php?sp_app=admin/points', 'top');
        add_rewrite_rule('^app/admin/forbidden/?$', 'index.php?sp_app=admin/forbidden', 'top');
        add_rewrite_rule('^app/admin/qr-scanner/?$', 'index.php?sp_app=admin/qr-scanner', 'top');
        add_rewrite_rule('^app/admin/gamification/?$', 'index.php?sp_app=admin/gamification', 'top');
        add_rewrite_rule('^app/admin/seasonal/?$', 'index.php?sp_app=admin/seasonal', 'top');
        add_rewrite_rule('^app/admin/service-instructions/?$', 'index.php?sp_app=admin/service-instructions', 'top');
        add_rewrite_rule('^app/admin/point-sharing/?$', 'index.php?sp_app=admin/point-sharing', 'top');
        add_rewrite_rule('^app/admin/quizzes/?$', 'index.php?sp_app=admin/quizzes', 'top');
        add_rewrite_rule('^app/admin/notifications/?$', 'index.php?sp_app=admin/notifications', 'top');
        add_rewrite_rule('^app/admin/pwa-settings/?$', 'index.php?sp_app=admin/pwa-settings', 'top');
        add_rewrite_rule('^app/admin/social-profiles/?$', 'index.php?sp_app=admin/social-profiles', 'top');
        add_rewrite_rule('^app/admin/appeals/?$', 'index.php?sp_app=admin/appeals', 'top');
        add_rewrite_rule('^app/admin/profile-edits/?$', 'index.php?sp_app=admin/profile-edits', 'top');
        add_rewrite_rule('^app/admin/birthdays/?$', 'index.php?sp_app=admin/birthdays', 'top');
        add_rewrite_rule('^app/admin/birthday-gifts/?$', 'index.php?sp_app=admin/birthday-gifts', 'top');
        add_rewrite_rule('^app/admin/custom-texts/?$', 'index.php?sp_app=admin/custom-texts', 'top');
        
        // Lesson Preparation System routes (v6.3.0)
        add_rewrite_rule('^app/lesson-prep/?$', 'index.php?sp_app=lesson-prep', 'top');
        add_rewrite_rule('^app/lesson-prep/prepare/([0-9]+)/?$', 'index.php?sp_app=lesson-prep-prepare&sp_lesson_id=$matches[1]', 'top');
        add_rewrite_rule('^app/lesson-prep/quiz/([0-9]+)/?$', 'index.php?sp_app=lesson-prep-quiz&sp_lesson_id=$matches[1]', 'top');
        add_rewrite_rule('^app/lesson-prep/view/([0-9]+)/?$', 'index.php?sp_app=lesson-prep-view&sp_lesson_id=$matches[1]', 'top');
        add_rewrite_rule('^app/admin/lesson-prep/?$', 'index.php?sp_app=admin/lesson-prep', 'top');
        add_rewrite_rule('^app/admin/lesson-prep/create/?$', 'index.php?sp_app=admin/lesson-prep-create', 'top');
        add_rewrite_rule('^app/admin/lesson-prep/edit/([0-9]+)/?$', 'index.php?sp_app=admin/lesson-prep-edit&sp_lesson_id=$matches[1]', 'top');
        add_rewrite_rule('^app/admin/lesson-prep/review/?$', 'index.php?sp_app=admin/lesson-prep-review', 'top');
        add_rewrite_rule('^app/admin/lesson-prep/review/([0-9]+)/?$', 'index.php?sp_app=admin/lesson-prep-review-detail&sp_prep_id=$matches[1]', 'top');
        add_rewrite_rule('^app/admin/lesson-prep/settings/?$', 'index.php?sp_app=admin/lesson-prep-settings', 'top');
    }
    
    public function add_query_vars($vars) {
        $vars[] = 'sp_app';
        $vars[] = 'sp_event_id';
        $vars[] = 'sp_service_worker';
        $vars[] = 'sp_onesignal_worker';
        $vars[] = 'id';
        $vars[] = 'sp_lesson_id';
        $vars[] = 'sp_prep_id';
        return $vars;
    }
    
    public function handle_app_routes() {
        // Handle service worker request
        if (get_query_var('sp_service_worker')) {
            header('Content-Type: application/javascript; charset=utf-8');
            header('Service-Worker-Allowed: /');
            // The browser must always re-check the worker: it is how push handling gets updated.
            header('Cache-Control: no-cache, max-age=0');
            readfile(SP_PLUGIN_DIR . 'assets/js/service-worker.js');
            exit;
        }
        
        // The OneSignal worker is gone, but browsers that installed it keep asking for
        // this URL. A 404 would leave the old worker (and its push subscription) in
        // place indefinitely, so answer with a worker whose only job is to remove itself.
        if (get_query_var('sp_onesignal_worker')) {
            header('Content-Type: application/javascript; charset=utf-8');
            header('Service-Worker-Allowed: /');
            header('Cache-Control: no-cache, max-age=0');
            echo "self.addEventListener('install', function () { self.skipWaiting(); });\n";
            echo "self.addEventListener('activate', function (event) {\n";
            echo "  event.waitUntil(self.registration.unregister());\n";
            echo "});\n";
            exit;
        }
        
        $sp_app = get_query_var('sp_app');
        
        if (!empty($sp_app)) {
            // Buffer the app output. The wrapper prints <!DOCTYPE html> and the page head
            // before it includes the screen, so a screen that handles a POST would have no
            // way to redirect afterwards (PRG) -- headers would already be sent. Buffering
            // keeps that option open; SP_Form_Guard::redirect() discards the buffer.
            $this->maybe_serve_flash_page();

            ob_start();
            include SP_PLUGIN_DIR . 'templates/app-wrapper.php';

            if ($this->flash_page_and_redirect()) {
                exit;
            }

            // "ابن/بنت" becomes the right word for the member looking at the page.
            echo SP_Gender::filter_app_page((string) ob_get_clean()); // phpcs:ignore WordPress.Security.EscapeOutput -- the page just rendered
            exit;
        }
    }

    /**
     * Screens that answer a form by drawing the result straight away leave a POST in
     * the browser's history. Going back onto it later shows the browser's "confirm
     * form resubmission" error instead of the app. Rather than rewrite every such
     * screen, the finished page is kept for a moment and the browser is sent to fetch
     * it with an ordinary GET: same page, same message, nothing to resubmit.
     */
    private function flash_page_and_redirect() {
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return false;
        }
        if (!is_user_logged_in() || headers_sent() || ob_get_level() < 1) {
            return false;
        }
        if (function_exists('http_response_code') && (int) http_response_code() !== 200) {
            return false;
        }
        if (!apply_filters('sp_flash_post_pages', true)) {
            return false;
        }

        $html = ob_get_contents();
        if (!is_string($html) || strlen($html) < 200 || strlen($html) > 3 * MB_IN_BYTES || stripos($html, '</html>') === false) {
            return false;
        }

        $token = wp_generate_password(20, false, false);
        if (!set_transient('sp_flash_' . get_current_user_id() . '_' . $token, $html, 3 * MINUTE_IN_SECONDS)) {
            return false;
        }

        $request_uri = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/app/';
        $url = add_query_arg('sp_flash', $token, remove_query_arg('sp_flash', home_url($this->strip_home_path($request_uri))));

        ob_end_clean();
        nocache_headers();
        wp_safe_redirect($url, 303);
        return true;
    }

    /**
     * Second half of flash_page_and_redirect(): hand back the page kept a moment ago.
     * It can be read once, and only by the member it was drawn for; after that (a
     * refresh, or coming back later) the screen is simply drawn fresh.
     */
    private function maybe_serve_flash_page() {
        if (empty($_GET['sp_flash']) || !is_string($_GET['sp_flash'])) {
            return;
        }

        $token = preg_replace('/[^A-Za-z0-9]/', '', wp_unslash($_GET['sp_flash']));
        unset($_GET['sp_flash'], $_REQUEST['sp_flash']);

        if ($token === '' || !is_user_logged_in()) {
            return;
        }
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] !== 'GET') {
            return;
        }

        $key  = 'sp_flash_' . get_current_user_id() . '_' . $token;
        $html = get_transient($key);
        if (!is_string($html) || $html === '') {
            return;
        }

        delete_transient($key);
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
        echo SP_Gender::filter_app_page($html); // phpcs:ignore WordPress.Security.EscapeOutput -- our own rendered page, stored a moment ago for this user
        exit;
    }

    /** REQUEST_URI includes the site's sub-directory, if any; home_url() adds it again. */
    private function strip_home_path($request_uri) {
        $home_path = (string) wp_parse_url(home_url(), PHP_URL_PATH);
        $home_path = rtrim($home_path, '/');
        if ($home_path !== '' && strpos($request_uri, $home_path) === 0) {
            $request_uri = substr($request_uri, strlen($home_path));
        }
        return '/' . ltrim($request_uri, '/');
    }
    
    public function enqueue_frontend_assets() {
        $sp_app = get_query_var('sp_app');
        
        if (!empty($sp_app) || is_page('app')) {
            // Google Fonts - Cairo for Arabic
            wp_enqueue_style('sp-google-fonts', 'https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700&display=swap', array(), null);
            
            // Dashicons for icons
            wp_enqueue_style('dashicons');
            
            // Main styles
            wp_enqueue_style('sp-main-styles', SP_PLUGIN_URL . 'assets/css/main.css', array('dashicons'), SP_PLUGIN_VERSION);
            
            // Unified design system styles
            wp_enqueue_style('sp-unified-styles', SP_PLUGIN_URL . 'assets/css/unified.css', array('sp-main-styles'), SP_PLUGIN_VERSION);
            
            // PWA styles
            wp_enqueue_style('sp-pwa-styles', SP_PLUGIN_URL . 'assets/css/pwa.css', array('sp-main-styles'), SP_PLUGIN_VERSION);

            // The premium look: one stylesheet and a small script, loaded only while it
            // is the look showing, so the other two looks never see a byte of it.
            if (SP_Seasonal::get_instance()->is_premium_on()) {
                wp_enqueue_style('sp-theme-premium', SP_PLUGIN_URL . 'assets/css/theme-premium.css', array('sp-unified-styles', 'sp-pwa-styles'), SP_PLUGIN_VERSION);
                wp_enqueue_script('sp-theme-premium', SP_PLUGIN_URL . 'assets/js/theme-premium.js', array(), SP_PLUGIN_VERSION, true);
            }

            // Seasonal celebration. Loaded only while the festive look is on or a feast
            // gift is on offer, so switching it off leaves the normal design untouched.
            $seasonal = SP_Seasonal::get_instance();
            if ($seasonal->is_theme_on() || $seasonal->has_visible_gifts()) {
                wp_enqueue_style('sp-seasonal-styles', SP_PLUGIN_URL . 'assets/css/seasonal.css', array('sp-unified-styles'), SP_PLUGIN_VERSION);
                wp_enqueue_script('sp-seasonal', SP_PLUGIN_URL . 'assets/js/seasonal.js', array(), SP_PLUGIN_VERSION, true);
                wp_localize_script('sp-seasonal', 'spSeasonal', array(
                    'theme'   => $seasonal->is_theme_on(),
                    'snow'    => $seasonal->is_snow_on(),
                    'ajaxUrl' => admin_url('admin-ajax.php'),
                    'nonce'   => wp_create_nonce('sp_nonce'),
                    'strings' => array(
                        'claimed' => __('✓ تم فتح الهدية', 'saint-porphyrius'),
                        'error'   => __('تعذّر فتح الهدية. حاول مرة تانية.', 'saint-porphyrius'),
                    ),
                ));
            }
            
            // Main scripts
            // In the HEAD on purpose. The app screens print their logic in inline
            // <script> blocks in the body, which execute *before* footer scripts -- so
            // the shared response reader has to already exist by then.
            wp_enqueue_script('sp-ajax-reader', SP_PLUGIN_URL . 'assets/js/ajax-reader.js', array(), SP_PLUGIN_VERSION, false);
            wp_localize_script('sp-ajax-reader', 'spAjaxStrings', array(
                'serverError'   => __('الخادم رد بخطأ', 'saint-porphyrius'),
                'requestTooBig' => __('حجم البيانات كبير جدًا على الخادم', 'saint-porphyrius'),
                'sessionLapsed' => __('انتهت الجلسة، يرجى تحديث الصفحة وتسجيل الدخول مرة أخرى', 'saint-porphyrius'),
                'notDelivered'  => __('لم يصل الطلب إلى الخادم — قد تكون الجلسة انتهت أو حجم البيانات كبير جدًا. حدّث الصفحة وحاول مرة أخرى', 'saint-porphyrius'),
                'badResponse'   => __('رد غير متوقع من الخادم', 'saint-porphyrius'),
                'timedOut'      => __('استغرق الطلب وقتاً طويلاً. تحقق من اتصالك وحاول مرة أخرى', 'saint-porphyrius'),
                'offline'       => __('تعذّر الاتصال بالخادم. تحقق من اتصالك بالإنترنت', 'saint-porphyrius'),
            ));

            wp_enqueue_script('sp-main-scripts', SP_PLUGIN_URL . 'assets/js/main.js', array('jquery'), SP_PLUGIN_VERSION, true);
            
            // PWA installer script
            wp_enqueue_script('sp-pwa-installer', SP_PLUGIN_URL . 'assets/js/pwa-installer.js', array('jquery'), SP_PLUGIN_VERSION, true);
            
            // Localize script
            wp_localize_script('sp-main-scripts', 'spApp', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('sp_nonce'),
                'appUrl' => home_url('/app'),
                'isLoggedIn' => is_user_logged_in(),
                'strings' => array(
                    'loading' => 'جاري التحميل...',
                    'error' => 'حدث خطأ، يرجى المحاولة مرة أخرى',
                    'success' => 'تم بنجاح',
                    'required' => 'هذا الحقل مطلوب',
                    'invalidEmail' => 'البريد الإلكتروني غير صحيح',
                    'passwordMismatch' => 'كلمة المرور غير متطابقة',
                    'passwordWeak' => 'كلمة المرور ضعيفة',
                ),
            ));
            
            // Localize PWA script
            wp_localize_script('sp-pwa-installer', 'spPWA', array(
                'iconUrl' => SP_PLUGIN_URL . 'assets/icons/icon-192x192.png',
                'manifestUrl' => SP_PLUGIN_URL . 'assets/manifest.json',
            ));
            
            // Register service worker inline script
            wp_add_inline_script('sp-pwa-installer', $this->get_service_worker_registration_script());
            
            // Native push notifications
            $this->enqueue_push_notification_assets();
        }
    }
    
    /**
     * Enqueue the native push script (our own VAPID key, no third-party SDK)
     */
    private function enqueue_push_notification_assets() {
        // Subscriptions belong to a member; a logged-out visitor has nothing to subscribe.
        if (!is_user_logged_in()) {
            return;
        }

        $notifications = SP_Notifications::get_instance();

        if (!$notifications->is_configured()) {
            return;
        }

        $push_settings = $notifications->get_settings();
        $user_id = get_current_user_id();

        wp_enqueue_script('sp-push', SP_PLUGIN_URL . 'assets/js/sp-push.js', array('jquery'), SP_PLUGIN_VERSION, true);

        wp_localize_script('sp-push', 'spPushConfig', array(
            'vapidPublicKey' => SP_WebPush::get_public_key(),
            'swUrl' => home_url('/sw.js'),
            'swScope' => '/app/',
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('sp_nonce'),
            'promptDelay' => (int) $push_settings['prompt_delay_seconds'],
            'promptMessage' => $push_settings['prompt_message'],
            // What this member would still earn: 0 once the bonus has been paid.
            'subscriptionPoints' => $notifications->is_subscription_bonus_due($user_id) ? (int) $push_settings['subscription_points'] : 0,
            'userId' => $user_id,
        ));
    }
    
    /**
     * Get service worker registration script
     */
    private function get_service_worker_registration_script() {
        return "
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', function() {
                    navigator.serviceWorker.register('" . home_url('/sw.js') . "', { scope: '/app/' })
                        .then(function(registration) {
                            console.log('SP ServiceWorker registered:', registration.scope);
                        })
                        .catch(function(error) {
                            console.log('SP ServiceWorker registration failed:', error);
                        });
                });
            }
        ";
    }
    
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'saint-porphyrius') !== false) {
            wp_enqueue_style('sp-admin-styles', SP_PLUGIN_URL . 'assets/css/admin.css', array(), SP_PLUGIN_VERSION);
            wp_enqueue_script('sp-admin-scripts', SP_PLUGIN_URL . 'assets/js/admin.js', array('jquery'), SP_PLUGIN_VERSION, true);
            
            wp_localize_script('sp-admin-scripts', 'spAdmin', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('sp_admin_nonce'),
            ));
        }
    }
}

// Initialize the plugin
function saint_porphyrius() {
    return Saint_Porphyrius::get_instance();
}

// Start the plugin
saint_porphyrius();
