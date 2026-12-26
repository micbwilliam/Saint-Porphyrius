<?php
/**
 * Saint Porphyrius - Repeating events
 *
 * An event can be given a rule: every N days, every N weeks on chosen weekdays, or
 * every N months on a day of the month. The next occurrences are then created
 * automatically, each one a set number of days before its date, as a copy of the
 * most recent event of the series -- so editing the latest one carries forward.
 */

if (!defined('ABSPATH')) {
    exit;
}

class SP_Event_Series {

    const CRON_HOOK   = 'sp_generate_recurring_events';
    const MAX_LEAD    = 365;
    const MAX_PER_RUN = 60;

    private static $instance = null;
    private $table;
    private $events_table;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        global $wpdb;
        $this->table        = $wpdb->prefix . 'sp_event_series';
        $this->events_table = $wpdb->prefix . 'sp_events';

        add_action(self::CRON_HOOK, array($this, 'generate_all'));
    }

    /** False until the migration has run. */
    public function is_ready() {
        global $wpdb;
        static $ready = null;
        if ($ready === null) {
            $ready = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($this->table))) === $this->table)
                && (bool) $wpdb->get_results("SHOW COLUMNS FROM {$this->events_table} LIKE 'series_id'");
        }
        return $ready;
    }

    public static function frequencies() {
        return array(
            'daily'   => __('يومي', 'saint-porphyrius'),
            'weekly'  => __('أسبوعي', 'saint-porphyrius'),
            'monthly' => __('شهري', 'saint-porphyrius'),
        );
    }

    /** 0 = Sunday ... 6 = Saturday, as PHP's date('w'). Listed from Saturday, as the week runs here. */
    public static function weekdays() {
        return array(
            6 => __('السبت', 'saint-porphyrius'),
            0 => __('الأحد', 'saint-porphyrius'),
            1 => __('الاثنين', 'saint-porphyrius'),
            2 => __('الثلاثاء', 'saint-porphyrius'),
            3 => __('الأربعاء', 'saint-porphyrius'),
            4 => __('الخميس', 'saint-porphyrius'),
            5 => __('الجمعة', 'saint-porphyrius'),
        );
    }

    public function get($id) {
        global $wpdb;
        if (!$this->is_ready()) {
            return null;
        }
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", (int) $id));
    }

    /** The series an event belongs to (or started), if any. */
    public function get_for_event($event) {
        global $wpdb;
        if (!$this->is_ready() || !$event) {
            return null;
        }
        if (!empty($event->series_id)) {
            return $this->get($event->series_id);
        }
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE source_event_id = %d ORDER BY id DESC LIMIT 1", (int) $event->id));
    }

    /**
     * Read the repeat section of the event form and create, update or stop the series.
     *
     * @return int|WP_Error Series id, 0 when the event does not repeat.
     */
    public function save_from_form($event_id, $input) {
        global $wpdb;

        if (!$this->is_ready()) {
            return 0;
        }

        $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->events_table} WHERE id = %d", (int) $event_id));
        if (!$event) {
            return new WP_Error('no_event', __('الفعالية غير موجودة', 'saint-porphyrius'));
        }

        $series  = $this->get_for_event($event);
        $enabled = !empty($input['repeat_enabled']);

        if (!$enabled) {
            if ($series && $series->is_active) {
                $wpdb->update($this->table, array('is_active' => 0, 'updated_at' => current_time('mysql')), array('id' => $series->id));
            }
            return 0;
        }

        $frequency = isset($input['repeat_frequency']) ? sanitize_key($input['repeat_frequency']) : 'weekly';
        if (!isset(self::frequencies()[$frequency])) {
            $frequency = 'weekly';
        }

        $interval = max(1, min(52, absint(isset($input['repeat_interval']) ? $input['repeat_interval'] : 1)));
        $lead     = max(0, min(self::MAX_LEAD, absint(isset($input['repeat_lead_days']) ? $input['repeat_lead_days'] : 7)));

        $days = array();
        if ($frequency === 'weekly' && !empty($input['repeat_weekdays']) && is_array($input['repeat_weekdays'])) {
            foreach ($input['repeat_weekdays'] as $day) {
                $day = (int) $day;
                if ($day >= 0 && $day <= 6) {
                    $days[$day] = $day;
                }
            }
        }
        if ($frequency === 'weekly' && empty($days)) {
            $w = (int) date('w', strtotime($event->event_date));
            $days[$w] = $w;
        }
        ksort($days);

        $ends_on = null;
        if (!empty($input['repeat_ends_on']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $input['repeat_ends_on'])) {
            $ends_on = (string) $input['repeat_ends_on'];
            if ($ends_on < $event->event_date) {
                $ends_on = null;
            }
        }

        $data = array(
            'frequency'  => $frequency,
            'interval_n' => $interval,
            'weekdays'   => implode(',', $days),
            'month_day'  => $frequency === 'monthly' ? (int) date('j', strtotime($series ? $series->starts_on : $event->event_date)) : 0,
            'ends_on'    => $ends_on,
            'lead_days'  => $lead,
            'copy_buses' => !empty($input['repeat_copy_buses']) ? 1 : 0,
            'is_active'  => 1,
            'updated_at' => current_time('mysql'),
        );

        if ($series) {
            $wpdb->update($this->table, $data, array('id' => $series->id));
            $series_id = (int) $series->id;
        } else {
            $data['source_event_id'] = (int) $event->id;
            $data['starts_on']       = $event->event_date;
            $data['last_date']       = $event->event_date;
            $data['created_by']      = get_current_user_id();
            $data['created_at']      = current_time('mysql');
            $wpdb->insert($this->table, $data);
            $series_id = (int) $wpdb->insert_id;

            if ($series_id) {
                $wpdb->update($this->events_table, array('series_id' => $series_id), array('id' => $event->id), array('%d'), array('%d'));
            }
        }

        // NULL has to be written explicitly: $wpdb->update() would store '0000-00-00'.
        if ($series_id && $ends_on === null) {
            $wpdb->query($wpdb->prepare("UPDATE {$this->table} SET ends_on = NULL WHERE id = %d", $series_id));
        }

        if ($series_id) {
            $this->generate($series_id);
        }

        return $series_id;
    }

    /** Does the rule fall on this date? */
    public function matches($series, $date) {
        $ts    = strtotime($date . ' 00:00:00 UTC');
        $start = strtotime($series->starts_on . ' 00:00:00 UTC');
        if ($ts === false || $start === false || $ts < $start) {
            return false;
        }

        $n     = max(1, (int) $series->interval_n);
        $days  = (int) round(($ts - $start) / DAY_IN_SECONDS);

        if ($series->frequency === 'daily') {
            return $days % $n === 0;
        }

        if ($series->frequency === 'weekly') {
            $wanted = array_map('intval', array_filter(explode(',', (string) $series->weekdays), 'strlen'));
            if (empty($wanted)) {
                $wanted = array((int) gmdate('w', $start));
            }
            if (!in_array((int) gmdate('w', $ts), $wanted, true)) {
                return false;
            }
            // Weeks are counted from the Saturday on or before the first event.
            $offset     = ((int) gmdate('w', $start) + 1) % 7;
            $week_start = $start - $offset * DAY_IN_SECONDS;
            $weeks      = (int) floor(($ts - $week_start) / WEEK_IN_SECONDS);
            return $weeks % $n === 0;
        }

        if ($series->frequency === 'monthly') {
            $months = ((int) gmdate('Y', $ts) - (int) gmdate('Y', $start)) * 12 + ((int) gmdate('n', $ts) - (int) gmdate('n', $start));
            if ($months % $n !== 0) {
                return false;
            }
            $want = (int) $series->month_day > 0 ? (int) $series->month_day : (int) gmdate('j', $start);
            // "The 31st" in a shorter month means its last day.
            $want = min($want, (int) gmdate('t', $ts));
            return (int) gmdate('j', $ts) === $want;
        }

        return false;
    }

    /** First date after $after that the rule falls on, or null (rule ended / nothing in two years). */
    public function next_date($series, $after) {
        $ts = strtotime($after . ' 00:00:00 UTC');
        if ($ts === false) {
            return null;
        }
        for ($i = 1; $i <= 800; $i++) {
            $date = gmdate('Y-m-d', $ts + $i * DAY_IN_SECONDS);
            if (!empty($series->ends_on) && $series->ends_on !== '0000-00-00' && $date > $series->ends_on) {
                return null;
            }
            if ($this->matches($series, $date)) {
                return $date;
            }
        }
        return null;
    }

    /** The next few dates, for showing the admin what the rule means. */
    public function preview($series, $count = 3) {
        $dates = array();
        $after = $series->last_date;
        for ($i = 0; $i < $count; $i++) {
            $next = $this->next_date($series, $after);
            if (!$next) {
                break;
            }
            $dates[] = $next;
            $after   = $next;
        }
        return $dates;
    }

    /** Cron: create whatever is due, for every active rule. */
    public function generate_all() {
        global $wpdb;
        if (!$this->is_ready()) {
            return 0;
        }
        $created = 0;
        foreach ($wpdb->get_col("SELECT id FROM {$this->table} WHERE is_active = 1") as $id) {
            $created += $this->generate($id);
        }
        return $created;
    }

    /**
     * Create the occurrences of one rule that are due: dated up to lead_days from today.
     *
     * @return int Events created.
     */
    public function generate($series_id) {
        global $wpdb;

        $series = $this->get($series_id);
        if (!$series || !$series->is_active) {
            return 0;
        }

        $today   = current_time('Y-m-d');
        $horizon = gmdate('Y-m-d', strtotime($today . ' 00:00:00 UTC') + (int) $series->lead_days * DAY_IN_SECONDS);
        $created = 0;
        $last    = $series->last_date;

        for ($guard = 0; $guard < self::MAX_PER_RUN; $guard++) {
            $next = $this->next_date($series, $last);

            if ($next === null) {
                // Past its end date: nothing more will ever be due.
                if (!empty($series->ends_on) && $series->ends_on !== '0000-00-00') {
                    $wpdb->update($this->table, array('is_active' => 0), array('id' => $series->id));
                }
                break;
            }
            if ($next > $horizon) {
                break;
            }

            // A date that has already passed (the site was off, the rule was paused)
            // is skipped, not created late.
            if ($next >= $today) {
                $template = $this->get_template($series);
                if (!$template) {
                    $wpdb->update($this->table, array('is_active' => 0), array('id' => $series->id));
                    break;
                }
                if ($this->create_occurrence($series, $template, $next)) {
                    $created++;
                }
            }

            $last = $next;
            $wpdb->update($this->table, array('last_date' => $last), array('id' => $series->id), array('%s'), array('%d'));
        }

        return $created;
    }

    /** The newest event of the series: what the next one is copied from. */
    private function get_template($series) {
        global $wpdb;

        $event = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$this->events_table} WHERE series_id = %d ORDER BY event_date DESC, id DESC LIMIT 1",
            $series->id
        ));
        if ($event) {
            return $event;
        }
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->events_table} WHERE id = %d", $series->source_event_id));
    }

    private function create_occurrence($series, $template, $date) {
        global $wpdb;

        $data = array(
            'event_type_id'               => $template->event_type_id,
            'title_ar'                    => $template->title_ar,
            'title_en'                    => $template->title_en,
            'description'                 => $template->description,
            'event_date'                  => $date,
            'start_time'                  => $template->start_time,
            'end_time'                    => $template->end_time,
            'location_name'               => $template->location_name,
            'location_address'            => $template->location_address,
            'location_map_url'            => $template->location_map_url,
            'is_mandatory'                => (int) $template->is_mandatory,
            'forbidden_enabled'           => (int) $template->forbidden_enabled,
            'expected_attendance_enabled' => (int) $template->expected_attendance_enabled,
            'bus_booking_enabled'         => (int) $template->bus_booking_enabled,
            'bus_booking_fee'             => (int) $template->bus_booking_fee,
            'max_attendees'               => $template->max_attendees,
            // A finished or cancelled event is still a fine pattern for the next one.
            'status'                      => $template->status === 'draft' ? 'draft' : 'published',
        );
        foreach (array('attendance_points', 'late_points', 'absence_penalty') as $field) {
            if ($template->$field !== null) {
                $data[$field] = (int) $template->$field;
            }
        }

        // Keyed on the rule and the date: two cron runs overlapping, or a rule being
        // re-saved, can never create the same occurrence twice. A published copy
        // announces itself like any new event ("new event" notification).
        $result = SP_Events::get_instance()->create($data, SP_Points::make_dedupe_key('series', $series->id, $date));

        if (is_wp_error($result) || empty($result['id'])) {
            return false;
        }
        if (!empty($result['duplicate'])) {
            return false;
        }

        $event_id = (int) $result['id'];
        $wpdb->update($this->events_table, array('series_id' => (int) $series->id), array('id' => $event_id), array('%d'), array('%d'));

        // Each copy leaves the app the same number of days after its own date.
        if (isset($template->auto_remove_days) && $template->auto_remove_days !== null) {
            SP_Events::get_instance()->set_auto_remove($event_id, (int) $template->auto_remove_days);
        }

        if ($series->copy_buses && !empty($template->bus_booking_enabled) && class_exists('SP_Bus')) {
            $bus = SP_Bus::get_instance();
            foreach ((array) $bus->get_event_buses($template->id) as $row) {
                if (isset($row->is_active) && !$row->is_active) {
                    continue;
                }
                $bus->add_event_bus(array(
                    'event_id'           => $event_id,
                    'bus_template_id'    => $row->bus_template_id,
                    'bus_name'           => $row->bus_name,
                    'departure_time'     => $row->departure_time,
                    'departure_location' => $row->departure_location,
                    'return_time'        => $row->return_time,
                    'notes'              => $row->notes,
                ));
            }
        }

        return true;
    }

    /** One line describing the rule, for the events list and the form. */
    public function describe($series) {
        $n = max(1, (int) $series->interval_n);

        if ($series->frequency === 'daily') {
            $text = $n === 1 ? __('كل يوم', 'saint-porphyrius') : sprintf(__('كل %d أيام', 'saint-porphyrius'), $n);
        } elseif ($series->frequency === 'monthly') {
            $day  = (int) $series->month_day > 0 ? (int) $series->month_day : (int) date('j', strtotime($series->starts_on));
            $text = $n === 1
                ? sprintf(__('كل شهر يوم %d', 'saint-porphyrius'), $day)
                : sprintf(__('كل %1$d شهور يوم %2$d', 'saint-porphyrius'), $n, $day);
        } else {
            $names = array();
            $all   = self::weekdays();
            foreach (array_filter(explode(',', (string) $series->weekdays), 'strlen') as $d) {
                if (isset($all[(int) $d])) {
                    $names[] = $all[(int) $d];
                }
            }
            $list = implode(' و', $names);
            $text = $n === 1
                ? sprintf(__('كل أسبوع يوم %s', 'saint-porphyrius'), $list)
                : sprintf(__('كل %1$d أسابيع يوم %2$s', 'saint-porphyrius'), $n, $list);
        }

        return $text;
    }
}
