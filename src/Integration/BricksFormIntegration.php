<?php
namespace BricksRecruitee\Integration;

use BricksRecruitee\API\RecruiteeAPI;
use BricksRecruitee\Application\CandidateApplication;
use BricksRecruitee\Logging\ActionLogger;

class BricksFormIntegration {
    private $recruitee_api;
    private $candidate_application;
    private static $submission_processed = false;

    public function __construct() {
        $this->recruitee_api = new RecruiteeAPI();
        $this->candidate_application = new CandidateApplication($this->recruitee_api);
        
        // Register the action with Bricks
        add_action('bricks/form/custom_action', [$this, 'handle_form_submission'], 10, 1);
    }

    public function handle_form_submission($form) {
        if (self::$submission_processed) {
            return;
        }
        self::$submission_processed = true;

        $fields = $form->get_fields();
        if ($fields['formId'] !== get_option('bricks_recruitee_form_id', '')) {
            return;
        }

        // Log the form ID check
        ActionLogger::log('application', 'Form ID check passed: ' . $fields['formId']);

        $post_id = $fields['postId'] ?? null;
        $job_id = get_post_meta($post_id, 'recruitee_job_id', true);

        // Log post and job IDs
        ActionLogger::log('application', sprintf(
            'Post ID: %s, Job ID: %s',
            $post_id,
            $job_id
        ));

        if (empty($job_id)) {
            ActionLogger::log('error', 'Invalid job ID in form submission', [
                'post_id' => $post_id
            ]);
            $this->set_form_error($form, 'Invalid job ID. Please try again.');
            return;
        }

        try {
            $uploaded_files = $form->get_uploaded_files();
            // Log uploaded files
            ActionLogger::log('application', 'Uploaded files: ' . print_r($uploaded_files, true));
            
            $candidate_data = $this->prepare_candidate_data($fields, $job_id, $uploaded_files);
            
            // Log the job ID before submission
            ActionLogger::log('application', sprintf(
                'Attempting to create candidate for job ID: %s',
                $job_id
            ));

            // Create the candidate
            $candidate_result = $this->candidate_application->submit_application($candidate_data);

            if (is_wp_error($candidate_result)) {
                throw new \Exception($candidate_result->get_error_message());
            }

            $candidate_id = $candidate_result['candidate']['id'] ?? null;
            
            // Handle additional files
            if ($candidate_id) {
                $this->handle_additional_files($candidate_id, $uploaded_files);
            }

            $this->set_form_success($form);

        } catch (\Exception $e) {
            ActionLogger::log('error', 'Form submission failed', [
                'error' => $e->getMessage(),
                'job_id' => $job_id
            ]);
            $this->set_form_error($form);
        }
    }

    private function prepare_candidate_data($fields, $job_id, $uploaded_files) {
        // Log raw form data first
        ActionLogger::log('application', 'Raw form fields: ' . print_r($fields, true));
        
        $cv_url = $this->get_cv_url($uploaded_files);
        
        // Get cover letter text from the textarea
        $cover_letter = $fields[get_option('bricks_recruitee_cover_letter_field_id', '')] ?? '';
        
        // Prepare the candidate data
        $candidate_data = [
            'name' => $fields[get_option('bricks_recruitee_name_field_id', 'name')] ?? '',
            'email' => $fields[get_option('bricks_recruitee_email_field_id', 'email')] ?? '',
            'phone' => $fields[get_option('bricks_recruitee_phone_field_id', 'phone')] ?? '',
            'job_id' => $job_id,
            'cover_letter' => $cover_letter,
            'remote_cv_url' => $cv_url,
            'offer_ids' => [(int)$job_id]
        ];
        
        // Log the final candidate data
        ActionLogger::log('application', 'Prepared candidate data: ' . print_r($candidate_data, true));
        
        // Log specific field values
        ActionLogger::log('application', sprintf(
            'Field values - Name: "%s", Email: "%s", Phone: "%s", Cover Letter: "%s"',
            $candidate_data['name'],
            $candidate_data['email'],
            $candidate_data['phone'],
            $candidate_data['cover_letter']
        ));
        
        return $candidate_data;
    }

    private function handle_additional_files($candidate_id, $uploaded_files) {
        $extra_files_field = get_option('bricks_recruitee_extra_files_field_id', '');
        if (empty($uploaded_files[$extra_files_field])) {
            return;
        }

        $uploaded_count = 0;
        foreach ($uploaded_files[$extra_files_field] as $file) {
            if (!isset($file['url'])) continue;
            
            if ($uploaded_count > 0) sleep(1); // Rate limiting

            $result = $this->recruitee_api->upload_candidate_file(
                $candidate_id,
                [
                    'name' => basename($file['url']),
                    'url' => $file['url'],
                    'type' => mime_content_type($file['file'])
                ],
                'document'
            );

            if (!is_wp_error($result)) {
                $uploaded_count++;
            }
        }

        if ($uploaded_count > 0) {
            ActionLogger::log('application', sprintf(
                'Uploaded %d additional files for candidate ID: %s',
                $uploaded_count,
                $candidate_id
            ));
        }
    }

    private function get_cv_url($uploaded_files) {
        // Check for CV upload using the primary CV field
        $cv_field = get_option('bricks_recruitee_cv_field_id', '');
        if (!empty($uploaded_files[$cv_field])) {
            foreach ($uploaded_files[$cv_field] as $file) {
                if (isset($file['url'])) {
                    // Log successful CV URL retrieval
                    ActionLogger::log('application', 'Found CV URL: ' . $file['url']);
                    return $file['url'];
                }
            }
        }
        
        // Check for CV upload using the alternate CV field
        $alt_cv_field = get_option('bricks_recruitee_cv_alt_field_id', '');
        if (!empty($uploaded_files[$alt_cv_field])) {
            foreach ($uploaded_files[$alt_cv_field] as $file) {
                if (isset($file['url'])) {
                    // Log successful CV URL retrieval
                    ActionLogger::log('application', 'Found CV URL from alt field: ' . $file['url']);
                    return $file['url'];
                }
            }
        }
        
        // Log if no CV URL was found
        ActionLogger::log('application', 'No CV URL found in uploaded files');
        return null;
    }

    private function set_form_error($form, $message = null) {
        $form->set_result([
            'action' => 'custom',
            'type' => 'error',
            'message' => $message ?? esc_html__('An error occurred while processing your application.', 'bricks-recruitee'),
        ]);
    }

    private function set_form_success($form) {
        $form->set_result([
            'action' => 'custom',
            'type' => 'success',
            'message' => esc_html__('Application submitted successfully!', 'bricks-recruitee'),
            'redirect' => get_option('bricks_recruitee_success_redirect_url', '') ?: home_url('/'),
        ]);
    }
} 