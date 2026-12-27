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

    if (isset($posted['sp_look_set'])) {
        // Switch the look for everybody; everything else stays as saved.
        if ($seasonal->set_theme(sanitize_key($posted['sp_look_set']))) {
            $seasonal->set_preview(get_current_user_id(), '');
            SP_Form_Guard::redirect($page_url, 'look_set');
        }
        SP_Form_Guard::redirect($page_url, 'look_bad', 'error');
    }

    if (isset($posted['sp_look_preview'])) {
        // Try a look on this admin's own screen only.
        $seasonal->set_preview(get_current_user_id(), sanitize_key($posted['sp_look_preview']));
        SP_Form_Guard::redirect($page_url, $posted['sp_look_preview'] === '' ? 'preview_off' : 'preview_on');
    }

    $seasonal->update_settings(array(
        'theme'          => $seasonal->get_saved_theme(),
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
    'look_set'    => __('تم تغيير شكل التطبيق لكل الأعضاء ✅', 'saint-porphyrius'),
    'look_bad'    => __('الشكل ده مش موجود', 'saint-porphyrius'),
    'preview_on'  => __('الشكل ده ظاهر على شاشتك إنت بس 👁️', 'saint-porphyrius'),
    'preview_off' => __('رجعت تشوف نفس الشكل اللي الأعضاء شايفينه', 'saint-porphyrius'),
));

$settings      = $seasonal->get_settings();
$saved_theme   = $seasonal->get_saved_theme();
$preview_theme = $seasonal->get_preview();
$theme_on      = $saved_theme === 'christmas';

$looks = array(
    'original' => array(
        'name'   => __('الشكل الأصلي', 'saint-porphyrius'),
        'desc'   => __('التصميم المعتاد للتطبيق زي ما هو.', 'saint-porphyrius'),
        'icon'   => '🏠',
        'swatch' => 'linear-gradient(180deg, #FFFFFF 0%, #F8FAFC 100%)',
        'chip'   => '#D4A12A',
    ),
    'premium' => array(
        'name'   => __('الشكل الجديد (الذهبي)', 'saint-porphyrius'),
        'desc'   => __('تصميم جديد بألوان الشعار: كروت وأيقونات جديدة، شريط تنقل عائم، وحركات خفيفة زي تطبيقات الموبايل.', 'saint-porphyrius'),
        'icon'   => '✨',
        'swatch' => 'linear-gradient(160deg, #3A2710 0%, #1E1408 100%)',
        'chip'   => 'linear-gradient(90deg, #F2D388, #D4A12A)',
    ),
    'christmas' => array(
        'name'   => __('شكل عيد الميلاد', 'saint-porphyrius'),
        'desc'   => __('ألوان العيد والثلج والزينة.', 'saint-porphyrius'),
        'icon'   => '🎄',
        'swatch' => 'linear-gradient(160deg, #7F1D1D 0%, #B91C1C 60%, #14532D 130%)',
        'chip'   => '#FCD34D',
    ),
);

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
        <h1 class="sp-header-title"><?php _e('المظهر والأعياد', 'saint-porphyrius'); ?></h1>
        <div class="sp-header-spacer"></div>
    </div>
</div>

<main class="sp-page-content sp-admin-content">

    <?php if ($notice): ?>
    <div class="sp-alert sp-alert-<?php echo esc_attr($notice['type']); ?>" style="margin-bottom: var(--sp-space-lg);">
        <div class="sp-alert-content"><?php echo esc_html($notice['message']); ?></div>
    </div>
    <?php endif; ?>

    <!-- The look of the app: one of three -->
    <div class="sp-admin-card sp-look-picker">
        <h3 style="margin: 0 0 4px;">🎨 <?php _e('شكل التطبيق', 'saint-porphyrius'); ?></h3>
        <p style="margin: 0 0 var(--sp-space-md); font-size: 0.8rem; color: var(--sp-text-secondary); line-height: 1.8;">
            <?php _e('اختر الشكل اللي كل الأعضاء هيشوفوه. تقدر تجرّب أي شكل على شاشتك إنت بس قبل ما تفعّله للجميع، وترجع للأصلي في أي وقت.', 'saint-porphyrius'); ?>
        </p>

        <?php if ($preview_theme !== ''): ?>
        <form method="post" class="sp-look-preview-bar">
            <?php wp_nonce_field('sp_seasonal_settings', 'sp_seasonal_nonce'); ?>
            <span>👁️ <?php printf(esc_html__('إنت بتجرّب «%1$s» على شاشتك بس. الأعضاء شايفين «%2$s».', 'saint-porphyrius'), esc_html($looks[$preview_theme]['name']), esc_html($looks[$saved_theme]['name'])); ?></span>
            <button type="submit" name="sp_look_preview" value="" class="sp-btn sp-btn-sm sp-btn-outline"><?php _e('إنهاء التجربة', 'saint-porphyrius'); ?></button>
        </form>
        <?php endif; ?>

        <div class="sp-look-list">
            <?php foreach ($looks as $look_key => $look): $is_live = $saved_theme === $look_key; $is_preview = $preview_theme === $look_key; ?>
            <form method="post" class="sp-look-option<?php echo $is_live ? ' is-live' : ''; ?><?php echo $is_preview ? ' is-preview' : ''; ?>">
                <?php wp_nonce_field('sp_seasonal_settings', 'sp_seasonal_nonce'); ?>
                <div class="sp-look-swatch" style="background: <?php echo esc_attr($look['swatch']); ?>;" aria-hidden="true">
                    <span style="background: <?php echo esc_attr($look['chip']); ?>;"></span>
                    <i><?php echo esc_html($look['icon']); ?></i>
                </div>
                <div class="sp-look-text">
                    <strong><?php echo esc_html($look['name']); ?></strong>
                    <?php if ($is_live): ?><em class="sp-look-badge"><?php _e('مفعّل للجميع', 'saint-porphyrius'); ?></em><?php endif; ?>
                    <?php if ($is_preview): ?><em class="sp-look-badge sp-look-badge-preview"><?php _e('تجربة على شاشتك', 'saint-porphyrius'); ?></em><?php endif; ?>
                    <p><?php echo esc_html($look['desc']); ?></p>
                    <?php if (!$is_live): ?>
                    <div class="sp-look-actions">
                        <button type="submit" name="sp_look_set" value="<?php echo esc_attr($look_key); ?>" class="sp-btn sp-btn-sm sp-btn-primary" onclick="return confirm('<?php echo esc_js(sprintf(__('تفعيل «%s» لكل الأعضاء؟', 'saint-porphyrius'), $look['name'])); ?>');"><?php _e('فعّله للجميع', 'saint-porphyrius'); ?></button>
                        <?php if (!$is_preview): ?>
                        <button type="submit" name="sp_look_preview" value="<?php echo esc_attr($look_key); ?>" class="sp-btn sp-btn-sm sp-btn-outline"><?php _e('جرّبه على شاشتي', 'saint-porphyrius'); ?></button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </form>
            <?php endforeach; ?>
        </div>
    </div>

    <style>
    .sp-look-list { display: grid; gap: 12px; }
    .sp-look-option { display: flex; gap: 14px; align-items: flex-start; padding: 14px; border: 2px solid var(--sp-border); border-radius: 16px; background: var(--sp-bg-card); margin: 0; }
    .sp-look-option.is-live { border-color: var(--sp-primary); box-shadow: 0 0 0 3px var(--sp-primary-50); }
    .sp-look-option.is-preview { border-style: dashed; border-color: var(--sp-info, #3B82F6); }
    .sp-look-swatch { position: relative; flex: 0 0 64px; width: 64px; height: 92px; border-radius: 14px; overflow: hidden; box-shadow: 0 4px 12px rgba(0,0,0,.14); }
    .sp-look-swatch span { position: absolute; left: 8px; right: 8px; bottom: 8px; height: 14px; border-radius: 8px; }
    .sp-look-swatch i { position: absolute; inset: 10px 0 auto; text-align: center; font-style: normal; font-size: 26px; line-height: 1; }
    .sp-look-text { flex: 1; min-width: 0; }
    .sp-look-text strong { font-size: 1rem; color: var(--sp-text-primary); }
    .sp-look-text p { margin: 4px 0 0; font-size: 0.8rem; line-height: 1.7; color: var(--sp-text-secondary); }
    .sp-look-badge { display: inline-block; margin-inline-start: 6px; padding: 2px 10px; border-radius: 999px; font-style: normal; font-size: 0.7rem; font-weight: 700; background: var(--sp-success-light, #D1FAE5); color: #065F46; vertical-align: middle; }
    .sp-look-badge-preview { background: var(--sp-info-light, #DBEAFE); color: #1E40AF; }
    .sp-look-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .sp-look-preview-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; margin: 0 0 12px; padding: 10px 12px; border-radius: 12px; background: var(--sp-info-light, #DBEAFE); color: #1E3A8A; font-size: 0.8rem; line-height: 1.7; }
    </style>

    <form method="post" style="margin-top: var(--sp-space-lg);">
        <?php wp_nonce_field('sp_seasonal_settings', 'sp_seasonal_nonce'); ?>

        <!-- Look details -->
        <div class="sp-admin-card">
            <h3 style="margin: 0 0 var(--sp-space-md);">🎄 <?php _e('تفاصيل شكل عيد الميلاد', 'saint-porphyrius'); ?></h3>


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
