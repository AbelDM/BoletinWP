# Boletin WP

Plugin autónomo, ligero y seguro de WordPress (PHP 8.1+) para capturar suscriptores (Nombre y Correo electrónico), enviar automáticamente cada nueva entrada mediante cola WP-Cron e importar/exportar listas en CSV, JSON y TXT.

- **Nombre:** Boletin WP
- **Shortcode:** `[boletin_wp]` *(compatible también con `[boletin_express]`)*
- **Bloque de Gutenberg:** **Boletin WP**
- **Autor:** Abel Daza
- **Soporte WhatsApp:** +51 994447715
- **Actualizaciones:** `https://github.com/AbelDM/wp-plugins-updates` (`/boletin-express/info.json` y `.zip`) con botón **Buscar actualizaciones** en la lista de Plugins y en el panel interno.

## Funcionalidades completas (Fases 1 a 4)

- **Fase 1 (Base de datos, PSR-4 y Frontend):** Autoloader PSR-4 nativo sin Composer, tablas `bexp_subscribers` y `bexp_queue` con `dbDelta()`, shortcode `[boletin_wp]`, bloque dinámico de Gutenberg, envío AJAX sin recarga, honeypot, límite por IP con transients y doble opt-in opcional.
- **Fase 2 (Automatización y WP-Cron):** Hook `transition_post_status` con protección anti-reenvío (`_bexp_sent_to_newsletter`), filtro de categorías incluidas/excluidas, procesamiento por lotes configurables en WP-Cron con bloqueo anti-concurrencia y metabox lateral en el editor con botón AJAX de correo de prueba.
- **Fase 3 (Correos responsive y desuscripción en 1 clic):** Plantilla HTML responsive compatible con Gmail, Outlook (VML) y móviles, logo/color personalizable, imagen destacada, extracto configurable, cabecera `List-Unsubscribe` y cancelación en 1 clic sin inicio de sesión (`?bexp_action=unsubscribe&token=XXX`).
- **Fase 4 (Panel de Administración):** Pestañas **Suscriptores**, **Importar / Exportar** (CSV con vista previa y mapeo, texto Copy/Paste, plantilla CSV de ejemplo y exportación CSV UTF-8 BOM / JSON / TXT), **Cola de envíos**, **Configuración** y **Actualizaciones**.
