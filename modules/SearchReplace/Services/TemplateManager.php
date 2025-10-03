<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;

/**
 * Gestor de plantillas
 * 
 * Gestiona las plantillas predefinidas y personalizadas
 * de búsqueda y reemplazo.
 */
class TemplateManager {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var \wpdb
     */
    private $wpdb;
    
    /**
     * @var string Nombre de la tabla de templates
     */
    private $templatesTable;
    
    /**
     * @var array Cache de plantillas
     */
    private $cache = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        global $wpdb;
        $this->container = $container;
        $this->wpdb = $wpdb;
        $this->templatesTable = $wpdb->prefix . 'sray_wpc_search_replace_templates';
    }
    
    /**
     * Obtener todas las plantillas
     * 
     * @param array $filters
     * @return array
     */
    public function getAllTemplates(array $filters = []): array {
        $where = ['1=1'];
        $params = [];
        
        // Filtrar por sistema/usuario
        if (isset($filters['is_system'])) {
            $where[] = 'is_system = %d';
            $params[] = $filters['is_system'] ? 1 : 0;
        }
        
        // Filtrar por categoría
        if (!empty($filters['category'])) {
            $where[] = 'category = %s';
            $params[] = $filters['category'];
        }
        
        // Búsqueda por nombre
        if (!empty($filters['search'])) {
            $where[] = '(name LIKE %s OR description LIKE %s)';
            $searchTerm = '%' . $this->wpdb->esc_like($filters['search']) . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $whereClause = implode(' AND ', $where);
        
        $query = "SELECT * FROM {$this->templatesTable} WHERE {$whereClause} ORDER BY is_system DESC, name ASC";
        
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        $templates = $this->wpdb->get_results($query, ARRAY_A);
        
        // Procesar templates
        foreach ($templates as &$template) {
            $template = $this->processTemplate($template);
        }
        
        return $templates;
    }
    
    /**
     * Obtener plantilla por ID
     * 
     * @param int $id
     * @return array|null
     */
    public function getTemplate(int $id): ?array {
        // Verificar cache
        if (isset($this->cache[$id])) {
            return $this->cache[$id];
        }
        
        $template = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->templatesTable} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );
        
        if (!$template) {
            return null;
        }
        
        $template = $this->processTemplate($template);
        
        // Guardar en cache
        $this->cache[$id] = $template;
        
        return $template;
    }
    
    /**
     * Obtener plantilla por nombre
     * 
     * @param string $name
     * @return array|null
     */
    public function getTemplateByName(string $name): ?array {
        $template = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->templatesTable} WHERE name = %s",
                $name
            ),
            ARRAY_A
        );
        
        if (!$template) {
            return null;
        }
        
        return $this->processTemplate($template);
    }
    
    /**
     * Guardar plantilla
     * 
     * @param string $name
     * @param string $description
     * @param string $searchPattern
     * @param string $replacePattern
     * @param array $options
     * @param string $category
     * @return int|false
     */
    public function saveTemplate(
        string $name,
        string $description,
        string $searchPattern,
        string $replacePattern,
        array $options = [],
        string $category = 'custom'
    ) {
        // Verificar si ya existe una plantilla con ese nombre
        $existing = $this->getTemplateByName($name);
        
        if ($existing && !$existing['is_system']) {
            // Actualizar existente
            return $this->updateTemplate(
                $existing['id'],
                $name,
                $description,
                $searchPattern,
                $replacePattern,
                $options,
                $category
            );
        }
        
        // Crear nueva
        $data = [
            'name' => $name,
            'description' => $description,
            'search_pattern' => $searchPattern,
            'replace_pattern' => $replacePattern,
            'options' => json_encode($options),
            'category' => $category,
            'is_system' => 0,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];
        
        $result = $this->wpdb->insert($this->templatesTable, $data);
        
        if ($result === false) {
            return false;
        }
        
        $id = $this->wpdb->insert_id;
        
        // Limpiar cache
        $this->clearCache();
        
        // Log
        $this->log('Template saved', 'info', ['id' => $id, 'name' => $name]);
        
        return $id;
    }
    
    /**
     * Actualizar plantilla
     * 
     * @param int $id
     * @param string $name
     * @param string $description
     * @param string $searchPattern
     * @param string $replacePattern
     * @param array $options
     * @param string $category
     * @return bool
     */
    public function updateTemplate(
        int $id,
        string $name,
        string $description,
        string $searchPattern,
        string $replacePattern,
        array $options = [],
        string $category = 'custom'
    ): bool {
        // Verificar que no sea plantilla del sistema
        $template = $this->getTemplate($id);
        
        if (!$template || $template['is_system']) {
            return false;
        }
        
        $data = [
            'name' => $name,
            'description' => $description,
            'search_pattern' => $searchPattern,
            'replace_pattern' => $replacePattern,
            'options' => json_encode($options),
            'category' => $category,
            'updated_at' => current_time('mysql'),
        ];
        
        $result = $this->wpdb->update(
            $this->templatesTable,
            $data,
            ['id' => $id]
        );
        
        if ($result === false) {
            return false;
        }
        
        // Limpiar cache
        $this->clearCache();
        
        // Log
        $this->log('Template updated', 'info', ['id' => $id, 'name' => $name]);
        
        return true;
    }
    
    /**
     * Eliminar plantilla
     * 
     * @param int $id
     * @return bool
     */
    public function deleteTemplate(int $id): bool {
        // Verificar que no sea plantilla del sistema
        $template = $this->getTemplate($id);
        
        if (!$template || $template['is_system']) {
            return false;
        }
        
        $result = $this->wpdb->delete(
            $this->templatesTable,
            ['id' => $id]
        );
        
        if ($result === false) {
            return false;
        }
        
        // Limpiar cache
        $this->clearCache();
        
        // Log
        $this->log('Template deleted', 'info', ['id' => $id]);
        
        return true;
    }
    
    /**
     * Instalar plantilla del sistema
     * 
     * @param array $templateData
     * @return int|false
     */
    public function installSystemTemplate(array $templateData) {
        // Verificar si ya existe
        $existing = $this->getTemplateByName($templateData['name']);
        
        if ($existing) {
            return $existing['id'];
        }
        
        $data = [
            'name' => $templateData['name'],
            'description' => $templateData['description'] ?? '',
            'search_pattern' => $templateData['search'] ?? '',
            'replace_pattern' => $templateData['replace'] ?? '',
            'options' => json_encode($templateData['options'] ?? []),
            'category' => $templateData['category'] ?? 'system',
            'is_system' => 1,
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ];
        
        $result = $this->wpdb->insert($this->templatesTable, $data);
        
        if ($result === false) {
            return false;
        }
        
        return $this->wpdb->insert_id;
    }
    
    /**
     * Duplicar plantilla
     * 
     * @param int $id
     * @param string $newName
     * @return int|false
     */
    public function duplicateTemplate(int $id, string $newName = '') {
        $template = $this->getTemplate($id);
        
        if (!$template) {
            return false;
        }
        
        if (empty($newName)) {
            $newName = $template['name'] . ' (Copy)';
        }
        
        return $this->saveTemplate(
            $newName,
            $template['description'],
            $template['search_pattern'],
            $template['replace_pattern'],
            $template['options'],
            $template['category']
        );
    }
    
    /**
     * Exportar plantilla
     * 
     * @param int $id
     * @return array|null
     */
    public function exportTemplate(int $id): ?array {
        $template = $this->getTemplate($id);
        
        if (!$template) {
            return null;
        }
        
        // Preparar para exportación
        unset($template['id']);
        unset($template['created_at']);
        unset($template['updated_at']);
        $template['is_system'] = false;
        
        return $template;
    }
    
    /**
     * Importar plantilla
     * 
     * @param array $templateData
     * @return int|false
     */
    public function importTemplate(array $templateData) {
        // Validar datos requeridos
        if (empty($templateData['name']) || empty($templateData['search_pattern'])) {
            return false;
        }
        
        // Verificar si ya existe
        $existing = $this->getTemplateByName($templateData['name']);
        
        if ($existing) {
            $templateData['name'] .= ' (Imported)';
        }
        
        return $this->saveTemplate(
            $templateData['name'],
            $templateData['description'] ?? '',
            $templateData['search_pattern'],
            $templateData['replace_pattern'] ?? '',
            $templateData['options'] ?? [],
            $templateData['category'] ?? 'imported'
        );
    }
    
    /**
     * Aplicar plantilla
     * 
     * @param int $id
     * @param array $variables
     * @return array|null
     */
    public function applyTemplate(int $id, array $variables = []): ?array {
        $template = $this->getTemplate($id);
        
        if (!$template) {
            return null;
        }
        
        // Reemplazar variables en los patrones
        $searchPattern = $this->replaceVariables($template['search_pattern'], $variables);
        $replacePattern = $this->replaceVariables($template['replace_pattern'], $variables);
        
        return [
            'search' => $searchPattern,
            'replace' => $replacePattern,
            'options' => $template['options'],
            'template_name' => $template['name'],
        ];
    }
    
    /**
     * Reemplazar variables en patrón
     * 
     * @param string $pattern
     * @param array $variables
     * @return string
     */
    private function replaceVariables(string $pattern, array $variables): string {
        // Variables predefinidas
        $defaultVariables = [
            '{{DOMAIN}}' => parse_url(home_url(), PHP_URL_HOST),
            '{{HOME_URL}}' => home_url(),
            '{{SITE_URL}}' => site_url(),
            '{{UPLOAD_DIR}}' => wp_upload_dir()['basedir'],
            '{{UPLOAD_URL}}' => wp_upload_dir()['baseurl'],
            '{{THEME_DIR}}' => get_template_directory(),
            '{{THEME_URL}}' => get_template_directory_uri(),
            '{{PLUGIN_DIR}}' => WP_PLUGIN_DIR,
            '{{PLUGIN_URL}}' => plugins_url(),
        ];
        
        // Combinar con variables personalizadas
        $allVariables = array_merge($defaultVariables, $variables);
        
        // Reemplazar variables
        foreach ($allVariables as $key => $value) {
            $pattern = str_replace($key, $value, $pattern);
        }
        
        return $pattern;
    }
    
    /**
     * Obtener variables disponibles
     * 
     * @return array
     */
    public function getAvailableVariables(): array {
        return [
            'system' => [
                '{{DOMAIN}}' => 'Current domain name',
                '{{HOME_URL}}' => 'Home URL',
                '{{SITE_URL}}' => 'Site URL',
                '{{UPLOAD_DIR}}' => 'Upload directory path',
                '{{UPLOAD_URL}}' => 'Upload directory URL',
                '{{THEME_DIR}}' => 'Theme directory path',
                '{{THEME_URL}}' => 'Theme directory URL',
                '{{PLUGIN_DIR}}' => 'Plugin directory path',
                '{{PLUGIN_URL}}' => 'Plugin directory URL',
            ],
            'custom' => [
                '{{OLD_DOMAIN}}' => 'Old domain (user defined)',
                '{{NEW_DOMAIN}}' => 'New domain (user defined)',
                '{{OLD_PATH}}' => 'Old path (user defined)',
                '{{NEW_PATH}}' => 'New path (user defined)',
                '{{OLD_EMAIL}}' => 'Old email (user defined)',
                '{{NEW_EMAIL}}' => 'New email (user defined)',
            ],
        ];
    }
    
    /**
     * Obtener categorías de plantillas
     * 
     * @return array
     */
    public function getCategories(): array {
        return [
            'system' => __('System Templates', 'sray-wp-cloner'),
            'domain' => __('Domain Changes', 'sray-wp-cloner'),
            'path' => __('Path Updates', 'sray-wp-cloner'),
            'email' => __('Email Updates', 'sray-wp-cloner'),
            'content' => __('Content Updates', 'sray-wp-cloner'),
            'database' => __('Database Cleanup', 'sray-wp-cloner'),
            'custom' => __('Custom Templates', 'sray-wp-cloner'),
            'imported' => __('Imported Templates', 'sray-wp-cloner'),
        ];
    }
    
    /**
     * Obtener plantillas sugeridas
     * 
     * @param string $context
     * @return array
     */
    public function getSuggestedTemplates(string $context = ''): array {
        $suggestions = [];
        
        switch ($context) {
            case 'migration':
                $suggestions = [
                    'Change Domain',
                    'HTTP to HTTPS',
                    'Update Email Domain',
                    'Fix Broken Images',
                ];
                break;
                
            case 'ssl':
                $suggestions = [
                    'HTTP to HTTPS',
                    'Update Mixed Content',
                ];
                break;
                
            case 'staging':
                $suggestions = [
                    'Production to Staging',
                    'Remove Analytics',
                    'Disable Emails',
                ];
                break;
                
            default:
                $suggestions = [
                    'Change Domain',
                    'HTTP to HTTPS',
                    'WWW to Non-WWW',
                ];
        }
        
        // Obtener las plantillas sugeridas
        $templates = [];
        foreach ($suggestions as $name) {
            $template = $this->getTemplateByName($name);
            if ($template) {
                $templates[] = $template;
            }
        }
        
        return $templates;
    }
    
    /**
     * Procesar plantilla
     * 
     * @param array $template
     * @return array
     */
    private function processTemplate(array $template): array {
        // Decodificar opciones
        if (is_string($template['options'])) {
            $template['options'] = json_decode($template['options'], true) ?? [];
        }
        
        // Convertir is_system a booleano
        $template['is_system'] = (bool) $template['is_system'];
        
        // Agregar información adicional
        $template['can_edit'] = !$template['is_system'];
        $template['can_delete'] = !$template['is_system'];
        
        // Detectar variables en los patrones
        $template['variables'] = $this->detectVariables($template['search_pattern'] . ' ' . $template['replace_pattern']);
        
        return $template;
    }
    
    /**
     * Detectar variables en patrón
     * 
     * @param string $pattern
     * @return array
     */
    private function detectVariables(string $pattern): array {
        $variables = [];
        
        if (preg_match_all('/\{\{([A-Z_]+)\}\}/', $pattern, $matches)) {
            $variables = array_unique($matches[1]);
        }
        
        return $variables;
    }
    
    /**
     * Limpiar cache
     */
    private function clearCache(): void {
        $this->cache = [];
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'TemplateManager';
            $logger->log($level, $message, $context);
        }
    }
}
