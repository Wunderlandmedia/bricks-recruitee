<?php
namespace BricksRecruitee\Application;

use BricksRecruitee\API\RecruiteeAPI;
use BricksRecruitee\Logging\ActionLogger;
use WP_Error;

class CandidateApplication {
    private $recruitee_api;

    public function __construct(RecruiteeAPI $recruitee_api) {
        $this->recruitee_api = $recruitee_api;
    }

    public function submit_application($candidate_data, $attachment_id = null) {
        // Start application tracking
        $tracking_id = uniqid('app_');
        ActionLogger::log('application', sprintf(
            'Starting application process for %s (Job ID: %s)',
            $candidate_data['email'],
            $candidate_data['job_id']
        ));

        // Validate required fields
        if (empty($candidate_data['name']) || empty($candidate_data['email']) || empty($candidate_data['job_id'])) {
            ActionLogger::log('error', 'Missing required fields in application', [
                'tracking_id' => $tracking_id,
                'missing_fields' => array_filter([
                    'name' => empty($candidate_data['name']),
                    'email' => empty($candidate_data['email']),
                    'job_id' => empty($candidate_data['job_id'])
                ])
            ]);
            return new WP_Error('missing_fields', 'Required fields are missing');
        }

        // Prepare the API payload
        $payload = $this->prepare_candidate_payload($candidate_data);

        try {
            // Create candidate
            $response = $this->recruitee_api->create_candidate(
                $candidate_data['job_id'],
                $payload
            );

            if (is_wp_error($response)) {
                ActionLogger::log('error', 'Failed to create candidate in Recruitee', [
                    'tracking_id' => $tracking_id,
                    'error' => $response->get_error_message()
                ]);
                return $response;
            }

            // Log successful application
            ActionLogger::log('application', sprintf(
                'Application submitted successfully for %s (Candidate ID: %s)',
                $candidate_data['email'],
                $response['candidate']['id'] ?? 'unknown'
            ));

            return $response;

        } catch (\Exception $e) {
            ActionLogger::log('error', 'Exception during application submission', [
                'tracking_id' => $tracking_id,
                'error' => $e->getMessage()
            ]);
            return new WP_Error('api_error', $e->getMessage());
        }
    }

    private function prepare_candidate_payload($candidate_data) {
        return [
            'candidate' => [
                'name' => $candidate_data['name'],
                'emails' => [$candidate_data['email']],
                'phones' => [$candidate_data['phone']],
                'cover_letter' => $candidate_data['cover_letter'] ?? '',
                'fields' => $this->prepare_candidate_fields($candidate_data),
                'remote_cv_url' => $candidate_data['remote_cv_url'] ?? null,
                'offer_ids' => [(int)$candidate_data['job_id']]
            ]
        ];
    }

    private function prepare_candidate_fields($candidate_data) {
        return [
            $this->create_field('language_skill'),
            $this->create_field('skills'),
            $this->create_field('date', 'Potential Start Date', [$candidate_data['start_date'] ?? ''])
        ];
    }

    private function create_field($kind, $name = null, $values = []) {
        return [
            'id' => null,
            'name' => $name,
            'visible' => true,
            'values' => $values,
            'origin' => 'manual',
            'kind' => $kind,
            'visibility' => [
                'level' => 'public',
                'admin_ids' => [],
                'role_ids' => []
            ],
            'is_anonymous' => false,
            'fixed' => true
        ];
    }

    public function upload_cover_letter($candidate_id, $file_data) {
        $upload_result = $this->recruitee_api->upload_file($file_data);
        if (is_wp_error($upload_result)) {
            return $upload_result;
        }

        $attachment_id = $upload_result['attachment']['id'] ?? null;
        if (!$attachment_id) {
            return new WP_Error('attachment_error', 'Failed to get attachment ID from upload response');
        }

        // Set the uploaded file as cover letter
        return $this->recruitee_api->set_cover_letter($candidate_id, $attachment_id);
    }
}
