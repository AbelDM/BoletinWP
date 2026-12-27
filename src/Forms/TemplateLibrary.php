<?php
/**
 * Biblioteca de plantillas prediseñadas estilo WPForms.
 *
 * @package BoletinExpress\Forms
 */

declare(strict_types=1);

namespace BoletinExpress\Forms;

defined('ABSPATH') || exit;

final class TemplateLibrary
{
    /**
     * Retorna el catálogo completo de plantillas listas para usar.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'blank' => [
                'name'        => __('Formulario en blanco', 'boletin-express'),
                'description' => __('Empieza desde cero y arrastra exactamente los campos que necesitas.', 'boletin-express'),
                'category'    => __('General', 'boletin-express'),
                'fields'      => [],
                'settings'    => [],
            ],
            'contact' => [
                'name'        => __('Formulario de Contacto', 'boletin-express'),
                'description' => __('Captura consultas de clientes con nombre, correo, asunto y mensaje.', 'boletin-express'),
                'category'    => __('Negocios', 'boletin-express'),
                'fields'      => [
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Nombre completo', 'placeholder' => 'Tu nombre', 'required' => true, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Correo electrónico', 'placeholder' => 'tu@correo.com', 'required' => true, 'width' => 'half'],
                    ['id' => 'asunto', 'type' => 'text', 'label' => 'Asunto', 'placeholder' => '¿En qué podemos ayudarte?', 'required' => true, 'width' => 'full'],
                    ['id' => 'mensaje', 'type' => 'textarea', 'label' => 'Mensaje', 'placeholder' => 'Cuéntanos los detalles...', 'required' => true, 'width' => 'full'],
                ],
                'settings'    => [
                    'submit_text' => __('Enviar mensaje', 'boletin-express'),
                ],
            ],
            'newsletter' => [
                'name'        => __('Suscripción al Boletín', 'boletin-express'),
                'description' => __('Captura leads conectados automáticamente a tu lista de Boletin WP.', 'boletin-express'),
                'category'    => __('Marketing', 'boletin-express'),
                'fields'      => [
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Nombre', 'placeholder' => 'Tu nombre', 'required' => true, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Correo electrónico', 'placeholder' => 'tu@correo.com', 'required' => true, 'width' => 'half'],
                    ['id' => 'intereses', 'type' => 'checkbox', 'label' => 'Temas de interés', 'options' => ['Novedades', 'Tutoriales', 'Ofertas exclusivas'], 'required' => false, 'width' => 'full'],
                ],
                'settings'    => [
                    'submit_text'     => __('Suscribirme ahora', 'boletin-express'),
                    'newsletter_sync' => ['enabled' => true, 'status' => 'active', 'email_field' => 'correo', 'name_field' => 'nombre'],
                ],
            ],
            'nps_survey' => [
                'name'        => __('Encuesta de Satisfacción (NPS)', 'boletin-express'),
                'description' => __('Mide satisfacción con estrellas, Net Promoter Score (0–10) y escala Likert.', 'boletin-express'),
                'category'    => __('Encuestas', 'boletin-express'),
                'fields'      => [
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Tu nombre', 'required' => false, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Tu correo', 'required' => true, 'width' => 'half'],
                    ['id' => 'estrellas', 'type' => 'rating', 'label' => '¿Cómo calificas nuestra atención?', 'required' => true, 'width' => 'full'],
                    ['id' => 'nps', 'type' => 'nps', 'label' => '¿Qué tan probable es que nos recomiendes? (0–10)', 'required' => true, 'width' => 'full'],
                    ['id' => 'likert', 'type' => 'likert', 'label' => 'Evalúa cada área', 'options' => ['Calidad', 'Rapidez', 'Soporte'], 'required' => false, 'width' => 'full'],
                    ['id' => 'comentarios', 'type' => 'textarea', 'label' => '¿Qué podríamos mejorar?', 'required' => false, 'width' => 'full'],
                ],
                'settings'    => [
                    'submit_text' => __('Enviar encuesta', 'boletin-express'),
                ],
            ],
            'quote' => [
                'name'        => __('Solicitud de Cotización', 'boletin-express'),
                'description' => __('Recibe presupuestos con lógica condicional y firma digital.', 'boletin-express'),
                'category'    => __('Ventas', 'boletin-express'),
                'fields'      => [
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Nombre y empresa', 'required' => true, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Correo corporativo', 'required' => true, 'width' => 'half'],
                    ['id' => 'telefono', 'type' => 'phone', 'label' => 'WhatsApp / Teléfono', 'required' => true, 'width' => 'half'],
                    ['id' => 'servicio', 'type' => 'select', 'label' => 'Servicio requerido', 'options' => ['Diseño Web', 'Tienda Online', 'SEO y Marketing', 'Otro'], 'required' => true, 'width' => 'half'],
                    ['id' => 'otro_detalle', 'type' => 'text', 'label' => 'Especifica el servicio', 'required' => false, 'width' => 'full', 'conditional_logic' => ['enabled' => true, 'action' => 'show', 'field_id' => 'servicio', 'operator' => 'equals', 'value' => 'Otro']],
                    ['id' => 'presupuesto', 'type' => 'radio', 'label' => 'Presupuesto estimado', 'options' => ['Menos de $500', '$500 – $1,500', 'Más de $1,500'], 'required' => true, 'width' => 'full'],
                    ['id' => 'detalles', 'type' => 'textarea', 'label' => 'Detalles del proyecto', 'required' => true, 'width' => 'full'],
                ],
                'settings'    => [
                    'submit_text' => __('Solicitar cotización', 'boletin-express'),
                ],
            ],
            'event_rsvp' => [
                'name'        => __('Registro a Evento (RSVP)', 'boletin-express'),
                'description' => __('Confirma asistencia, fecha preferida y cantidad de acompañantes.', 'boletin-express'),
                'category'    => __('Eventos', 'boletin-express'),
                'fields'      => [
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Nombre del asistente', 'required' => true, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Correo electrónico', 'required' => true, 'width' => 'half'],
                    ['id' => 'asistencia', 'type' => 'radio', 'label' => '¿Confirmas tu asistencia?', 'options' => ['Sí, asistiré', 'Tal vez', 'No podré asistir'], 'required' => true, 'width' => 'full'],
                    ['id' => 'invitados', 'type' => 'number', 'label' => 'Número de acompañantes', 'placeholder' => '0', 'required' => false, 'width' => 'half', 'conditional_logic' => ['enabled' => true, 'action' => 'show', 'field_id' => 'asistencia', 'operator' => 'equals', 'value' => 'Sí, asistiré']],
                    ['id' => 'fecha', 'type' => 'date', 'label' => 'Fecha de llegada', 'required' => false, 'width' => 'half'],
                ],
                'settings'    => [
                    'submit_text' => __('Confirmar registro', 'boletin-express'),
                ],
            ],
            'job_application' => [
                'name'        => __('Postulación Laboral + CV', 'boletin-express'),
                'description' => __('Recibe candidaturas con portafolio URL, subida de CV y firma.', 'boletin-express'),
                'category'    => __('RR.HH.', 'boletin-express'),
                'fields'      => [
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Nombre completo', 'required' => true, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Correo electrónico', 'required' => true, 'width' => 'half'],
                    ['id' => 'telefono', 'type' => 'phone', 'label' => 'Teléfono', 'required' => true, 'width' => 'half'],
                    ['id' => 'portafolio', 'type' => 'url', 'label' => 'LinkedIn / Portafolio', 'required' => false, 'width' => 'half'],
                    ['id' => 'cv', 'type' => 'file', 'label' => 'Adjunta tu CV (PDF/DOCX)', 'required' => true, 'width' => 'full'],
                    ['id' => 'firma', 'type' => 'signature', 'label' => 'Firma de veracidad', 'required' => false, 'width' => 'full'],
                ],
                'settings'    => [
                    'submit_text' => __('Enviar postulación', 'boletin-express'),
                ],
            ],
            'multipage_onboarding' => [
                'name'        => __('Onboarding Multipaso (2 Pasos)', 'boletin-express'),
                'description' => __('Formulario dividido en pasos con barra de progreso automática.', 'boletin-express'),
                'category'    => __('Avanzado', 'boletin-express'),
                'fields'      => [
                    ['id' => 'sec_1', 'type' => 'divider', 'label' => 'Paso 1: Tus datos', 'description' => 'Completa tu información básica.', 'width' => 'full'],
                    ['id' => 'nombre', 'type' => 'name', 'label' => 'Nombre completo', 'required' => true, 'width' => 'half'],
                    ['id' => 'correo', 'type' => 'email', 'label' => 'Correo electrónico', 'required' => true, 'width' => 'half'],
                    ['id' => 'salto_1', 'type' => 'page_break', 'label' => 'Continuar al paso 2', 'width' => 'full'],
                    ['id' => 'sec_2', 'type' => 'divider', 'label' => 'Paso 2: Tu proyecto', 'description' => 'Cuéntanos qué deseas lograr.', 'width' => 'full'],
                    ['id' => 'objetivo', 'type' => 'select', 'label' => 'Objetivo principal', 'options' => ['Captar leads', 'Vender en línea', 'Automatizar boletín'], 'required' => true, 'width' => 'full'],
                    ['id' => 'notas', 'type' => 'textarea', 'label' => 'Comentarios adicionales', 'required' => false, 'width' => 'full'],
                ],
                'settings'    => [
                    'submit_text' => __('Finalizar registro', 'boletin-express'),
                ],
            ],
        ];
    }

    /**
     * Obtiene una plantilla por su clave.
     *
     * @return array<string, mixed>
     */
    public static function get(string $key): array
    {
        $all = self::all();

        return $all[$key] ?? $all['blank'];
    }
}
