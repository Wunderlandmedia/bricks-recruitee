<?php
namespace BricksRecruitee\API;

use WP_Error;
use BricksRecruitee\Logging\ActionLogger;

class RecruiteeAPI {
    private $api_key;
    private $company_id;
    private $subdomain;
    private $api_base_url = 'https://api.recruitee.com/c/';

    public function __construct() {
        $this->api_key = get_option('bricks_recruitee_recruitee_api_key');
        $this->company_id = get_option('bricks_recruitee_recruitee_company_id');
        $this->subdomain = get_option('bricks_recruitee_recruitee_subdomain', '');
    }

    public function get_jobs() {
        $cache_key = 'bricks_recruitee_recruitee_jobs';
        $cached_jobs = get_transient($cache_key);

        if ($cached_jobs !== false) {
            return $cached_jobs;
        }

        $endpoint = $this->get_api_url() . '/offers?status=published';
        
        $response = wp_remote_get($endpoint, [
            'headers' => $this->get_headers(),
            'timeout' => 30,
            'httpversion' => '1.1',
            'sslverify' => true
        ]);

        $retry_count = 0;
        $max_retries = 3;
        
        while (is_wp_error($response) && $retry_count < $max_retries) {
            ActionLogger::log('sync', sprintf(
                'Retry %d/%d: Previous attempt failed with error: %s',
                $retry_count + 1,
                $max_retries,
                $response->get_error_message()
            ));
            
            sleep(2);
            
            $response = wp_remote_get($endpoint, [
                'headers' => $this->get_headers(),
                'timeout' => 30,
                'httpversion' => '1.1',
                'sslverify' => true
            ]);
            
            $retry_count++;
        }

        if (is_wp_error($response)) {
            ActionLogger::log('error', 'Failed to fetch jobs after ' . $max_retries . ' retries: ' . $response->get_error_message());
            return new WP_Error('api_error', 'Failed to fetch jobs from Recruitee: ' . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($response_code !== 200) {
            ActionLogger::log('error', "API returned non-200 status: $response_code");
            return new WP_Error('api_error', 'Failed to fetch jobs from Recruitee. Response code: ' . $response_code);
        }

        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE || !isset($data['offers'])) {
            ActionLogger::log('error', 'Invalid response format from Recruitee API');
            return new WP_Error('api_error', 'Failed to parse response from Recruitee');
        }

        // Filter and map active jobs
        $active_jobs = array_filter($data['offers'], [$this, 'is_job_active']);
        $mapped_jobs = array_map([$this, 'map_job_data'], $active_jobs);

        // Cache the filtered and mapped jobs
        set_transient($cache_key, array_values($mapped_jobs), HOUR_IN_SECONDS);

        return array_values($mapped_jobs);
    }

    private function is_job_active($job) {
        if ($job['status'] !== 'published') {
            return false;
        }

        if (empty($job['close_at'])) {
            return true;
        }

        $close_date = \DateTime::createFromFormat('Y-m-d H:i:s T', $job['close_at']);
        if (!$close_date) {
            return true;
        }

        $current_time = new \DateTime('now', new \DateTimeZone('UTC'));
        return $current_time < $close_date;
    }

    public function create_candidate($offer_id, $payload) {
        $endpoint = $this->api_base_url . $this->company_id . '/offers/' . $offer_id . '/candidates';

        $formatted_payload = [
            'candidate' => array_merge($payload['candidate'], [
                'offer_ids' => [(int)$offer_id]
            ])
        ];

        $response = wp_remote_post($endpoint, [
            'headers' => array_merge($this->get_headers(), [
                'Content-Type' => 'application/json'
            ]),
            'body' => json_encode($formatted_payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            ActionLogger::log('error', 'Failed to create candidate: ' . $response->get_error_message());
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($status_code !== 201) {
            ActionLogger::log('error', sprintf(
                'Failed to create candidate. Status: %d, Response: %s',
                $status_code,
                wp_strip_all_tags($body)
            ));
            return new \WP_Error('api_error', 'Failed to create candidate', [
                'status' => $status_code,
                'response' => $body
            ]);
        }

        $response_data = json_decode($body, true);
        
        // Log successful creation with job association
        ActionLogger::log('application', sprintf(
            'Candidate created successfully for job #%d (Candidate ID: %s)',
            $offer_id,
            $response_data['candidate']['id'] ?? 'unknown'
        ));

        return $response_data;
    }

    private function get_api_url() {
        return "https://api.recruitee.com/c/{$this->company_id}";
    }

    private function get_headers() {
        return [
            'Authorization' => 'Bearer ' . $this->api_key,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json; version=1',
        ];
    }

    /**
     * Helper method to get numeric job ID from slug
     */
    private function get_numeric_job_id($slug) {
        $jobs = $this->get_jobs();
        
        if (is_wp_error($jobs)) {
            return $jobs;
        }

        foreach ($jobs as $job) {
            if (isset($job['slug']) && $job['slug'] === $slug) {
                return $job['id'];
            }
        }

        return new \WP_Error('job_not_found', 'Could not find numeric ID for job: ' . $slug);
    }

    public function upload_candidate_file($candidate_id, $file_data, $type = 'document') {
        try {
            $endpoint = $this->api_base_url . $this->company_id . '/attachments';
            
            $payload = [
                'attachment' => [
                    'candidate_id' => $candidate_id,
                    'remote_file_url' => $file_data['url'],
                    'kind' => $type
                ]
            ];

            $response = wp_remote_post($endpoint, [
                'headers' => array_merge($this->get_headers(), [
                    'Content-Type' => 'application/json'
                ]),
                'body' => json_encode($payload),
                'timeout' => 30,
            ]);

            if (is_wp_error($response)) {
                return $response;
            }

            $status_code = wp_remote_retrieve_response_code($response);
            
            if ($status_code !== 201) {
                return new \WP_Error(
                    'upload_error',
                    'Failed to upload file to candidate profile',
                    ['status' => $status_code, 'file' => $file_data['name']]
                );
            }

            return json_decode(wp_remote_retrieve_body($response), true);
        } catch (\Exception $e) {
            return new \WP_Error('upload_exception', $e->getMessage());
        }
    }

    public function get_departments() {
        $cache_key = 'bricks_recruitee_recruitee_departments';
        $cached_departments = get_transient($cache_key);

        if ($cached_departments !== false) {
            return $cached_departments;
        }

        $endpoint = $this->get_api_url() . '/departments';
        
        $response = wp_remote_get($endpoint, [
            'headers' => $this->get_headers(),
        ]);

        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'Failed to fetch departments: ' . $response->get_error_message());
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($response_code !== 200) {
            return new WP_Error('api_error', 'Failed to fetch departments. Response code: ' . $response_code);
        }

        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !isset($data['departments'])) {
            return new WP_Error('api_error', 'Invalid response from Recruitee departments endpoint');
        }

        set_transient($cache_key, $data['departments'], HOUR_IN_SECONDS);
        return $data['departments'];
    }

    public function upload_file($file_data, $candidate_id = null, $offer_id = null) {
        ActionLogger::log('recruitee_api', 'Starting file upload process');
        ActionLogger::log('recruitee_api', 'File data: ' . print_r($file_data, true));
        
        $endpoint = $this->api_base_url . $this->company_id . '/attachments';
        
        // Check if we have a URL for the file
        if (isset($file_data['url'])) {
            // Use remote_file_url if we have a URL
            $payload = [
                'attachment' => [
                    'remote_file_url' => $file_data['url']
                ]
            ];

            if ($candidate_id) {
                $payload['attachment']['candidate_id'] = $candidate_id;
            }
            if ($offer_id) {
                $payload['attachment']['offer_id'] = $offer_id;
            }

            ActionLogger::log('recruitee_api', 'Using remote file URL: ' . $file_data['url']);

            $response = wp_remote_post($endpoint, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->api_key,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json'
                ],
                'body' => json_encode($payload),
                'timeout' => 30,
            ]);

            if (is_wp_error($response)) {
                ActionLogger::log('recruitee_api_error', 'API request failed: ' . $response->get_error_message());
                return $response;
            }

            $status_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            
            ActionLogger::log('recruitee_api', 'Upload response code: ' . $status_code);
            ActionLogger::log('recruitee_api', 'Upload response body: ' . $body);

            if ($status_code !== 201) {
                return new \WP_Error(
                    'upload_failed',
                    'Failed to upload file',
                    ['status' => $status_code, 'response' => $body]
                );
            }

            return json_decode($body, true);
        }
        
        // Fall back to direct file upload if no URL is available
        // ... (rest of the existing upload_file method remains the same)
    }

    public function create_candidate_with_attachment($job_id, $candidate_data, $attachment_id = null) {
        $payload = [
            'candidate' => [
                'name' => $candidate_data['name'],
                'emails' => [$candidate_data['email']],
                'phones' => [$candidate_data['phone']],
                'cover_letter' => $candidate_data['cover_letter'] ?? '',
                'fields' => $candidate_data['fields'] ?? [],
            ]
        ];

        if ($attachment_id) {
            $payload['candidate']['attachment_ids'] = [$attachment_id];
        }

        ActionLogger::log('recruitee_submission', 'Sending payload to Recruitee: ' . print_r($payload, true));

        $endpoint = $this->api_base_url . $this->company_id . '/offers/' . $job_id . '/candidates';

        $response = wp_remote_post($endpoint, [
            'headers' => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ],
            'body' => json_encode($payload),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($status_code !== 201) {
            return new \WP_Error(
                'api_error',
                'Failed to create candidate',
                ['status' => $status_code, 'response' => $body]
            );
        }

        return json_decode($body, true);
    }

    private function map_job_data($job) {
        // Initialize location data
        $location = [
            'street' => '',
            'postal_code' => '',
            'city' => '',
            'state' => '',
            'country' => ''
        ];

        // Parse location string if it exists
        if (!empty($job['location']) && is_string($job['location'])) {
            $location_parts = explode(', ', $job['location']);
            
            // Typically format is: "Country, State, City"
            switch (count($location_parts)) {
                case 3:
                    $location['country'] = trim($location_parts[0]);
                    $location['state'] = trim($location_parts[1]);
                    $location['city'] = trim($location_parts[2]);
                    break;
                case 2:
                    $location['country'] = trim($location_parts[0]);
                    $location['city'] = trim($location_parts[1]);
                    break;
                case 1:
                    $location['city'] = trim($location_parts[0]);
                    break;
            }
        }
        
        // Fallback to individual location fields if they exist
        $location['street'] = $job['street'] ?? $location['street'];
        $location['postal_code'] = $job['postal_code'] ?? $location['postal_code'];
        $location['city'] = $job['city'] ?? $location['city'];
        $location['state'] = $job['state_code'] ?? $job['state_name'] ?? $location['state'];
        $location['country'] = $job['country_code'] ?? $location['country'];

        // Log the parsed location data for debugging
        ActionLogger::log('sync_jobs', 'Parsed location data: ' . print_r($location, true));

        return [
            'id' => $job['id'],
            'title' => $job['title'],
            'description' => $job['description'],
            'requirements' => $job['requirements'] ?? '',
            'department_id' => $job['department_id'] ?? null,
            'department' => $job['department'] ?? '',
            'remote' => $job['remote'] ?? false,
            'street' => $location['street'],
            'postal_code' => $location['postal_code'],
            'city' => $location['city'],
            'state' => $location['state'],
            'country' => $location['country'],
            'status' => $job['status']
        ];
    }
}
