<?php
/**
 * Saint Porphyrius - App Wrapper Template
 * Main template wrapper for the mobile app
 */

if (!defined('ABSPATH')) {
    exit;
}

$sp_page = get_query_var('sp_app');
$sp_page = $sp_page ? $sp_page : 'home';

// Handle auth redirects before any output
$protected_routes = array('dashboard', 'profile', 'events', 'event-single', 'points', 'leaderboard', 'saint-story', 'service-instructions', 'community', 'share-points', 'quizzes', 'notifications', 'social-profile', 'appeals', 'lesson-prep', 'lesson-prep-prepare', 'lesson-prep-quiz', 'lesson-prep-view');
$admin_routes = array('admin', 'admin/dashboard', 'admin/pending', 'admin/members', 'admin/events', 'admin/event-types', 'admin/bus-bookings', 'admin/bus-templates', 'admin/attendance', 'admin/excuses', 'admin/points', 'admin/forbidden', 'admin/qr-scanner', 'admin/gamification', 'admin/seasonal', 'admin/service-instructions', 'admin/point-sharing', 'admin/quizzes', 'admin/notifications', 'admin/social-profiles', 'admin/appeals', 'admin/profile-edits', 'admin/birthdays', 'admin/birthday-gifts', 'admin/custom-texts', 'admin/lesson-prep', 'admin/lesson-prep-create', 'admin/lesson-prep-edit', 'admin/lesson-prep-review', 'admin/lesson-prep-review-detail', 'admin/lesson-prep-settings');
$guest_routes = array('home', 'login', 'register');
$blocked_page = 'blocked'; // Page to show for blocked users

// Handle logout
if ($sp_page === 'logout') {
    wp_logout();
    wp_safe_redirect(home_url('/app'));
    exit;
}

// Check if this is an admin route
$is_admin_route = in_array($sp_page, $admin_routes, true);

// Admin routes require admin capability
if ($is_admin_route) {
    if (!is_user_logged_in()) {
        wp_safe_redirect(home_url('/app/login'));
        exit;
    }
    if (!current_user_can('manage_options')) {
        wp_safe_redirect(home_url('/app/dashboard'));
        exit;
    }
}

if (in_array($sp_page, $protected_routes, true) && !is_user_logged_in()) {
    wp_safe_redirect(home_url('/app/login'));
    exit;
}

if (in_array($sp_page, $guest_routes, true) && is_user_logged_in()) {
    wp_safe_redirect(home_url('/app/dashboard'));
    exit;
}

// Check if user is blocked (red card) - redirect to blocked page
if (is_user_logged_in() && in_array($sp_page, $protected_routes, true) && !current_user_can('manage_options')) {
    $forbidden_handler = SP_Forbidden::get_instance();
    if ($forbidden_handler->is_user_blocked(get_current_user_id())) {
        $sp_page = 'blocked';
    }
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> dir="rtl">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <?php
    $sp_look_class = class_exists('SP_Seasonal') ? SP_Seasonal::get_instance()->body_class() : '';
    $sp_look_color = class_exists('SP_Seasonal') ? SP_Seasonal::get_instance()->theme_color() : '#6C9BCF';
    ?>
    <meta name="theme-color" content="<?php echo esc_attr($sp_look_color); ?>">
    <meta name="format-detection" content="telephone=no">
    
    <title><?php echo esc_html(sp_get_page_title($sp_page)); ?> - <?php _e('القديس برفوريوس', 'saint-porphyrius'); ?></title>
    
    <?php wp_head(); ?>
</head>
<body class="sp-app-body sp-page-<?php echo esc_attr($sp_page); ?><?php echo $sp_look_class !== '' ? ' ' . esc_attr($sp_look_class) : ''; ?>">
    <div class="sp-app">
        <?php
        // Use unified templates for logged-in pages, keep original for auth pages
        $unified_pages = array('dashboard', 'profile', 'events', 'event-single', 'points', 'leaderboard');
        
        // Load the appropriate template based on the route
        switch ($sp_page) {
            case 'register':
                include SP_PLUGIN_DIR . 'templates/register.php';
                break;
            case 'login':
                include SP_PLUGIN_DIR . 'templates/login.php';
                break;
            case 'pending':
                include SP_PLUGIN_DIR . 'templates/pending.php';
                break;
            case 'blocked':
                include SP_PLUGIN_DIR . 'templates/blocked.php';
                break;
            case 'dashboard':
                include SP_PLUGIN_DIR . 'templates/unified/dashboard.php';
                break;
            case 'profile':
                include SP_PLUGIN_DIR . 'templates/unified/profile.php';
                break;
            case 'events':
                include SP_PLUGIN_DIR . 'templates/unified/events.php';
                break;
            case 'event-single':
                include SP_PLUGIN_DIR . 'templates/unified/event-single.php';
                break;
            case 'points':
                include SP_PLUGIN_DIR . 'templates/unified/points.php';
                break;
            case 'leaderboard':
                include SP_PLUGIN_DIR . 'templates/unified/leaderboard.php';
                break;
            // Admin routes
            case 'admin':
            case 'admin/dashboard':
                include SP_PLUGIN_DIR . 'templates/unified/admin/dashboard.php';
                break;
            case 'admin/pending':
                include SP_PLUGIN_DIR . 'templates/unified/admin/pending.php';
                break;
            case 'admin/members':
                include SP_PLUGIN_DIR . 'templates/unified/admin/members.php';
                break;
            case 'admin/events':
                include SP_PLUGIN_DIR . 'templates/unified/admin/events.php';
                break;
            case 'admin/event-types':
                include SP_PLUGIN_DIR . 'templates/unified/admin/event-types.php';
                break;
            case 'admin/bus-bookings':
                include SP_PLUGIN_DIR . 'templates/unified/admin/bus-bookings.php';
                break;
            case 'admin/bus-templates':
                include SP_PLUGIN_DIR . 'templates/unified/admin/bus-templates.php';
                break;
            case 'admin/attendance':
                include SP_PLUGIN_DIR . 'templates/unified/admin/attendance.php';
                break;
            case 'admin/excuses':
                include SP_PLUGIN_DIR . 'templates/unified/admin/excuses.php';
                break;
            case 'admin/points':
                include SP_PLUGIN_DIR . 'templates/unified/admin/points.php';
                break;
            case 'admin/forbidden':
                include SP_PLUGIN_DIR . 'templates/unified/admin/forbidden.php';
                break;
            case 'admin/qr-scanner':
                include SP_PLUGIN_DIR . 'templates/unified/admin/qr-scanner.php';
                break;
            case 'admin/service-instructions':
                include SP_PLUGIN_DIR . 'templates/unified/admin/service-instructions.php';
                break;
            case 'admin/seasonal':
                include SP_PLUGIN_DIR . 'templates/unified/admin/seasonal.php';
                break;
            case 'admin/gamification':
                include SP_PLUGIN_DIR . 'templates/unified/admin/gamification.php';
                break;
            case 'admin/point-sharing':
                include SP_PLUGIN_DIR . 'templates/unified/admin/point-sharing.php';
                break;
            case 'admin/quizzes':
                include SP_PLUGIN_DIR . 'templates/unified/admin/quizzes.php';
                break;
            case 'admin/notifications':
                include SP_PLUGIN_DIR . 'templates/unified/admin/notifications.php';
                break;
            case 'admin/pwa-settings':
                include SP_PLUGIN_DIR . 'templates/unified/admin/pwa-settings.php';
                break;
            case 'admin/social-profiles':
                include SP_PLUGIN_DIR . 'templates/unified/admin/social-profiles.php';
                break;
            case 'admin/appeals':
                include SP_PLUGIN_DIR . 'templates/unified/admin/appeals.php';
                break;
            case 'admin/profile-edits':
                include SP_PLUGIN_DIR . 'templates/unified/admin/profile-edits.php';
                break;
            case 'admin/birthdays':
                include SP_PLUGIN_DIR . 'templates/unified/admin/birthdays.php';
                break;
            case 'admin/birthday-gifts':
                include SP_PLUGIN_DIR . 'templates/unified/admin/birthday-gifts.php';
                break;
            case 'admin/custom-texts':
                include SP_PLUGIN_DIR . 'templates/unified/admin/custom-texts.php';
                break;
            case 'saint-story':
                include SP_PLUGIN_DIR . 'templates/unified/saint-story.php';
                break;
            case 'service-instructions':
                include SP_PLUGIN_DIR . 'templates/unified/service-instructions.php';
                break;
            case 'community':
                include SP_PLUGIN_DIR . 'templates/unified/community.php';
                break;
            case 'social-profile':
                include SP_PLUGIN_DIR . 'templates/unified/social-profile.php';
                break;
            case 'share-points':
                include SP_PLUGIN_DIR . 'templates/unified/share-points.php';
                break;
            case 'quizzes':
                include SP_PLUGIN_DIR . 'templates/unified/quizzes.php';
                break;
            case 'notifications':
                include SP_PLUGIN_DIR . 'templates/unified/notifications.php';
                break;
            case 'appeals':
                include SP_PLUGIN_DIR . 'templates/unified/appeals.php';
                break;
            // Lesson Preparation System (v6.3.0)
            case 'lesson-prep':
                include SP_PLUGIN_DIR . 'templates/unified/lesson-prep.php';
                break;
            case 'lesson-prep-prepare':
                include SP_PLUGIN_DIR . 'templates/unified/lesson-prep-prepare.php';
                break;
            case 'lesson-prep-quiz':
                include SP_PLUGIN_DIR . 'templates/unified/lesson-prep-quiz.php';
                break;
            case 'lesson-prep-view':
                include SP_PLUGIN_DIR . 'templates/unified/lesson-prep-view.php';
                break;
            case 'admin/lesson-prep':
                include SP_PLUGIN_DIR . 'templates/unified/admin/lesson-prep.php';
                break;
            case 'admin/lesson-prep-create':
                include SP_PLUGIN_DIR . 'templates/unified/admin/lesson-prep-create.php';
                break;
            case 'admin/lesson-prep-edit':
                include SP_PLUGIN_DIR . 'templates/unified/admin/lesson-prep-edit.php';
                break;
            case 'admin/lesson-prep-review':
                include SP_PLUGIN_DIR . 'templates/unified/admin/lesson-prep-review.php';
                break;
            case 'admin/lesson-prep-review-detail':
                include SP_PLUGIN_DIR . 'templates/unified/admin/lesson-prep-review-detail.php';
                break;
            case 'admin/lesson-prep-settings':
                include SP_PLUGIN_DIR . 'templates/unified/admin/lesson-prep-settings.php';
                break;
            default:
                include SP_PLUGIN_DIR . 'templates/home.php';
                break;
        }
        ?>
    </div>
    
    <?php wp_footer(); ?>
</body>
</html>
<?php

/**
 * Get page title based on route
 */
function sp_get_page_title($page) {
    $titles = array(
        'home' => __('الرئيسية', 'saint-porphyrius'),
        'register' => __('التسجيل', 'saint-porphyrius'),
        'login' => __('تسجيل الدخول', 'saint-porphyrius'),
        'pending' => __('في انتظار الموافقة', 'saint-porphyrius'),
        'blocked' => __('حساب محظور', 'saint-porphyrius'),
        'dashboard' => __('لوحة التحكم', 'saint-porphyrius'),
        'profile' => __('الملف الشخصي', 'saint-porphyrius'),
        'events' => __('الفعاليات', 'saint-porphyrius'),
        'event-single' => __('تفاصيل الفعالية', 'saint-porphyrius'),
        'points' => __('نقاطي', 'saint-porphyrius'),
        'leaderboard' => __('لوحة المتصدرين', 'saint-porphyrius'),
        // Admin pages
        'admin' => __('لوحة الإدارة', 'saint-porphyrius'),
        'admin/dashboard' => __('لوحة الإدارة', 'saint-porphyrius'),
        'admin/pending' => __('الموافقات المعلقة', 'saint-porphyrius'),
        'admin/members' => __('الأعضاء', 'saint-porphyrius'),
        'admin/events' => __('إدارة الفعاليات', 'saint-porphyrius'),
        'admin/event-types' => __('أنواع الفعاليات', 'saint-porphyrius'),
        'admin/attendance' => __('تسجيل الحضور', 'saint-porphyrius'),
        'admin/excuses' => __('الاعتذارات', 'saint-porphyrius'),
        'admin/points' => __('إدارة النقاط', 'saint-porphyrius'),
        'admin/forbidden' => __('نظام المحروم', 'saint-porphyrius'),
        'share-points' => __('مشاركة النقاط', 'saint-porphyrius'),
        'quizzes' => __('الاختبارات المسيحية', 'saint-porphyrius'),
        'notifications' => __('الإشعارات', 'saint-porphyrius'),
        'admin/quizzes' => __('إدارة الاختبارات', 'saint-porphyrius'),
        'admin/notifications' => __('الإشعارات', 'saint-porphyrius'),
        'admin/pwa-settings' => __('إعدادات التطبيق', 'saint-porphyrius'),
        'admin/seasonal' => __('المظهر والأعياد', 'saint-porphyrius'),
        'admin/service-instructions' => __('تعليمات الخدمة', 'saint-porphyrius'),
        'admin/social-profiles' => __('الملفات الاجتماعية', 'saint-porphyrius'),
        'admin/point-sharing' => __('إعدادات مشاركة النقاط', 'saint-porphyrius'),
        'social-profile' => __('الملف الاجتماعي', 'saint-porphyrius'),
        'appeals' => __('طلب نقاط فعالية', 'saint-porphyrius'),
        'admin/appeals' => __('إدارة طلبات النقاط', 'saint-porphyrius'),
        'admin/profile-edits' => __('طلبات تعديل الملف الشخصي', 'saint-porphyrius'),
        'admin/birthdays' => __('أعياد الميلاد القادمة', 'saint-porphyrius'),
        'admin/birthday-gifts' => __('هدايا عيد الميلاد', 'saint-porphyrius'),
        'admin/custom-texts' => __('النصوص المخصصة', 'saint-porphyrius'),
        // Lesson Preparation System (v6.3.0)
        'lesson-prep' => __('تحضير الدروس', 'saint-porphyrius'),
        'lesson-prep-prepare' => __('تحضير الدرس', 'saint-porphyrius'),
        'lesson-prep-quiz' => __('اختبار الدرس', 'saint-porphyrius'),
        'lesson-prep-view' => __('عرض التحضير', 'saint-porphyrius'),
        'admin/lesson-prep' => __('إدارة الدروس', 'saint-porphyrius'),
        'admin/lesson-prep-create' => __('إنشاء درس جديد', 'saint-porphyrius'),
        'admin/lesson-prep-edit' => __('تعديل درس', 'saint-porphyrius'),
        'admin/lesson-prep-review' => __('مراجعة التحضيرات', 'saint-porphyrius'),
        'admin/lesson-prep-review-detail' => __('تفاصيل المراجعة', 'saint-porphyrius'),
        'admin/lesson-prep-settings' => __('إعدادات نظام التحضير', 'saint-porphyrius'),
    );
    
    return isset($titles[$page]) ? $titles[$page] : $titles['home'];
}
