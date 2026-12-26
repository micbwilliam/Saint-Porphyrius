<?php
/**
 * Saint Porphyrius - Admin Points (Mobile)
 * Manage member points, adjustments, and history
 */

if (!defined('ABSPATH')) {
    exit;
}

$points_handler = SP_Points::get_instance();
$message = '';
$message_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_points_action'])) {
    if (!wp_verify_nonce($_POST['_wpnonce'], 'sp_points_action')) {
        $message = __('خطأ في التحقق', 'saint-porphyrius');
        $message_type = 'error';
    } else {
        $action = sanitize_text_field($_POST['sp_points_action']);
        
        if ($action === 'adjust' && !empty($_POST['user_id']) && isset($_POST['points'])) {
            // The form token is single-use: this page renders the POST result inline rather
            // than redirecting, so a refresh or Back resubmits the same body. Keying the
            // award on the token makes the replay a no-op instead of a second adjustment.
            $submitted_token = sanitize_key($_POST['sp_form_token'] ?? '');

            $result = $points_handler->adjust(
                absint($_POST['user_id']),
                intval($_POST['points']),
                sanitize_textarea_field($_POST['description'] ?? ''),
                $submitted_token ? SP_Points::make_dedupe_key('adjust', $submitted_token) : null
            );

            if (is_wp_error($result)) {
                $message = $result->get_error_message();
                $message_type = 'error';
            } elseif (!empty($result['duplicate'])) {
                $message = __('تم تنفيذ هذا التعديل بالفعل', 'saint-porphyrius');
                $message_type = 'warning';
            } else {
                $message = __('تم تعديل النقاط بنجاح', 'saint-porphyrius');
                $message_type = 'success';
            }
        }

        if ($action === 'adjust_all' && current_user_can('manage_options')) {
            $bulk_amount = absint($_POST['points'] ?? 0);
            $bulk_mode   = (isset($_POST['bulk_mode']) && $_POST['bulk_mode'] === 'deduct') ? 'deduct' : 'add';

            $result = $points_handler->adjust_all(
                $bulk_mode === 'deduct' ? -$bulk_amount : $bulk_amount,
                array(
                    'title'   => sanitize_text_field(wp_unslash($_POST['bulk_title'] ?? '')),
                    'message' => sanitize_textarea_field(wp_unslash($_POST['bulk_message'] ?? '')),
                    'icon'    => sanitize_text_field(wp_unslash($_POST['bulk_icon'] ?? '')),
                    'notify'  => !empty($_POST['bulk_notify']),
                    'token'   => sanitize_key($_POST['sp_form_token'] ?? ''),
                    'user_ids' => (isset($_POST['bulk_target']) && $_POST['bulk_target'] === 'selected')
                        ? array_map('absint', (array) ($_POST['bulk_users'] ?? array()))
                        : null,
                )
            );

            if (is_wp_error($result)) {
                $message = $result->get_error_message();
                $message_type = 'error';
            } elseif ($result['changed'] === 0) {
                $message = __('تم تنفيذ هذا التعديل بالفعل', 'saint-porphyrius');
                $message_type = 'warning';
            } else {
                $message = sprintf(
                    $bulk_mode === 'deduct'
                        ? __('تم خصم %1$d نقطة من %2$d عضو', 'saint-porphyrius')
                        : __('تم إضافة %1$d نقطة لـ %2$d عضو', 'saint-porphyrius'),
                    $bulk_amount,
                    $result['changed']
                );
                if (!empty($_POST['bulk_notify'])) {
                    $message .= ' — ' . __('وتم إرسال الإشعار 🔔', 'saint-porphyrius');
                }
                $message_type = 'success';
            }
        }
    }
}

// Get selected user for history view
$selected_user_id = isset($_GET['user_id']) ? absint($_GET['user_id']) : 0;
$selected_user = $selected_user_id ? get_user_by('id', $selected_user_id) : null;

// Get stats
$stats = $points_handler->get_summary_stats();
$leaderboard = $points_handler->get_leaderboard(10);

// Get all members for dropdown
$all_members = get_users(array('role' => 'sp_member', 'orderby' => 'display_name'));

// Get history for selected user
$user_history = array();
if ($selected_user) {
    $user_history = $points_handler->get_history($selected_user_id, array('limit' => 50));
}

$reason_types = SP_Points::get_reason_types();

// Fresh per render, so a replayed POST always carries a token that was already spent.
$form_token = wp_generate_uuid4();
?>

<!-- Admin Header -->
<div class="sp-unified-header sp-admin-header">
    <div class="sp-header-inner">
        <a href="<?php echo $selected_user ? home_url('/app/admin/points') : home_url('/app/admin'); ?>" class="sp-header-back">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
        </a>
        <h1 class="sp-header-title">
            <?php echo $selected_user ? __('سجل النقاط', 'saint-porphyrius') : __('إدارة النقاط', 'saint-porphyrius'); ?>
        </h1>
        <div class="sp-header-spacer"></div>
    </div>
</div>

<!-- Main Content -->
<main class="sp-page-content sp-admin-content">
    <?php if ($message): ?>
        <div class="sp-alert sp-alert-<?php echo esc_attr($message_type); ?>">
            <?php echo esc_html($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($selected_user): ?>
        <!-- User Points History -->
        <?php 
        $first_name = $selected_user->first_name;
        $middle_name = get_user_meta($selected_user_id, 'sp_middle_name', true);
        $full_name = trim($first_name . ' ' . $middle_name) ?: $selected_user->display_name;
        $balance = $points_handler->get_balance($selected_user_id);
        ?>
        
        <div class="sp-points-user-header">
            <a href="<?php echo esc_url(sp_profile_url($selected_user_id)); ?>" class="sp-profile-link sp-points-user-avatar">
                <?php echo sp_render_avatar($selected_user_id, mb_substr($full_name, 0, 1)); ?>
            </a>
            <div class="sp-points-user-info">
                <h3><a href="<?php echo esc_url(sp_profile_url($selected_user_id)); ?>" class="sp-profile-link"><?php echo esc_html($full_name); ?></a></h3>
                <span class="sp-points-user-email"><?php echo esc_html($selected_user->user_email); ?></span>
            </div>
            <div class="sp-points-user-balance">
                <span class="value"><?php echo esc_html($balance); ?></span>
                <span class="label"><?php _e('نقطة', 'saint-porphyrius'); ?></span>
            </div>
        </div>
        
        <!-- Quick Adjustment -->
        <div class="sp-admin-card">
            <h4><?php _e('تعديل سريع', 'saint-porphyrius'); ?></h4>
            <form method="post" class="sp-quick-adjust-form">
                <?php wp_nonce_field('sp_points_action'); ?>
                <input type="hidden" name="sp_form_token" value="<?php echo esc_attr($form_token); ?>">
                <input type="hidden" name="sp_points_action" value="adjust">
                <input type="hidden" name="user_id" value="<?php echo esc_attr($selected_user_id); ?>">
                
                <div class="sp-quick-adjust-row">
                    <input type="number" name="points" placeholder="<?php _e('النقاط (سالب للخصم)', 'saint-porphyrius'); ?>" required class="sp-form-input">
                    <button type="submit" class="sp-btn sp-btn-primary"><?php _e('تعديل', 'saint-porphyrius'); ?></button>
                </div>
                <input type="text" name="description" placeholder="<?php _e('السبب (اختياري)', 'saint-porphyrius'); ?>" class="sp-form-input">
            </form>
        </div>
        
        <!-- Points History -->
        <div class="sp-section">
            <div class="sp-section-header">
                <h3 class="sp-section-title"><?php _e('سجل النقاط', 'saint-porphyrius'); ?></h3>
            </div>
            
            <?php if (empty($user_history)): ?>
                <div class="sp-empty-state">
                    <div class="sp-empty-icon">📊</div>
                    <h3><?php _e('لا يوجد سجل', 'saint-porphyrius'); ?></h3>
                </div>
            <?php else: ?>
                <div class="sp-points-history-list">
                    <?php foreach ($user_history as $entry): 
                        $is_positive = $entry->points >= 0;
                        $entry_type = !empty($entry->type) ? $entry->type : ($is_positive ? 'reward' : 'penalty');
                        $type_info = isset($reason_types[$entry_type]) ? $reason_types[$entry_type] : null;
                        $type_label = $type_info ? $type_info['label_ar'] : ucfirst($entry_type ?: 'غير معروف');
                        $type_color = $type_info && isset($type_info['color']) ? $type_info['color'] : '#6B7280';
                    ?>
                        <div class="sp-points-history-item">
                            <div class="sp-points-history-icon <?php echo $is_positive ? 'positive' : 'negative'; ?>">
                                <?php echo $is_positive ? '+' : '-'; ?>
                            </div>
                            <div class="sp-points-history-content">
                                <span class="sp-points-history-type" style="background: <?php echo esc_attr($type_color); ?>15; color: <?php echo esc_attr($type_color); ?>;">
                                    <?php echo esc_html($type_label); ?>
                                </span>
                                <?php if (!empty($entry->reason)): ?>
                                    <span class="sp-points-history-reason"><?php echo esc_html($entry->reason); ?></span>
                                <?php endif; ?>
                                <span class="sp-points-history-date"><?php echo esc_html(date_i18n('j M Y - g:i a', strtotime($entry->created_at))); ?></span>
                            </div>
                            <div class="sp-points-history-value <?php echo $is_positive ? 'positive' : 'negative'; ?>">
                                <?php echo $is_positive ? '+' : ''; ?><?php echo esc_html($entry->points); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
    <?php else: ?>
        <!-- Points Overview -->
        
        <!-- Stats Cards -->
        <div class="sp-points-stats-grid">
            <div class="sp-points-stat-card">
                <span class="sp-points-stat-icon positive">+</span>
                <div class="sp-points-stat-info">
                    <span class="sp-points-stat-value"><?php echo esc_html($stats->total_awarded ?? 0); ?></span>
                    <span class="sp-points-stat-label"><?php _e('إجمالي المكافآت', 'saint-porphyrius'); ?></span>
                </div>
            </div>
            <div class="sp-points-stat-card">
                <span class="sp-points-stat-icon negative">-</span>
                <div class="sp-points-stat-info">
                    <span class="sp-points-stat-value"><?php echo esc_html(abs($stats->total_penalties ?? 0)); ?></span>
                    <span class="sp-points-stat-label"><?php _e('إجمالي الخصومات', 'saint-porphyrius'); ?></span>
                </div>
            </div>
        </div>
        
        <!-- Manual Adjustment -->
        <div class="sp-admin-card">
            <h3><?php _e('تعديل النقاط', 'saint-porphyrius'); ?></h3>
            <form method="post" class="sp-admin-form">
                <?php wp_nonce_field('sp_points_action'); ?>
                <input type="hidden" name="sp_form_token" value="<?php echo esc_attr($form_token); ?>">
                <input type="hidden" name="sp_points_action" value="adjust">
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('اختر العضو', 'saint-porphyrius'); ?></label>
                    <select name="user_id" required class="sp-form-select">
                        <option value=""><?php _e('-- اختر عضو --', 'saint-porphyrius'); ?></option>
                        <?php foreach ($all_members as $member): 
                            $fn = $member->first_name;
                            $mn = get_user_meta($member->ID, 'sp_middle_name', true);
                            $display = trim($fn . ' ' . $mn) ?: $member->display_name;
                            $pts = $points_handler->get_balance($member->ID);
                        ?>
                            <option value="<?php echo esc_attr($member->ID); ?>">
                                <?php echo esc_html($display . ' (' . $pts . ' ' . __('نقطة', 'saint-porphyrius') . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('النقاط (استخدم السالب للخصم)', 'saint-porphyrius'); ?></label>
                    <input type="number" name="points" required class="sp-form-input" placeholder="10 أو -5">
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('السبب', 'saint-porphyrius'); ?></label>
                    <textarea name="description" class="sp-form-textarea" rows="2" placeholder="<?php _e('سبب التعديل...', 'saint-porphyrius'); ?>"></textarea>
                </div>
                
                <button type="submit" class="sp-btn sp-btn-primary sp-btn-block">
                    <?php _e('تعديل النقاط', 'saint-porphyrius'); ?>
                </button>
            </form>
        </div>
        
        <!-- Points for everyone -->
        <?php $bulk_member_count = count($points_handler->get_bulk_member_ids()); ?>
        <div class="sp-admin-card" id="sp-bulk-points">
            <h3>👥 <?php _e('نقاط للجميع أو لأعضاء محددين', 'saint-porphyrius'); ?></h3>
            <p style="margin: 0 0 12px; font-size: 0.85rem; color: var(--sp-text-secondary);">
                <?php printf(esc_html__('أضف أو اخصم نقاط من كل الأعضاء (%d عضو) أو من أعضاء تختارهم، مرة واحدة، مع إشعار بالنص اللي تختاره.', 'saint-porphyrius'), $bulk_member_count); ?>
            </p>
            <form method="post" class="sp-admin-form" id="sp-bulk-points-form" data-members="<?php echo esc_attr($bulk_member_count); ?>">
                <?php wp_nonce_field('sp_points_action'); ?>
                <input type="hidden" name="sp_form_token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
                <input type="hidden" name="sp_points_action" value="adjust_all">

                <div class="sp-bulk-mode">
                    <label class="sp-bulk-mode-option">
                        <input type="radio" name="bulk_mode" value="add" checked>
                        <span class="sp-bulk-mode-btn sp-bulk-mode-add">➕ <?php _e('إضافة', 'saint-porphyrius'); ?></span>
                    </label>
                    <label class="sp-bulk-mode-option">
                        <input type="radio" name="bulk_mode" value="deduct">
                        <span class="sp-bulk-mode-btn sp-bulk-mode-deduct">➖ <?php _e('خصم', 'saint-porphyrius'); ?></span>
                    </label>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('لمين؟', 'saint-porphyrius'); ?></label>
                    <div class="sp-bulk-mode">
                        <label class="sp-bulk-mode-option">
                            <input type="radio" name="bulk_target" value="all" checked>
                            <span class="sp-bulk-mode-btn sp-bulk-target-btn">👥 <?php printf(esc_html__('كل الأعضاء (%d)', 'saint-porphyrius'), $bulk_member_count); ?></span>
                        </label>
                        <label class="sp-bulk-mode-option">
                            <input type="radio" name="bulk_target" value="selected">
                            <span class="sp-bulk-mode-btn sp-bulk-target-btn">☑️ <?php _e('أعضاء محددين', 'saint-porphyrius'); ?></span>
                        </label>
                    </div>

                    <div id="sp-bulk-users" style="display:none;">
                        <input type="search" id="sp-bulk-search" class="sp-form-input" placeholder="<?php esc_attr_e('ابحث بالاسم...', 'saint-porphyrius'); ?>" autocomplete="off" style="margin-bottom: 8px;">
                        <div class="sp-bulk-users-tools">
                            <button type="button" class="sp-btn sp-btn-sm sp-btn-outline" id="sp-bulk-select-all"><?php _e('اختيار الظاهرين', 'saint-porphyrius'); ?></button>
                            <button type="button" class="sp-btn sp-btn-sm sp-btn-outline" id="sp-bulk-select-none"><?php _e('إلغاء الكل', 'saint-porphyrius'); ?></button>
                            <span id="sp-bulk-count" class="sp-bulk-count">0</span>
                        </div>
                        <div class="sp-bulk-users-list">
                            <?php
                            $bulk_ids = $points_handler->get_bulk_member_ids();
                            $bulk_rows = array();
                            foreach ($bulk_ids as $bulk_uid) {
                                $bulk_u = get_userdata($bulk_uid);
                                if (!$bulk_u) { continue; }
                                $bulk_name = get_user_meta($bulk_uid, 'sp_name_ar', true);
                                if (!$bulk_name) {
                                    $bulk_name = trim($bulk_u->first_name . ' ' . get_user_meta($bulk_uid, 'sp_middle_name', true)) ?: $bulk_u->display_name;
                                }
                                $bulk_rows[] = array('id' => $bulk_uid, 'name' => $bulk_name, 'alt' => trim($bulk_u->first_name . ' ' . $bulk_u->last_name . ' ' . $bulk_u->display_name), 'balance' => $points_handler->get_balance($bulk_uid));
                            }
                            usort($bulk_rows, function ($a, $b) { return strcmp($a['name'], $b['name']); });
                            foreach ($bulk_rows as $bulk_row): ?>
                                <label class="sp-bulk-user" data-name="<?php echo esc_attr(mb_strtolower($bulk_row['name'] . ' ' . $bulk_row['alt'])); ?>">
                                    <input type="checkbox" name="bulk_users[]" value="<?php echo esc_attr($bulk_row['id']); ?>">
                                    <span class="sp-bulk-user-name"><?php echo esc_html($bulk_row['name']); ?></span>
                                    <span class="sp-bulk-user-balance"><?php echo esc_html($bulk_row['balance']); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('عدد النقاط', 'saint-porphyrius'); ?></label>
                    <input type="number" name="points" required min="1" max="<?php echo esc_attr(SP_Points::BULK_MAX_POINTS); ?>" step="1" inputmode="numeric" class="sp-form-input" placeholder="100">
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('الأيقونة', 'saint-porphyrius'); ?></label>
                    <div class="sp-bulk-icons">
                        <?php foreach (SP_Points::get_bulk_icons() as $bulk_i => $bulk_icon): ?>
                            <label class="sp-bulk-icon-option">
                                <input type="radio" name="bulk_icon" value="<?php echo esc_attr($bulk_icon); ?>" <?php checked($bulk_i, 0); ?>>
                                <span><?php echo esc_html($bulk_icon); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('عنوان الإشعار', 'saint-porphyrius'); ?></label>
                    <input type="text" name="bulk_title" maxlength="80" class="sp-form-input" placeholder="<?php esc_attr_e('مثال: هدية عيد الميلاد', 'saint-porphyrius'); ?>">
                </div>

                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('نص الإشعار', 'saint-porphyrius'); ?></label>
                    <textarea name="bulk_message" maxlength="300" class="sp-form-textarea" rows="3" placeholder="<?php esc_attr_e('اكتب الرسالة اللي هتوصل للأعضاء... (لو سبتها فاضية هنكتب رسالة تلقائية)', 'saint-porphyrius'); ?>"></textarea>
                </div>

                <label class="sp-bulk-notify">
                    <input type="checkbox" name="bulk_notify" value="1" checked>
                    <span>🔔 <?php _e('أرسل إشعار للأعضاء', 'saint-porphyrius'); ?></span>
                </label>

                <button type="submit" class="sp-btn sp-btn-primary sp-btn-block" id="sp-bulk-points-submit">
                    <?php _e('تنفيذ', 'saint-porphyrius'); ?>
                </button>
            </form>
        </div>

        <style>
        .sp-bulk-mode { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 14px; }
        .sp-bulk-mode-option input, .sp-bulk-icon-option input { position: absolute; opacity: 0; pointer-events: none; }
        .sp-bulk-mode-btn { display: block; text-align: center; padding: 12px; border-radius: var(--sp-radius-md, 12px); border: 2px solid var(--sp-border, #E5E7EB); font-weight: 700; cursor: pointer; background: #fff; }
        .sp-bulk-mode-option input:checked + .sp-bulk-mode-add { border-color: #059669; background: #D1FAE5; color: #065F46; }
        .sp-bulk-mode-option input:checked + .sp-bulk-mode-deduct { border-color: #DC2626; background: #FEE2E2; color: #991B1B; }
        .sp-bulk-icons { display: flex; flex-wrap: wrap; gap: 8px; }
        .sp-bulk-icon-option span { display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; font-size: 1.4rem; border-radius: 12px; border: 2px solid var(--sp-border, #E5E7EB); background: #fff; cursor: pointer; }
        .sp-bulk-icon-option input:checked + span { border-color: var(--sp-primary, #D4A12A); background: var(--sp-primary-50, #FEF7E0); transform: scale(1.08); }
        .sp-bulk-mode-option input:focus-visible + span, .sp-bulk-icon-option input:focus-visible + span { outline: 2px solid var(--sp-primary, #D4A12A); outline-offset: 2px; }
        .sp-bulk-mode-option input:checked + .sp-bulk-target-btn { border-color: var(--sp-primary, #D4A12A); background: var(--sp-primary-50, #FEF7E0); }
        .sp-bulk-users-tools { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
        .sp-bulk-count { margin-inline-start: auto; font-weight: 700; background: var(--sp-primary, #D4A12A); color: #fff; border-radius: 999px; padding: 2px 12px; }
        .sp-bulk-users-list { max-height: 320px; overflow-y: auto; border: 1px solid var(--sp-border, #E5E7EB); border-radius: 12px; background: #fff; }
        .sp-bulk-user { display: flex; align-items: center; gap: 10px; padding: 10px 12px; border-bottom: 1px solid var(--sp-border, #F3F4F6); cursor: pointer; }
        .sp-bulk-user:last-child { border-bottom: 0; }
        .sp-bulk-user input { width: 20px; height: 20px; flex: none; }
        .sp-bulk-user-name { flex: 1; font-weight: 600; }
        .sp-bulk-user-balance { font-size: 0.85rem; color: var(--sp-text-secondary, #6B7280); direction: ltr; }
        .sp-bulk-notify { display: flex; align-items: center; gap: 8px; margin: 4px 0 14px; font-weight: 600; cursor: pointer; }
        .sp-bulk-notify input { width: 20px; height: 20px; }
        </style>
        <script>
        (function () {
            var form = document.getElementById('sp-bulk-points-form');
            if (!form) return;
            var sent = false;
            var usersBox = document.getElementById('sp-bulk-users');
            var search = document.getElementById('sp-bulk-search');
            var counter = document.getElementById('sp-bulk-count');
            var rows = Array.prototype.slice.call(form.querySelectorAll('.sp-bulk-user'));
            function targetIsSelected() {
                var t = form.querySelector('input[name="bulk_target"]:checked');
                return t && t.value === 'selected';
            }
            function count() { counter.textContent = form.querySelectorAll('input[name="bulk_users[]"]:checked').length; }
            Array.prototype.forEach.call(form.querySelectorAll('input[name="bulk_target"]'), function (r) {
                r.addEventListener('change', function () { usersBox.style.display = targetIsSelected() ? '' : 'none'; });
            });
            search.addEventListener('input', function () {
                var q = search.value.trim().toLowerCase();
                rows.forEach(function (row) { row.style.display = (!q || row.getAttribute('data-name').indexOf(q) !== -1) ? '' : 'none'; });
            });
            document.getElementById('sp-bulk-select-all').addEventListener('click', function () {
                rows.forEach(function (row) { if (row.style.display !== 'none') row.querySelector('input').checked = true; });
                count();
            });
            document.getElementById('sp-bulk-select-none').addEventListener('click', function () {
                rows.forEach(function (row) { row.querySelector('input').checked = false; });
                count();
            });
            form.addEventListener('change', function (e) { if (e.target && e.target.name === 'bulk_users[]') count(); });
            form.addEventListener('submit', function (e) {
                if (sent) { e.preventDefault(); return; }
                var deduct = form.querySelector('input[name="bulk_mode"]:checked').value === 'deduct';
                var points = parseInt(form.querySelector('input[name="points"]').value, 10) || 0;
                var members = form.getAttribute('data-members');
                if (targetIsSelected()) {
                    members = form.querySelectorAll('input[name="bulk_users[]"]:checked').length;
                    if (!members) { e.preventDefault(); window.alert('اختر عضو واحد على الأقل'); return; }
                }
                var text = deduct
                    ? 'سيتم خصم ' + points + ' نقطة من ' + members + ' عضو. الرصيد ممكن ينزل تحت الصفر. متأكد؟'
                    : 'سيتم إضافة ' + points + ' نقطة لـ ' + members + ' عضو. متأكد؟';
                if (!window.confirm(text)) { e.preventDefault(); return; }
                sent = true;
                var btn = document.getElementById('sp-bulk-points-submit');
                if (btn) { btn.disabled = true; btn.textContent = 'جاري التنفيذ...'; }
            });
        })();
        </script>

        <!-- Leaderboard -->
        <div class="sp-section">
            <div class="sp-section-header">
                <h3 class="sp-section-title"><?php _e('المتصدرين', 'saint-porphyrius'); ?> 🏆</h3>
            </div>
            
            <?php if (empty($leaderboard)): ?>
                <div class="sp-empty-state">
                    <div class="sp-empty-icon">🏆</div>
                    <h3><?php _e('لا توجد نقاط بعد', 'saint-porphyrius'); ?></h3>
                </div>
            <?php else: ?>
                <div class="sp-leaderboard-list">
                    <?php $medals = array('🥇', '🥈', '🥉', '4️⃣', '5️⃣', '6️⃣', '7️⃣', '8️⃣', '9️⃣', '🔟'); ?>
                    <?php foreach ($leaderboard as $index => $entry): 
                        $fn = get_user_by('id', $entry->user_id);
                        $first = $fn ? $fn->first_name : '';
                        $middle = $fn ? get_user_meta($fn->ID, 'sp_middle_name', true) : '';
                        $name = trim($first . ' ' . $middle) ?: ($entry->display_name ?: 'Unknown');
                    ?>
                        <a href="<?php echo home_url('/app/admin/points?user_id=' . $entry->user_id); ?>" class="sp-leaderboard-item">
                            <span class="sp-leaderboard-rank"><?php echo $medals[$index] ?? ($index + 1); ?></span>
                            <div class="sp-leaderboard-user">
                                <span class="sp-leaderboard-name"><?php echo esc_html($name); ?></span>
                            </div>
                            <span class="sp-leaderboard-points"><?php echo esc_html($entry->total_points); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- All Members -->
        <div class="sp-section">
            <div class="sp-section-header">
                <h3 class="sp-section-title"><?php _e('جميع الأعضاء', 'saint-porphyrius'); ?></h3>
            </div>
            
            <div class="sp-members-points-list">
                <?php foreach ($all_members as $member): 
                    $name_ar = get_user_meta($member->ID, 'sp_name_ar', true);
                    $full_name = $name_ar ?: $member->display_name;
                    $balance = $points_handler->get_balance($member->ID);
                ?>
                    <div class="sp-member-points-item" style="display: flex; align-items: center; gap: var(--sp-space-sm);">
                        <a href="<?php echo esc_url(sp_profile_url($member->ID)); ?>" class="sp-profile-link sp-member-points-avatar">
                            <?php echo sp_render_avatar($member->ID, mb_substr($full_name, 0, 1)); ?>
                        </a>
                        <a href="<?php echo home_url('/app/admin/points?user_id=' . $member->ID); ?>" style="flex: 1; display: flex; align-items: center; color: inherit; text-decoration: none;">
                            <span class="sp-member-points-name"><?php echo esc_html($full_name); ?></span>
                            <span class="sp-member-points-balance <?php echo $balance >= 0 ? 'positive' : 'negative'; ?>">
                                <?php echo esc_html($balance); ?>
                            </span>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</main>
