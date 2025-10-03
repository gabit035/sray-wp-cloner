# 🛠️ CORRECCIÓN COMPLETA - API Keys y Recarga Automática

## 📋 Problemas encontrados y corregidos

### ❌ Problema 1: Columna `user_id` faltante
**Error:**
```
Unknown column 'user_id' in 'field list'
```

### ❌ Problema 2: Columna `usage_count` faltante
**Warning:**
```
Undefined array key "usage_count" in main.php on line 221
```

### ❌ Problema 3: Nombre incorrecto de columna
El código intentaba actualizar `last_used` pero la columna se llama `last_used_at`

### ❌ Problema 4: Lista no se actualiza
Después de generar una API key, la lista no se recargaba automáticamente

---

## ✅ SOLUCIONES IMPLEMENTADAS

### 🔧 Corrección 1: Schema de tabla actualizado

**Archivo:** `core/Database.php`

Columnas agregadas al schema de `wp_sray_wpc_api_keys`:
```sql
user_id bigint(20) unsigned DEFAULT NULL     -- ID del usuario que creó la key
usage_count bigint(20) unsigned DEFAULT 0    -- Contador de usos
```

---

### 🔧 Corrección 2: Vista protegida contra campos faltantes

**Archivo:** `modules/RemoteConnection/Views/main.php`

**Antes:**
```php
<td><?php echo esc_html($key['usage_count']); ?></td>
<td><?php echo $key['last_used'] ? ... ?></td>
```

**Después:**
```php
<td><?php echo esc_html($key['usage_count'] ?? 0); ?></td>
<td><?php echo $key['last_used_at'] ? ... ?></td>
```

**Beneficios:**
- ✅ No genera warnings si el campo no existe
- ✅ Usa el nombre correcto de columna `last_used_at`
- ✅ Valor por defecto `0` para usage_count

---

### 🔧 Corrección 3: AuthenticationService actualizado

**Archivo:** `modules/RemoteConnection/Services/AuthenticationService.php`

**Cambios:**
- ✅ Corregido: `last_used` → `last_used_at`
- ✅ Protección: `intval($key['usage_count'] ?? 0)` para evitar errores

---

### 🔧 Corrección 4: Recarga automática de lista

**Archivo:** `modules/RemoteConnection/assets/remote-connection.js`

**Agregado:**
```javascript
// Recargar después de 3 segundos para actualizar la lista
setTimeout(function() {
    location.reload();
}, 3000);
```

**Comportamiento:**
1. Se genera la API key ✅
2. Se muestra el modal con la key (3 segundos) ⏱️
3. Usuario copia la key 📋
4. Página se recarga automáticamente 🔄
5. La nueva key aparece en la lista ✨

---

## 🔧 SCRIPT DE CORRECCIÓN

**Archivo:** `fix-api-keys-complete.php`

### ¿Qué hace?

El script verifica y agrega automáticamente las columnas faltantes a la tabla existente:

- ✅ Verifica si existe `user_id` → Si no, la agrega
- ✅ Verifica si existe `usage_count` → Si no, la agrega
- ✅ Inicializa `usage_count = 0` para keys existentes
- ✅ Muestra la estructura final de la tabla

---

## 🚀 CÓMO APLICAR LA CORRECCIÓN

### Paso 1: Ejecutar el script de corrección

**Abre en tu navegador:**
```
http://sonic.test/wp-content/plugins/sray-wp-cloner/fix-api-keys-complete.php
```

**Verifica los mensajes:**
- ✅ Columna `user_id` agregada
- ✅ Columna `usage_count` agregada
- ✅ Tabla actualizada correctamente

---

### Paso 2: Eliminar archivos temporales

```
❌ Eliminar: fix-api-keys-complete.php
❌ Eliminar: fix-api-keys-user-id.php (si existe)
❌ Eliminar: fix-connections-table.php (si existe)
```

---

### Paso 3: Verificar funcionamiento

1. **Recarga la página de Remote Connections:**
   ```
   http://sonic.test/wp-admin/admin.php?page=sray-wpc-remote
   ```

2. **Ve al tab "API Keys"**

3. **Click en "Generate New Key"**

4. **Ingresa un nombre** (ej: "Test Key 2")

5. **Click "Generate"**

6. **Verifica:**
   - ✅ No hay errores de SQL
   - ✅ Se muestra la key generada
   - ✅ Puedes copiarla al portapapeles
   - ✅ Después de 3 segundos, la página se recarga
   - ✅ La nueva key aparece en la lista
   - ✅ No hay warnings de PHP

---

## 📊 Estructura final de la tabla

```sql
CREATE TABLE wp_sray_wpc_api_keys (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(100) NOT NULL,
    api_key varchar(64) NOT NULL,
    api_secret varchar(128) NOT NULL,
    user_id bigint(20) unsigned DEFAULT NULL,           -- ⭐ NUEVO
    permissions text,
    last_used_at datetime DEFAULT NULL,
    usage_count bigint(20) unsigned DEFAULT 0,          -- ⭐ NUEVO
    expires_at datetime DEFAULT NULL,
    status varchar(20) DEFAULT 'active',
    created_at datetime NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY api_key (api_key),
    KEY status (status),
    KEY user_id (user_id)                               -- ⭐ NUEVO
);
```

---

## 🎯 Checklist de verificación

### ✓ Antes de empezar:
- [ ] Tienes acceso al admin de WordPress
- [ ] Puedes ejecutar scripts PHP desde el navegador
- [ ] Tienes una copia de seguridad de la BD (opcional pero recomendado)

### ✓ Durante la corrección:
- [ ] Ejecutaste `fix-api-keys-complete.php`
- [ ] Viste mensajes de éxito (✅ Columna agregada)
- [ ] Verificaste la estructura de la tabla en el output

### ✓ Después de la corrección:
- [ ] Eliminaste los archivos temporales `.php`
- [ ] Generaste una API key de prueba sin errores
- [ ] La key aparece en la lista automáticamente
- [ ] No hay warnings en la página
- [ ] El campo "Usage" muestra "0"
- [ ] El campo "Last Used" muestra "Never"

---

## 📝 Archivos modificados en esta corrección

| Archivo | Cambio | Estado |
|---------|--------|--------|
| `core/Database.php` | Schema actualizado | ✅ Completado |
| `modules/RemoteConnection/Views/main.php` | Protección de campos | ✅ Completado |
| `modules/RemoteConnection/Services/AuthenticationService.php` | Nombre de columna | ✅ Completado |
| `modules/RemoteConnection/assets/remote-connection.js` | Recarga automática | ✅ Completado |
| `fix-api-keys-complete.php` | Script corrección | ⭐ NUEVO |

---

## ⚠️ Notas importantes

### Sobre `user_id`:
- **Propósito:** Rastrear qué administrador creó cada API key
- **Valor:** ID del usuario actual al generar la key
- **Permite:** Auditoría y control de accesos

### Sobre `usage_count`:
- **Propósito:** Contador de cuántas veces se usó la key
- **Se incrementa:** Cada vez que se autentica una request con esa key
- **Útil para:** Detectar keys no usadas o uso excesivo

### Sobre la recarga automática:
- **Tiempo:** 3 segundos para dar tiempo a copiar la key
- **Motivo:** La key solo se muestra una vez por seguridad
- **Alternativa:** Puedes cambiar el tiempo en `remote-connection.js` línea ~407

---

## 🐛 Troubleshooting

### Si el script falla:

**Opción manual - SQL directo:**
```sql
-- Ejecutar en phpMyAdmin o HeidiSQL

ALTER TABLE wp_sray_wpc_api_keys 
ADD COLUMN user_id bigint(20) unsigned DEFAULT NULL AFTER api_secret,
ADD KEY user_id (user_id);

ALTER TABLE wp_sray_wpc_api_keys 
ADD COLUMN usage_count bigint(20) unsigned DEFAULT 0 AFTER last_used_at;

UPDATE wp_sray_wpc_api_keys 
SET usage_count = 0 
WHERE usage_count IS NULL;
```

### Si sigue mostrando el warning:
1. Limpia la caché de PHP (reinicia Laragon)
2. Limpia la caché de WordPress (si usas plugin de cache)
3. Recarga la página con Ctrl+F5

### Si la lista no se recarga:
1. Verifica que el JavaScript se cargó correctamente (F12 → Console)
2. Limpia la caché del navegador
3. Verifica que no hay errores JS en la consola

---

## ✅ RESULTADO FINAL

Después de aplicar todas las correcciones:

1. **✅ API Keys se generan sin errores**
2. **✅ Se rastrean con user_id y usage_count**
3. **✅ La lista se actualiza automáticamente**
4. **✅ No hay warnings de PHP**
5. **✅ La interfaz es fluida y profesional**

---

**Fecha de corrección:** 2025-10-01  
**Aplicado por:** Claude (Asistente de desarrollo)  
**Estado:** ✅ Listo para ejecutar y probar

---

## 🚀 Siguiente paso

**Ejecuta ahora:** http://sonic.test/wp-content/plugins/sray-wp-cloner/fix-api-keys-complete.php
