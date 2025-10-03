<?php

namespace SrayWpCloner\App\Controllers;

use SrayWpCloner\Core\Container;

/**
 * Controlador de la API REST
 * 
 * Registra y maneja las rutas principales de la API REST del plugin
 */
class ApiController {
    
    /** @var Container */
    private $container;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Registrar rutas de la API
     */
    public function registerRoutes(): void {
        $namespace = 'sray-wpc/v1';
        
        // Ruta de estado/health check
        register_rest_route($namespace, '/status', [
            'methods' => 'GET',
            'callback' => [$this, 'getStatus'],
            'permission_callback' => '__return_true', // Pública
        ]);
        
        // Ruta de información del plugin
        register_rest_route($namespace, '/info', [
            'methods' => 'GET',
            'callback' => [$this, 'getInfo'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
        
        // Ruta para generar API key
        register_rest_route($namespace, '/auth/generate-key', [
            'methods' => 'POST',
            'callback' => [$this, 'generateApiKey'],
            'permission_callback' => [$this, 'checkAdminPermission'],
            'args' => [
                'name' => [
                    'required' => true,
                    'type' => 'string',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'permissions' => [
                    'required' => false,
                    'type' => 'array',
                    'default' => ['read', 'write'],
                ],
            ],
        ]);
        
        // Ruta para validar conexión
        register_rest_route($namespace, '/auth/validate', [
            'methods' => 'POST',
            'callback' => [$this, 'validateConnection'],
            'permission_callback' => '__return_true',
        ]);
        
        // Ruta para tareas programadas
        register_rest_route($namespace, '/tasks', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'getTasks'],
                'permission_callback' => [$this, 'checkPermission'],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'createTask'],
                'permission_callback' => [$this, 'checkPermission'],
                'args' => [
                    'type' => [
                        'required' => true,
                        'type' => 'string',
                    ],
                    'schedule' => [
                        'required' => true,
                        'type' => 'string',
                    ],
                ],
            ],
        ]);
        
        // Ruta para el estado de una tarea
        register_rest_route($namespace, '/task/status/(?P<id>[a-zA-Z0-9_-]+)', [
            'methods' => 'GET',
            'callback' => [$this, 'getTaskStatus'],
            'permission_callback' => [$this, 'checkPermission'],
            'args' => [
                'id' => [
                    'validate_callback' => function($param) {
                        return is_string($param);
                    }
                ],
            ],
        ]);
    }
    
    /**
     * Obtener estado del sistema
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getStatus(\WP_REST_Request $request): \WP_REST_Response {
        return new \WP_REST_Response([
            'success' => true,
            'status' => 'operational',
            'version' => SRAY_WPC_VERSION,
            'timestamp' => current_time('timestamp'),
        ], 200);
    }
    
    /**
     * Obtener información del plugin
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getInfo(\WP_REST_Request $request): \WP_REST_Response {
        $moduleManager = $this->container->get('module_manager');
        
        return new \WP_REST_Response([
            'success' => true,
            'data' => [
                'name' => 'SRAY WP Cloner',
                'version' => SRAY_WPC_VERSION,
                'modules' => array_keys($moduleManager->getRegisteredModules()),
                'active_modules' => array_keys($moduleManager->getActiveModules()),
                'capabilities' => [
                    'database_sync' => true,
                    'file_sync' => class_exists('SrayWpCloner\\Modules\\FileSync\\FileSyncModule'),
                    'remote_sync' => class_exists('SrayWpCloner\\Modules\\RemoteConnection\\RemoteConnectionModule'),
                ],
            ],
        ], 200);
    }
    
    /**
     * Generar API key
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function generateApiKey(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $authManager = $this->container->get('auth');
            
            $keyData = $authManager->generateApiKey(
                $request->get_param('name'),
                $request->get_param('permissions')
            );
            
            return new \WP_REST_Response([
                'success' => true,
                'data' => $keyData,
            ], 200);
            
        } catch (\Exception $e) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Validar conexión con API key
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function validateConnection(\WP_REST_Request $request): \WP_REST_Response {
        $apiKey = $request->get_header('X-SRAY-WPC-API-KEY');
        
        if (!$apiKey) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => 'API key not provided',
            ], 401);
        }
        
        $authManager = $this->container->get('auth');
        $keyData = $authManager->validateApiKey($apiKey);
        
        if ($keyData) {
            return new \WP_REST_Response([
                'success' => true,
                'message' => 'Valid API key',
                'permissions' => $keyData['permissions'],
            ], 200);
        }
        
        return new \WP_REST_Response([
            'success' => false,
            'message' => 'Invalid API key',
        ], 401);
    }
    
    /**
     * Obtener tareas programadas
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getTasks(\WP_REST_Request $request): \WP_REST_Response {
        $database = $this->container->get('database');
        
        $tasks = $database->query('scheduled_tasks', [
            'orderby' => 'next_run',
            'order' => 'ASC',
            'limit' => 50,
        ]);
        
        return new \WP_REST_Response([
            'success' => true,
            'data' => $tasks,
        ], 200);
    }
    
    /**
     * Crear nueva tarea programada
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function createTask(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $database = $this->container->get('database');
            
            $taskId = uniqid('task_');
            $now = current_time('mysql');
            
            $database->insert('scheduled_tasks', [
                'task_name' => $taskId,
                'task_type' => $request->get_param('type'),
                'schedule' => $request->get_param('schedule'),
                'next_run' => $this->calculateNextRun($request->get_param('schedule')),
                'status' => 'active',
                'config' => json_encode($request->get_param('config') ?: []),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            
            return new \WP_REST_Response([
                'success' => true,
                'data' => [
                    'task_id' => $taskId,
                ],
            ], 201);
            
        } catch (\Exception $e) {
            return new \WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Obtener estado de una tarea
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getTaskStatus(\WP_REST_Request $request): \WP_REST_Response {
        $taskId = $request->get_param('id');
        
        // Aquí normalmente consultarías el estado real de la tarea
        // Por ahora retornamos un estado simulado
        
        return new \WP_REST_Response([
            'success' => true,
            'data' => [
                'task_id' => $taskId,
                'status' => 'running',
                'progress' => 45,
                'message' => 'Processing database tables...',
            ],
        ], 200);
    }
    
    /**
     * Verificar permisos básicos
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function checkPermission(\WP_REST_Request $request): bool {
        // Verificar API key
        $apiKey = $request->get_header('X-SRAY-WPC-API-KEY');
        
        if ($apiKey) {
            $authManager = $this->container->get('auth');
            return (bool) $authManager->validateApiKey($apiKey);
        }
        
        // O verificar capacidad de usuario
        return current_user_can('manage_options');
    }
    
    /**
     * Verificar permisos de administrador
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function checkAdminPermission(\WP_REST_Request $request): bool {
        return current_user_can('manage_options');
    }
    
    /**
     * Calcular próxima ejecución
     * 
     * @param string $schedule
     * @return string
     */
    private function calculateNextRun(string $schedule): string {
        $schedules = [
            'hourly' => '+1 hour',
            'twicedaily' => '+12 hours',
            'daily' => '+1 day',
            'weekly' => '+1 week',
            'monthly' => '+1 month',
        ];
        
        $interval = $schedules[$schedule] ?? '+1 day';
        return date('Y-m-d H:i:s', strtotime($interval));
    }
}
