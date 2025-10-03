/**
 * Script de Verificación Automática de Interfaz
 * Remote Connections Module
 * 
 * CÓMO USAR:
 * 1. Abre la página: http://cloner.test/wp-admin/admin.php?page=sray-wpc-remote
 * 2. Abre la consola del navegador (F12)
 * 3. Copia y pega TODO este código
 * 4. Presiona Enter
 * 5. Revisa el reporte en la consola
 */

(function() {
    'use strict';
    
    console.clear();
    console.log('%c🔍 VERIFICACIÓN AUTOMÁTICA DE INTERFAZ - Remote Connections', 'font-size: 18px; font-weight: bold; color: #2271b1;');
    console.log('━'.repeat(80));
    
    const results = {
        passed: 0,
        failed: 0,
        warnings: 0,
        details: []
    };
    
    function check(category, name, condition, errorMsg = '') {
        const passed = typeof condition === 'function' ? condition() : condition;
        const status = passed ? '✅' : '❌';
        const message = `${status} ${category} → ${name}`;
        
        if (passed) {
            results.passed++;
            console.log('%c' + message, 'color: green;');
        } else {
            results.failed++;
            console.log('%c' + message, 'color: red;');
            if (errorMsg) console.log('   └─ ' + errorMsg);
        }
        
        results.details.push({ category, name, passed, errorMsg });
        return passed;
    }
    
    function warn(category, name, message) {
        results.warnings++;
        console.log('%c⚠️ ' + category + ' → ' + name, 'color: orange;');
        console.log('   └─ ' + message);
    }
    
    // ==================== VERIFICACIÓN 1: ELEMENTOS DEL DOM ====================
    console.log('\n📦 1. VERIFICANDO ELEMENTOS DEL DOM\n');
    
    check('DOM', 'Wrapper principal existe', () => document.querySelector('.sray-wpc-remote-wrap'));
    check('DOM', 'Header existe', () => document.querySelector('.sray-header'));
    check('DOM', 'Botón "Add New Connection"', () => document.querySelector('#sray-add-connection'));
    
    // Stats Cards
    check('DOM', 'Stats grid existe', () => document.querySelector('.sray-stats-grid'));
    check('DOM', 'Card "Total Connections"', () => {
        const cards = document.querySelectorAll('.sray-stat-card');
        return cards.length >= 4;
    }, 'Esperaba 4 stat cards');
    
    // Tabs
    check('DOM', 'Tabs navigation existe', () => document.querySelector('.nav-tab-wrapper'));
    check('DOM', 'Tab "Connections" existe', () => {
        const tab = Array.from(document.querySelectorAll('.nav-tab')).find(t => t.textContent.includes('Connections'));
        return tab !== undefined;
    });
    check('DOM', 'Tab "API Keys" existe', () => {
        const tab = Array.from(document.querySelectorAll('.nav-tab')).find(t => t.textContent.includes('API Keys'));
        return tab !== undefined;
    });
    
    // Tab Content
    check('DOM', 'Tab content "Connections"', () => document.querySelector('#tab-connections'));
    check('DOM', 'Tab content "API Keys"', () => document.querySelector('#tab-api-keys'));
    
    // Modals
    check('DOM', 'Modal "Add Connection"', () => document.querySelector('#sray-connection-modal'));
    check('DOM', 'Modal "Generate API Key"', () => document.querySelector('#sray-api-key-modal'));
    
    // ==================== VERIFICACIÓN 2: JAVASCRIPT ====================
    console.log('\n⚙️ 2. VERIFICANDO JAVASCRIPT\n');
    
    check('JS', 'jQuery cargado', () => typeof jQuery !== 'undefined');
    check('JS', 'Objeto srayRemote existe', () => typeof srayRemote !== 'undefined');
    
    if (typeof srayRemote !== 'undefined') {
        check('JS', 'srayRemote.ajaxUrl definido', () => srayRemote.ajaxUrl !== undefined);
        check('JS', 'srayRemote.apiUrl definido', () => srayRemote.apiUrl !== undefined);
        check('JS', 'srayRemote.nonce definido', () => srayRemote.nonce !== undefined);
        check('JS', 'srayRemote.strings definido', () => srayRemote.strings !== undefined);
    }
    
    // ==================== VERIFICACIÓN 3: ESTILOS CSS ====================
    console.log('\n🎨 3. VERIFICANDO ESTILOS CSS\n');
    
    const wrapper = document.querySelector('.sray-wpc-remote-wrap');
    if (wrapper) {
        const styles = window.getComputedStyle(wrapper);
        check('CSS', 'Wrapper tiene margin', () => styles.margin !== '0px');
        check('CSS', 'Max-width aplicado', () => parseInt(styles.maxWidth) > 0);
    }
    
    const statCard = document.querySelector('.sray-stat-card');
    if (statCard) {
        const styles = window.getComputedStyle(statCard);
        check('CSS', 'Stat card tiene background', () => styles.backgroundColor === 'rgb(255, 255, 255)');
        check('CSS', 'Stat card tiene border', () => styles.borderWidth !== '0px');
        check('CSS', 'Stat card tiene border-radius', () => parseInt(styles.borderRadius) > 0);
    }
    
    // ==================== VERIFICACIÓN 4: CONEXIONES ====================
    console.log('\n🌐 4. VERIFICANDO CONEXIONES\n');
    
    const connections = document.querySelectorAll('.sray-connection-card');
    check('Conexiones', 'Al menos 1 conexión existe', () => connections.length > 0, 'No se encontraron conexiones');
    
    if (connections.length > 0) {
        const firstConnection = connections[0];
        
        check('Conexión', 'Tiene header', () => firstConnection.querySelector('.connection-header'));
        check('Conexión', 'Tiene título', () => firstConnection.querySelector('.connection-header h3'));
        check('Conexión', 'Tiene status badge', () => firstConnection.querySelector('.connection-status'));
        check('Conexión', 'Tiene URL', () => firstConnection.querySelector('.connection-url'));
        check('Conexión', 'Tiene botones de acción', () => firstConnection.querySelector('.connection-actions'));
        
        const buttons = firstConnection.querySelectorAll('.connection-actions .button');
        check('Conexión', 'Tiene botón Test', () => 
            Array.from(buttons).some(b => b.textContent.includes('Test'))
        );
        check('Conexión', 'Tiene botón Pull', () => 
            Array.from(buttons).some(b => b.textContent.includes('Pull'))
        );
        check('Conexión', 'Tiene botón Push', () => 
            Array.from(buttons).some(b => b.textContent.includes('Push'))
        );
    }
    
    // ==================== VERIFICACIÓN 5: FUNCIONALIDAD DE BOTONES ====================
    console.log('\n🔘 5. VERIFICANDO EVENT LISTENERS\n');
    
    // Verificar que los botones tengan event listeners
    const addConnBtn = document.querySelector('#sray-add-connection');
    if (addConnBtn) {
        const hasListener = jQuery._data(addConnBtn, 'events') !== undefined;
        check('Events', 'Botón "Add Connection" tiene listener', () => hasListener);
    }
    
    const testBtns = document.querySelectorAll('.sray-test-connection');
    if (testBtns.length > 0) {
        check('Events', 'Botones "Test" tienen listeners', () => {
            return Array.from(testBtns).some(btn => 
                jQuery._data(btn, 'events') !== undefined ||
                btn.onclick !== null ||
                jQuery(btn).data('events') !== undefined
            );
        });
    }
    
    // ==================== VERIFICACIÓN 6: STATS ====================
    console.log('\n📊 6. VERIFICANDO ESTADÍSTICAS\n');
    
    const statCards = document.querySelectorAll('.sray-stat-card');
    const stats = {
        total: 0,
        active: 0,
        pending: 0,
        errors: 0
    };
    
    statCards.forEach(card => {
        const value = parseInt(card.querySelector('.stat-value')?.textContent || '0');
        const label = card.querySelector('.stat-label')?.textContent.toLowerCase() || '';
        
        if (label.includes('total')) stats.total = value;
        if (label.includes('active')) stats.active = value;
        if (label.includes('pending')) stats.pending = value;
        if (label.includes('error')) stats.errors = value;
    });
    
    console.log('   Stats detectados:', stats);
    check('Stats', 'Total = Active + Pending + Errors', () => 
        stats.total === (stats.active + stats.pending + stats.errors)
    );
    
    if (connections.length > 0) {
        check('Stats', 'Total stats coincide con conexiones reales', () => 
            stats.total === connections.length
        );
    }
    
    // ==================== VERIFICACIÓN 7: CONSOLA ====================
    console.log('\n🐛 7. VERIFICANDO CONSOLA\n');
    
    // Esta es una verificación manual que el usuario debe hacer
    warn('Consola', 'Errores JavaScript', 'Verifica manualmente que no haya errores en rojo en la consola');
    warn('Consola', 'Errores de red', 'Verifica en la pestaña Network que no haya requests 404/500');
    
    // ==================== RESUMEN FINAL ====================
    console.log('\n' + '━'.repeat(80));
    console.log('%c📊 RESUMEN DE VERIFICACIÓN', 'font-size: 16px; font-weight: bold; color: #2271b1;');
    console.log('━'.repeat(80));
    
    const total = results.passed + results.failed;
    const percentage = ((results.passed / total) * 100).toFixed(1);
    
    console.log('\n✅ Pruebas pasadas: %c' + results.passed, 'color: green; font-weight: bold;');
    console.log('❌ Pruebas fallidas: %c' + results.failed, 'color: red; font-weight: bold;');
    console.log('⚠️ Advertencias: %c' + results.warnings, 'color: orange; font-weight: bold;');
    console.log('\n📈 Porcentaje de éxito: %c' + percentage + '%', 
        percentage >= 90 ? 'color: green; font-weight: bold; font-size: 18px;' : 
        percentage >= 70 ? 'color: orange; font-weight: bold; font-size: 18px;' : 
        'color: red; font-weight: bold; font-size: 18px;');
    
    // Evaluación
    console.log('\n');
    if (percentage >= 95) {
        console.log('%c🎉 ¡EXCELENTE! La interfaz está funcionando correctamente', 'color: green; font-size: 14px; font-weight: bold;');
    } else if (percentage >= 80) {
        console.log('%c✓ BIEN - La interfaz funciona, pero hay algunos detalles menores', 'color: orange; font-size: 14px; font-weight: bold;');
    } else if (percentage >= 60) {
        console.log('%c⚠️ ACEPTABLE - La interfaz funciona parcialmente, revisa los errores', 'color: orange; font-size: 14px; font-weight: bold;');
    } else {
        console.log('%c❌ CRÍTICO - Hay problemas importantes que requieren atención', 'color: red; font-size: 14px; font-weight: bold;');
    }
    
    // Pruebas fallidas detalladas
    if (results.failed > 0) {
        console.log('\n' + '━'.repeat(80));
        console.log('%c⚠️ PRUEBAS FALLIDAS - REQUIEREN ATENCIÓN', 'font-size: 14px; font-weight: bold; color: red;');
        console.log('━'.repeat(80) + '\n');
        
        results.details.filter(d => !d.passed).forEach(detail => {
            console.log(`❌ ${detail.category} → ${detail.name}`);
            if (detail.errorMsg) {
                console.log(`   └─ ${detail.errorMsg}`);
            }
        });
    }
    
    // Recomendaciones
    console.log('\n' + '━'.repeat(80));
    console.log('%c💡 RECOMENDACIONES', 'font-size: 14px; font-weight: bold; color: #2271b1;');
    console.log('━'.repeat(80) + '\n');
    
    if (results.failed === 0) {
        console.log('✓ Todo está funcionando correctamente');
        console.log('✓ Puedes continuar usando la interfaz');
    } else {
        console.log('1. Revisa los elementos fallidos arriba');
        console.log('2. Limpia la caché del navegador (Ctrl+Shift+R)');
        console.log('3. Verifica que los archivos CSS y JS estén cargando');
        console.log('4. Abre la pestaña Network y busca errores 404/500');
        console.log('5. Si el problema persiste, consulta la documentación');
    }
    
    console.log('\n' + '━'.repeat(80));
    console.log('\n💾 Para guardar estos resultados, haz click derecho → "Save as..."');
    console.log('📖 Para más información, consulta: CHECKLIST-INTERFAZ-COMPLETO.md\n');
    
    // Retornar objeto con resultados para inspección
    window.srayVerificationResults = results;
    console.log('%cℹ️ Resultados guardados en: window.srayVerificationResults', 'color: blue;');
    
})();
