<?php
/**
 * Saint Porphyrius - Admin: Feasts & Gifts
 *
 * One switch for the Christmas look (on = festive, off = the normal design),
 * and the feast gifts members open for points.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_options')) {
    wp_die(__('غير مسموح لك بالوصول لهذه الصفحة.', 'saint-porphyrius'));
}

$seasonal = SP_Seasonal::get_instance();
$page_url = home_url('/app/admin/seasonal');

// Save. Redirect afterwards: the page <head> and <body> class were built before this
// template ran, so without a fresh request the admin would still see the old look.
if (isset($_POST['sp_seasonal_nonce']) && wp_verify_nonce($_POST['sp_seasonal_nonce'], 'sp_seasonal_settings')) {
    $posted = wp_unslash($_POST);

    if (isset($posted['sp_quick_toggle'])) {
        // The big on/off button: change only the look, leave everything else as saved.
        $current = $seasonal->get_settings();
        $current['theme_enabled'] = $posted['sp_quick_toggle'] === 'on' ? 1 : 0;
        $seasonal->update_settings($current);
        SP_Form_Guard::redirect($page_url, $current['theme_enabled'] ? 'theme_on' : 'theme_off');
    }

    $seasonal->update_settings(array(
        'theme_enabled'  => !empty($posted['theme_enabled']),
        'snow_enabled'   => !empty($posted['snow_enabled']),
        'banner_enabled' => !empty($posted['banner_enabled']),
        'banner_title'   => isset($posted['banner_title']) ? $posted['banner_title'] : '',
        'banner_text'    => isset($posted['banner_text']) ? $posted['banner_text'] : '',
        'gifts'          => isset($posted['gifts']) && is_array($posted['gifts']) ? $posted['gifts'] : array(),
    ));

    SP_Form_Guard::redirect($page_url, 'saved');
}

$notice = SP_Form_Guard::notice(array(
    'saved'     => __('تم حفظ الإعدادات ✅', 'saint-porphyrius'),
    'theme_on'  => __('تم تشغيل شكل العيد 🎄', 'saint-porphyrius'),
    'theme_off' => __('تم الرجوع للشكل العادي', 'saint-porphyrius'),
));

$settings = $seasonal->get_settings();
$theme_on = !empty($settings['theme_enabled']);

$state_labels = array(
    'open'     => array('🟢', __('مفتوحة الآن', 'saint-porphyrius')),
    'upcoming' => array('🕒', __('لم تبدأ بعد', 'saint-porphyrius')),
    'closed'   => array('⚪', __('مغلقة', 'saint-porphyrius')),
);
?>

<!-- Unified Header -->
<div class="sp-unified-header sp-admin-header">
    <div class="sp-header-inner">
        <a href="<?php echo esc_url(home_url('/app/admin')); ?>" class="sp-header-back">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
        </a>
        <h1 class="sp-header-title"><?php _e('الأعياد والهدايا', 'saint-porphyrius'); ?></h1>
        <div class="sp-header-spacer"></div>
    </div>
</div>

<main class="sp-page-content sp-admin-content">

    <?php if ($notice): ?>
    <div class="sp-alert sp-alert-<?php echo esc_attr($notice['type']); ?>" style="margin-bottom: var(--sp-space-lg);">
        <div class="sp-alert-content"><?php echo esc_html($notice['message']); ?></div>
    </div>
    <?php endif; ?>

    <!-- The one big switch -->
    <form method="post" class="sp-admin-card" style="text-align: center; background: <?php echo $theme_on ? 'linear-gradient(135deg, #7F1D1D 0%, #B91C1C 60%, #14532D 140%)' : 'var(--sp-bg-card)'; ?>; color: <?php echo $theme_on ? '#fff' : 'inherit'; ?>;">
        <?php wp_nonce_field('sp_seasonal_settings', 'sp_seasonal_nonce'); ?>
        <div style="font-size: 3rem; line-height: 1;"><?php echo $theme_on ? '🎄' : '🏠'; ?></div>
        <h2 style="margin: var(--sp-space-sm) 0 4px; font-size: 1.2rem; color: inherit;">
            <?php echo $theme_on ? esc_html__('شكل عيد الميلاد شغّال', 'saint-porphyrius') : esc_html__('الشكل العادي شغّال', 'saint-porphyrius'); ?>
        </h2>
        <p style="margin: 0 0 var(--sp-space-md); font-size: 0.85rem; opacity: 0.9; line-height: 1.8;">
            <?php echo $theme_on
                ? esc_html__('الأعضاء شايفين ألوان العيد والثلج والزينة. اضغط للرجوع للتصميم العادي في أي وقت.', 'saint-porphyrius')
                : esc_html__('اضغط لتشغيل ألوان العيد والثلج والزينة لكل الأعضاء. تقدر ترجع للتصميم العادي بضغطة.', 'saint-porphyrius'); ?>
        </p>
        <button type="submit" name="sp_quick_toggle" value="<?php echo $theme_on ? 'off' : 'on'; ?>" class="sp-btn sp-btn-block" style="font-size: 1.05rem; padding: var(--sp-space-md); <?php echo $theme_on ? 'background: #fff; color: #7F1D1D;' : 'background: linear-gradient(135deg, #DC2626, #991B1B); color: #fff;'; ?>">
            <?php echo $theme_on ? esc_html__('↩️ ارجع للشكل العادي', 'saint-porphyrius') : esc_html__('🎄 شغّل شكل العيد', 'saint-porphyrius'); ?>
        </button>
    </form>

    <form method="post" style="margin-top: var(--sp-space-lg);">
        <?php wp_nonce_field('sp_seasonal_settings', 'sp_seasonal_nonce'); ?>

        <!-- Look details -->
        <div class="sp-admin-card">
            <h3 style="margin: 0 0 var(--sp-space-md);">🎨 <?php _e('تفاصيل الشكل', 'saint-porphyrius'); ?></h3>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label">
                    <input type="checkbox" name="theme_enabled" value="1" <?php checked($settings['theme_enabled'], 1); ?>>
                    <?php _e('تشغيل شكل العيد (ألوان وزينة)', 'saint-porphyrius'); ?>
                </label>
            </div>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label">
                    <input type="checkbox" name="snow_enabled" value="1" <?php checked($settings['snow_enabled'], 1); ?>>
                    <?php _e('الثلج المتساقط ❄️', 'saint-porphyrius'); ?>
                </label>
                <p style="margin: 4px 0 0; font-size: 0.75rem; color: var(--sp-text-muted);">
                    <?php _e('يتوقف تلقائياً على الأجهزة التي تطلب تقليل الحركة.', 'saint-porphyrius'); ?>
                </p>
            </div>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label">
                    <input type="checkbox" name="banner_enabled" value="1" <?php checked($settings['banner_enabled'], 1); ?>>
                    <?php _e('رسالة التهنئة في الصفحة الرئيسية', 'saint-porphyrius'); ?>
                </label>
            </div>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label"><?php _e('عنوان التهنئة', 'saint-porphyrius'); ?></label>
                <input type="text" name="banner_title" class="sp-form-input" maxlength="80" value="<?php echo esc_attr($settings['banner_title']); ?>">
            </div>

            <div>
                <label class="sp-form-label"><?php _e('نص التهنئة', 'saint-porphyrius'); ?></label>
                <input type="text" name="banner_text" class="sp-form-input" maxlength="160" value="<?php echo esc_attr($settings['banner_text']); ?>">
            </div>
        </div>

        <!-- Gifts -->
        <?php foreach ($settings['gifts'] as $key => $gift):
            $state = $seasonal->get_gift_state($gift);
            $claims = $seasonal->get_claim_count($key);
        ?>
        <div class="sp-admin-card" style="margin-top: var(--sp-space-md);">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: var(--sp-space-sm); margin-bottom: var(--sp-space-md); flex-wrap: wrap;">
                <h3 style="margin: 0;"><?php echo esc_html($gift['icon'] . ' ' . $gift['title']); ?></h3>
                <span style="font-size: 0.8rem; font-weight: 700; padding: 4px 10px; border-radius: 999px; background: var(--sp-bg-primary);">
                    <?php echo esc_html($state_labels[$state][0] . ' ' . $state_labels[$state][1]); ?>
                    · <?php printf(esc_html__('%d فتحوها', 'saint-porphyrius'), (int) $claims); ?>
                </span>
            </div>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label">
                    <input type="checkbox" name="gifts[<?php echo esc_attr($key); ?>][enabled]" value="1" <?php checked($gift['enabled'], 1); ?>>
                    <?php _e('تفعيل الهدية', 'saint-porphyrius'); ?>
                </label>
            </div>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label"><?php _e('اسم الهدية', 'saint-porphyrius'); ?></label>
                <input type="text" name="gifts[<?php echo esc_attr($key); ?>][title]" class="sp-form-input" maxlength="60" value="<?php echo esc_attr($gift['title']); ?>">
            </div>

            <div style="margin-bottom: var(--sp-space-md);">
                <label class="sp-form-label"><?php _e('الرسالة', 'saint-porphyrius'); ?></label>
                <input type="text" name="gifts[<?php echo esc_attr($key); ?>][message]" class="sp-form-input" maxlength="160" value="<?php echo esc_attr($gift['message']); ?>">
            </div>

            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: var(--sp-space-sm);">
                <div>
                    <label class="sp-form-label"><?php _e('النقاط', 'saint-porphyrius'); ?></label>
                    <input type="number" name="gifts[<?php echo esc_attr($key); ?>][points]" class="sp-form-input" min="0" max="100000" value="<?php echo esc_attr($gift['points']); ?>">
                </div>
                <div>
                    <label class="sp-form-label"><?php _e('من يوم', 'saint-porphyrius'); ?></label>
                    <input type="date" name="gifts[<?php echo esc_attr($key); ?>][starts]" class="sp-form-input" value="<?php echo esc_attr($gift['starts']); ?>" dir="ltr">
                </div>
                <div>
                    <label class="sp-form-label"><?php _e('إلى يوم', 'saint-porphyrius'); ?></label>
                    <input type="date" name="gifts[<?php echo esc_attr($key); ?>][ends]" class="sp-form-input" value="<?php echo esc_attr($gift['ends']); ?>" dir="ltr">
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="sp-admin-card" style="margin-top: var(--sp-space-md); background: linear-gradient(135deg, #EFF6FF 0%, #DBEAFE 100%); border: 1px solid #93C5FD;">
            <ul style="margin: 0; padding-right: var(--sp-space-lg); font-size: 0.85rem; line-height: 1.9; color: #1E40AF;">
                <li><?php _e('كل عضو يفتح كل هدية مرة واحدة فقط، من بطاقة الهدية في الصفحة الرئيسية.', 'saint-porphyrius'); ?></li>
                <li><?php _e('يوم فتح الهدية يوصل لكل الأعضاء إشعار تلقائي مرة واحدة.', 'saint-porphyrius'); ?></li>
                <li><?php _e('الهدايا تعمل حتى لو شكل العيد مقفول.', 'saint-porphyrius'); ?></li>
                <li><?php _e('المسؤولون والخدام خارج نظام النقاط، فلا تظهر لهم الهدايا.', 'saint-porphyrius'); ?></li>
            </ul>
        </div>

        <div style="margin-top: var(--sp-space-lg);">
            <button type="submit" class="sp-btn sp-btn-primary sp-btn-block" style="font-size: 1.1rem; padding: var(--sp-space-md);">
                💾 <?php _e('حفظ الإعدادات', 'saint-porphyrius'); ?>
            </button>
        </div>
    </form>
</main>
