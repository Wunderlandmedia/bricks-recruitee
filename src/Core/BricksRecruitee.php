<?php
namespace BricksRecruitee\Core;

use BricksRecruitee\Admin\AdminSettings;
use BricksRecruitee\API\RecruiteeAPI;
use BricksRecruitee\Sync\JobSynchronizer;
use BricksRecruitee\Cron\CronManager;

class BricksRecruitee {
    protected $recruitee_api;
    protected $job_synchronizer;
    protected $admin_settings;
    protected $cron_manager;

    public function __construct() {
        $this->load_dependencies();
        $this->define_admin_hooks();
        $this->init_cron();
    }

    private function load_dependencies() {
        $this->recruitee_api = new RecruiteeAPI();
        $this->job_synchronizer = new JobSynchronizer($this->recruitee_api);
        $this->admin_settings = new AdminSettings($this->job_synchronizer);
        $this->cron_manager = new CronManager($this->job_synchronizer);

        // Initialize Bricks integration
        new \BricksRecruitee\Integration\BricksFormIntegration();
    }

    private function define_admin_hooks() {
        add_action('admin_menu', [$this->admin_settings, 'add_admin_menu']);
        add_action('admin_init', [$this->admin_settings, 'register_settings']);
        add_action('admin_post_bricks_recruitee_sync_now', [$this->admin_settings, 'handle_sync_now']);
    }

    private function init_cron() {
        $this->cron_manager->init();
    }

    public function run() {
        $this->cron_manager->schedule_cron();
    }

    public static function activate() {
        $cron_manager = new CronManager(new JobSynchronizer(new RecruiteeAPI()));
        $cron_manager->schedule_cron();
    }

    public static function deactivate() {
        wp_clear_scheduled_hook('bricks_recruitee_cron_sync');
    }
}
