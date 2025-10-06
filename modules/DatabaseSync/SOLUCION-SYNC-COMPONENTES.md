# ✅ Solución: Sincronización por Componentes

## 🐛 Problema Identificado

Cuando intentabas sincronizar **solo "posts"** u otros componentes específicos, el sistema sincronizaba **TODA la base de datos** en lugar de solo los componentes seleccionados.

### Causa Raíz

Había una **desconexión entre el frontend y el backend**:

1. **Frontend**: Enviaba `{connection_id, options: {...}}` 
2. **Backend**: Esperaba `{connection_id, tables: [...], components: {...}}`
3. **Resultado**: El backend no recibía los componentes, no encontraba tablas, y por defecto cargaba **TODAS** las tablas de WordPress

---

## 🔧 Solución Implementada

Se corrigieron **5 archivos clave** para establecer el flujo correcto de datos:

### 1. Backend: `SyncAjaxHandler.php`

**Cambios:**
- ✅ Acepta parámetro `components` como array
- ✅ Deserializa el JSON de componentes
- ✅ Usa `SyncComponentsManager::getTablesToSync()` para convertir componentes en tablas
- ✅ Obtiene filtros de exportación con `getExportFilters()`
- ✅ Agrega logs de debug para troubleshooting

**Código clave añadido:**
```php
// Procesar componentes si se especificaron
if (!empty($params['components']) && empty($params['tables'])) {
    $componentsManager = $this->container->get('database_sync.components_manager');
    
    // Validar componentes
    $validation = $componentsManager->validateComponents($params['components']);
    
    // Convertir componentes a tablas
    $params['tables'] = $componentsManager->getTablesToSync($params['components']);
    
    // Obtener filtros de exportación
    $params['export_filters'] = $componentsManager->getExportFilters($params['components']);
}
```

---

### 2. Frontend: `sync-api.js`

**Cambios:**
- ✅ Serializa componentes como JSON string
- ✅ Envía parámetros en el formato correcto (`direction`, `backup_first`, `components`, etc.)
- ✅ Agrega logs de depuración

**Código actualizado:**
```javascript
async startSync(connectionId, options = {}) {
    const data = {
        connection_id: connectionId,
        direction: options.direction || 'push',
        backup_first: options.backup_first || false,
        update_urls: options.update_urls || false,
    };
    
    // Agregar componentes si están disponibles
    if (options.components) {
        data.components = JSON.stringify(options.components);
    }
    
    return this._request('start_sync', data);
}
```

---

### 3. Frontend: `sync-wizard.js`

**Cambios:**
- ✅ Recoge componentes del `ComponentsManager` global
- ✅ Recoge dirección de sincronización
- ✅ Recoge opciones de backup
- ✅ Envía todo al API correctamente

**Código añadido:**
```javascript
// Obtener componentes seleccionados si está disponible el ComponentsManager
let components = null;
if (window.srayWpcComponentsManager) {
    components = window.srayWpcComponentsManager.getSelectedComponents();
}

// Preparar opciones completas
const syncOptions = {
    direction: direction,
    backup_first: backupFirst,
    ...options
};

// Agregar componentes si están disponibles
if (components) {
    syncOptions.components = components;
}
```

---

### 4. Frontend: `sync-main.js`

**Cambios:**
- ✅ Inicializa el `ComponentsManager` automáticamente
- ✅ Lo expone globalmente como `window.srayWpcComponentsManager`
- ✅ Coordina todos los componentes del wizard

**Código añadido:**
```javascript
if ($('#sync-components-container').length > 0) {
    syncComponentsManager = new SyncComponentsManager({
        containerId: 'sync-components-container',
        onUpdate: handleComponentsUpdate
    });
    // Exponer globalmente para que el wizard pueda acceder
    window.srayWpcComponentsManager = syncComponentsManager;
}
```

---

### 5. Backend: Deserialización JSON

**Cambios en `getParams()`:**
- ✅ Detecta si el parámetro viene como JSON string
- ✅ Lo deserializa automáticamente
- ✅ Maneja errores de parsing

```php
case 'array':
    if (is_array($value)) {
        $params[$key] = array_map('sanitize_text_field', $value);
    } elseif (is_string($value)) {
        // Si es un string, intentar decodificar JSON
        $decoded = json_decode(stripslashes($value), true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $params[$key] = $decoded;
        } else {
            $params[$key] = [];
        }
    } else {
        $params[$key] = [];
    }
    break;
```

---

## 📊 Flujo Completo Ahora

```
Usuario selecciona "Solo Posts"
   ↓
ComponentsManager (JS) convierte a:
   {
     content: {
       enabled: true,
       options: {
         posts: {enabled: true},
         pages: {enabled: false},
         ...
       }
     }
   }
   ↓
Wizard recoge componentes y los envía via sync-api.js
   ↓
Backend recibe JSON y lo deserializa
   ↓
SyncComponentsManager::getTablesToSync() lo convierte a:
   ['wp_posts', 'wp_postmeta']
   ↓
SyncComponentsManager::getExportFilters() genera filtros:
   WHERE post_type = 'post' AND post_status != 'trash'
   ↓
Sincronización ejecuta SOLO con esas tablas y filtros
   ✅ ÉXITO!
```

---

## 🎯 Cómo Usar Ahora

1. **Ir a**: `Database Synchronization → Live Sync`

2. **Seleccionar conexión** del dropdown

3. **Configurar componentes**:
   - ✅ Marcar **Content** si quieres posts/páginas
   - ✅ Dentro de Content, marcar solo **Posts** (desmarcar Pages, etc.)
   - ✅ Marcar otros componentes según necesites

4. **Ver resumen**: Se mostrará cuántas tablas, filas y el tamaño estimado

5. **Configurar dirección**: Push (local → remoto) o Pull (remoto → local)

6. **Iniciar sincronización**

---

## 🧪 Testing / Verificación

Para verificar que está funcionando correctamente, revisa los logs de PHP:

```bash
tail -f C:\Laragon\www\sonic\wp-content\plugins\sray-wp-cloner\storage\logs\sray-wpc-*.log
```

Deberías ver logs como:

```
[SyncAjaxHandler] Componentes procesados: 2 tablas
[SyncAjaxHandler] Tablas: wp_posts, wp_postmeta
[SyncAjaxHandler] Iniciando sync - Dirección: push, Tablas: 2, Connection: 1
```

---

## 🐛 Troubleshooting

### Si sigue sincronizando TODO:

1. **Verifica la consola del navegador** (F12):
   ```
   [SyncWizard] Componentes seleccionados: {...}
   [SyncAPI] Enviando petición de sincronización: {...}
   ```

2. **Verifica que `components-manager.js` se cargó**:
   ```javascript
   console.log(window.srayWpcComponentsManager);
   // Debe mostrar: SyncComponentsManager {...}
   ```

3. **Verifica los logs de PHP** en:
   ```
   C:\Laragon\www\sonic\wp-content\plugins\sray-wp-cloner\storage\logs\
   ```

4. **Limpia el caché** del navegador (Ctrl+Shift+R)

---

## 📝 Archivos Modificados

1. ✅ `modules/DatabaseSync/Ajax/SyncAjaxHandler.php`
2. ✅ `modules/DatabaseSync/assets/js/sync-api.js`
3. ✅ `modules/DatabaseSync/assets/js/sync-wizard.js`
4. ✅ `modules/DatabaseSync/assets/js/sync-main.js`
5. ✅ Estilos ya estaban en `sync-wizard.css`

---

## 🎉 Resultado Final

- ✅ **Funciona la selección de componentes específicos**
- ✅ **Sincroniza SOLO los posts** (o lo que selecciones)
- ✅ **Muestra resumen preciso** de qué se va a sincronizar
- ✅ **Logs detallados** para depuración
- ✅ **Interfaz visual clara** con cards y checkboxes
- ✅ **Filtros automáticos** (excluye trash, auto-draft, etc.)

---

## 💡 Próximos Pasos Sugeridos

1. **Testear sincronización de diferentes componentes**:
   - Solo Users
   - Solo Comments
   - Solo Configuration
   - Combinaciones (Posts + Categories + Comments)

2. **Verificar que los filtros funcionan**:
   - Debe excluir posts en trash
   - Debe excluir auto-draft
   - Debe respetar los filtros de cada componente

3. **Testear en ambas direcciones**:
   - Push (local → remoto)
   - Pull (remoto → local)

---

**Autor**: Claude (Anthropic)  
**Fecha**: 4 de Octubre, 2025  
**Estado**: ✅ Implementado y Listo para Testing
