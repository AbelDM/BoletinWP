# Boletin WP v2.0.0

Suite todo-en-uno para WordPress (PHP 8.1+): **Constructor Visual de Formularios Drag & Drop estilo WPForms Pro** + **Boletín Automático de Entradas con cola WP-Cron**.

- **Autor:** Abel Daza
- **Soporte WhatsApp:** +51 994447715
- **Shortcodes:**
  - `[boletin_wp]` — Formulario minimalista de suscripción al boletín (Nombre + Correo).
  - `[boletin_wp_form id="X"]` o `[boletin_wp id="X"]` — Cualquier formulario avanzado creado en el Constructor Visual.
- **Actualizaciones automáticas:** `https://github.com/AbelDM/wp-plugins-updates` con botón **Buscar actualizaciones** en Plugins y en el panel interno.

## Funcionalidades Pro incluidas en v2.0.0

1. **Constructor Visual Drag & Drop (3 paneles):** Arrastra y reordena 20 tipos de campos (Texto, Párrafo, Nombre, Correo, Desplegable, Radio, Casillas, Número, Teléfono, URL, Fecha, Subida de archivo segura, Calificación Estrellas, Net Promoter Score 0–10, Escala Likert, Firma Digital en Canvas, Campo Oculto, HTML, Separador y Salto de Página).
2. **Lógica Condicional y Formularios Multipaso:** Mostrar/ocultar campos dinámicamente según respuestas, formularios divididos en pasos con barra de progreso y **Modo Conversacional** (una pregunta a la vez).
3. **Biblioteca de Plantillas Prediseñadas:** 8 plantillas listas en 1 clic (Contacto, Suscripción, Encuesta NPS, Cotización condicional, RSVP, Postulación laboral + CV, Onboarding multipaso y En blanco).
4. **Gestor de Entradas (Entries) y Encuestas:** Vista detallada con firma e imágenes/archivos adjuntos, favoritas, leídas/no leídas, spam, notas internas, exportación CSV (Excel UTF-8 BOM) / JSON y gráficos automáticos de resultados + cálculo de puntaje NPS.
5. **Notificaciones con Smart Tags, Webhooks, Anti-Spam Pro e Integraciones:** Smart Tags (`{field_id="..."}`, `{all_fields}`, `{form_title}`, `{page_url}`), sincronización directa con suscriptores de Boletin WP, Cloudflare Turnstile / Google reCAPTCHA v2, filtro de palabras bloqueadas, Webhooks firmados (HMAC-SHA256), registro de usuarios WordPress, creación de entradas desde frontend y enlaces de pago (Stripe/PayPal).
6. **Boletín Automático completo:** Encolado al publicar entradas (`transition_post_status`), WP-Cron por lotes, plantilla HTML responsive con botón VML para Outlook, desuscripción en 1 clic e importación/exportación CSV, JSON y TXT.
