<?php
/**
 * Vista de la pestaña Actualizaciones (GitHub Updater).
 *
 * @package BoletinExpress\Admin\Views
 */

declare(strict_types=1);

namespace BoletinExpress\Admin\Views;

use BoletinExpress\Updater\GitHubUpdater;

defined('ABSPATH') || exit;

final class UpdatesTab
{
    private GitHubUpdater $updater;

    public function __construct(
        GitHubUpdater $updater
    ) {
        $this->updater = $updater;
    }

    /**
     * Renderiza el estado del actualizador conectado a GitHub y el botón manual.
     */
    public function render(): void
    {
        $remote = $this->updater->fetch_remote_info(false);
        $remote_version = is_object($remote) && !empty($remote->version) ? sanitize_text_field((string) $remote->version) : null;
        $has_update = $remote_version !== null && version_compare(BEXP_VERSION, $remote_version, '<');
        ?>
        <div class="bexp-two-col">
            <div class="bexp-panel">
                <h2><?php esc_html_e('Estado del sistema de auto-actualización', 'boletin-express'); ?></h2>

                <table class="form-table" role="presentation">
                    <tr>
                        <th><?php esc_html_e('Versión instalada', 'boletin-express'); ?></th>
                        <td><strong>v<?php echo esc_html(BEXP_VERSION); ?></strong></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Última versión en GitHub', 'boletin-express'); ?></th>
                        <td>
                            <?php if ($remote_version !== null) : ?>
                                <strong>v<?php echo esc_html($remote_version); ?></strong>
                                <?php if ($has_update) : ?>
                                    <span class="bexp-badge bexp-badge-pending"><?php esc_html_e('Actualización disponible', 'boletin-express'); ?></span>
                                <?php else : ?>
                                    <span class="bexp-badge bexp-badge-active"><?php esc_html_e('Actualizado', 'boletin-express'); ?></span>
                                <?php endif; ?>
                            <?php else : ?>
                                <span class="bexp-badge bexp-badge-failed"><?php esc_html_e('Sin respuesta del repositorio', 'boletin-express'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e('Manifiesto remoto', 'boletin-express'); ?></th>
                        <td><code><?php echo esc_html($this->updater->info_url()); ?></code></td>
                    </tr>
                    <?php if (is_object($remote) && !empty($remote->last_updated)) : ?>
                    <tr>
                        <th><?php esc_html_e('Última publicación', 'boletin-express'); ?></th>
                        <td><?php echo esc_html((string) $remote->last_updated); ?></td>
                    </tr>
                    <?php endif; ?>
                </table>

                <div class="bexp-btn-row bexp-mt-16">
                    <form method="post">
                        <?php wp_nonce_field('bexp_check_updates_nonce', 'bexp_nonce'); ?>
                        <input type="hidden" name="bexp_admin_action" value="check_updates" />
                        <button type="submit" class="button button-primary">
                            <?php esc_html_e('Buscar actualizaciones', 'boletin-express'); ?>
                        </button>
                    </form>

                    <?php if ($has_update) : ?>
                        <a href="<?php echo esc_url(admin_url('plugins.php')); ?>" class="button button-secondary">
                            <?php esc_html_e('Ir a Plugins para actualizar', 'boletin-express'); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bexp-panel">
                <h2><?php esc_html_e('Soporte y autor', 'boletin-express'); ?></h2>
                <p>
                    <strong><?php esc_html_e('Autor:', 'boletin-express'); ?></strong> Abel Daza<br />
                    <strong><?php esc_html_e('Soporte WhatsApp:', 'boletin-express'); ?></strong> <?php echo esc_html(BEXP_SUPPORT_WHATSAPP); ?>
                </p>
                <p class="description">
                    <?php esc_html_e('Las actualizaciones se distribuyen de forma segura a través del repositorio público wp-plugins-updates y se integran con el actualizador nativo de WordPress.', 'boletin-express'); ?>
                </p>
                <p>
                    <a href="https://wa.me/51994447715" target="_blank" rel="noopener noreferrer" class="button button-secondary">
                        <?php esc_html_e('Contactar soporte por WhatsApp', 'boletin-express'); ?>
                    </a>
                </p>
            </div>
        </div>
        <?php
    }
}
