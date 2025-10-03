/**
 * Remote Connection Module - JavaScript
 * 
 * Funcionalidad interactiva para el módulo de conexiones remotas.
 * 
 * @package SrayWpCloner
 * @version 2.0.0
 */

(function($) {
    'use strict';

    const SrayRemoteConnection = {
        
        /**
         * Inicializar el módulo
         */
        init: function() {
            this.bindEvents();
            this.initTabs();
        },

        /**
         * Vincular eventos
         */
        bindEvents: function() {
            // Botones para agregar conexión
            $('#sray-add-connection, #sray-add-connection-empty').on('click', this.openConnectionModal.bind(this));
            
            // Test de conexión
            $(document).on('click', '.sray-test-connection', this.testConnection.bind(this));
            
            // Test antes de guardar
            $('#sray-test-before-save').on('click', this.testBeforeSave.bind(this));
            
            // Guardar conexión
            $('#sray-connection-form').on('submit', this.saveConnection.bind(this));
            
            // Editar conexión
            $(document).on('click', '.sray-edit-connection', this.editConnection.bind(this));
            
            // Eliminar conexión
            $(document).on('click', '.sray-delete-connection', this.deleteConnection.bind(this));
            
            // Sincronizar
            $(document).on('click', '.sray-sync-connection', this.syncConnection.bind(this));
            
            // Generar API key
            $('#sray-generate-api-key').on('click', this.openApiKeyModal.bind(this));
            $('#sray-api-key-form').on('submit', this.generateApiKey.bind(this));
            
            // Copiar API key
            $(document).on('click', '.sray-copy-key', this.copyApiKey.bind(this));
            
            // Revocar API key
            $(document).on('click', '.sray-revoke-key', this.revokeApiKey.bind(this));
            
            // Cerrar modales
            $('.sray-modal-close').on('click', this.closeModal.bind(this));
            $('.sray-modal').on('click', function(e) {
                if ($(e.target).hasClass('sray-modal')) {
                    SrayRemoteConnection.closeModal();
                }
            });
        },

        /**
         * Inicializar sistema de tabs
         */
        initTabs: function() {
            $('.nav-tab').on('click', function(e) {
                e.preventDefault();
                const tab = $(this).data('tab');
                
                // Actualizar tabs activos
                $('.nav-tab').removeClass('nav-tab-active');
                $(this).addClass('nav-tab-active');
                
                // Mostrar contenido
                $('.sray-tab-content').removeClass('active');
                $('#tab-' + tab).addClass('active');
            });
        },

        /**
         * Abrir modal de conexión
         */
        openConnectionModal: function(e) {
            e.preventDefault();
            
            // Resetear formulario
            $('#sray-connection-form')[0].reset();
            $('#connection-id').val('');
            $('#sray-connection-modal .sray-modal-header h2').text(srayRemote.strings.add_connection || 'Add Connection');
            
            $('#sray-connection-modal').fadeIn(200);
        },

        /**
         * Test de conexión individual
         */
        testConnection: function(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const connectionId = $btn.data('connection-id');
            const $card = $btn.closest('.sray-connection-card');
            
            // UI: Loading state
            $btn.addClass('loading').prop('disabled', true);
            this.showNotice('info', srayRemote.strings.testing || 'Testing connection...');
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_test_remote_connection',
                    nonce: srayRemote.nonce,
                    connection_id: connectionId
                },
                success: function(response) {
                    if (response.success) {
                        SrayRemoteConnection.showNotice('success', 
                            srayRemote.strings.success || 'Connection successful!',
                            `Response time: ${response.data.elapsed_ms}ms`
                        );
                        
                        // Actualizar status visual
                        $card.removeClass('status-error status-pending').addClass('status-active');
                        $card.find('.connection-status').html(
                            '<span class="dashicons dashicons-yes-alt"></span>Active'
                        );
                    } else {
                        SrayRemoteConnection.showNotice('error', 
                            srayRemote.strings.failed || 'Connection failed',
                            response.data.error || response.data.message
                        );
                        
                        $card.removeClass('status-active status-pending').addClass('status-error');
                        $card.find('.connection-status').html(
                            '<span class="dashicons dashicons-warning"></span>Error'
                        );
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText || 'Unknown error');
                },
                complete: function() {
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Test antes de guardar
         */
        testBeforeSave: function(e) {
            e.preventDefault();
            
            const url = $('#connection-url').val();
            const apiKey = $('#connection-api-key').val();
            
            if (!url || !apiKey) {
                this.showNotice('error', 'Error', 'Please fill in URL and API Key first');
                return;
            }
            
            const $btn = $(e.currentTarget);
            $btn.addClass('loading').prop('disabled', true);
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_test_remote_connection',
                    nonce: srayRemote.nonce,
                    url: url,
                    api_key: apiKey
                },
                success: function(response) {
                    if (response.success) {
                        SrayRemoteConnection.showNotice('success', 
                            'Test successful!',
                            'Connection is working correctly'
                        );
                    } else {
                        SrayRemoteConnection.showNotice('error', 
                            'Test failed',
                            response.data.error || response.data.message
                        );
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText);
                },
                complete: function() {
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Guardar conexión
         */
        saveConnection: function(e) {
            e.preventDefault();
            
            const formData = {
                action: 'sray_save_remote_connection',
                nonce: srayRemote.nonce,
                connection_id: $('#connection-id').val(),
                name: $('#connection-name').val(),
                url: $('#connection-url').val(),
                api_key: $('#connection-api-key').val()
            };
            
            const $submitBtn = $('#sray-connection-form').find('button[type="submit"]');
            $submitBtn.addClass('loading').prop('disabled', true);
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: formData,
                success: function(response) {
                    if (response.success) {
                        SrayRemoteConnection.showNotice('success', 'Success', response.data.message);
                        SrayRemoteConnection.closeModal();
                        
                        // Recargar página después de 1 segundo
                        setTimeout(function() {
                            location.reload();
                        }, 1000);
                    } else {
                        SrayRemoteConnection.showNotice('error', 'Error', response.data.message);
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText);
                },
                complete: function() {
                    $submitBtn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Editar conexión
         */
        editConnection: function(e) {
            e.preventDefault();
            
            const connectionId = $(e.currentTarget).data('connection-id');
            const $btn = $(e.currentTarget);
            
            // Loading state
            $btn.addClass('loading').prop('disabled', true);
            
            // Obtener datos completos vía AJAX
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_get_remote_connection',
                    nonce: srayRemote.nonce,
                    connection_id: connectionId
                },
                success: function(response) {
                    if (response.success) {
                        // Cargar datos en el formulario
                        $('#connection-id').val(response.data.id);
                        $('#connection-name').val(response.data.name);
                        $('#connection-url').val(response.data.url);
                        $('#connection-api-key').val(response.data.api_key);
                        
                        $('#sray-connection-modal .sray-modal-header h2').text('Edit Connection');
                        $('#sray-connection-modal').fadeIn(200);
                    } else {
                        SrayRemoteConnection.showNotice('error', 'Error', response.data.message);
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', 'Failed to load connection data');
                },
                complete: function() {
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Eliminar conexión
         */
        deleteConnection: function(e) {
            e.preventDefault();
            
            if (!confirm(srayRemote.strings.confirm_delete || 'Are you sure you want to delete this connection?')) {
                return;
            }
            
            const connectionId = $(e.currentTarget).data('connection-id');
            const $btn = $(e.currentTarget);
            
            $btn.addClass('loading').prop('disabled', true);
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_delete_remote_connection',
                    nonce: srayRemote.nonce,
                    connection_id: connectionId
                },
                success: function(response) {
                    if (response.success) {
                        SrayRemoteConnection.showNotice('success', 'Success', response.data.message);
                        
                        // Remover card con animación
                        $btn.closest('.sray-connection-card').fadeOut(300, function() {
                            $(this).remove();
                            
                            // Si no quedan conexiones, mostrar empty state
                            if ($('.sray-connection-card').length === 0) {
                                location.reload();
                            }
                        });
                    } else {
                        SrayRemoteConnection.showNotice('error', 'Error', response.data.message);
                        $btn.removeClass('loading').prop('disabled', false);
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText);
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Sincronizar con sitio remoto
         */
        syncConnection: function(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            const connectionId = $btn.data('connection-id');
            const direction = $btn.data('direction'); // 'push' o 'pull'
            
            const confirmMsg = direction === 'push' 
                ? 'Push local data to remote site?' 
                : 'Pull data from remote site?';
                
            if (!confirm(confirmMsg)) {
                return;
            }
            
            $btn.addClass('loading').prop('disabled', true);
            this.showNotice('info', srayRemote.strings.syncing || 'Syncing data...');
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_sync_remote_site',
                    nonce: srayRemote.nonce,
                    connection_id: connectionId,
                    direction: direction,
                    sync_type: 'all' // database + files
                },
                success: function(response) {
                    if (response.success) {
                        SrayRemoteConnection.showNotice('success', 'Sync completed!', 
                            'Data synchronized successfully'
                        );
                    } else {
                        SrayRemoteConnection.showNotice('error', 'Sync failed', 
                            response.data.message || 'Unknown error'
                        );
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText);
                },
                complete: function() {
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Abrir modal de API key
         */
        openApiKeyModal: function(e) {
            e.preventDefault();
            
            $('#sray-api-key-form')[0].reset();
            $('#sray-generated-key-result').hide();
            $('#sray-api-key-form').show();
            
            $('#sray-api-key-modal').fadeIn(200);
        },

        /**
         * Generar API key
         */
        generateApiKey: function(e) {
            e.preventDefault();
            
            const name = $('#api-key-name').val();
            const $submitBtn = $('#sray-api-key-form').find('button[type="submit"]');
            
            $submitBtn.addClass('loading').prop('disabled', true);
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_generate_api_key',
                    nonce: srayRemote.nonce,
                    name: name
                },
                success: function(response) {
                    if (response.success && response.data.api_key) {
                        // Mostrar resultado
                        $('#generated-api-key').text(response.data.api_key);
                        $('#sray-api-key-form').hide();
                        $('#sray-generated-key-result').fadeIn(200);
                        
                        SrayRemoteConnection.showNotice('success', 'API Key Generated', 
                            'Copy the key now, it won\'t be shown again'
                        );
                        
                        // Recargar después de 3 segundos para actualizar la lista
                        setTimeout(function() {
                            location.reload();
                        }, 3000);
                    } else {
                        SrayRemoteConnection.showNotice('error', 'Error', 
                            response.data.message || 'Failed to generate API key'
                        );
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText);
                },
                complete: function() {
                    $submitBtn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Copiar API key al portapapeles
         */
        copyApiKey: function(e) {
            e.preventDefault();
            
            const $btn = $(e.currentTarget);
            let text = '';
            
            // Obtener texto a copiar
            if ($btn.data('key')) {
                text = $btn.data('key');
            } else {
                text = $('#generated-api-key').text();
            }
            
            // Copiar al portapapeles
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    SrayRemoteConnection.showNotice('success', 'Copied!', 'API key copied to clipboard');
                    
                    // Feedback visual en el botón
                    const originalText = $btn.html();
                    $btn.html('<span class="dashicons dashicons-yes"></span> Copied!');
                    
                    setTimeout(function() {
                        $btn.html(originalText);
                    }, 2000);
                }).catch(function() {
                    SrayRemoteConnection.fallbackCopy(text);
                });
            } else {
                SrayRemoteConnection.fallbackCopy(text);
            }
        },

        /**
         * Método fallback para copiar
         */
        fallbackCopy: function(text) {
            const $temp = $('<textarea>');
            $('body').append($temp);
            $temp.val(text).select();
            
            try {
                document.execCommand('copy');
                this.showNotice('success', 'Copied!', 'API key copied to clipboard');
            } catch (err) {
                this.showNotice('error', 'Error', 'Failed to copy. Please copy manually.');
            }
            
            $temp.remove();
        },

        /**
         * Revocar API key
         */
        revokeApiKey: function(e) {
            e.preventDefault();
            
            if (!confirm('Are you sure you want to revoke this API key? This action cannot be undone.')) {
                return;
            }
            
            const keyId = $(e.currentTarget).data('key-id');
            const $btn = $(e.currentTarget);
            
            $btn.addClass('loading').prop('disabled', true);
            
            $.ajax({
                url: srayRemote.ajaxUrl,
                method: 'POST',
                data: {
                    action: 'sray_revoke_api_key',
                    nonce: srayRemote.nonce,
                    key_id: keyId
                },
                success: function(response) {
                    if (response.success) {
                        SrayRemoteConnection.showNotice('success', 'Success', 'API key revoked');
                        $btn.closest('tr').fadeOut(300, function() {
                            $(this).remove();
                        });
                    } else {
                        SrayRemoteConnection.showNotice('error', 'Error', response.data.message);
                        $btn.removeClass('loading').prop('disabled', false);
                    }
                },
                error: function(xhr) {
                    SrayRemoteConnection.showNotice('error', 'Error', xhr.responseText);
                    $btn.removeClass('loading').prop('disabled', false);
                }
            });
        },

        /**
         * Cerrar modal
         */
        closeModal: function() {
            $('.sray-modal').fadeOut(200);
        },

        /**
         * Mostrar notificación
         */
        showNotice: function(type, title, message) {
            // Remover notices anteriores
            $('.sray-notice').remove();
            
            const icons = {
                success: 'yes-alt',
                error: 'warning',
                info: 'info'
            };
            
            const notice = $('<div>')
                .addClass('notice notice-' + type + ' is-dismissible sray-notice')
                .html(
                    '<p><strong>' + 
                    '<span class="dashicons dashicons-' + icons[type] + '"></span> ' +
                    title + 
                    '</strong>' + 
                    (message ? '<br>' + message : '') + 
                    '</p>'
                )
                .css({
                    position: 'fixed',
                    top: '32px',
                    right: '20px',
                    zIndex: 100001,
                    minWidth: '300px',
                    boxShadow: '0 4px 12px rgba(0,0,0,0.15)'
                });
            
            $('body').append(notice);
            
            // Auto-dismiss después de 5 segundos
            setTimeout(function() {
                notice.fadeOut(300, function() {
                    $(this).remove();
                });
            }, 5000);
            
            // Hacer dismissible
            notice.on('click', '.notice-dismiss', function() {
                notice.fadeOut(200, function() {
                    $(this).remove();
                });
            });
        }
    };

    // Inicializar cuando el DOM esté listo
    $(document).ready(function() {
        SrayRemoteConnection.init();
    });

})(jQuery);
