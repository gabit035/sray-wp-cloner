<?php

namespace SrayWpCloner\Core;

/**
 * Instalador del plugin
 * 
 * Maneja la instalación, actualización y desinstalación del plugin,
 * incluyendo la creación de tablas y configuración inicial.
 */
class Installer {
    
    /** @var Database */
    private $database;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->database = new Database();
    }
    
    /**
     * Instalar el plugin
     */
    public function install(): void {
        // Silenciar cualquier salida durante la instalación
        ob_start();
        
        try {
            // Crear tablas
            $this->database->createTables();
            
            // Crear directorios necesarios
            $this->createDirectories();
            
            // Establecer configuración inicial
            $this->setupInitialConfig();
            
            // Establecer capacidades de usuario
            $this->setupCapabilities();
            
            // Guardar versión instalada
            update_option('sray_wpc_version', SRAY_WPC_VERSION);
            
            // Marcar como instalado
            update_option('sray_wpc_installed', current_time('timestamp'));
        } finally {
            // Limpiar cualquier salida capturada
            ob_end_clean();
        }
    }
    
    /**
     * Actualizar el plugin
     * 
     * @param string $oldVersion Versión anterior
     */
    public function upgrade(string $oldVersion): void {
        // Actualizar tablas si es necesario
        $this->database->createTables();
        
        // Ejecutar migraciones específicas por versión
        $this->runMigrations($oldVersion);
        
        // Actualizar versión
        update_option('sray_wpc_version', SRAY_WPC_VERSION);
    }
    
    /**
     * Desinstalar el plugin
     */
    public function uninstall(): void {
        // Eliminar tablas
        $this->database->dropTables();
        
        // Eliminar opciones
        $this->deleteOptions();
        
        // Eliminar capacidades
        $this->removeCapabilities();
        
        // Limpiar directorios
        $this->cleanupDirectories();
    }
    
    /**
     * Crear directorios necesarios
     */
    private function createDirectories(): void {
        $directories = [
            SRAY_WPC_PLUGIN_DIR . 'storage',
            SRAY_WPC_PLUGIN_DIR . 'storage/logs',
            SRAY_WPC_PLUGIN_DIR . 'storage/exports',
            SRAY_WPC_PLUGIN_DIR . 'storage/imports',
            SRAY_WPC_PLUGIN_DIR . 'storage/temp',
            SRAY_WPC_PLUGIN_DIR . 'storage/backups',
            SRAY_WPC_PLUGIN_DIR . 'storage/cache',
        ];
        
        foreach ($directories as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                
                // Crear archivo .htaccess para proteger el directorio
                $htaccess = $dir . '/.htaccess';
                if (!file_exists($htaccess)) {
                    file_put_contents($htaccess, "Deny from all\n");
                }
                
                // Crear archivo index.php
                $index = $dir . '/index.php';
                if (!file_exists($index)) {
                    file_put_contents($index, '<?php // Silence is golden');
                }
            }
        }
        
        // Crear archivo .gitkeep en directorios vacíos
        $gitkeepDirs = [
            'storage/cache',
            'storage/temp',
        ];
        
        foreach ($gitkeepDirs as $dir) {
            $gitkeep = SRAY_WPC_PLUGIN_DIR . $dir . '/.gitkeep';
            if (!file_exists($gitkeep)) {
                touch($gitkeep);
            }
        }
    }
    
    /**
     * Configuración inicial
     */
    private function setupInitialConfig(): void {
        $config = new Config();
        
        // Si no existe configuración, establecer valores por defecto
        if (!get_option('sray_wpc_config')) {
            $config->save();
        }
        
        // Generar API key maestra si no existe
        if (!get_option('sray_wpc_master_key')) {
            $auth = new AuthManager();
            $masterKey = $auth->generateApiKey('Master Key', ['*']);
            
            // Guardar solo el ID, no la key completa
            update_option('sray_wpc_master_key', $masterKey['id']);
            
            // Mostrar la key al admin (solo se muestra una vez)
            set_transient('sray_wpc_show_master_key', $masterKey['key'], HOUR_IN_SECONDS);
        }
    }
    
    /**
     * Establecer capacidades de usuario
     */
    private function setupCapabilities(): void {
        $capabilities = [
            'sray_wpc_manage' => __('Manage WP Cloner', 'sray-wp-cloner'),
            'sray_wpc_export' => __('Export Database', 'sray-wp-cloner'),
            'sray_wpc_import' => __('Import Database', 'sray-wp-cloner'),
            'sray_wpc_sync' => __('Synchronize', 'sray-wp-cloner'),
            'sray_wpc_settings' => __('Manage Settings', 'sray-wp-cloner'),
        ];
        
        // Agregar capacidades al rol de administrador
        $admin = get_role('administrator');
        
        if ($admin) {
            foreach (array_keys($capabilities) as $cap) {
                $admin->add_cap($cap);
            }
        }
        
        // Guardar lista de capacidades
        update_option('sray_wpc_capabilities', $capabilities);
    }
    
    /**
     * Eliminar capacidades
     */
    private function removeCapabilities(): void {
        $capabilities = get_option('sray_wpc_capabilities', []);
        
        $admin = get_role('administrator');
        
        if ($admin) {
            foreach (array_keys($capabilities) as $cap) {
                $admin->remove_cap($cap);
            }
        }
    }
    
    /**
     * Ejecutar migraciones
     * 
     * @param string $oldVersion
     */
    private function runMigrations(string $oldVersion): void {
        // Array de migraciones por versión
        $migrations = [
            '1.1.0' => function() {
                // Ejemplo: Agregar nueva columna a tabla existente
                // $this->database->execute("ALTER TABLE ... ADD COLUMN ...");
            },
            '1.2.0' => function() {
                // Ejemplo: Migrar datos antiguos a nuevo formato
                // $this->migrateOldData();
            },
        ];
        
        foreach ($migrations as $version => $migration) {
            if (version_compare($oldVersion, $version, '<')) {
                call_user_func($migration);
            }
        }
    }
    
    /**
     * Eliminar opciones del plugin
     */
    private function deleteOptions(): void {
        $options = [
            'sray_wpc_version',
            'sray_wpc_installed',
            'sray_wpc_config',
            'sray_wpc_settings',
            'sray_wpc_api_keys',
            'sray_wpc_master_key',
            'sray_wpc_capabilities',
            'sray_wpc_sync_history',
            'sray_wpc_module_database_sync',
            'sray_wpc_module_file_sync',
            'sray_wpc_module_remote_connection',
        ];
        
        foreach ($options as $option) {
            delete_option($option);
        }
        
        // Eliminar transients
        delete_transient('sray_wpc_tokens');
        delete_transient('sray_wpc_access_logs');
        delete_transient('sray_wpc_show_master_key');
    }
    
    /**
     * Limpiar directorios
     */
    private function cleanupDirectories(): void {
        // Solo eliminar archivos temporales y logs
        $directories = [
            SRAY_WPC_PLUGIN_DIR . 'storage/logs',
            SRAY_WPC_PLUGIN_DIR . 'storage/temp',
            SRAY_WPC_PLUGIN_DIR . 'storage/cache',
        ];
        
        foreach ($directories as $dir) {
            if (is_dir($dir)) {
                $this->deleteDirectoryContents($dir);
            }
        }
        
        // Mantener exports, imports y backups por si el usuario los necesita
    }
    
    /**
     * Eliminar contenido de un directorio
     * 
     * @param string $dir
     */
    private function deleteDirectoryContents(string $dir): void {
        $files = glob($dir . '/*');
        
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            } elseif (is_dir($file)) {
                $this->deleteDirectoryContents($file);
                rmdir($file);
            }
        }
    }
    
    /**
     * Verificar requisitos del sistema
     * 
     * @return array Errores encontrados
     */
    public function checkRequirements(): array {
        $errors = [];
        
        // Verificar versión de PHP
        if (version_compare(PHP_VERSION, '7.4', '<')) {
            $errors[] = sprintf(
                __('PHP version 7.4 or higher is required. You are running %s', 'sray-wp-cloner'),
                PHP_VERSION
            );
        }
        
        // Verificar versión de WordPress
        if (version_compare(get_bloginfo('version'), '5.8', '<')) {
            $errors[] = sprintf(
                __('WordPress version 5.8 or higher is required. You are running %s', 'sray-wp-cloner'),
                get_bloginfo('version')
            );
        }
        
        // Verificar extensiones PHP necesarias
        $required_extensions = ['mysqli', 'json', 'zlib'];
        
        foreach ($required_extensions as $ext) {
            if (!extension_loaded($ext)) {
                $errors[] = sprintf(
                    __('PHP extension %s is required', 'sray-wp-cloner'),
                    $ext
                );
            }
        }
        
        // Verificar permisos de escritura
        $writable_dirs = [
            SRAY_WPC_PLUGIN_DIR . 'storage',
        ];
        
        foreach ($writable_dirs as $dir) {
            if (!is_writable($dir)) {
                $errors[] = sprintf(
                    __('Directory %s must be writable', 'sray-wp-cloner'),
                    $dir
                );
            }
        }
        
        return $errors;
    }
}
