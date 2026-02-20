<?php
namespace BricksRecruitee\Admin;

use BricksRecruitee\Sync\JobSynchronizer;
use BricksRecruitee\Logging\ActionLogger;

class AdminSettings {
    private $job_synchronizer;

    public function __construct(JobSynchronizer $job_synchronizer) {
        $this->job_synchronizer = $job_synchronizer;
    }

    public function add_admin_menu() {
        add_menu_page(
            'Bricks Recruitee Settings',
            'Bricks Recruitee',
            'manage_options',
            'bricks-recruitee',
            [$this, 'display_settings_page'],
            'dashicons-businessman'
        );

        add_submenu_page(
            'bricks-recruitee',
            'Action Logs',
            'Action Logs',
            'manage_options',
            'bricks-recruitee-logs',
            [$this, 'display_logs_page']
        );
    }

    public function display_settings_page() {
        ?>
        <div class="wrap">
            <h1>Bricks Recruitee Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('bricks_recruitee_options');
                do_settings_sections('bricks-recruitee');
                submit_button();
                ?>
            </form>
            <hr>
            <h2>Synchronize Jobs</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="bricks-recruitee-sync-form">
                <input type="hidden" name="action" value="bricks_recruitee_sync_now">
                <?php wp_nonce_field('bricks_recruitee_sync_now', 'bricks_recruitee_sync_nonce'); ?>
                <?php submit_button('Sync Jobs Now', 'primary', 'submit', false, ['id' => 'bricks-recruitee-sync-button']); ?>
            </form>
        </div>
        <script>
        jQuery(document).ready(function($) {
            $('#bricks-recruitee-sync-form').on('submit', function() {
                $('#bricks-recruitee-sync-button').prop('disabled', true).val('Syncing...');
            });
        });
        </script>
        <?php
    }

    public function display_logs_page() {
        if (!class_exists('BricksRecruitee\Logging\ActionLogger')) {
            wp_die('Logging functionality is not available.');
        }

        if (isset($_POST['clear_logs']) && check_admin_referer('bricks_recruitee_clear_logs', 'bricks_recruitee_clear_logs_nonce')) {
            $type = isset($_POST['log_type']) ? sanitize_key($_POST['log_type']) : null;
            ActionLogger::clear_logs($type);
            add_settings_error(
                'bricks_recruitee_messages',
                'bricks_recruitee_message',
                $type ? sprintf('Logs of type %s cleared successfully.', ActionLogger::LOG_TYPES[$type]) : 'All logs cleared successfully.',
                'success'
            );
        }

        // Get log type filter from URL if present
        $type_filter = isset($_GET['type']) ? sanitize_key($_GET['type']) : null;
        $logs = ActionLogger::get_logs($type_filter);

        // Include the template
        include BRICKS_RECRUITEE_PLUGIN_DIR . 'templates/admin/logs-page.php';
    }

    public function register_settings() {
        register_setting('bricks_recruitee_options', 'bricks_recruitee_recruitee_api_key');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_recruitee_company_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_recruitee_subdomain');

        register_setting('bricks_recruitee_options', 'bricks_recruitee_cron_enabled');
        register_setting(
            'bricks_recruitee_options',
            'bricks_recruitee_cron_frequency',
            [
                'type' => 'string',
                'sanitize_callback' => [$this, 'sanitize_cron_frequency'],
                'default' => 'daily'
            ]
        );

        register_setting('bricks_recruitee_options', 'bricks_recruitee_form_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_cv_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_cv_alt_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_cover_letter_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_extra_files_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_name_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_email_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_phone_field_id');
        register_setting('bricks_recruitee_options', 'bricks_recruitee_success_redirect_url');

        add_settings_section(
            'bricks_recruitee_api_settings',
            'Recruitee API Settings',
            [$this, 'api_settings_section_callback'],
            'bricks-recruitee'
        );

        add_settings_field(
            'bricks_recruitee_recruitee_api_key',
            'Recruitee API Key',
            [$this, 'api_key_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_api_settings'
        );

        add_settings_field(
            'bricks_recruitee_recruitee_company_id',
            'Recruitee Company ID',
            [$this, 'company_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_api_settings'
        );

        add_settings_field(
            'bricks_recruitee_recruitee_subdomain',
            'Recruitee Subdomain',
            [$this, 'subdomain_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_api_settings'
        );

        add_settings_section(
            'bricks_recruitee_cron_settings',
            'Cron Job Settings',
            [$this, 'cron_settings_section_callback'],
            'bricks-recruitee'
        );

        add_settings_field(
            'bricks_recruitee_cron_enabled',
            'Enable Cron Job',
            [$this, 'cron_enabled_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_cron_settings'
        );

        add_settings_field(
            'bricks_recruitee_cron_frequency',
            'Cron Job Frequency',
            [$this, 'cron_frequency_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_cron_settings'
        );

        add_settings_section(
            'bricks_recruitee_form_settings',
            'Bricks Form Settings',
            [$this, 'form_settings_section_callback'],
            'bricks-recruitee'
        );

        add_settings_field(
            'bricks_recruitee_form_id',
            'Bricks Form ID',
            [$this, 'form_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_cv_field_id',
            'CV/Resume Field ID',
            [$this, 'cv_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_cv_alt_field_id',
            'CV Alternative Field ID',
            [$this, 'cv_alt_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_cover_letter_field_id',
            'Cover Letter Field ID',
            [$this, 'cover_letter_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_extra_files_field_id',
            'Extra Files Field ID',
            [$this, 'extra_files_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_name_field_id',
            'Name Field ID',
            [$this, 'name_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_email_field_id',
            'Email Field ID',
            [$this, 'email_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_phone_field_id',
            'Phone Field ID',
            [$this, 'phone_field_id_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );

        add_settings_field(
            'bricks_recruitee_success_redirect_url',
            'Success Redirect URL',
            [$this, 'success_redirect_url_field_callback'],
            'bricks-recruitee',
            'bricks_recruitee_form_settings'
        );
    }

    public function api_settings_section_callback() {
        echo '<p>Enter your Recruitee API settings below:</p>';
    }

    public function api_key_field_callback() {
        $api_key = get_option('bricks_recruitee_recruitee_api_key');
        echo '<input type="text" name="bricks_recruitee_recruitee_api_key" value="' . esc_attr($api_key) . '" class="regular-text">';
    }

    public function company_id_field_callback() {
        $company_id = get_option('bricks_recruitee_recruitee_company_id');
        echo '<input type="text" name="bricks_recruitee_recruitee_company_id" value="' . esc_attr($company_id) . '" class="regular-text">';
    }

    public function subdomain_field_callback() {
        $subdomain = get_option('bricks_recruitee_recruitee_subdomain', '');
        echo '<input type="text" name="bricks_recruitee_recruitee_subdomain" value="' . esc_attr($subdomain) . '" class="regular-text">';
        echo '<p class="description">Enter your Recruitee subdomain (e.g., yourcompany for yourcompany.recruitee.com)</p>';
    }

    public function cron_settings_section_callback() {
        echo '<p>Configure the automatic job synchronization settings:</p>';
    }

    public function cron_enabled_field_callback() {
        $cron_enabled = get_option('bricks_recruitee_cron_enabled', '0');
        echo '<input type="checkbox" name="bricks_recruitee_cron_enabled" value="1" ' . checked('1', $cron_enabled, false) . '>';
    }

    public function cron_frequency_field_callback() {
        $cron_frequency = get_option('bricks_recruitee_cron_frequency', 'daily');
        $options = [
            'minute' => 'Every Minute',
            'hourly' => 'Hourly',
            'twicedaily' => 'Twice Daily',
            'daily' => 'Daily',
            'weekly' => 'Weekly'
        ];
        echo '<select name="bricks_recruitee_cron_frequency">';
        foreach ($options as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($cron_frequency, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">Note: "Every Minute" option may impact server performance. Use with caution.</p>';
    }

    public function form_settings_section_callback() {
        echo '<p>Configure the Bricks Builder form field mappings. These IDs must match your Bricks form element IDs.</p>';
    }

    public function form_id_field_callback() {
        $form_id = get_option('bricks_recruitee_form_id');
        echo '<input type="text" name="bricks_recruitee_form_id" value="' . esc_attr($form_id) . '" class="regular-text">';
        echo '<p class="description">The Form ID from your Bricks application form element.</p>';
    }

    public function cv_field_id_field_callback() {
        $cv_field_id = get_option('bricks_recruitee_cv_field_id');
        echo '<input type="text" name="bricks_recruitee_cv_field_id" value="' . esc_attr($cv_field_id) . '" class="regular-text">';
        echo '<p class="description">Field ID for the CV/resume file upload (e.g., form-field-abc123).</p>';
    }

    public function cv_alt_field_id_field_callback() {
        $cv_alt_field_id = get_option('bricks_recruitee_cv_alt_field_id');
        echo '<input type="text" name="bricks_recruitee_cv_alt_field_id" value="' . esc_attr($cv_alt_field_id) . '" class="regular-text">';
        echo '<p class="description">Optional alternative field ID for CV upload. Leave empty if not needed.</p>';
    }

    public function cover_letter_field_id_field_callback() {
        $cover_letter_field_id = get_option('bricks_recruitee_cover_letter_field_id');
        echo '<input type="text" name="bricks_recruitee_cover_letter_field_id" value="' . esc_attr($cover_letter_field_id) . '" class="regular-text">';
        echo '<p class="description">Field ID for the cover letter textarea.</p>';
    }

    public function extra_files_field_id_field_callback() {
        $extra_files_field_id = get_option('bricks_recruitee_extra_files_field_id');
        echo '<input type="text" name="bricks_recruitee_extra_files_field_id" value="' . esc_attr($extra_files_field_id) . '" class="regular-text">';
        echo '<p class="description">Field ID for additional file uploads. Leave empty if not needed.</p>';
    }

    public function name_field_id_field_callback() {
        $name_field_id = get_option('bricks_recruitee_name_field_id', 'name');
        echo '<input type="text" name="bricks_recruitee_name_field_id" value="' . esc_attr($name_field_id) . '" class="regular-text">';
    }

    public function email_field_id_field_callback() {
        $email_field_id = get_option('bricks_recruitee_email_field_id', 'email');
        echo '<input type="text" name="bricks_recruitee_email_field_id" value="' . esc_attr($email_field_id) . '" class="regular-text">';
    }

    public function phone_field_id_field_callback() {
        $phone_field_id = get_option('bricks_recruitee_phone_field_id', 'phone');
        echo '<input type="text" name="bricks_recruitee_phone_field_id" value="' . esc_attr($phone_field_id) . '" class="regular-text">';
    }

    public function success_redirect_url_field_callback() {
        $success_redirect_url = get_option('bricks_recruitee_success_redirect_url');
        echo '<input type="url" name="bricks_recruitee_success_redirect_url" value="' . esc_attr($success_redirect_url) . '" class="regular-text">';
        echo '<p class="description">URL to redirect to after successful application. Defaults to site home if empty.</p>';
    }

    public function handle_sync_now() {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized');
        }

        check_admin_referer('bricks_recruitee_sync_now', 'bricks_recruitee_sync_nonce');

        $result = $this->job_synchronizer->sync_jobs();

        if (is_wp_error($result)) {
            ActionLogger::log('manual_sync', 'Sync failed: ' . $result->get_error_message());
            add_settings_error('bricks_recruitee_messages', 'bricks_recruitee_message', $result->get_error_message(), 'error');
        } else {
            ActionLogger::log('manual_sync', 'Sync completed successfully: ' . $result);
            add_settings_error('bricks_recruitee_messages', 'bricks_recruitee_message', $result, 'success');
        }

        set_transient('settings_errors', get_settings_errors(), 30);

        wp_safe_redirect(add_query_arg(['page' => 'bricks-recruitee', 'sync_complete' => '1'], admin_url('admin.php')));
        exit;
    }

    public function sanitize_cron_frequency($value) {
        $allowed_frequencies = ['minute', 'hourly', 'twicedaily', 'daily', 'weekly'];
        return in_array($value, $allowed_frequencies) ? $value : 'daily';
    }
}
