<?php
namespace SRAY_WP_Cloner\Modules\DatabaseSync\Api;

use WP_REST_Controller;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use SRAY_WP_Cloner\Modules\DatabaseSync\Services\DatabaseSyncService;
use SRAY_WP_Cloner\Core\Helpers\Logger;

class SyncController extends WP_REST_Controller {
    private $sync_service;
    private $logger;
    
    public function __construct() {
        $this->namespace = 'sray-wp-cloner/v1';
        $this->rest_base = 'sync';
        $this->sync_service = new DatabaseSyncService();
        $this->logger = Logger::getInstance();
        
        add_action('rest_api_init', [$this, 'register_routes']);
    }
    
    public function register_routes() {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/tables', [
            [
                'methods' => WP_REST_Server::READABLE,
                'callback' => [$this, 'get_tables'],
                'permission_callback' => [$this, 'check_permissions'],
                'args' => []
            ]
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/connect', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'connect_to_target'],
                'permission_callback' => [$this, 'check_permissions'],
                'args' => [
                    'db_host' => [
                        'required' => true,
                        'type' => 'string',
                        'description' => 'Database host',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'db_name' => [
                        'required' => true,
                        'type' => 'string',
                        'description' => 'Database name',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'db_user' => [
                        'required' => true,
                        'type' => 'string',
                        'description' => 'Database user',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'db_password' => [
                        'required' => true,
                        'type' => 'string',
                        'description' => 'Database password',
                    ],
                ],
            ]
        ]);
        
        register_rest_route($this->namespace, '/' . $this->rest_base . '/table/(?P<table_name>[a-zA-Z0-9_]+)', [
            [
                'methods' => WP_REST_Server::CREATABLE,
                'callback' => [$this, 'sync_table'],
                'permission_callback' => [$this, 'check_permissions'],
                'args' => [
                    'batch_size' => [
                        'required' => false,
                        'type' => 'integer',
                        'default' => 1000,
                        'description' => 'Number of rows to process in each batch',
                        'validate_callback' => function($param) {
                            return is_numeric($param) && $param > 0;
                        }
                    ]
                ]
            ]
        ]);
    }
    
    public function check_permissions($request) {
        // Only allow administrators to access these endpoints
        return current_user_can('manage_options');
    }
    
    public function get_tables($request) {
        try {
            $tables = $this->sync_service->getTables();
            return new WP_REST_Response([
                'success' => true,
                'data' => $tables
            ], 200);
            
        } catch (\Exception $e) {
            $this->logger->error('Failed to get tables', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Failed to retrieve tables',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function connect_to_target($request) {
        $params = $request->get_params();
        
        try {
            $result = $this->sync_service->connectToTarget(
                $params['db_host'],
                $params['db_name'],
                $params['db_user'],
                $params['db_password']
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            return new WP_REST_Response([
                'success' => true,
                'message' => 'Successfully connected to target database',
                'tables' => $this->sync_service->getTables()
            ], 200);
            
        } catch (\Exception $e) {
            $this->logger->error('Database connection failed', [
                'error' => $e->getMessage(),
                'params' => array_merge($params, ['db_password' => '***'])
            ]);
            
            return new WP_REST_Response([
                'success' => false,
                'message' => 'Failed to connect to target database',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    public function sync_table($request) {
        $table_name = $request->get_param('table_name');
        $batch_size = $request->get_param('batch_size') ?: 1000;
        
        try {
            if (empty($table_name)) {
                throw new \Exception('Table name is required');
            }
            
            $result = $this->sync_service->syncTable($table_name, $batch_size);
            
            if (isset($result['error'])) {
                throw new \Exception($result['error']);
            }
            
            return new WP_REST_Response([
                'success' => true,
                'data' => $result
            ], 200);
            
        } catch (\Exception $e) {
            $this->logger->error("Failed to sync table: {$table_name}", [
                'error' => $e->getMessage(),
                'table' => $table_name,
                'trace' => $e->getTraceAsString()
            ]);
            
            return new WP_REST_Response([
                'success' => false,
                'message' => "Failed to sync table: {$table_name}",
                'error' => $e->getMessage()
            ], 500);
        }
    }
}

// Initialize the controller
new SyncController();
