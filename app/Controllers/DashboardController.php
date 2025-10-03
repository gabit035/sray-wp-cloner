<?php

namespace SrayWpCloner\App\Controllers;

use SrayWpCloner\Core\Container;

/**
 * Controlador del Dashboard principal
 * 
 * Maneja la página principal del plugin en el admin de WordPress
 */
class DashboardController {
    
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
     * Renderizar el dashboard
     */
    public function render(): void {
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'sray-wp-cloner'));
        }
        
        // Mostrar API key maestra si es la primera vez
        $this->showMasterKeyNotice();
        
        // Preparar datos para la vista
        $data = $this->prepareData();
        
        // Incluir la vista
        $this->loadView('dashboard', $data);
    }
    
    /**
     * Preparar datos para el dashboard
     * 
     * @return array
     */
    private function prepareData(): array {
        $moduleManager = $this->container->get('module_manager');
        $database = $this->container->get('database');
        $config = $this->container->get('config');
        
        // Obtener módulos
        $modules = [];
        foreach ($moduleManager->getRegisteredModules() as $key => $moduleClass) {
            $module = $moduleManager->get($key);
            if ($module) {
                $modules[] = [
                    'key' => $key,
                    'name' => $module->getName(),
                    'version' => $module->getVersion(),
                    'description' => $module->getDescription(),
                    'active' => $moduleManager->isActive($key),
                    'enabled' => $module->isEnabled(),
                ];
            }
        }
        
        // Obtener estadísticas
        global $wpdb;
        
        $stats = [
            'total_tables' => $wpdb->get_var("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"),
            'database_size' => $this->getDatabaseSize(),
            'last_export' => get_option('sray_wpc_last_export', 'Never'),
            'last_import' => get_option('sray_wpc_last_import', 'Never'),
            'active_connections' => $database->count('remote_connections', ['status' => 'active']),
            'scheduled_tasks' => $database->count('scheduled_tasks', ['status' => 'active']),
        ];
        
        // Obtener logs recientes
        $recentLogs = [];
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $recentLogs = $logger->getRecentLogs(10);
        }
        
        // Obtener API keys
        $authManager = $this->container->get('auth');
        $apiKeys = $authManager->getApiKeys(true);
        
        return [
            'modules' => $modules,
            'stats' => $stats,
            'recent_logs' => $recentLogs,
            'api_keys' => $apiKeys,
            'config' => $config->all(),
            'system_info' => $this->getSystemInfo(),
        ];
    }
    
    /**
     * Mostrar noticia de API key maestra
     */
    private function showMasterKeyNotice(): void {
        $masterKey = get_transient('sray_wpc_show_master_key');
        
        if ($masterKey) {
            // Eliminar el transient para que no se muestre de nuevo
            delete_transient('sray_wpc_show_master_key');
            
            add_settings_error(
                'sray_wpc_messages',
                'master_key_generated',
                sprintf(
                    __('Master API Key generated: <strong>%s</strong><br>Please save this key securely. It will not be shown again.', 'sray-wp-cloner'),
                    esc_html($masterKey)
                ),
                'warning'
            );
        }
    }
    
    /**
     * Obtener tamaño de la base de datos
     * 
     * @return string
     */
    private function getDatabaseSize(): string {
        global $wpdb;
        
        $result = $wpdb->get_row("
            SELECT 
                SUM(data_length + index_length) as total_size
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()
        ");
        
        $bytes = $result->total_size ?? 0;
        $units = ['B', 'KB', 'MB', 'GB'];
        $factor = floor((strlen($bytes) - 1) / 3);
        
        return sprintf("%.2f %s", $bytes / pow(1024, $factor), $units[$factor]);
    }
    
    /**
     * Obtener información del sistema
     * 
     * @return array
     */
    private function getSystemInfo(): array {
        global $wpdb;
        
        return [
            'php_version' => PHP_VERSION,
            'wordpress_version' => get_bloginfo('version'),
            'mysql_version' => $wpdb->db_server_info(),
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'php_extensions' => [
                'mysqli' => extension_loaded('mysqli'),
                'json' => extension_loaded('json'),
                'zlib' => extension_loaded('zlib'),
                'curl' => extension_loaded('curl'),
                'openssl' => extension_loaded('openssl'),
            ],
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
        ];
    }
    
    /**
     * Cargar una vista
     * 
     * @param string $view Nombre de la vista
     * @param array $data Datos para la vista
     */
    private function loadView(string $view, array $data = []): void {
        extract($data);
        
        $viewFile = SRAY_WPC_PLUGIN_DIR . "app/Views/{$view}.php";
        
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            // Si la vista no existe, crear una vista básica
            $this->renderBasicDashboard($data);
        }
    }
    
    /**
     * Renderizar dashboard básico si no existe la vista
     * 
     * @param array $data
     */
    private function renderBasicDashboard(array $data): void {
        ?>
        <div class="wrap sray-wpc-admin-wrap">
            <h1><?php _e('SRAY WP Cloner Dashboard', 'sray-wp-cloner'); ?></h1>
            
            <?php settings_errors('sray_wpc_messages'); ?>
            
            <div class="sray-wpc-dashboard-grid" style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 20px;">
                
                <!-- Statistics Card -->
                <div class="card">
                    <h2><?php _e('System Statistics', 'sray-wp-cloner'); ?></h2>
                    <table class="widefat">
                        <tbody>
                            <tr>
                                <td><strong><?php _e('Database Size:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['stats']['database_size']); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Total Tables:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['stats']['total_tables']); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Active Connections:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['stats']['active_connections']); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Scheduled Tasks:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['stats']['scheduled_tasks']); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Modules Card -->
                <div class="card">
                    <h2><?php _e('Active Modules', 'sray-wp-cloner'); ?></h2>
                    <ul>
                        <?php foreach ($data['modules'] as $module): ?>
                            <li>
                                <strong><?php echo esc_html($module['name']); ?></strong> 
                                v<?php echo esc_html($module['version']); ?>
                                <?php if ($module['active']): ?>
                                    <span style="color: green;">✓ <?php _e('Active', 'sray-wp-cloner'); ?></span>
                                <?php else: ?>
                                    <span style="color: gray;"><?php _e('Inactive', 'sray-wp-cloner'); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                
                <!-- System Info Card -->
                <div class="card">
                    <h2><?php _e('System Information', 'sray-wp-cloner'); ?></h2>
                    <table class="widefat">
                        <tbody>
                            <tr>
                                <td><strong><?php _e('PHP Version:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['system_info']['php_version']); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('WordPress Version:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['system_info']['wordpress_version']); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('MySQL Version:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['system_info']['mysql_version']); ?></td>
                            </tr>
                            <tr>
                                <td><strong><?php _e('Memory Limit:', 'sray-wp-cloner'); ?></strong></td>
                                <td><?php echo esc_html($data['system_info']['memory_limit']); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Quick Actions Card -->
                <div class="card">
                    <h2><?php _e('Quick Actions', 'sray-wp-cloner'); ?></h2>
                    <p>
                        <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-database'); ?>" class="button button-primary">
                            <?php _e('Database Sync', 'sray-wp-cloner'); ?>
                        </a>
                        <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-settings'); ?>" class="button">
                            <?php _e('Settings', 'sray-wp-cloner'); ?>
                        </a>
                    </p>
                    
                    <?php if (!empty($data['api_keys'])): ?>
                        <h3><?php _e('API Keys', 'sray-wp-cloner'); ?></h3>
                        <p><?php printf(__('You have %d active API keys.', 'sray-wp-cloner'), count($data['api_keys'])); ?></p>
                    <?php else: ?>
                        <p><?php _e('No API keys generated yet.', 'sray-wp-cloner'); ?></p>
                    <?php endif; ?>
                </div>
                
            </div>
            
            <!-- Recent Logs -->
            <?php if (!empty($data['recent_logs'])): ?>
            <div class="card" style="margin-top: 20px;">
                <h2><?php _e('Recent Activity', 'sray-wp-cloner'); ?></h2>
                <table class="widefat">
                    <thead>
                        <tr>
                            <th><?php _e('Time', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Level', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Message', 'sray-wp-cloner'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($data['recent_logs'] as $log): ?>
                        <tr>
                            <td><?php echo esc_html($log['timestamp']); ?></td>
                            <td><?php echo esc_html($log['level']); ?></td>
                            <td><?php echo esc_html($log['message']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
        <?php
    }
}
