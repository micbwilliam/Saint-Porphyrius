<?php
/**
 * Saint Porphyrius - Admin: edit the service instructions
 *
 * The text members read under "الخدمة والنظام" used to live in the code. It is
 * edited here now, and saving can tell every member that it changed.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!current_user_can('manage_options')) {
    wp_die(__('غير مسموح لك بالوصول لهذه الصفحة.', 'saint-porphyrius'));
}

$gamification = SP_Gamification::get_instance();
$page_url     = home_url('/app/admin/service-instructions');

if (isset($_POST['sp_instructions_nonce']) && wp_verify_nonce($_POST['sp_instructions_nonce'], 'sp_service_instructions')) {
    $posted = wp_unslash($_POST);

    if (!empty($posted['sp_restore_default'])) {
        $gamification->reset_service_instructions();
        SP_Form_Guard::redirect($page_url, 'restored');
    }

    $saved = $gamification->update_service_instructions(array(
        'title'    => isset($posted['title']) ? $posted['title'] : '',
        'subtitle' => isset($posted['subtitle']) ? $posted['subtitle'] : '',
        'content'  => isset($posted['content']) ? $posted['content'] : '',
    ));

    if (is_wp_error($saved)) {
        SP_Form_Guard::redirect($page_url, 'empty', 'error');
    }

    if (!empty($posted['notify_members'])) {
        $gamification->announce_service_instructions_update(isset($posted['notify_text']) ? $posted['notify_text'] : '');
        SP_Form_Guard::redirect($page_url, 'saved_notified');
    }

    SP_Form_Guard::redirect($page_url, 'saved');
}

$notice = SP_Form_Guard::notice(array(
    'saved'          => __('تم حفظ التعليمات ✅', 'saint-porphyrius'),
    'saved_notified' => __('تم حفظ التعليمات وإرسال إشعار لكل الأعضاء 🔔', 'saint-porphyrius'),
    'restored'       => __('تم الرجوع للنص الأصلي', 'saint-porphyrius'),
    'empty'          => __('النص فاضي — اكتب التعليمات الأول', 'saint-porphyrius'),
));

$instructions = $gamification->get_service_instructions();
$is_custom    = $gamification->has_custom_service_instructions();
?>

<div class="sp-unified-header sp-admin-header">
    <div class="sp-header-inner">
        <a href="<?php echo esc_url(home_url('/app/admin')); ?>" class="sp-header-back">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
        </a>
        <h1 class="sp-header-title"><?php _e('تعليمات الخدمة', 'saint-porphyrius'); ?></h1>
        <div class="sp-header-spacer"></div>
    </div>
</div>

<main class="sp-page-content sp-admin-content">
    <?php if ($notice): ?>
        <div class="sp-alert sp-alert-<?php echo esc_attr($notice['type']); ?>"><?php echo esc_html($notice['message']); ?></div>
    <?php endif; ?>

    <div class="sp-admin-card">
        <p style="margin: 0 0 12px; font-size: 0.9rem; color: var(--sp-text-secondary);">
            <?php _e('ده النص اللي الأعضاء بيقروه في صفحة "الخدمة والنظام". عدّله زي ما تحب واحفظ.', 'saint-porphyrius'); ?>
            <?php if (!empty($instructions['updated_at'])): ?>
                <br><small><?php printf(esc_html__('آخر تعديل: %s', 'saint-porphyrius'), esc_html(date_i18n('j F Y - g:i a', strtotime($instructions['updated_at'])))); ?></small>
            <?php endif; ?>
        </p>

        <form method="post" class="sp-admin-form" id="sp-instructions-form">
            <?php wp_nonce_field('sp_service_instructions', 'sp_instructions_nonce'); ?>

            <div class="sp-form-group">
                <label class="sp-form-label"><?php _e('العنوان', 'saint-porphyrius'); ?></label>
                <input type="text" name="title" class="sp-form-input" maxlength="120" required value="<?php echo esc_attr($instructions['title']); ?>">
            </div>

            <div class="sp-form-group">
                <label class="sp-form-label"><?php _e('العنوان الفرعي', 'saint-porphyrius'); ?></label>
                <input type="text" name="subtitle" class="sp-form-input" maxlength="160" value="<?php echo esc_attr($instructions['subtitle']); ?>">
            </div>

            <div class="sp-form-group">
                <label class="sp-form-label"><?php _e('نص التعليمات', 'saint-porphyrius'); ?></label>
                <div class="sp-rte-toolbar" id="sp-rte-toolbar">
                    <button type="button" data-cmd="formatBlock" data-val="h3" title="<?php esc_attr_e('عنوان', 'saint-porphyrius'); ?>">H</button>
                    <button type="button" data-cmd="formatBlock" data-val="p" title="<?php esc_attr_e('فقرة', 'saint-porphyrius'); ?>">¶</button>
                    <button type="button" data-cmd="bold" title="<?php esc_attr_e('عريض', 'saint-porphyrius'); ?>"><b>B</b></button>
                    <button type="button" data-cmd="insertUnorderedList" title="<?php esc_attr_e('قائمة نقاط', 'saint-porphyrius'); ?>">•</button>
                    <button type="button" data-cmd="insertOrderedList" title="<?php esc_attr_e('قائمة مرقمة', 'saint-porphyrius'); ?>">1.</button>
                    <button type="button" data-cmd="insertHorizontalRule" title="<?php esc_attr_e('خط فاصل', 'saint-porphyrius'); ?>">―</button>
                    <button type="button" data-cmd="removeFormat" title="<?php esc_attr_e('إزالة التنسيق', 'saint-porphyrius'); ?>">✕</button>
                </div>
                <div class="sp-rte sp-story-content" id="sp-rte" contenteditable="true" dir="rtl"><?php echo wp_kses_post($instructions['content']); ?></div>
                <textarea name="content" id="sp-rte-source" hidden><?php echo esc_textarea($instructions['content']); ?></textarea>
                <small class="sp-form-hint"><?php _e('اكتب مباشرة في المربع. استخدم الأزرار للعناوين والقوائم.', 'saint-porphyrius'); ?></small>
            </div>

            <div class="sp-form-group" style="background: var(--sp-background, #F9FAFB); border-radius: 12px; padding: 12px;">
                <label class="sp-checkbox-wrapper">
                    <input type="checkbox" name="notify_members" value="1" id="sp-instr-notify" checked>
                    <span class="sp-checkbox-label">🔔 <?php _e('أرسل إشعار لكل الأعضاء إن التعليمات اتحدثت', 'saint-porphyrius'); ?></span>
                </label>
                <input type="text" name="notify_text" id="sp-instr-notify-text" class="sp-form-input" maxlength="200" style="margin-top: 10px;"
                       placeholder="<?php esc_attr_e('نص الإشعار (اختياري) — مثال: اتغيرت مواعيد الحضور، اقرأ التعليمات الجديدة', 'saint-porphyrius'); ?>">
            </div>

            <button type="submit" class="sp-btn sp-btn-primary sp-btn-block"><?php _e('حفظ التعليمات', 'saint-porphyrius'); ?></button>

            <a href="<?php echo esc_url(home_url('/app/service-instructions')); ?>" class="sp-btn sp-btn-outline sp-btn-block" style="margin-top: 8px;">
                👁️ <?php _e('شوف الصفحة زي ما الأعضاء بيشوفوها', 'saint-porphyrius'); ?>
            </a>
        </form>

        <?php if ($is_custom): ?>
        <form method="post" style="margin-top: 16px;" onsubmit="return confirm('<?php echo esc_js(__('هترجع للنص الأصلي وتمسح تعديلاتك. متأكد؟', 'saint-porphyrius')); ?>');">
            <?php wp_nonce_field('sp_service_instructions', 'sp_instructions_nonce'); ?>
            <input type="hidden" name="sp_restore_default" value="1">
            <button type="submit" class="sp-btn sp-btn-sm sp-btn-outline" style="color: var(--sp-error, #DC2626); border-color: var(--sp-error, #DC2626);">
                <?php _e('الرجوع للنص الأصلي', 'saint-porphyrius'); ?>
            </button>
        </form>
        <?php endif; ?>
    </div>

    <p style="font-size: 0.8rem; color: var(--sp-text-secondary); padding: 0 4px;">
        <?php _e('ملحوظة: أسئلة اختبار التعليمات ثابتة ومش بتتغير من هنا. لو غيّرت قاعدة في النص، راجع إن الأسئلة لسه مناسبة.', 'saint-porphyrius'); ?>
    </p>
</main>

<style>
.sp-rte-toolbar { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; position: sticky; top: 60px; z-index: 5; background: #fff; padding: 6px 0; }
.sp-rte-toolbar button { min-width: 42px; height: 40px; border-radius: 10px; border: 1px solid var(--sp-border, #E5E7EB); background: #fff; font-size: 1rem; font-weight: 700; cursor: pointer; }
.sp-rte-toolbar button:active { background: var(--sp-primary-50, #FEF7E0); }
.sp-rte { min-height: 320px; max-height: 60vh; overflow-y: auto; border: 2px solid var(--sp-border, #E5E7EB); border-radius: 12px; padding: 14px; background: #fff; line-height: 1.8; outline: none; }
.sp-rte:focus { border-color: var(--sp-primary, #D4A12A); }
</style>
<script>
(function () {
    var box = document.getElementById('sp-rte');
    var source = document.getElementById('sp-rte-source');
    var form = document.getElementById('sp-instructions-form');
    var toolbar = document.getElementById('sp-rte-toolbar');
    if (!box || !source || !form) return;

    toolbar.addEventListener('mousedown', function (e) { if (e.target.closest('button')) e.preventDefault(); });
    toolbar.addEventListener('click', function (e) {
        var btn = e.target.closest('button');
        if (!btn) return;
        box.focus();
        try { document.execCommand(btn.getAttribute('data-cmd'), false, btn.getAttribute('data-val') || null); } catch (err) {}
    });
    // Pasting from elsewhere brings fonts and colours with it: keep the words only.
    box.addEventListener('paste', function (e) {
        var text = (e.clipboardData || window.clipboardData).getData('text/plain');
        if (typeof text !== 'string') return;
        e.preventDefault();
        try { document.execCommand('insertText', false, text); } catch (err) {}
    });
    form.addEventListener('submit', function (e) {
        source.value = box.innerHTML;
        if (!box.textContent.trim()) { e.preventDefault(); window.alert('النص فاضي — اكتب التعليمات الأول'); return; }
        if (form.getAttribute('data-sent')) { e.preventDefault(); return; }
        form.setAttribute('data-sent', '1');
    });
    var notify = document.getElementById('sp-instr-notify');
    var notifyText = document.getElementById('sp-instr-notify-text');
    notify.addEventListener('change', function () { notifyText.style.display = notify.checked ? '' : 'none'; });
})();
</script>
