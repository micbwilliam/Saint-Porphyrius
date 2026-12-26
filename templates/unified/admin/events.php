<?php
/**
 * Saint Porphyrius - Admin Events (Mobile)
 * Create, edit, and manage events
 */

if (!defined('ABSPATH')) {
    exit;
}

$events_handler = SP_Events::get_instance();
$event_types = SP_Event_Types::get_instance();
$types = $event_types->get_all();

$message = '';
$message_type = '';

// Notices survive the redirect below as a key, so nothing user-facing goes through the URL.
$notices = array(
    'created'   => __('تم إنشاء الفعالية بنجاح', 'saint-porphyrius'),
    'updated'   => __('تم تحديث الفعالية بنجاح', 'saint-porphyrius'),
    'deleted'   => __('تم حذف الفعالية', 'saint-porphyrius'),
    'completed' => __('تم إكمال الفعالية ومعالجة النقاط', 'saint-porphyrius'),
);

$events_url = home_url('/app/admin/events');

// Handle form submissions.
//
// Every successful write redirects (POST/Redirect/GET). Without that, the browser
// stays on the POST result and a refresh, a PWA pull-to-refresh, or Back->Forward
// replays the body -- which is what was creating each event twice. Failures keep
// rendering inline on purpose, so the admin does not lose what they typed.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sp_event_action'])) {
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'sp_event_action')) {
        $message = __('خطأ في التحقق', 'saint-porphyrius');
        $message_type = 'error';
    } else {
        $action = sanitize_text_field($_POST['sp_event_action']);

        if ($action === 'create') {
            // The single-use form token doubles as the dedupe key, so two requests
            // racing in from a double-tap still insert exactly one event.
            $result = $events_handler->create($_POST, SP_Form_Guard::dedupe_key('event_create'));
            if (is_wp_error($result)) {
                $message = $result->get_error_message();
                $message_type = 'error';
            } else {
                if (!empty($result['id']) && empty($result['duplicate'])) {
                    // Before the series: the copies it creates take this setting with them.
                    $events_handler->set_auto_remove((int) $result['id'], isset($_POST['auto_remove_days']) ? trim((string) wp_unslash($_POST['auto_remove_days'])) : '');
                    SP_Event_Series::get_instance()->save_from_form((int) $result['id'], wp_unslash($_POST));
                }
                SP_Form_Guard::redirect($events_url, 'created');
            }
        } elseif ($action === 'update' && !empty($_POST['event_id'])) {
            $result = $events_handler->update(absint($_POST['event_id']), $_POST);
            if (is_wp_error($result)) {
                $message = $result->get_error_message();
                $message_type = 'error';
            } else {
                $events_handler->set_auto_remove(absint($_POST['event_id']), isset($_POST['auto_remove_days']) ? trim((string) wp_unslash($_POST['auto_remove_days'])) : '');
                SP_Event_Series::get_instance()->save_from_form(absint($_POST['event_id']), wp_unslash($_POST));
                SP_Form_Guard::redirect($events_url, 'updated');
            }
        } elseif ($action === 'delete' && !empty($_POST['event_id'])) {
            $result = $events_handler->delete(absint($_POST['event_id']));
            if (is_wp_error($result)) {
                $message = $result->get_error_message();
                $message_type = 'error';
            } else {
                SP_Form_Guard::redirect($events_url, 'deleted');
            }
        } elseif ($action === 'complete' && !empty($_POST['event_id'])) {
            $result = $events_handler->complete_event(absint($_POST['event_id']));
            if (is_wp_error($result)) {
                $message = $result->get_error_message();
                $message_type = 'error';
            } else {
                SP_Form_Guard::redirect($events_url, 'completed');
            }
        }
    }
}

// Pick up the notice left by the redirect above.
if (!$message) {
    $notice = SP_Form_Guard::notice($notices);
    if ($notice) {
        $message = $notice['message'];
        $message_type = $notice['type'];
    }
}

// Get upcoming events only (today and future)
$events = $events_handler->get_all(array(
    'from_date' => current_time('Y-m-d'),
    'limit' => 50,
    'orderby' => 'event_date',
    'order' => 'ASC',
));
$show_form = isset($_GET['action']) && $_GET['action'] === 'new';
$edit_event = null;
if (isset($_GET['action']) && $_GET['action'] === 'edit' && isset($_GET['event_id'])) {
    $edit_event = $events_handler->get(absint($_GET['event_id']));
}

$status_labels = array(
    'draft' => __('مسودة', 'saint-porphyrius'),
    'published' => __('منشور', 'saint-porphyrius'),
    'completed' => __('مكتمل', 'saint-porphyrius'),
    'cancelled' => __('ملغي', 'saint-porphyrius'),
);
?>

<!-- Admin Header -->
<div class="sp-unified-header sp-admin-header">
    <div class="sp-header-inner">
        <a href="<?php echo ($show_form || $edit_event) ? home_url('/app/admin/events') : home_url('/app/admin'); ?>" class="sp-header-back">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
        </a>
        <h1 class="sp-header-title">
            <?php 
            if ($edit_event) {
                _e('تعديل الفعالية', 'saint-porphyrius');
            } elseif ($show_form) {
                _e('فعالية جديدة', 'saint-porphyrius');
            } else {
                _e('الفعاليات', 'saint-porphyrius');
            }
            ?>
        </h1>
        <?php if (!$show_form && !$edit_event): ?>
        <a href="<?php echo home_url('/app/admin/events?action=new'); ?>" class="sp-header-action">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <line x1="12" y1="5" x2="12" y2="19"></line>
                <line x1="5" y1="12" x2="19" y2="12"></line>
            </svg>
        </a>
        <?php else: ?>
        <div class="sp-header-spacer"></div>
        <?php endif; ?>
    </div>
</div>

<!-- Main Content -->
<main class="sp-page-content sp-admin-content">
    <?php if ($message): ?>
        <div class="sp-alert sp-alert-<?php echo esc_attr($message_type); ?>">
            <?php echo esc_html($message); ?>
        </div>
    <?php endif; ?>

    <?php if ($show_form || $edit_event): ?>
        <!-- Event Form -->
        <form method="post" class="sp-admin-form" id="sp-event-form">
            <?php wp_nonce_field('sp_event_action'); ?>
            <?php SP_Form_Guard::token_field(); ?>
            <input type="hidden" name="sp_event_action" value="<?php echo $edit_event ? 'update' : 'create'; ?>">
            <?php if ($edit_event): ?>
                <input type="hidden" name="event_id" value="<?php echo esc_attr($edit_event->id); ?>">
            <?php endif; ?>
            
            <div class="sp-form-section">
                <h3 class="sp-form-section-title"><?php _e('تفاصيل الفعالية', 'saint-porphyrius'); ?></h3>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('نوع الفعالية', 'saint-porphyrius'); ?> <span class="required">*</span></label>
                    <select name="event_type_id" required class="sp-form-select">
                        <option value=""><?php _e('اختر النوع...', 'saint-porphyrius'); ?></option>
                        <?php foreach ($types as $type): ?>
                            <option value="<?php echo esc_attr($type->id); ?>" <?php selected($edit_event ? $edit_event->event_type_id : '', $type->id); ?>>
                                <?php echo esc_html($type->icon . ' ' . $type->name_ar); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('العنوان (عربي)', 'saint-porphyrius'); ?> <span class="required">*</span></label>
                    <input type="text" name="title_ar" required class="sp-form-input" 
                           value="<?php echo $edit_event ? esc_attr($edit_event->title_ar) : ''; ?>">
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('العنوان (إنجليزي)', 'saint-porphyrius'); ?></label>
                    <input type="text" name="title_en" class="sp-form-input"
                           value="<?php echo $edit_event ? esc_attr($edit_event->title_en) : ''; ?>">
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('الوصف', 'saint-porphyrius'); ?></label>
                    <textarea name="description" class="sp-form-textarea" rows="3"><?php echo $edit_event ? esc_textarea($edit_event->description) : ''; ?></textarea>
                </div>
            </div>
            
            <div class="sp-form-section">
                <h3 class="sp-form-section-title"><?php _e('التاريخ والوقت', 'saint-porphyrius'); ?></h3>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('تاريخ الفعالية', 'saint-porphyrius'); ?> <span class="required">*</span></label>
                    <input type="date" name="event_date" required class="sp-form-input"
                           value="<?php echo $edit_event ? esc_attr($edit_event->event_date) : ''; ?>">
                </div>
                
                <div class="sp-form-row">
                    <div class="sp-form-group sp-form-group-half">
                        <label class="sp-form-label"><?php _e('وقت البدء', 'saint-porphyrius'); ?> <span class="required">*</span></label>
                        <input type="time" name="start_time" required class="sp-form-input"
                               value="<?php echo $edit_event ? esc_attr($edit_event->start_time) : ''; ?>">
                    </div>
                    <div class="sp-form-group sp-form-group-half">
                        <label class="sp-form-label"><?php _e('وقت الانتهاء', 'saint-porphyrius'); ?></label>
                        <input type="time" name="end_time" class="sp-form-input"
                               value="<?php echo $edit_event ? esc_attr($edit_event->end_time) : ''; ?>">
                    </div>
                </div>
            </div>
            
            <div class="sp-form-section">
                <h3 class="sp-form-section-title"><?php _e('المكان', 'saint-porphyrius'); ?></h3>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('اسم المكان', 'saint-porphyrius'); ?></label>
                    <input type="text" name="location_name" class="sp-form-input"
                           value="<?php echo $edit_event ? esc_attr($edit_event->location_name) : ''; ?>"
                           placeholder="<?php _e('مثال: كنيسة القديس برفوريوس', 'saint-porphyrius'); ?>">
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('العنوان', 'saint-porphyrius'); ?></label>
                    <textarea name="location_address" class="sp-form-textarea" rows="2"><?php echo $edit_event ? esc_textarea($edit_event->location_address) : ''; ?></textarea>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('رابط خرائط جوجل', 'saint-porphyrius'); ?></label>
                    <input type="url" name="location_map_url" class="sp-form-input"
                           value="<?php echo $edit_event ? esc_attr($edit_event->location_map_url ?? '') : ''; ?>"
                           placeholder="https://maps.google.com/...">
                </div>
            </div>
            
            <div class="sp-form-section">
                <h3 class="sp-form-section-title"><?php _e('الإعدادات', 'saint-porphyrius'); ?></h3>
                
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('الحالة', 'saint-porphyrius'); ?></label>
                    <select name="status" class="sp-form-select">
                        <option value="draft" <?php selected($edit_event ? $edit_event->status : '', 'draft'); ?>><?php _e('مسودة', 'saint-porphyrius'); ?></option>
                        <option value="published" <?php selected($edit_event ? $edit_event->status : '', 'published'); ?>><?php _e('منشور', 'saint-porphyrius'); ?></option>
                        <?php if ($edit_event): ?>
                        <option value="completed" <?php selected($edit_event->status, 'completed'); ?>><?php _e('مكتمل', 'saint-porphyrius'); ?></option>
                        <option value="cancelled" <?php selected($edit_event->status, 'cancelled'); ?>><?php _e('ملغي', 'saint-porphyrius'); ?></option>
                        <?php endif; ?>
                    </select>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-checkbox-wrapper">
                        <input type="checkbox" name="is_mandatory" value="1" <?php checked($edit_event ? $edit_event->is_mandatory : false, true); ?>>
                        <span class="sp-checkbox-label"><?php _e('حضور إلزامي (يتم تطبيق خصم النقاط عند الغياب)', 'saint-porphyrius'); ?></span>
                    </label>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-checkbox-wrapper sp-checkbox-forbidden">
                        <input type="checkbox" name="forbidden_enabled" value="1" <?php checked($edit_event && isset($edit_event->forbidden_enabled) ? $edit_event->forbidden_enabled : false, true); ?>>
                        <span class="sp-checkbox-label">
                            <span class="sp-forbidden-label-icon">⛔</span>
                            <?php _e('تفعيل نظام المحروم (الغياب بدون عذر يؤدي للحرمان من الفعاليات القادمة)', 'saint-porphyrius'); ?>
                        </span>
                    </label>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-checkbox-wrapper">
                        <input type="checkbox" name="expected_attendance_enabled" value="1" <?php checked(!$edit_event || (isset($edit_event->expected_attendance_enabled) ? $edit_event->expected_attendance_enabled : true), true); ?>>
                        <span class="sp-checkbox-label">
                            <span style="margin-left: 4px;">🙋</span>
                            <?php _e('تفعيل قائمة الحضور المتوقع (يمكن للأعضاء تسجيل نيتهم للحضور)', 'saint-porphyrius'); ?>
                        </span>
                    </label>
                </div>
                
                <div class="sp-form-group">
                    <label class="sp-checkbox-wrapper sp-checkbox-bus">
                        <input type="checkbox" name="bus_booking_enabled" value="1" id="bus_booking_toggle" <?php checked($edit_event && isset($edit_event->bus_booking_enabled) ? $edit_event->bus_booking_enabled : false, true); ?>>
                        <span class="sp-checkbox-label">
                            <span style="margin-left: 4px;">🚌</span>
                            <?php _e('تفعيل حجز مقاعد الباص (يمكن للأعضاء اختيار مقاعدهم)', 'saint-porphyrius'); ?>
                        </span>
                    </label>
                </div>
                
                <!-- Bus Booking Fee -->
                <div class="sp-form-group sp-bus-fee-group" id="bus-fee-group" style="<?php echo ($edit_event && isset($edit_event->bus_booking_enabled) && $edit_event->bus_booking_enabled) ? '' : 'display: none;'; ?>">
                    <label class="sp-form-label">
                        💰 <?php _e('رسوم حجز المقعد (نقاط)', 'saint-porphyrius'); ?>
                    </label>
                    <input type="number" name="bus_booking_fee" class="sp-form-input" min="0"
                           value="<?php echo esc_attr($edit_event->bus_booking_fee ?? 0); ?>"
                           placeholder="0">
                    <small class="sp-form-hint">
                        <?php _e('يتم خصم هذه النقاط عند حجز المقعد، وتُعاد للعضو عند حضور الفعالية', 'saint-porphyrius'); ?>
                    </small>
                </div>
            </div>
            
            <?php if ($edit_event && isset($edit_event->bus_booking_enabled) && $edit_event->bus_booking_enabled): 
                $bus_handler = SP_Bus::get_instance();
                $event_buses = $bus_handler->get_event_buses($edit_event->id, true);
                $bus_templates = $bus_handler->get_templates(); // Get all templates
                $bus_stats = $bus_handler->get_event_bus_stats($edit_event->id);
            ?>
            <!-- Bus Management Section -->
            <div class="sp-form-section sp-bus-management-section" id="bus-management-section">
                <h3 class="sp-form-section-title">
                    🚌 <?php _e('إدارة الباصات', 'saint-porphyrius'); ?>
                    <?php if ($bus_stats && $bus_stats->total_buses > 0): ?>
                    <span class="sp-bus-stats-badge">
                        <?php printf(__('%d باص | %d/%d مقعد محجوز', 'saint-porphyrius'), 
                            $bus_stats->total_buses, 
                            $bus_stats->total_booked ?? 0, 
                            $bus_stats->total_capacity ?? 0
                        ); ?>
                    </span>
                    <?php endif; ?>
                </h3>
                
                <!-- Add Bus Form -->
                <div class="sp-add-bus-card">
                    <h4><?php _e('إضافة باصات', 'saint-porphyrius'); ?></h4>
                    <div class="sp-add-bus-form">
                        <div class="sp-form-row">
                            <div class="sp-form-group sp-form-group-2thirds">
                                <label class="sp-form-label"><?php _e('نوع الباص', 'saint-porphyrius'); ?></label>
                                <select id="new_bus_template" class="sp-form-select">
                                    <option value=""><?php _e('اختر نوع الباص...', 'saint-porphyrius'); ?></option>
                                    <?php foreach ($bus_templates as $template): ?>
                                    <option value="<?php echo esc_attr($template->id); ?>" 
                                            data-capacity="<?php echo esc_attr($template->capacity); ?>"
                                            data-icon="<?php echo esc_attr($template->icon); ?>"
                                            data-color="<?php echo esc_attr($template->color); ?>">
                                        <?php echo esc_html($template->icon . ' ' . $template->name_ar . ' (' . $template->capacity . ' راكب)'); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="sp-form-group sp-form-group-third">
                                <label class="sp-form-label"><?php _e('العدد', 'saint-porphyrius'); ?></label>
                                <select id="new_bus_count" class="sp-form-select">
                                    <option value="1">1</option>
                                    <option value="2">2</option>
                                    <option value="3">3</option>
                                    <option value="4">4</option>
                                    <option value="5">5</option>
                                </select>
                            </div>
                        </div>
                        <div class="sp-form-row">
                            <div class="sp-form-group sp-form-group-half">
                                <label class="sp-form-label"><?php _e('وقت الانطلاق', 'saint-porphyrius'); ?></label>
                                <input type="time" id="new_bus_departure_time" class="sp-form-input">
                            </div>
                            <div class="sp-form-group sp-form-group-half">
                                <label class="sp-form-label"><?php _e('وقت العودة', 'saint-porphyrius'); ?></label>
                                <input type="time" id="new_bus_return_time" class="sp-form-input">
                            </div>
                        </div>
                        <div class="sp-form-group">
                            <label class="sp-form-label"><?php _e('مكان التجمع', 'saint-porphyrius'); ?></label>
                            <input type="text" id="new_bus_departure_location" class="sp-form-input" 
                                   placeholder="<?php _e('مثال: أمام الكنيسة', 'saint-porphyrius'); ?>">
                        </div>
                        <button type="button" id="add-bus-btn" class="sp-btn sp-btn-primary sp-btn-block" data-event-id="<?php echo esc_attr($edit_event->id); ?>">
                            <span class="sp-btn-icon">+</span>
                            <?php _e('إضافة الباصات', 'saint-porphyrius'); ?>
                        </button>
                    </div>
                </div>
                
                <!-- Existing Buses List -->
                <div class="sp-event-buses-list" id="event-buses-list">
                    <?php if (empty($event_buses)): ?>
                    <div class="sp-empty-buses" id="empty-buses-message">
                        <div class="sp-empty-icon">🚌</div>
                        <p><?php _e('لم تتم إضافة أي باصات بعد', 'saint-porphyrius'); ?></p>
                    </div>
                    <?php else: ?>
                        <?php foreach ($event_buses as $bus): ?>
                        <div class="sp-event-bus-card" data-bus-id="<?php echo esc_attr($bus->id); ?>">
                            <div class="sp-bus-card-header">
                                <div class="sp-bus-icon" style="background-color: <?php echo esc_attr($bus->color); ?>20; color: <?php echo esc_attr($bus->color); ?>;">
                                    <?php echo esc_html($bus->icon); ?>
                                </div>
                                <div class="sp-bus-info">
                                    <h4><?php printf(__('باص %d', 'saint-porphyrius'), $bus->bus_number); ?> - <?php echo esc_html($bus->template_name_ar); ?></h4>
                                    <div class="sp-bus-meta">
                                        <?php if ($bus->departure_time): ?>
                                        <span>🕐 <?php echo esc_html($bus->departure_time); ?></span>
                                        <?php endif; ?>
                                        <?php if ($bus->departure_location): ?>
                                        <span>📍 <?php echo esc_html($bus->departure_location); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="sp-bus-capacity">
                                    <span class="sp-capacity-badge <?php echo $bus->available_seats == 0 ? 'full' : ''; ?>">
                                        <?php printf(__('%d/%d', 'saint-porphyrius'), count($bus->bookings), $bus->capacity); ?>
                                    </span>
                                </div>
                            </div>
                            <div class="sp-bus-card-actions">
                                <a href="<?php echo home_url('/app/admin/bus-bookings?bus_id=' . $bus->id); ?>" class="sp-btn sp-btn-sm sp-btn-outline">
                                    👥 <?php _e('الحجوزات', 'saint-porphyrius'); ?>
                                </a>
                                <button type="button" class="sp-btn sp-btn-sm sp-btn-danger remove-bus-btn" data-bus-id="<?php echo esc_attr($bus->id); ?>">
                                    🗑️ <?php _e('حذف', 'saint-porphyrius'); ?>
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <?php if ($events_handler->has_auto_remove()): ?>
            <div class="sp-form-section" id="sp-auto-remove-section">
                <h3 class="sp-form-section-title">🙈 <?php _e('الإخفاء التلقائي', 'saint-porphyrius'); ?></h3>
                <div class="sp-form-group">
                    <label class="sp-form-label"><?php _e('اخفي الفعالية من الأعضاء بعد موعدها بكام يوم؟', 'saint-porphyrius'); ?></label>
                    <input type="number" name="auto_remove_days" class="sp-form-input" min="0" max="3650" step="1" inputmode="numeric"
                           value="<?php echo ($edit_event && isset($edit_event->auto_remove_days) && $edit_event->auto_remove_days !== null) ? esc_attr((int) $edit_event->auto_remove_days) : ''; ?>"
                           placeholder="<?php esc_attr_e('فاضي = تفضل ظاهرة', 'saint-porphyrius'); ?>">
                    <small class="sp-form-hint">
                        <?php _e('مثال: 3 = بعد موعد الفعالية بـ 3 أيام تختفي من عند الأعضاء تلقائياً. الفعالية مش بتتمسح: سجل الحضور والنقاط محفوظين، والأدمن يفضل شايفها. لو الفعالية متكررة، كل فعالية جديدة بتاخد نفس الإعداد.', 'saint-porphyrius'); ?>
                    </small>
                </div>
            </div>
            <?php endif; ?>

            <?php
            $sp_series_handler = SP_Event_Series::get_instance();
            if ($sp_series_handler->is_ready()):
                $sp_series      = $edit_event ? $sp_series_handler->get_for_event($edit_event) : null;
                $sp_repeat_on   = $sp_series && $sp_series->is_active;
                $sp_repeat_freq = $sp_series ? $sp_series->frequency : 'weekly';
                $sp_repeat_days = $sp_series ? array_map('intval', array_filter(explode(',', (string) $sp_series->weekdays), 'strlen')) : array();
                $sp_repeat_end  = ($sp_series && !empty($sp_series->ends_on) && $sp_series->ends_on !== '0000-00-00') ? $sp_series->ends_on : '';
            ?>
            <div class="sp-form-section" id="sp-repeat-section">
                <h3 class="sp-form-section-title">🔁 <?php _e('تكرار الفعالية', 'saint-porphyrius'); ?></h3>

                <div class="sp-form-group">
                    <label class="sp-checkbox-wrapper">
                        <input type="checkbox" name="repeat_enabled" value="1" id="sp-repeat-toggle" <?php checked($sp_repeat_on); ?>>
                        <span class="sp-checkbox-label"><?php _e('كرّر هذه الفعالية تلقائياً', 'saint-porphyrius'); ?></span>
                    </label>
                    <?php if ($sp_repeat_on): ?>
                        <small class="sp-form-hint" style="display:block; margin-top:6px;">
                            <?php echo esc_html($sp_series_handler->describe($sp_series)); ?>
                            <?php
                            $sp_next = $sp_series_handler->preview($sp_series, 3);
                            if ($sp_next) {
                                echo ' — ' . esc_html__('القادمة:', 'saint-porphyrius') . ' ' . esc_html(implode('، ', array_map(function ($d) { return date_i18n('j M', strtotime($d)); }, $sp_next)));
                            }
                            ?>
                        </small>
                    <?php endif; ?>
                </div>

                <div id="sp-repeat-options" style="<?php echo $sp_repeat_on ? '' : 'display:none;'; ?>">
                    <div class="sp-form-row" style="display:grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="sp-form-group">
                            <label class="sp-form-label"><?php _e('التكرار', 'saint-porphyrius'); ?></label>
                            <select name="repeat_frequency" id="sp-repeat-frequency" class="sp-form-select">
                                <?php foreach (SP_Event_Series::frequencies() as $sp_fk => $sp_fl): ?>
                                    <option value="<?php echo esc_attr($sp_fk); ?>" <?php selected($sp_repeat_freq, $sp_fk); ?>><?php echo esc_html($sp_fl); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="sp-form-group">
                            <label class="sp-form-label"><?php _e('كل', 'saint-porphyrius'); ?> <span id="sp-repeat-unit"></span></label>
                            <input type="number" name="repeat_interval" class="sp-form-input" min="1" max="52" step="1" inputmode="numeric"
                                   value="<?php echo esc_attr($sp_series ? (int) $sp_series->interval_n : 1); ?>">
                        </div>
                    </div>

                    <div class="sp-form-group" id="sp-repeat-weekdays" style="<?php echo $sp_repeat_freq === 'weekly' ? '' : 'display:none;'; ?>">
                        <label class="sp-form-label"><?php _e('أيام الأسبوع', 'saint-porphyrius'); ?></label>
                        <div class="sp-repeat-days">
                            <?php foreach (SP_Event_Series::weekdays() as $sp_dk => $sp_dl): ?>
                                <label class="sp-repeat-day">
                                    <input type="checkbox" name="repeat_weekdays[]" value="<?php echo esc_attr($sp_dk); ?>" <?php checked(in_array((int) $sp_dk, $sp_repeat_days, true)); ?>>
                                    <span><?php echo esc_html($sp_dl); ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="sp-form-hint"><?php _e('لو ما اخترتش يوم، هنستخدم يوم تاريخ الفعالية.', 'saint-porphyrius'); ?></small>
                    </div>

                    <div class="sp-form-group" id="sp-repeat-monthly-note" style="<?php echo $sp_repeat_freq === 'monthly' ? '' : 'display:none;'; ?>">
                        <small class="sp-form-hint"><?php _e('هتتكرر في نفس يوم الشهر بتاع تاريخ الفعالية (ولو الشهر أقصر، في آخر يوم فيه).', 'saint-porphyrius'); ?></small>
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label"><?php _e('أنشئ الفعالية قبل موعدها بكام يوم؟', 'saint-porphyrius'); ?></label>
                        <input type="number" name="repeat_lead_days" class="sp-form-input" min="0" max="<?php echo esc_attr(SP_Event_Series::MAX_LEAD); ?>" step="1" inputmode="numeric"
                               value="<?php echo esc_attr($sp_series ? (int) $sp_series->lead_days : 7); ?>">
                        <small class="sp-form-hint"><?php _e('مثال: 7 = كل فعالية تظهر للأعضاء قبل موعدها بأسبوع (ويوصلهم إشعار بيها لو منشورة).', 'saint-porphyrius'); ?></small>
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-form-label"><?php _e('تاريخ انتهاء التكرار (اختياري)', 'saint-porphyrius'); ?></label>
                        <input type="date" name="repeat_ends_on" class="sp-form-input" value="<?php echo esc_attr($sp_repeat_end); ?>">
                    </div>

                    <div class="sp-form-group">
                        <label class="sp-checkbox-wrapper">
                            <input type="checkbox" name="repeat_copy_buses" value="1" <?php checked(!$sp_series || $sp_series->copy_buses); ?>>
                            <span class="sp-checkbox-label">🚌 <?php _e('انسخ الباصات لكل فعالية جديدة', 'saint-porphyrius'); ?></span>
                        </label>
                    </div>

                    <small class="sp-form-hint" style="display:block;">
                        <?php _e('كل فعالية جديدة بتتنسخ من آخر فعالية في السلسلة، فأي تعديل تعمله على الأخيرة بيكمل مع اللي بعدها. لإيقاف التكرار شيل علامة الصح واحفظ.', 'saint-porphyrius'); ?>
                    </small>
                </div>
            </div>
            <style>
            .sp-repeat-days { display: flex; flex-wrap: wrap; gap: 8px; }
            .sp-repeat-day input { position: absolute; opacity: 0; pointer-events: none; }
            .sp-repeat-day span { display: inline-block; padding: 8px 14px; border-radius: 999px; border: 2px solid var(--sp-border, #E5E7EB); background: #fff; font-weight: 600; font-size: 0.9rem; cursor: pointer; }
            .sp-repeat-day input:checked + span { border-color: var(--sp-primary, #D4A12A); background: var(--sp-primary, #D4A12A); color: #fff; }
            .sp-repeat-day input:focus-visible + span { outline: 2px solid var(--sp-primary, #D4A12A); outline-offset: 2px; }
            </style>
            <script>
            (function () {
                var toggle = document.getElementById('sp-repeat-toggle');
                var options = document.getElementById('sp-repeat-options');
                var freq = document.getElementById('sp-repeat-frequency');
                var days = document.getElementById('sp-repeat-weekdays');
                var monthly = document.getElementById('sp-repeat-monthly-note');
                var unit = document.getElementById('sp-repeat-unit');
                if (!toggle || !options || !freq) return;
                var units = { daily: '(يوم)', weekly: '(أسبوع)', monthly: '(شهر)' };
                function refresh() {
                    options.style.display = toggle.checked ? '' : 'none';
                    days.style.display = freq.value === 'weekly' ? '' : 'none';
                    monthly.style.display = freq.value === 'monthly' ? '' : 'none';
                    unit.textContent = units[freq.value] || '';
                }
                toggle.addEventListener('change', refresh);
                freq.addEventListener('change', refresh);
                refresh();
            })();
            </script>
            <?php endif; ?>

            <div class="sp-form-actions">
                <button type="submit" id="sp-event-submit" class="sp-btn sp-btn-primary sp-btn-block">
                    <?php echo $edit_event ? __('حفظ التغييرات', 'saint-porphyrius') : __('إنشاء الفعالية', 'saint-porphyrius'); ?>
                </button>
                <a href="<?php echo home_url('/app/admin/events'); ?>" class="sp-btn sp-btn-outline sp-btn-block">
                    <?php _e('إلغاء', 'saint-porphyrius'); ?>
                </a>
            </div>
        </form>

        <script>
        // Stop a double-tap firing a second POST. The dedupe key on the request is
        // what actually guarantees one event; this just keeps the UI honest.
        (function () {
            var eventForm = document.getElementById('sp-event-form');
            var submitBtn = document.getElementById('sp-event-submit');
            if (!eventForm || !submitBtn) return;

            eventForm.addEventListener('submit', function () {
                // Defer: disabling the button during the submit event would drop it
                // from the payload in some browsers.
                setTimeout(function () {
                    submitBtn.disabled = true;
                    submitBtn.textContent = '<?php echo esc_js(__('جاري الحفظ...', 'saint-porphyrius')); ?>';
                }, 0);
            });
        })();
        </script>
        
        <style>
        /* Bus Management Styles */
        .sp-checkbox-bus .sp-checkbox-label {
            color: #3B82F6;
        }
        .sp-bus-management-section {
            background: linear-gradient(135deg, #EFF6FF 0%, #DBEAFE 100%);
            border-radius: var(--sp-radius-lg);
            padding: var(--sp-space-lg);
            margin-top: var(--sp-space-lg);
        }
        .sp-bus-stats-badge {
            font-size: var(--sp-font-size-xs);
            background: var(--sp-primary);
            color: white;
            padding: 4px 8px;
            border-radius: var(--sp-radius-sm);
            margin-right: 8px;
            font-weight: normal;
        }
        .sp-add-bus-card {
            background: white;
            border-radius: var(--sp-radius-md);
            padding: var(--sp-space-lg);
            margin-bottom: var(--sp-space-lg);
        }
        .sp-add-bus-card h4 {
            margin: 0 0 var(--sp-space-md);
            font-size: var(--sp-font-size-md);
        }
        .sp-event-buses-list {
            display: flex;
            flex-direction: column;
            gap: var(--sp-space-md);
        }
        .sp-event-bus-card {
            background: white;
            border-radius: var(--sp-radius-md);
            padding: var(--sp-space-md);
            border-right: 4px solid var(--sp-primary);
        }
        .sp-bus-card-header {
            display: flex;
            align-items: center;
            gap: var(--sp-space-md);
            margin-bottom: var(--sp-space-sm);
        }
        .sp-bus-icon {
            width: 48px;
            height: 48px;
            border-radius: var(--sp-radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        .sp-bus-info {
            flex: 1;
        }
        .sp-bus-info h4 {
            margin: 0;
            font-size: var(--sp-font-size-md);
        }
        .sp-bus-meta {
            display: flex;
            gap: var(--sp-space-md);
            font-size: var(--sp-font-size-sm);
            color: var(--sp-text-secondary);
            margin-top: 4px;
        }
        .sp-capacity-badge {
            background: var(--sp-success-light);
            color: var(--sp-success);
            padding: 4px 12px;
            border-radius: var(--sp-radius-sm);
            font-weight: var(--sp-font-semibold);
        }
        .sp-capacity-badge.full {
            background: var(--sp-danger-light);
            color: var(--sp-danger);
        }
        .sp-bus-card-actions {
            display: flex;
            gap: var(--sp-space-sm);
            justify-content: flex-end;
        }
        .sp-empty-buses {
            text-align: center;
            padding: var(--sp-space-xl);
            background: white;
            border-radius: var(--sp-radius-md);
        }
        .sp-empty-buses .sp-empty-icon {
            font-size: 48px;
            margin-bottom: var(--sp-space-md);
        }
        .sp-form-group-2thirds {
            flex: 2;
        }
        .sp-form-group-third {
            flex: 1;
        }
        </style>
        
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle bus fee field visibility
            const busToggle = document.getElementById('bus_booking_toggle');
            const busFeeGroup = document.getElementById('bus-fee-group');
            if (busToggle && busFeeGroup) {
                busToggle.addEventListener('change', function() {
                    busFeeGroup.style.display = this.checked ? '' : 'none';
                });
            }
            
            // Add Bus Button Handler
            const addBusBtn = document.getElementById('add-bus-btn');
            if (addBusBtn) {
                addBusBtn.addEventListener('click', async function() {
                    const eventId = this.dataset.eventId;
                    const templateId = document.getElementById('new_bus_template').value;
                    const busCount = parseInt(document.getElementById('new_bus_count').value) || 1;
                    const departureTime = document.getElementById('new_bus_departure_time').value;
                    const returnTime = document.getElementById('new_bus_return_time').value;
                    const departureLocation = document.getElementById('new_bus_departure_location').value;
                    
                    if (!templateId) {
                        alert('<?php _e('الرجاء اختيار نوع الباص', 'saint-porphyrius'); ?>');
                        return;
                    }
                    
                    addBusBtn.disabled = true;
                    addBusBtn.innerHTML = '<?php _e('جاري الإضافة...', 'saint-porphyrius'); ?>';
                    
                    let successCount = 0;
                    let errorCount = 0;
                    
                    // Add buses one by one
                    for (let i = 0; i < busCount; i++) {
                        const formData = new FormData();
                        formData.append('action', 'sp_add_event_bus');
                        formData.append('nonce', '<?php echo wp_create_nonce('sp_nonce'); ?>');
                        formData.append('event_id', eventId);
                        formData.append('bus_template_id', templateId);
                        formData.append('departure_time', departureTime);
                        formData.append('return_time', returnTime);
                        formData.append('departure_location', departureLocation);
                        
                        try {
                            const response = await fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                                method: 'POST',
                                body: formData
                            });
                            const data = await response.json();
                            
                            if (data.success) {
                                successCount++;
                            } else {
                                errorCount++;
                            }
                        } catch (error) {
                            errorCount++;
                        }
                    }
                    
                    addBusBtn.disabled = false;
                    addBusBtn.innerHTML = '<span class="sp-btn-icon">+</span> <?php _e('إضافة الباصات', 'saint-porphyrius'); ?>';
                    
                    if (successCount > 0) {
                        // Reload page to show new buses
                        location.reload();
                    } else if (errorCount > 0) {
                        alert('<?php _e('حدث خطأ أثناء إضافة الباصات', 'saint-porphyrius'); ?>');
                    }
                });
            }
            
            // Remove Bus Button Handlers
            document.querySelectorAll('.remove-bus-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    if (!confirm('<?php _e('هل أنت متأكد من حذف هذا الباص؟ سيتم إلغاء جميع الحجوزات.', 'saint-porphyrius'); ?>')) {
                        return;
                    }
                    
                    const busId = this.dataset.busId;
                    const card = this.closest('.sp-event-bus-card');
                    
                    const formData = new FormData();
                    formData.append('action', 'sp_remove_event_bus');
                    formData.append('nonce', '<?php echo wp_create_nonce('sp_nonce'); ?>');
                    formData.append('event_bus_id', busId);
                    
                    fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            card.remove();
                            // Check if no buses left
                            if (document.querySelectorAll('.sp-event-bus-card').length === 0) {
                                document.getElementById('event-buses-list').innerHTML = `
                                    <div class="sp-empty-buses" id="empty-buses-message">
                                        <div class="sp-empty-icon">🚌</div>
                                        <p><?php _e('لم تتم إضافة أي باصات بعد', 'saint-porphyrius'); ?></p>
                                    </div>
                                `;
                            }
                        } else {
                            alert(data.data.message || '<?php _e('حدث خطأ', 'saint-porphyrius'); ?>');
                        }
                    });
                });
            });
        });
        </script>
    <?php else: ?>
        <!-- Events List -->
        <?php if (empty($events)): ?>
            <div class="sp-empty-state">
                <div class="sp-empty-icon">📅</div>
                <h3><?php _e('لا توجد فعاليات قادمة', 'saint-porphyrius'); ?></h3>
                <p><?php _e('أنشئ فعالية جديدة للبدء', 'saint-porphyrius'); ?></p>
                <a href="<?php echo home_url('/app/admin/events?action=new'); ?>" class="sp-btn sp-btn-primary">
                    <?php _e('إنشاء فعالية', 'saint-porphyrius'); ?>
                </a>
            </div>
        <?php else: ?>
            <div class="sp-events-admin-list">
                <?php foreach ($events as $event): ?>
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
                                <?php if (!empty($event->series_id)): ?>
                                <span class="sp-status-badge" style="background:#EEF2FF; color:#3730A3;">🔁 <?php _e('متكررة', 'saint-porphyrius'); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($event->forbidden_enabled)): ?>
                                <span class="sp-forbidden-badge">⛔ <?php _e('محروم', 'saint-porphyrius'); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <?php if (!empty($event->bus_booking_enabled)): 
                            $bus_handler_list = SP_Bus::get_instance();
                            $event_buses_list = $bus_handler_list->get_event_buses($event->id, true);
                            if (!empty($event_buses_list)):
                        ?>
                        <div class="sp-bus-quick-links">
                            <?php foreach ($event_buses_list as $ebus): ?>
                            <a href="<?php echo home_url('/app/admin/bus-bookings?bus_id=' . $ebus->id); ?>" 
                               class="sp-btn sp-btn-sm sp-btn-outline sp-btn-bus-link"
                               title="<?php printf(__('باص %d - %d/%d', 'saint-porphyrius'), $ebus->bus_number, count($ebus->bookings), $ebus->capacity); ?>">
                                🚌 <?php printf(__('باص %d (%d/%d)', 'saint-porphyrius'), $ebus->bus_number, count($ebus->bookings), $ebus->capacity); ?>
                            </a>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; endif; ?>
                        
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
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
            
            <!-- Past Events Container -->
            <div id="sp-past-events-container"></div>
            
            <!-- Load More Button -->
            <div id="sp-load-more-wrapper" style="text-align: center; margin-top: var(--sp-space-lg);">
                <button type="button" id="sp-load-past-events" class="sp-btn sp-btn-outline" style="width: 100%;">
                    <?php _e('عرض الفعاليات السابقة', 'saint-porphyrius'); ?>
                </button>
            </div>
            
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const loadBtn = document.getElementById('sp-load-past-events');
                const container = document.getElementById('sp-past-events-container');
                const wrapper = document.getElementById('sp-load-more-wrapper');
                let offset = 0;
                
                if (loadBtn) {
                    loadBtn.addEventListener('click', function() {
                        loadBtn.disabled = true;
                        loadBtn.textContent = '<?php _e('جاري التحميل...', 'saint-porphyrius'); ?>';
                        
                        const formData = new FormData();
                        formData.append('action', 'sp_load_past_events');
                        formData.append('nonce', '<?php echo wp_create_nonce('sp_nonce'); ?>');
                        formData.append('offset', offset);
                        
                        fetch('<?php echo admin_url('admin-ajax.php'); ?>', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success && data.data.html) {
                                container.insertAdjacentHTML('beforeend', data.data.html);
                                offset += 5;
                                
                                if (data.data.has_more) {
                                    loadBtn.disabled = false;
                                    loadBtn.textContent = '<?php _e('عرض المزيد', 'saint-porphyrius'); ?>';
                                } else {
                                    wrapper.remove();
                                }
                            } else {
                                wrapper.remove();
                            }
                        })
                        .catch(function() {
                            loadBtn.disabled = false;
                            loadBtn.textContent = '<?php _e('حدث خطأ، حاول مرة أخرى', 'saint-porphyrius'); ?>';
                        });
                    });
                }
            });
            </script>
    <?php endif; ?>
</main>
