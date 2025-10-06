<?php
/**
 * Sync Components Manager
 * 
 * Gestiona qué componentes de WordPress se sincronizan.
 * Permite selección granular de contenido, usuarios, configuración, etc.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Services
 */

namespace SrayWpCloner\Modules\DatabaseSync\Services;

class SyncComponentsManager {
    /**
     * Convertir componentes a lista de tablas
     * Alias de getTablesToSync para compatibilidad
     * 
     * @param array $components Componentes seleccionados
     * @return array Lista de tablas
     */
    public function convertComponentsToTables(array $components): array {
        return $this->getTablesToSync($components);
    }

    /**
     * Obtener configuración por defecto de componentes
     * 
     * @return array
     */
    public static function getDefaultComponents(): array {
        return [
            'content' => [
                'enabled' => true,
                'label' => 'Contenido',
                'description' => 'Posts, páginas y custom post types',
                'options' => [
                    'posts' => ['enabled' => true, 'label' => 'Posts'],
                    'pages' => ['enabled' => true, 'label' => 'Páginas'],
                    'custom_post_types' => ['enabled' => true, 'label' => 'Custom Post Types'],
                    'attachments' => ['enabled' => true, 'label' => 'Medios (attachments)'],
                    'revisions' => ['enabled' => false, 'label' => 'Revisiones'],
                ],
                'filters' => [
                    'post_status' => ['publish', 'draft', 'private', 'future'],
                    'exclude_trash' => true,
                    'exclude_auto_draft' => true,
                ],
            ],
            
            'configuration' => [
                'enabled' => true,
                'label' => 'Configuración',
                'description' => 'Opciones, widgets, menús',
                'options' => [
                    'wordpress_options' => ['enabled' => true, 'label' => 'Opciones de WordPress'],
                    'widgets' => ['enabled' => true, 'label' => 'Widgets'],
                    'menus' => ['enabled' => true, 'label' => 'Menús de navegación'],
                    'theme_settings' => ['enabled' => true, 'label' => 'Ajustes de tema'],
                ],
                'exclude_sensitive' => true, // No sincronizar claves API, contraseñas, etc.
            ],
            
            'users' => [
                'enabled' => false,
                'label' => 'Usuarios',
                'description' => 'Cuentas de usuario y metadatos',
                'mode' => 'preserve', // preserve, overwrite, merge
                'options' => [
                    'user_accounts' => ['enabled' => false, 'label' => 'Cuentas de usuario'],
                    'user_meta' => ['enabled' => false, 'label' => 'Metadatos de usuario'],
                ],
                'filters' => [
                    'roles' => [], // Vacío = todos los roles
                    'exclude_admin' => true, // No sobrescribir admin principal
                ],
            ],
            
            'taxonomies' => [
                'enabled' => true,
                'label' => 'Taxonomías',
                'description' => 'Categorías, tags y taxonomías personalizadas',
                'options' => [
                    'categories' => ['enabled' => true, 'label' => 'Categorías'],
                    'tags' => ['enabled' => true, 'label' => 'Tags'],
                    'custom_taxonomies' => ['enabled' => true, 'label' => 'Taxonomías personalizadas'],
                ],
            ],
            
            'comments' => [
                'enabled' => true,
                'label' => 'Comentarios',
                'description' => 'Comentarios y moderación',
                'options' => [
                    'approved_comments' => ['enabled' => true, 'label' => 'Comentarios aprobados'],
                    'pending_comments' => ['enabled' => true, 'label' => 'Comentarios pendientes'],
                    'spam_comments' => ['enabled' => false, 'label' => 'Comentarios spam'],
                ],
            ],
            
            'exclusions' => [
                'enabled' => true,
                'label' => 'Exclusiones Automáticas',
                'description' => 'Datos temporales y cache',
                'options' => [
                    'transients' => ['enabled' => true, 'label' => 'Transients'],
                    'cache' => ['enabled' => true, 'label' => 'Cache'],
                    'sessions' => ['enabled' => true, 'label' => 'Sesiones'],
                    'logs' => ['enabled' => true, 'label' => 'Logs'],
                ],
            ],
        ];
    }
    
    /**
     * Obtener tablas asociadas a cada componente
     * 
     * @param array $components Componentes seleccionados
     * @return array Lista de tablas a sincronizar
     */
    public function getTablesToSync(array $components): array {
        global $wpdb;
        
        $tables = [];
        
        // CONTENIDO
        if (!empty($components['content']['enabled'])) {
            $contentOptions = $components['content']['options'] ?? [];
            
            // Posts y páginas
            if (!empty($contentOptions['posts']['enabled']) || 
                !empty($contentOptions['pages']['enabled']) || 
                !empty($contentOptions['custom_post_types']['enabled'])) {
                $tables[] = $wpdb->posts;
                $tables[] = $wpdb->postmeta;
            }
            
            // No incluir revisiones si está deshabilitado
            // (se filtrarán en el query de exportación)
        }
        
        // USUARIOS
        if (!empty($components['users']['enabled'])) {
            if (!empty($components['users']['options']['user_accounts']['enabled'])) {
                $tables[] = $wpdb->users;
            }
            if (!empty($components['users']['options']['user_meta']['enabled'])) {
                $tables[] = $wpdb->usermeta;
            }
        }
        
        // TAXONOMÍAS
        if (!empty($components['taxonomies']['enabled'])) {
            $tables[] = $wpdb->terms;
            $tables[] = $wpdb->term_taxonomy;
            $tables[] = $wpdb->term_relationships;
            $tables[] = $wpdb->termmeta;
        }
        
        // COMENTARIOS
        if (!empty($components['comments']['enabled'])) {
            $tables[] = $wpdb->comments;
            $tables[] = $wpdb->commentmeta;
        }
        
        // CONFIGURACIÓN
        if (!empty($components['configuration']['enabled'])) {
            $tables[] = $wpdb->options;
        }
        
        // Links (si existen)
        if (!empty($components['content']['enabled'])) {
            $tables[] = $wpdb->links;
        }
        
        return array_unique($tables);
    }
    
    /**
     * Obtener filtros SQL para exportación selectiva
     * 
     * @param array $components Componentes seleccionados
     * @return array Filtros SQL por tabla
     */
    public function getExportFilters(array $components): array {
        global $wpdb;
        
        $filters = [];
        
        // Filtros para wp_posts
        if (!empty($components['content']['enabled'])) {
            $postTypes = [];
            $postStatuses = $components['content']['filters']['post_status'] ?? ['publish'];
            
            // Determinar post types a incluir
            if (!empty($components['content']['options']['posts']['enabled'])) {
                $postTypes[] = 'post';
            }
            if (!empty($components['content']['options']['pages']['enabled'])) {
                $postTypes[] = 'page';
            }
            if (!empty($components['content']['options']['attachments']['enabled'])) {
                $postTypes[] = 'attachment';
            }
            if (!empty($components['content']['options']['custom_post_types']['enabled'])) {
                // Obtener custom post types
                $customTypes = get_post_types(['_builtin' => false], 'names');
                $postTypes = array_merge($postTypes, $customTypes);
            }
            
            // No incluir revisiones
            if (empty($components['content']['options']['revisions']['enabled'])) {
                $filters[$wpdb->posts][] = "post_type != 'revision'";
            }
            
            // Excluir auto-draft
            if (!empty($components['content']['filters']['exclude_auto_draft'])) {
                $filters[$wpdb->posts][] = "post_status != 'auto-draft'";
            }
            
            // Excluir trash
            if (!empty($components['content']['filters']['exclude_trash'])) {
                $filters[$wpdb->posts][] = "post_status != 'trash'";
            }
            
            // Filtrar por post type
            if (!empty($postTypes)) {
                $postTypesStr = "'" . implode("','", array_map('esc_sql', $postTypes)) . "'";
                $filters[$wpdb->posts][] = "post_type IN ({$postTypesStr})";
            }
            
            // Filtrar por post status
            if (!empty($postStatuses)) {
                $statusStr = "'" . implode("','", array_map('esc_sql', $postStatuses)) . "'";
                $filters[$wpdb->posts][] = "post_status IN ({$statusStr})";
            }
        }
        
        // Filtros para wp_comments
        if (!empty($components['comments']['enabled'])) {
            $commentStatuses = [];
            
            if (!empty($components['comments']['options']['approved_comments']['enabled'])) {
                $commentStatuses[] = '1';
            }
            if (!empty($components['comments']['options']['pending_comments']['enabled'])) {
                $commentStatuses[] = '0';
            }
            if (empty($components['comments']['options']['spam_comments']['enabled'])) {
                $filters[$wpdb->comments][] = "comment_approved != 'spam'";
            }
            
            if (!empty($commentStatuses)) {
                $statusStr = "'" . implode("','", $commentStatuses) . "'";
                $filters[$wpdb->comments][] = "comment_approved IN ({$statusStr})";
            }
        }
        
        // Filtros para wp_options (excluir datos sensibles y temporales)
        if (!empty($components['configuration']['enabled'])) {
            $excludeOptions = [];
            
            // Siempre excluir opciones sensibles
            if (!empty($components['configuration']['exclude_sensitive'])) {
                $excludeOptions = array_merge($excludeOptions, [
                    'secret_key',
                    'auth_key',
                    'secure_auth_key',
                    'logged_in_key',
                    'nonce_key',
                    'auth_salt',
                    'secure_auth_salt',
                    'logged_in_salt',
                    'nonce_salt',
                ]);
            }
            
            // Excluir transients si está configurado
            if (!empty($components['exclusions']['options']['transients']['enabled'])) {
                $filters[$wpdb->options][] = "option_name NOT LIKE '_transient_%'";
                $filters[$wpdb->options][] = "option_name NOT LIKE '_site_transient_%'";
            }
            
            // Excluir cache
            if (!empty($components['exclusions']['options']['cache']['enabled'])) {
                $filters[$wpdb->options][] = "option_name NOT LIKE '%_cache'";
            }
            
            // Excluir sessions
            if (!empty($components['exclusions']['options']['sessions']['enabled'])) {
                $filters[$wpdb->options][] = "option_name NOT LIKE '_wp_session_%'";
            }
            
            if (!empty($excludeOptions)) {
                $excludeStr = "'" . implode("','", array_map('esc_sql', $excludeOptions)) . "'";
                $filters[$wpdb->options][] = "option_name NOT IN ({$excludeStr})";
            }
        }
        
        // Filtros para usuarios
        if (!empty($components['users']['enabled'])) {
            $excludeRoles = [];
            
            // Excluir admin principal si está configurado
            if (!empty($components['users']['filters']['exclude_admin'])) {
                $filters[$wpdb->users][] = "ID != 1";
            }
            
            // Filtrar por roles si se especificaron
            if (!empty($components['users']['filters']['roles'])) {
                // Este filtro es más complejo porque los roles están en usermeta
                // Se manejará en el exportador
            }
        }
        
        return $filters;
    }
    
    /**
     * Validar configuración de componentes
     * 
     * @param array $components Componentes a validar
     * @return true|\WP_Error
     */
    public function validateComponents(array $components) {
        // Al menos un componente debe estar habilitado
        $hasEnabled = false;
        foreach ($components as $component) {
            if (!empty($component['enabled'])) {
                $hasEnabled = true;
                break;
            }
        }
        
        if (!$hasEnabled) {
            return new \WP_Error(
                'no_components',
                __('Debes seleccionar al menos un componente para sincronizar', 'sray-wp-cloner')
            );
        }
        
        return true;
    }
    
    /**
     * Obtener resumen de qué se va a sincronizar
     * 
     * @param array $components Componentes seleccionados
     * @return array Resumen con conteos estimados
     */
    public function getSyncSummary(array $components): array {
        global $wpdb;
        
        $summary = [
            'tables' => [],
            'estimated_rows' => 0,
            'estimated_size' => 0,
            'components_summary' => [],
        ];
        
        // Obtener tablas
        $tables = $this->getTablesToSync($components);
        $summary['tables'] = $tables;
        
        // Contar filas por componente
        if (!empty($components['content']['enabled'])) {
            $filters = $this->getExportFilters($components);
            $whereClause = '';
            if (!empty($filters[$wpdb->posts])) {
                $whereClause = 'WHERE ' . implode(' AND ', $filters[$wpdb->posts]);
            }
            
            $postCount = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} {$whereClause}");
            $summary['components_summary']['content'] = [
                'label' => 'Posts y páginas',
                'count' => intval($postCount),
            ];
            $summary['estimated_rows'] += intval($postCount);
        }
        
        if (!empty($components['comments']['enabled'])) {
            $filters = $this->getExportFilters($components);
            $whereClause = '';
            if (!empty($filters[$wpdb->comments])) {
                $whereClause = 'WHERE ' . implode(' AND ', $filters[$wpdb->comments]);
            }
            
            $commentCount = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} {$whereClause}");
            $summary['components_summary']['comments'] = [
                'label' => 'Comentarios',
                'count' => intval($commentCount),
            ];
            $summary['estimated_rows'] += intval($commentCount);
        }
        
        if (!empty($components['users']['enabled'])) {
            $userCount = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->users}");
            $summary['components_summary']['users'] = [
                'label' => 'Usuarios',
                'count' => intval($userCount),
            ];
            $summary['estimated_rows'] += intval($userCount);
        }
        
        if (!empty($components['taxonomies']['enabled'])) {
            $termCount = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->terms}");
            $summary['components_summary']['taxonomies'] = [
                'label' => 'Términos de taxonomía',
                'count' => intval($termCount),
            ];
            $summary['estimated_rows'] += intval($termCount);
        }
        
        // Estimar tamaño total
        foreach ($tables as $table) {
            $result = $wpdb->get_row(
                "SELECT 
                    data_length + index_length AS size
                FROM information_schema.TABLES 
                WHERE table_schema = DATABASE()
                AND table_name = '" . esc_sql($table) . "'"
            );
            
            if ($result) {
                $summary['estimated_size'] += intval($result->size);
            }
        }
        
        return $summary;
    }
    
    /**
     * Convertir componentes a lista de tablas
     * Alias de getTablesToSync para compatibilidad
     * 
     * @param array $components Componentes seleccionados
     * @return array Lista de tablas
     */
}
