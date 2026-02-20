<?php
namespace BricksRecruitee\Cron;

use BricksRecruitee\Sync\JobSynchronizer;
use BricksRecruitee\Logging\ActionLogger;

class CronManager {
    private $job_synchronizer;

    public function __construct(JobSynchronizer $job_synchronizer) {
        $this->job_synchronizer = $job_synchronizer;
    }

    public function init() {
        add_filter('cron_schedules', [$this, 'add_minute_schedule']);
        
        add_action('bricks_recruitee_cron_sync', [$this, 'run_cron_sync']);
        add_action('update_option_bricks_recruitee_cron_enabled', [$this, 'update_cron_schedule'], 10, 2);
        add_action('update_option_bricks_recruitee_cron_frequency', [$this, 'update_cron_schedule'], 10, 2);
    }

    public function add_minute_schedule($schedules) {
        $schedules['minute'] = array(
            'interval' => 60, // 60 seconds
            'display' => __('Every Minute', 'bricks-recruitee')
        );
        return $schedules;
    }

    public function run_cron_sync() {
        ActionLogger::log('cron', 'Starting cron job synchronization');
        
        // Set maximum execution time for the sync process
        $original_execution_time = ini_get('max_execution_time');
        set_time_limit(300); // Set to 5 minutes
        
        try {
            $result = $this->job_synchronizer->sync_jobs();
            
            if (is_wp_error($result)) {
                ActionLogger::log('error', 'Cron sync failed: ' . $result->get_error_message());
            } else {
                ActionLogger::log('cron', 'Cron sync completed successfully');
            }
        } catch (\Exception $e) {
            ActionLogger::log('error', 'Cron sync failed with exception: ' . $e->getMessage());
        } finally {
            // Restore original execution time
            set_time_limit($original_execution_time);
        }
    }

    public function update_cron_schedule($old_value, $new_value) {
        $this->clear_existing_cron();
        $this->schedule_cron();
    }

    private function clear_existing_cron() {
        $timestamp = wp_next_scheduled('bricks_recruitee_cron_sync');
        if ($timestamp) {
            wp_unschedule_event($timestamp, 'bricks_recruitee_cron_sync');
            ActionLogger::log('cron', 'Cleared existing cron schedule');
        }
    }

    public function schedule_cron() {
        if (get_option('bricks_recruitee_cron_enabled', '0') !== '1') {
            $this->clear_existing_cron();
            return;
        }

        $frequency = get_option('bricks_recruitee_cron_frequency', 'daily');
        
        if (!wp_next_scheduled('bricks_recruitee_cron_sync')) {
            wp_schedule_event(time(), $frequency, 'bricks_recruitee_cron_sync');
            ActionLogger::log('cron', sprintf(
                'Scheduled new cron job with frequency: %s',
                $frequency
            ));
        }
    }
}
