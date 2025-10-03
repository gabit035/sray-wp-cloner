<?php
/**
 * Tab: API Keys
 * 
 * @var array $api_keys Lista de API keys
 * @var array $site_info Información del sitio
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="sray-api-keys-tab">
    <!-- Site API Info -->
    <div class="sray-site-api-info">
        <h3><?php _e('Your Site API Credentials', 'sray-wp-cloner'); ?></h3>
        <p class="description">
            <?php _e('Use these credentials to connect other sites to this one.', 'sray-wp-cloner'); ?>
        </p>
        
        <div class="sray-credential-box">
            <div class="sray-credential-item">
                <label><?php _e('API Endpoint:', 'sray-wp-cloner'); ?></label>
                <div class="sray-credential-value">
                    <code><?php echo esc_html($site_info['api_endpoint']); ?></code>
                    <button type="button" class="button button-small sray-copy-btn" data-copy="<?php echo esc_attr($site_info['api_endpoint']); ?>">
                        📋 <?php _e('Copy', 'sray-wp-cloner'); ?>
                    </button>
                </div>
            </div>
            
            <div class="sray-credential-item">
                <label><?php _e('Master API Key:', 'sray-wp-cloner'); ?></label>
                <div class="sray-credential-value">
                    <code><?php echo esc_html($site_info['master_key'] ?: __('Not generated', 'sray-wp-cloner')); ?></code>
                    <button type="button" class="button button-small sray-copy-btn" data-copy="<?php echo esc_attr($site_info['master_key']); ?>">
                        📋 <?php _e('Copy', 'sray-wp-cloner'); ?>
                    </button>
                </div>
            </div>
            
            <?php if (!empty($site_info['master_key'])): ?>
                <div class="notice notice-warning inline">
                    <p>
                        <strong><?php _e('Important:', 'sray-wp-cloner'); ?></strong>
                        <?php _e('Keep your API credentials secure. Never share them publicly or commit them to version control.', 'sray-wp-cloner'); ?>
                    </p>
                </div>
            <?php else: ?>
                <form method="post" style="margin-top: 15px;">
                    <?php wp_nonce_field('sray_wpc_remote'); ?>
                    <input type="hidden" name="action" value="generate_master_key">
                    <button type="submit" class="button button-primary">
                        <?php _e('Generate Master API Key', 'sray-wp-cloner'); ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- API Keys List -->
    <div class="sray-api-keys-section">
        <div class="sray-section-header">
            <h3><?php _e('API Keys', 'sray-wp-cloner'); ?></h3>
            <div class="sray-section-actions">
                <form method="post" style="display:inline;">
                    <?php wp_nonce_field('sray_wpc_remote'); ?>
                    <input type="hidden" name="action" value="cleanup_api_keys">
                    <button type="submit" 
                            class="button button-secondary" 
                            onclick="return confirm('<?php _e('This will permanently delete all expired and revoked API keys. Continue?', 'sray-wp-cloner'); ?>');">
                        🧹 <?php _e('Cleanup Old Keys', 'sray-wp-cloner'); ?>
                    </button>
                </form>
                <button type="button" class="button button-primary" id="sray-generate-api-key">
                    <?php _e('Generate New Key', 'sray-wp-cloner'); ?>
                </button>
            </div>
        </div>

        <?php if (empty($api_keys)): ?>
            <div class="sray-empty-state">
                <div class="sray-empty-icon">🔑</div>
                <h4><?php _e('No API Keys Yet', 'sray-wp-cloner'); ?></h4>
                <p><?php _e('Create API keys for external applications or specific connections.', 'sray-wp-cloner'); ?></p>
            </div>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Name', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Key', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Permissions', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Created', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Last Used', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Expires', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Status', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Actions', 'sray-wp-cloner'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($api_keys as $key): ?>
                        <tr>
                            <td><strong><?php echo esc_html($key['name'] ?? 'Unknown'); ?></strong></td>
                            <td>
                                <code class="sray-api-key-display">
                                    <?php 
                                    $apiKey = $key['key'] ?? $key['api_key'] ?? '';
                                    echo esc_html($apiKey ? substr($apiKey, 0, 12) . '...' : 'N/A'); 
                                    ?>
                                </code>
                                <?php if ($apiKey): ?>
                                <button type="button" 
                                        class="button button-small sray-copy-btn" 
                                        data-copy="<?php echo esc_attr($apiKey); ?>">
                                    📋
                                </button>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                $permissions = $key['permissions'] ?? [];
                                if (is_string($permissions)) {
                                    $permissions = json_decode($permissions, true) ?: [];
                                }
                                echo esc_html(implode(', ', (array)$permissions));
                                ?>
                            </td>
                            <td>
                                <?php echo esc_html(date_i18n(get_option('date_format'), strtotime($key['created_at']))); ?>
                            </td>
                            <td>
                                <?php 
                                if (!empty($key['last_used_at'])) {
                                    echo esc_html(human_time_diff(strtotime($key['last_used_at']), current_time('timestamp'))) . ' ' . __('ago', 'sray-wp-cloner');
                                } else {
                                    echo '-';
                                }
                                ?>
                            </td>
                            <td>
                                <?php 
                                if (!empty($key['expires_at'])) {
                                    $expires = strtotime($key['expires_at']);
                                    if ($expires < current_time('timestamp')) {
                                        echo '<span class="sray-expired">' . __('Expired', 'sray-wp-cloner') . '</span>';
                                    } else {
                                        echo esc_html(date_i18n(get_option('date_format'), $expires));
                                    }
                                } else {
                                    echo __('Never', 'sray-wp-cloner');
                                }
                                ?>
                            </td>
                            <td>
                                <?php 
                                $isActive = $key['is_active'] ?? ($key['status'] === 'active');
                                if ($isActive): 
                                ?>
                                    <span class="sray-status-badge active"><?php _e('Active', 'sray-wp-cloner'); ?></span>
                                <?php else: ?>
                                    <span class="sray-status-badge inactive"><?php _e('Revoked', 'sray-wp-cloner'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isActive): ?>
                                    <form method="post" style="display:inline;">
                                        <?php wp_nonce_field('sray_wpc_remote'); ?>
                                        <input type="hidden" name="action" value="revoke_api_key">
                                        <input type="hidden" name="key_id" value="<?php echo esc_attr($key['id']); ?>">
                                        <button type="submit" 
                                                class="button button-small button-link-delete"
                                                onclick="return confirm('<?php _e('Are you sure you want to revoke this API key?', 'sray-wp-cloner'); ?>');">
                                            <?php _e('Revoke', 'sray-wp-cloner'); ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <!-- Para keys revocadas/expiradas, mostrar botón de eliminar -->
                                    <form method="post" style="display:inline;">
                                        <?php wp_nonce_field('sray_wpc_remote'); ?>
                                        <input type="hidden" name="action" value="delete_api_key">
                                        <input type="hidden" name="key_id" value="<?php echo esc_attr($key['id']); ?>">
                                        <button type="submit" 
                                                class="button button-small button-link-delete"
                                                onclick="return confirm('<?php _e('Are you sure you want to permanently delete this API key?', 'sray-wp-cloner'); ?>');">
                                            🗑️ <?php _e('Delete', 'sray-wp-cloner'); ?>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: Generate API Key -->
<div id="sray-api-key-modal" class="sray-modal" style="display:none;">
    <div class="sray-modal-content" style="max-width: 600px;">
        <div class="sray-modal-header">
            <h2><?php _e('Generate New API Key', 'sray-wp-cloner'); ?></h2>
            <button type="button" class="sray-modal-close">&times;</button>
        </div>
        
        <form method="post" id="sray-api-key-form">
            <?php wp_nonce_field('sray_wpc_remote'); ?>
            <input type="hidden" name="action" value="generate_api_key">
            
            <div class="sray-modal-body">
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="key-name">
                                <?php _e('Key Name', 'sray-wp-cloner'); ?>
                                <span class="required">*</span>
                            </label>
                        </th>
                        <td>
                            <input type="text" 
                                   id="key-name" 
                                   name="key_name" 
                                   class="regular-text" 
                                   placeholder="<?php _e('Production Server', 'sray-wp-cloner'); ?>" 
                                   required>
                            <p class="description">
                                <?php _e('A descriptive name for this API key', 'sray-wp-cloner'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Permissions', 'sray-wp-cloner'); ?></th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="checkbox" name="permissions[]" value="read" checked>
                                    <?php _e('Read', 'sray-wp-cloner'); ?>
                                </label><br>
                                <label>
                                    <input type="checkbox" name="permissions[]" value="write" checked>
                                    <?php _e('Write', 'sray-wp-cloner'); ?>
                                </label><br>
                                <label>
                                    <input type="checkbox" name="permissions[]" value="delete">
                                    <?php _e('Delete', 'sray-wp-cloner'); ?>
                                </label><br>
                                <label>
                                    <input type="checkbox" name="permissions[]" value="admin">
                                    <?php _e('Admin', 'sray-wp-cloner'); ?>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="key-expires">
                                <?php _e('Expires', 'sray-wp-cloner'); ?>
                            </label>
                        </th>
                        <td>
                            <select name="expires" id="key-expires">
                                <option value=""><?php _e('Never', 'sray-wp-cloner'); ?></option>
                                <option value="+30 days"><?php _e('30 Days', 'sray-wp-cloner'); ?></option>
                                <option value="+90 days"><?php _e('90 Days', 'sray-wp-cloner'); ?></option>
                                <option value="+1 year"><?php _e('1 Year', 'sray-wp-cloner'); ?></option>
                            </select>
                        </td>
                    </tr>
                </table>
            </div>
            
            <div class="sray-modal-footer">
                <button type="submit" class="button button-primary">
                    <?php _e('Generate Key', 'sray-wp-cloner'); ?>
                </button>
                <button type="button" class="button sray-modal-close">
                    <?php _e('Cancel', 'sray-wp-cloner'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.sray-site-api-info {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 30px;
}

.sray-credential-box {
    background: #f9f9f9;
    border: 1px solid #e0e0e0;
    border-radius: 4px;
    padding: 20px;
    margin-top: 15px;
}

.sray-credential-item {
    margin-bottom: 15px;
}

.sray-credential-item:last-child {
    margin-bottom: 0;
}

.sray-credential-item label {
    display: block;
    font-weight: 600;
    margin-bottom: 8px;
    color: #23282d;
}

.sray-credential-value {
    display: flex;
    align-items: center;
    gap: 10px;
}

.sray-credential-value code {
    flex: 1;
    padding: 10px;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 13px;
    word-break: break-all;
}

.sray-copy-btn {
    cursor: pointer;
    white-space: nowrap;
}

.sray-section-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
}

.sray-section-header h3 {
    margin: 0;
}

.sray-section-actions {
    display: flex;
    gap: 10px;
    align-items: center;
}

.sray-section-actions .button {
    margin: 0;
}

.sray-api-key-display {
    font-family: 'Courier New', monospace;
    font-size: 12px;
    padding: 4px 8px;
    background: #f0f0f0;
    border-radius: 3px;
}

.sray-status-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
}

.sray-status-badge.active {
    background: #d4edda;
    color: #155724;
}

.sray-status-badge.inactive {
    background: #f8d7da;
    color: #721c24;
}

.sray-expired {
    color: #d63638;
    font-weight: 600;
}

.sray-empty-state {
    text-align: center;
    padding: 40px;
    background: #fafafa;
    border: 2px dashed #ddd;
    border-radius: 8px;
    margin-top: 20px;
}

.sray-empty-icon {
    font-size: 60px;
    margin-bottom: 15px;
    opacity: 0.5;
}

.sray-empty-state h4 {
    margin-bottom: 10px;
}

.sray-empty-state p {
    color: #666;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Copy to clipboard function - compatible with more browsers
    function copyToClipboard(text) {
        // Try modern clipboard API first
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        } else {
            // Fallback for older browsers
            return new Promise(function(resolve, reject) {
                const textArea = document.createElement('textarea');
                textArea.value = text;
                textArea.style.position = 'fixed';
                textArea.style.left = '-999999px';
                textArea.style.top = '-999999px';
                document.body.appendChild(textArea);
                textArea.focus();
                textArea.select();
                
                try {
                    document.execCommand('copy');
                    textArea.remove();
                    resolve();
                } catch (error) {
                    textArea.remove();
                    reject(error);
                }
            });
        }
    }
    
    // Copy to clipboard button handler
    $(document).on('click', '.sray-copy-btn', function(e) {
        e.preventDefault();
        const text = $(this).data('copy');
        const $btn = $(this);
        const originalText = $btn.html();
        
        if (!text) {
            console.error('No text to copy');
            return;
        }
        
        // Show loading state
        $btn.prop('disabled', true).html('⏳ <?php _e('Copying...', 'sray-wp-cloner'); ?>');
        
        copyToClipboard(text).then(function() {
            // Success
            $btn.html('✅ <?php _e('Copied!', 'sray-wp-cloner'); ?>');
            setTimeout(function() {
                $btn.prop('disabled', false).html(originalText);
            }, 2000);
        }).catch(function(error) {
            // Error
            console.error('Copy failed:', error);
            $btn.html('❌ <?php _e('Failed', 'sray-wp-cloner'); ?>');
            setTimeout(function() {
                $btn.prop('disabled', false).html(originalText);
            }, 2000);
            
            // Show manual copy fallback
            const fallbackMsg = '<?php _e('Copy failed. Please select and copy manually:', 'sray-wp-cloner'); ?>\n' + text;
            alert(fallbackMsg);
        });
    });
    
    // Open API key modal
    $('#sray-generate-api-key').on('click', function() {
        $('#sray-api-key-modal').fadeIn();
    });
    
    // Close modal
    $('.sray-modal-close').on('click', function() {
        $(this).closest('.sray-modal').fadeOut();
    });
});
</script>
