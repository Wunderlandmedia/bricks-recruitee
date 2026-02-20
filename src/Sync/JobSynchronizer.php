<?php
namespace BricksRecruitee\Sync;

use BricksRecruitee\API\RecruiteeAPI;
use WP_Error;
use BricksRecruitee\Logging\ActionLogger;

class JobSynchronizer {
    private $recruitee_api;
    private $departments_cache;

    // Map Recruitee fields to ACF fields
    private const ACF_FIELDS = [
        'recruitee_job_id' => ['field' => 'id', 'type' => 'number'],
        'job_city' => ['field' => 'city', 'type' => 'text'],
        'job_state' => ['field' => 'state', 'type' => 'text'],
        'job_country' => ['field' => 'country', 'type' => 'text'],
        'job_is_remote' => ['field' => 'remote', 'type' => 'boolean'],
    ];

    public function __construct(RecruiteeAPI $recruitee_api) {
        $this->recruitee_api = $recruitee_api;
        $this->departments_cache = get_transient('bricks_recruitee_departments');
    }

    public function sync_jobs() {
        ActionLogger::log('sync', 'Starting job synchronization');
        
        // Fetch and cache departments if needed
        if (false === $this->departments_cache) {
            $departments = $this->recruitee_api->get_departments();
            if (is_wp_error($departments)) {
                ActionLogger::log('error', 'Failed to fetch departments: ' . $departments->get_error_message());
                return $departments;
            }
            $this->cache_departments($departments);
        }

        $jobs = $this->recruitee_api->get_jobs();
        if (is_wp_error($jobs)) {
            ActionLogger::log('error', 'Failed to fetch jobs: ' . $jobs->get_error_message());
            return $jobs;
        }

        $existing_jobs = $this->get_existing_job_ids();
        $processed_jobs = [];
        $sync_stats = [
            'created' => 0,
            'updated' => 0,
            'failed' => 0
        ];

        foreach ($jobs as $job) {
            if ($job['status'] !== 'published') {
                continue;
            }

            $post_id = $this->create_or_update_job($job, $existing_jobs);
            if (!is_wp_error($post_id)) {
                $processed_jobs[] = $post_id;
                $sync_stats[isset($existing_jobs[$post_id]) ? 'updated' : 'created']++;
            } else {
                $sync_stats['failed']++;
            }
        }

        $removed = $this->cleanup_old_jobs($existing_jobs, $processed_jobs);
        
        ActionLogger::log('sync', sprintf(
            'Sync completed: %d created, %d updated, %d failed, %d removed',
            $sync_stats['created'],
            $sync_stats['updated'],
            $sync_stats['failed'],
            $removed
        ));

        return true;
    }

    private function create_or_update_job($job, $existing_jobs) {
        $post_data = [
            'post_title' => sanitize_text_field($job['title']),
            'post_content' => wp_kses_post($job['description']),
            'post_status' => 'publish',
            'post_type' => 'job'
        ];

        // Check if job exists
        $existing_post = array_key_exists($job['id'], array_flip($existing_jobs)) ? array_search($job['id'], $existing_jobs) : false;
        
        if ($existing_post) {
            $post_data['ID'] = $existing_post;
            $post_id = wp_update_post($post_data);
        } else {
            $post_id = wp_insert_post($post_data);
        }

        if (is_wp_error($post_id)) {
            ActionLogger::log('error', sprintf(
                'Failed to %s job post: %s',
                $existing_post ? 'update' : 'create',
                $post_id->get_error_message()
            ));
            return $post_id;
        }

        // Update ACF fields and department silently (remove individual logging)
        $this->update_job_meta($post_id, $job);
        
        if (isset($job['requirements'])) {
            update_field('requirements', wp_kses_post($job['requirements']), $post_id);
        }

        if (!empty($job['department'])) {
            $this->update_job_department($post_id, $job['department'], $job['department_id']);
        }

        return $post_id;
    }

    private function update_job_meta($post_id, $job) {
        if (!function_exists('update_field')) {
            ActionLogger::log('sync_jobs_error', 'ACF functions not available');
            return;
        }

        foreach (self::ACF_FIELDS as $acf_field => $config) {
            $value = $job[$config['field']] ?? '';
            
            if ($value !== null) {
                switch ($config['type']) {
                    case 'boolean':
                        $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                        break;
                    case 'number':
                        $value = intval($value);
                        break;
                    case 'text':
                        $value = sanitize_text_field($value ?: '');
                        break;
                }
                
                $success = update_field($acf_field, $value, $post_id);
                ActionLogger::log('sync_jobs', "Updated {$acf_field} with value: " . print_r($value, true));
            }
        }
        
        // Always update the Recruitee job ID in post meta
        update_post_meta($post_id, 'recruitee_job_id', $job['id']);
    }

    private function update_job_department($post_id, $department_name, $department_id) {
        if (!taxonomy_exists('position')) {
            ActionLogger::log('sync_jobs_error', 'Position taxonomy does not exist');
            return;
        }

        // Sanitize department name
        $department_name = sanitize_text_field($department_name);
        // Create slug directly from department name without the dept- prefix
        $department_slug = sanitize_title($department_name);

        // Try to get existing term by slug
        $term = get_term_by('slug', $department_slug, 'position');

        if (!$term) {
            // Create new term
            $result = wp_insert_term(
                $department_name,
                'position',
                ['slug' => $department_slug]
            );

            if (is_wp_error($result)) {
                ActionLogger::log('sync_jobs_error', 'Failed to create position term: ' . $result->get_error_message());
                return;
            }

            $term_id = $result['term_id'];
        } else {
            $term_id = $term->term_id;
            
            // Update term name if it changed
            if ($term->name !== $department_name) {
                wp_update_term($term_id, 'position', [
                    'name' => $department_name,
                    'slug' => $department_slug
                ]);
            }
        }

        // Store department ID in term meta
        update_term_meta($term_id, 'department_id', $department_id);

        // Set the term for the post
        $result = wp_set_object_terms($post_id, [$term_id], 'position');
        
        if (is_wp_error($result)) {
            ActionLogger::log('sync_jobs_error', 'Failed to set position term: ' . $result->get_error_message());
        } else {
            ActionLogger::log('sync_jobs', "Updated position taxonomy for job {$post_id} with department: {$department_name}");
        }
    }

    private function get_nested_value($array, $path) {
        $keys = explode('.', $path);
        $value = $array;
        
        foreach ($keys as $key) {
            if (!is_array($value) || !isset($value[$key])) {
                return '';  // Return empty string instead of null for text fields
            }
            $value = $value[$key];
        }
        
        return $value;
    }

    private function cache_departments($departments) {
        if (!is_array($departments)) {
            return;
        }
        $this->departments_cache = $departments;
        set_transient('bricks_recruitee_departments', $departments, HOUR_IN_SECONDS);
    }

    private function get_existing_job_ids() {
        $existing_jobs = get_posts([
            'post_type' => 'job',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ]);

        $job_ids = [];
        foreach ($existing_jobs as $post_id) {
            $job_id = get_post_meta($post_id, 'recruitee_job_id', true);
            if ($job_id) {
                $job_ids[$post_id] = $job_id;
            }
        }
        return $job_ids;
    }

    private function cleanup_old_jobs($existing_jobs, $processed_jobs) {
        $jobs_to_remove = array_diff(array_keys($existing_jobs), $processed_jobs);
        
        foreach ($jobs_to_remove as $post_id) {
            wp_delete_post($post_id, true);
        }
        
        if (count($jobs_to_remove) > 0) {
            ActionLogger::log('sync_jobs', sprintf('Removed %d old jobs', count($jobs_to_remove)));
        }

        return count($jobs_to_remove);
    }
}
