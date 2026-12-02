<?php
/**
 * Plugin Name: Sherpa Contact Form Log
 * Plugin URI: https://sherpadigital.com.au/sherpa-form-log/
 * Description: Contact form logging for WordPress. Save submissions from Elementor Pro, Divi, Gravity Forms and Contact Form 7.
 * Version: 0.3.5
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Sherpa Digital
 * Author URI: https://sherpadigital.com.au/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: sherpa-form-log
 */

namespace SherpaDigital\FormLog;

defined('ABSPATH') || exit;

final class Plugin {
    private const VERSION = '0.3.5';
    private const PAGE = 'sherpa-form-log';
    private const SCHEMA = '2';
    private const CLEANUP = 'sherpa_form_log_cleanup';
    private const CAPABILITY = 'manage_options';

    public static function boot() {
        $GLOBALS['sherpa_dashboard_providers'][self::PAGE] = [
            'capability' => self::CAPABILITY,
        ];
        include __DIR__ . '/shared/bootstrap.php';
        add_filter('sherpa_plugins_dashboard_cards', [self::class, 'dashboard_card']);
        register_activation_hook(__FILE__, [self::class, 'install']);
        add_action('admin_init', [self::class, 'retire_cleanup']);
        add_action('et_pb_contact_form_submit', [self::class, 'capture_divi'], 10, 3);
        add_action('elementor_pro/forms/process', [self::class, 'capture'], PHP_INT_MAX, 1);
        add_action('gform_after_submission', [self::class, 'capture_gravity_forms'], 10, 2);
        add_action('wpcf7_before_send_mail', [self::class, 'capture_contact_form_7'], PHP_INT_MAX, 3);
        add_action('admin_menu', [self::class, 'menu'], 100);
        add_action('admin_post_sherpa_form_log_delete', [self::class, 'delete_entry']);
        add_action('admin_post_sherpa_form_log_bulk', [self::class, 'bulk_entries']);
        add_action('admin_post_sherpa_form_log_export', [self::class, 'export']);
    }

    private static function table() {
        global $wpdb;
        return $wpdb->prefix . 'sherpa_form_log';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $collation = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            submitted_at datetime NOT NULL,
            form_name varchar(191) NOT NULL,
            page_id bigint unsigned NOT NULL DEFAULT 0,
            source_url text NOT NULL,
            fields longtext NOT NULL,
            form_builder varchar(20) NOT NULL DEFAULT 'elementor',
            read_at datetime DEFAULT NULL,
            read_by bigint unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY submitted_at (submitted_at),
            KEY form_name (form_name)
        ) $collation;");
        $columns = $wpdb->get_col("SHOW COLUMNS FROM $table");
        if (is_array($columns) && !array_diff(['form_builder', 'read_at', 'read_by'], $columns)) {
            update_option('sherpa_form_log_schema', self::SCHEMA, false);
        }
        self::retire_cleanup();
    }

    public static function retire_cleanup() {
        if (!get_option('sherpa_form_log_cleanup_retired')) {
            $result = wp_unschedule_hook(self::CLEANUP, true);
            if (!is_wp_error($result)) {
                delete_option('sherpa_form_log_retention');
                update_option('sherpa_form_log_cleanup_retired', 1, false);
            }
        }
    }

    private static function ensure_table() {
        if (get_option('sherpa_form_log_schema') !== self::SCHEMA) {
            self::install();
        }
        return get_option('sherpa_form_log_schema') === self::SCHEMA;
    }

    public static function capture($record) {
        $fields = [];
        foreach ($record->get('fields') as $id => $field) {
            $type = $field['type'] ?? '';
            if (in_array($type, ['password', 'honeypot', 'recaptcha', 'recaptcha_v3', 'html', 'step'], true)) {
                continue;
            }
            $value = $field['value'] ?? '';
            if ($type === 'upload') {
                $value = $value === '' || $value === [] ? '' : '[File submitted]';
            }
            $fields[] = [
                'id' => (string) $id,
                'label' => (string) ($field['title'] ?? $id),
                'value' => $value,
                'type' => $type,
            ];
        }
        $page_id = self::post_id('queried_id') ?: self::post_id('post_id');
        self::save('elementor', (string) $record->get_form_settings('form_name'), $page_id, $fields);
    }

    public static function capture_divi($processed_fields, $has_error, $form_info) {
        if ($has_error || !is_array($processed_fields)) {
            return;
        }
        $fields = [];
        foreach ($processed_fields as $key => $field) {
            $metadata = is_array($field) && array_key_exists('value', $field) ? $field : [];
            $type = $metadata['field_type'] ?? $metadata['type'] ?? '';
            if (in_array($type, ['password', 'captcha', 'honeypot', 'recaptcha', 'recaptcha_v3', 'html'], true)) {
                continue;
            }
            $id = (string) ($metadata['field_id'] ?? $metadata['id'] ?? $key);
            $value = $metadata ? $metadata['value'] : $field;
            if (in_array($type, ['file', 'upload'], true)) {
                $value = empty($value) ? '' : '[File submitted]';
            }
            $fields[] = [
                'id' => $id,
                'label' => (string) ($metadata['field_label'] ?? $metadata['label'] ?? $id),
                'value' => $value,
                'type' => $type,
            ];
        }
        if (!$fields) {
            return;
        }
        $page_id = absint($form_info['post_id'] ?? 0) ?: get_queried_object_id() ?: get_the_ID();
        $name = $form_info['title'] ?? $form_info['form_title'] ?? $form_info['contact_form_title'] ?? '';
        self::save('divi', is_string($name) && trim($name) !== '' ? $name : 'Divi Contact Form', (int) $page_id, $fields);
    }

    public static function capture_gravity_forms($entry, $form) {
        if (($entry['status'] ?? '') !== 'active') {
            return;
        }
        $fields = [];
        foreach ($form['fields'] ?? [] as $field) {
            $type = $field->get_input_type();
            if (in_array($type, ['password', 'creditcard', 'captcha', 'honeypot', 'hidden', 'html', 'section', 'page'], true)) {
                continue;
            }
            $inputs = $field->get_entry_inputs() ?: [['id' => $field->id]];
            foreach ($inputs as $input) {
                $id = (string) $input['id'];
                if (!isset($entry[$id])) {
                    continue;
                }
                $label = $field->label ?: $id;
                $input_label = $input['customLabel'] ?? '';
                if ($input_label === '') {
                    $input_label = $input['label'] ?? '';
                }
                if ($input_label !== '') {
                    $label .= ' — ' . $input_label;
                }
                $value = $entry[$id];
                if (in_array($type, ['fileupload', 'post_image', 'signature'], true)) {
                    $value = empty($value) || $value === '[]' ? '' : '[File submitted]';
                }
                $fields[] = ['id' => $id, 'label' => $label, 'value' => $value, 'type' => $type];
            }
        }
        self::save('gravity_forms', (string) ($form['title'] ?? ''), get_queried_object_id(), $fields, (string) ($entry['source_url'] ?? ''));
    }

    public static function capture_contact_form_7($form, $abort, $submission) {
        if ($abort || $submission->get_meta('do_not_store')) {
            return;
        }
        $posted = $submission->get_posted_data();
        $uploads = $submission->uploaded_files();
        $fields = [];
        foreach ($form->scan_form_tags() as $tag) {
            $id = $tag->name;
            if ($id === '' || strncmp($id, '_', 1) === 0 || isset($fields[$id])) {
                continue;
            }
            if ('file' === $tag->basetype) {
                $value = empty($uploads[$id]) ? '' : '[File submitted]';
            } elseif (in_array($tag->basetype, ['text', 'email', 'url', 'tel', 'number', 'range', 'date', 'textarea', 'select', 'checkbox', 'radio', 'acceptance'], true) && isset($posted[$id])) {
                $value = $posted[$id];
            } else {
                continue;
            }
            $fields[$id] = ['id' => $id, 'label' => $id, 'value' => $value, 'type' => $tag->basetype];
        }
        self::save('contact_form_7', $form->title(), absint($submission->get_meta('container_post_id')), array_values($fields));
    }

    private static function save($builder, $name, $page_id, $fields, $source_hint = '') {
        global $wpdb;
        if (!self::ensure_table()) {
            return;
        }
        $encoded = wp_json_encode($fields, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return;
        }

        $source = self::source_url($page_id, $source_hint);
        $name = trim(sanitize_text_field($name));
        $name = wp_html_excerpt($name === '' ? 'Unnamed form' : $name, 191);
        $previous_suppression = $wpdb->suppress_errors();
        $inserted = $wpdb->insert(self::table(), [
            'submitted_at' => gmdate('Y-m-d H:i:s'),
            'form_name' => $name,
            'page_id' => $page_id,
            'source_url' => $source,
            'fields' => $encoded,
            'form_builder' => $builder,
        ], ['%s', '%s', '%d', '%s', '%s', '%s']);
        $wpdb->suppress_errors($previous_suppression);
        if ($inserted === false) {
            update_option('sherpa_form_log_last_write_failure', time(), false);
        }
    }

    private static function post_id($key) {
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? absint($_POST[$key]) : 0;
    }

    private static function source_url($page_id, $source_hint = '') {
        if ($source_hint === '' && isset($_SERVER['HTTP_REFERER']) && is_string($_SERVER['HTTP_REFERER'])) {
            $source_hint = wp_unslash($_SERVER['HTTP_REFERER']);
        }
        $referrer = $source_hint === '' ? '' : esc_url_raw($source_hint, ['http', 'https']);
        $parts = wp_parse_url($referrer);
        $site = wp_parse_url(home_url('/'));
        if (!empty($parts['scheme']) && !empty($parts['host'])
            && strcasecmp($parts['host'], $site['host'] ?? '') === 0
            && !isset($parts['user']) && !isset($parts['pass'])) {
            return explode('?', explode('#', $referrer, 2)[0], 2)[0];
        }
        return $page_id ? (string) get_permalink($page_id) : '';
    }

    public static function menu() {
        $hook = add_submenu_page('sherpa-plugins', 'Sherpa Contact Form Log', 'Contact Form Log', self::CAPABILITY, self::PAGE, [self::class, 'render']);
        if ($hook) {
            add_action('admin_enqueue_scripts', static function ($screen) use ($hook) {
                if ($screen === $hook) {
                    wp_enqueue_style('sherpa-form-log-admin', plugins_url('assets/admin.css', __FILE__), [], self::VERSION);
                    wp_enqueue_script('sherpa-form-log-admin', plugins_url('assets/admin.js', __FILE__), [], self::VERSION, true);
                }
            });
        }
    }

    public static function dashboard_card($cards) {
        $cards[self::PAGE] = [
            'title' => 'Contact Form Log',
            'description' => 'View and export submissions from supported form builders.',
            'version' => self::VERSION,
            'icon' => 'dashicons-feedback',
            'stats_callback' => [self::class, 'dashboard_stats'],
        ];
        return $cards;
    }

    public static function dashboard_stats() {
        global $wpdb;
        if (!self::ensure_table()) {
            return ['status' => 'Storage unavailable', 'warning' => true];
        }
        $table = self::table();
        $counts = $wpdb->get_row("SELECT COUNT(*) AS total, COUNT(*) - COUNT(read_at) AS unread FROM $table");
        return [
            'status' => 'Available',
            'metrics' => ['Entries' => (int) ($counts->total ?? 0), 'Unread' => (int) ($counts->unread ?? 0)],
        ];
    }

    private static function builder_label($builder) {
        $labels = [
            'elementor' => 'Elementor Pro',
            'divi' => 'Divi',
            'gravity_forms' => 'Gravity Forms',
            'contact_form_7' => 'Contact Form 7',
        ];
        return $labels[$builder] ?? 'Unknown';
    }

    private static function require_admin() {
        if (!current_user_can(self::CAPABILITY)) {
            wp_die('You do not have access to the form log.', '', ['response' => 403]);
        }
    }

    private static function input($key) {
        return isset($_GET[$key]) && is_string($_GET[$key])
            ? sanitize_text_field(wp_unslash($_GET[$key]))
            : '';
    }

    private static function date_input($key) {
        $value = self::input($key);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, wp_timezone());
        return $date && $date->format('Y-m-d') === $value ? $value : '';
    }

    private static function filters() {
        return [
            'q' => self::input('q'),
            'form' => self::input('form'),
            'status' => self::input('status'),
            'from' => self::date_input('from'),
            'to' => self::date_input('to'),
        ];
    }

    private static function where($filters, &$args) {
        global $wpdb;
        $args = [0];
        $where = 'id > %d';
        if ($filters['q'] !== '') {
            $like = '%' . $wpdb->esc_like($filters['q']) . '%';
            $where .= ' AND (form_name LIKE %s OR source_url LIKE %s OR fields LIKE %s)';
            array_push($args, $like, $like, $like);
        }
        if ($filters['form'] !== '') {
            $where .= ' AND form_name = %s';
            $args[] = $filters['form'];
        }
        if ($filters['status'] === 'unread') {
            $where .= ' AND read_at IS NULL';
        } elseif ($filters['status'] === 'read') {
            $where .= ' AND read_at IS NOT NULL';
        }
        foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
            if ($filters[$key] === '') {
                continue;
            }
            $date = new \DateTimeImmutable($filters[$key], wp_timezone());
            if ($key === 'to') {
                $date = $date->modify('+1 day');
            }
            $where .= " AND submitted_at $operator %s";
            $args[] = $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
        return $where;
    }

    private static function base_url() {
        return menu_page_url(self::PAGE, false);
    }

    private static function field_text($value) {
        if (is_array($value) || is_object($value)) {
            return (string) wp_json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return (string) $value;
    }

    private static function submitter_email($encoded_fields) {
        $fallback = '';
        foreach (json_decode($encoded_fields, true) ?: [] as $field) {
            $value = $field['value'] ?? '';
            if (is_array($value) && count($value) === 1) {
                $value = reset($value);
            }
            if (!is_string($value) || !is_email(trim($value))) {
                continue;
            }
            if (($field['type'] ?? '') === 'email') {
                return trim($value);
            }
            // Older entries do not store field types.
            $label = ($field['label'] ?? '') . ' ' . ($field['id'] ?? '');
            if ($fallback === '' && empty($field['type']) && preg_match('/(?:^|[^a-z])e[-_ ]?mail(?:$|[^a-z])/i', $label)) {
                $fallback = trim($value);
            }
        }
        return $fallback;
    }

    private static function display_date($utc) {
        return get_date_from_gmt($utc, get_option('date_format') . ' ' . get_option('time_format'));
    }

    public static function render() {
        global $wpdb;
        self::require_admin();
        $table_ready = self::ensure_table();
        $table = self::table();
        $base = self::base_url();
        $filters = self::filters();
        $filter_links = array_map('rawurlencode', $filters);
        $logo_url = plugins_url('shared/assets/sherpa-digital-logo.png', __FILE__);
        echo '<div class="wrap"><h1 class="sherpa-form-log-heading">';
        echo '<img src="' . esc_url($logo_url) . '" alt="Sherpa Digital" width="64" height="64"> Sherpa Contact Form Log</h1>';
        if (!$table_ready) {
            echo '<div class="notice notice-error"><p>The form log database table could not be created.</p></div></div>';
            return;
        }
        if (self::input('deleted') === '1') {
            echo '<div class="notice notice-success"><p>Entry deleted.</p></div>';
        }
        $last_failure = (int) get_option('sherpa_form_log_last_write_failure');
        if ($last_failure) {
            echo '<div class="notice notice-warning"><p>A database write failed while saving a submission. Last failure ' . esc_html(wp_date('Y-m-d H:i:s T', $last_failure)) . '.</p></div>';
        }
        $id = absint(self::input('entry'));
        if ($id) {
            self::render_entry($id, $filter_links);
            echo '</div>';
            return;
        }

        $bulk_result = self::input('bulk_result');
        if (in_array($bulk_result, ['read', 'delete'], true)) {
            $count = absint(self::input('affected'));
            $message = $bulk_result === 'read'
                ? _n('%s entry marked as read.', '%s entries marked as read.', $count, 'sherpa-form-log')
                : _n('%s entry deleted.', '%s entries deleted.', $count, 'sherpa-form-log');
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf($message, number_format_i18n($count))) . '</p></div>';
        }

        $where = self::where($filters, $args);
        $total = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE $where",
            array_merge([$table], $args)
        ));
        $max_page = max(1, (int) ceil($total / 25));
        $page = min($max_page, max(1, absint(self::input('log_page'))));
        $args[] = ($page - 1) * 25;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, submitted_at, form_name, source_url, form_builder, read_at, fields FROM $table WHERE $where ORDER BY id DESC LIMIT 25 OFFSET %d",
            $args
        ));
        $forms = $wpdb->get_col("SELECT DISTINCT form_name FROM $table ORDER BY form_name");
        $export = wp_nonce_url(add_query_arg(array_merge($filter_links, [
            'action' => 'sherpa_form_log_export',
        ]), admin_url('admin-post.php')), 'sherpa_form_log_export');
        ?>
        <form method="get" action="<?php echo esc_url(strtok($base, '?')); ?>">
            <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE); ?>">
            <div class="sherpa-form-log-filters">
                <label>Search <input type="search" name="q" value="<?php echo esc_attr($filters['q']); ?>"></label>
                <label>Form <select name="form">
                    <option value="">All forms</option>
                    <?php foreach ($forms as $form) : ?>
                        <option value="<?php echo esc_attr($form); ?>" <?php selected($form, $filters['form']); ?>><?php echo esc_html($form); ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label>Status <select name="status">
                    <option value="">All statuses</option>
                    <option value="unread" <?php selected('unread', $filters['status']); ?>>Unread</option>
                    <option value="read" <?php selected('read', $filters['status']); ?>>Read</option>
                </select></label>
                <label>From <input type="date" name="from" value="<?php echo esc_attr($filters['from']); ?>"></label>
                <label>To <input type="date" name="to" value="<?php echo esc_attr($filters['to']); ?>"></label>
                <div class="sherpa-form-log-filter-actions">
                    <?php submit_button('Filter', 'secondary', 'filter', false); ?>
                    <a class="button" href="<?php echo esc_url($base); ?>">Reset</a>
                    <a class="button" href="<?php echo esc_url($export); ?>">Export filtered CSV</a>
                </div>
            </div>
        </form>
        <form method="post" class="sherpa-form-log-bulk" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
              data-select-entry="<?php echo esc_attr__('Select at least one entry.', 'sherpa-form-log'); ?>"
              data-confirm-one="<?php echo esc_attr__('Permanently delete 1 selected entry?', 'sherpa-form-log'); ?>"
              data-confirm-many="<?php echo esc_attr__('Permanently delete %d selected entries?', 'sherpa-form-log'); ?>">
        <?php wp_nonce_field('sherpa_form_log_bulk', '_wpnonce', false); ?>
        <input type="hidden" name="action" value="sherpa_form_log_bulk">
        <input type="hidden" name="log_page" value="<?php echo esc_attr($page); ?>">
        <?php foreach ($filters as $name => $value) : ?>
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>">
        <?php endforeach; ?>
        <?php if ($rows) : ?>
            <p>
                <label for="sherpa-form-log-bulk-action" class="screen-reader-text"><?php esc_html_e('Bulk actions', 'sherpa-form-log'); ?></label>
                <select id="sherpa-form-log-bulk-action" name="bulk_action" required>
                    <option value=""><?php esc_html_e('Bulk actions', 'sherpa-form-log'); ?></option>
                    <option value="read"><?php esc_html_e('Mark as read', 'sherpa-form-log'); ?></option>
                    <option value="delete" disabled><?php esc_html_e('Delete permanently', 'sherpa-form-log'); ?></option>
                </select>
                <button type="submit" class="button action"><?php esc_html_e('Apply', 'sherpa-form-log'); ?></button>
                <span role="status"></span>
            </p>
        <?php endif; ?>
        <table class="widefat striped sherpa-form-log-entries">
            <thead><tr><td class="check-column"><?php if ($rows) : ?><input type="checkbox" class="sherpa-form-log-select-all" aria-label="<?php esc_attr_e('Select all entries on this page', 'sherpa-form-log'); ?>" disabled><?php endif; ?></td><th scope="col">Entry ID</th><th scope="col">Submitted</th><th scope="col">Submitter email</th><th scope="col">Form</th><th scope="col">Builder</th><th scope="col">Status</th><th scope="col">Source page</th></tr></thead>
            <tbody>
            <?php if (!$rows) : ?>
                <tr><td colspan="8">No matching submissions.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row) :
                $entry_url = add_query_arg(array_merge($filter_links, ['log_page' => $page, 'entry' => $row->id]), $base);
                $unread = !$row->read_at;
                if ($unread) {
                    $entry_url = add_query_arg('_wpnonce', wp_create_nonce('sherpa_form_log_read_' . $row->id), $entry_url);
                }
                ?>
                <tr<?php if ($unread) : ?> class="is-unread"<?php endif; ?>>
                    <th scope="row" class="check-column"><input type="checkbox" name="entries[]" value="<?php echo esc_attr($row->id); ?>" aria-label="<?php echo esc_attr(sprintf(__('Select entry %s', 'sherpa-form-log'), $row->id)); ?>"></th>
                    <td><a href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html($row->id); ?></a></td>
                    <td><a href="<?php echo esc_url($entry_url); ?>"><?php echo esc_html(self::display_date($row->submitted_at)); ?></a></td>
                    <td><?php echo esc_html(self::submitter_email($row->fields) ?: '—'); ?></td>
                    <td><?php echo esc_html($row->form_name); ?></td>
                    <td><?php echo esc_html(self::builder_label($row->form_builder)); ?></td>
                    <td><?php echo $unread ? 'Unread' : 'Read'; ?></td>
                    <td><?php echo esc_html($row->source_url ?: 'Unavailable'); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </form>
        <p><?php echo esc_html(number_format_i18n($total)); ?> matching submissions</p>
        <?php if ($page > 1) : ?>
            <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($filter_links, ['log_page' => $page - 1]), $base)); ?>">Previous</a>
        <?php endif; ?>
        <?php if ($page < $max_page) : ?>
            <a class="button" href="<?php echo esc_url(add_query_arg(array_merge($filter_links, ['log_page' => $page + 1]), $base)); ?>">Next</a>
        <?php endif; ?>
        </div>
        <?php
    }

    private static function render_entry($id, $filters) {
        global $wpdb;
        $table = self::table();
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE id = %d", $id
        ));
        $filters['log_page'] = max(1, absint(self::input('log_page')));
        echo '<p><a href="' . esc_url(add_query_arg($filters, self::base_url())) . '">Back to submissions</a></p>';
        if (!$row) {
            echo '<p>Submission unavailable.</p>';
            return;
        }
        // The entry can be viewed without a nonce, but only a trusted link can change its read status.
        if (!$row->read_at && wp_verify_nonce(self::input('_wpnonce'), 'sherpa_form_log_read_' . $id)) {
            $wpdb->query($wpdb->prepare(
                "UPDATE $table SET read_at = %s, read_by = %d WHERE id = %d AND read_at IS NULL",
                gmdate('Y-m-d H:i:s'), get_current_user_id(), $id
            ));
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
            if (!$row) {
                echo '<p>Submission unavailable.</p>';
                return;
            }
        }
        echo '<h2>' . esc_html($row->form_name) . '</h2>';
        echo '<p><strong>Entry ID</strong> ' . esc_html($row->id) . '</p>';
        echo '<p>' . esc_html(self::display_date($row->submitted_at)) . '</p>';
        echo '<p>Builder ' . esc_html(self::builder_label($row->form_builder)) . '</p>';
        if ($row->read_at) {
            $reader = $row->read_by ? get_userdata((int) $row->read_by) : false;
            $read_label = $reader ? 'First read by ' . $reader->display_name : 'First read';
            echo '<p>' . esc_html($read_label . ' on ' . self::display_date($row->read_at)) . '</p>';
        }
        echo '<p>Source page ' . esc_html($row->source_url ?: 'Unavailable') . '</p>';
        echo '<table class="widefat striped"><thead><tr><th scope="col">Field</th><th scope="col">Value</th></tr></thead><tbody>';
        foreach (json_decode($row->fields, true) ?: [] as $field) {
            echo '<tr><th scope="row">' . esc_html($field['label'] ?: $field['id']) . '</th><td class="sherpa-form-log-field-value">' . esc_html(self::field_text($field['value'])) . '</td></tr>';
        }
        echo '</tbody></table>';
        ?>
        <form method="post" class="sherpa-form-log-delete" data-confirm="<?php echo esc_attr__('Permanently delete this entry?', 'sherpa-form-log'); ?>" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="sherpa_form_log_delete">
            <input type="hidden" name="entry" value="<?php echo esc_attr($id); ?>">
            <?php wp_nonce_field('sherpa_form_log_delete_' . $id); ?>
            <p><button class="button button-link-delete" type="submit">Delete entry</button></p>
        </form>
        <?php
    }

    public static function delete_entry() {
        global $wpdb;
        self::require_admin();
        $id = self::post_id('entry');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$id) {
            wp_die('Invalid delete request.', '', ['response' => 400]);
        }
        check_admin_referer('sherpa_form_log_delete_' . $id);
        if (!self::ensure_table() || $wpdb->delete(self::table(), ['id' => $id], ['%d']) === false) {
            wp_die('Could not delete this entry.', '', ['response' => 500]);
        }
        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'deleted' => '1'], admin_url('admin.php')));
        exit;
    }

    public static function bulk_entries() {
        global $wpdb;
        self::require_admin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Invalid bulk action request.', '', ['response' => 400]);
        }
        check_admin_referer('sherpa_form_log_bulk');

        $action = isset($_POST['bulk_action']) && is_string($_POST['bulk_action'])
            ? sanitize_key(wp_unslash($_POST['bulk_action']))
            : '';
        $entries = isset($_POST['entries']) && is_array($_POST['entries'])
            ? wp_unslash($_POST['entries'])
            : [];
        if (!in_array($action, ['read', 'delete'], true) || !$entries || count($entries) > 25) {
            wp_die('Choose a bulk action and select up to 25 entries.', '', ['response' => 400]);
        }
        $ids = [];
        foreach ($entries as $entry) {
            $id = is_string($entry) && preg_match('/^[0-9]+$/D', $entry)
                ? filter_var($entry, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if (!$id) {
                wp_die('Invalid entry ID.', '', ['response' => 400]);
            }
            $ids[$id] = $id;
        }

        if (!self::ensure_table()) {
            wp_die('Could not update the selected entries.', '', ['response' => 500]);
        }
        $table = self::table();
        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        if ($action === 'read') {
            $affected = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET read_at = %s, read_by = %d WHERE read_at IS NULL AND id IN ($placeholders)",
                array_merge([$table, gmdate('Y-m-d H:i:s'), get_current_user_id()], array_values($ids))
            ));
        } else {
            $affected = $wpdb->query($wpdb->prepare(
                "DELETE FROM %i WHERE id IN ($placeholders)",
                array_merge([$table], array_values($ids))
            ));
        }
        if ($affected === false) {
            wp_die('Could not update the selected entries.', '', ['response' => 500]);
        }

        $redirect = ['page' => self::PAGE, 'bulk_result' => $action, 'affected' => $affected, 'log_page' => max(1, self::post_id('log_page'))];
        foreach (['q', 'form', 'status', 'from', 'to'] as $key) {
            if (isset($_POST[$key]) && is_string($_POST[$key])) {
                $redirect[$key] = rawurlencode(sanitize_text_field(wp_unslash($_POST[$key])));
            }
        }
        wp_safe_redirect(add_query_arg($redirect, admin_url('admin.php')), 303);
        exit;
    }

    private static function csv_row($cells) {
        foreach ($cells as &$cell) {
            $cell = (string) $cell;
            if (preg_match('/^(?:[\p{Z}\s]*[=+@-]|[\t\r\n])/u', $cell)) {
                $cell = "'" . $cell;
            }
            $cell = '"' . str_replace('"', '""', $cell) . '"';
        }
        // CSV cells are quoted above. HTML escaping would corrupt the downloaded values.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output is a CSV record, not HTML.
        echo implode(',', $cells) . "\r\n";
    }

    public static function export() {
        global $wpdb;
        self::require_admin();
        check_admin_referer('sherpa_form_log_export');
        if (!self::ensure_table()) {
            wp_die('The form log database table is unavailable.', '', ['response' => 500]);
        }
        $table = self::table();
        $where = self::where(self::filters(), $args);
        $last = (int) $wpdb->get_var("SELECT MAX(id) FROM $table");
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="sherpa-form-log-' . gmdate('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        self::csv_row(['Submission ID', 'Submitted (UTC)', 'Form', 'Page ID', 'Source page', 'Field ID', 'Field label', 'Value', 'Builder', 'Read status']);

        while ($last > 0) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM $table WHERE $where AND id <= %d ORDER BY id DESC LIMIT 250",
                array_merge($args, [$last])
            ));
            if (!$rows) {
                break;
            }
            foreach ($rows as $row) {
                $base = [$row->id, $row->submitted_at, $row->form_name, $row->page_id, $row->source_url];
                $fields = json_decode($row->fields, true) ?: [['id' => '', 'label' => '', 'value' => '']];
                foreach ($fields as $field) {
                    self::csv_row(array_merge($base, [$field['id'], $field['label'], self::field_text($field['value']), self::builder_label($row->form_builder), $row->read_at ? 'Read' : 'Unread']));
                }
                $last = (int) $row->id - 1;
            }
        }
        exit;
    }
}

Plugin::boot();
