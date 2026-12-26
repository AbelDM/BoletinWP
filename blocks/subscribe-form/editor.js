(function (wp) {
    'use strict';

    var registerBlockType = wp.blocks.registerBlockType;
    var createElement = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var useBlockProps = wp.blockEditor.useBlockProps;
    var PanelBody = wp.components.PanelBody;
    var TextControl = wp.components.TextControl;
    var SelectControl = wp.components.SelectControl;
    var ColorPicker = wp.components.ColorPicker;
    var Button = wp.components.Button;
    var ServerSideRender = wp.serverSideRender;
    var __ = wp.i18n.__;

    registerBlockType('boletin-express/subscribe-form', {
        edit: function (props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var blockProps = useBlockProps({
                className: 'bexp-block-editor-wrap'
            });

            return createElement(
                Fragment,
                null,
                createElement(
                    InspectorControls,
                    null,
                    createElement(
                        PanelBody,
                        {
                            title: __('Ajustes del formulario', 'boletin-express'),
                            initialOpen: true
                        },
                        createElement(TextControl, {
                            label: __('Título (opcional)', 'boletin-express'),
                            help: __('Déjalo vacío para usar el valor global de Boletín Express.', 'boletin-express'),
                            value: attributes.title,
                            onChange: function (value) {
                                setAttributes({ title: value });
                            }
                        }),
                        createElement(TextControl, {
                            label: __('Descripción (opcional)', 'boletin-express'),
                            value: attributes.description,
                            onChange: function (value) {
                                setAttributes({ description: value });
                            }
                        }),
                        createElement(TextControl, {
                            label: __('Texto del botón (opcional)', 'boletin-express'),
                            value: attributes.buttonText,
                            onChange: function (value) {
                                setAttributes({ buttonText: value });
                            }
                        }),
                        createElement(SelectControl, {
                            label: __('Diseño', 'boletin-express'),
                            value: attributes.layout,
                            options: [
                                { label: __('Vertical (apilado)', 'boletin-express'), value: 'stacked' },
                                { label: __('Horizontal (en línea en escritorio)', 'boletin-express'), value: 'inline' }
                            ],
                            onChange: function (value) {
                                setAttributes({ layout: value });
                            }
                        })
                    ),
                    createElement(
                        PanelBody,
                        {
                            title: __('Color de acento', 'boletin-express'),
                            initialOpen: false
                        },
                        createElement(ColorPicker, {
                            color: attributes.accentColor || '#2563eb',
                            onChangeComplete: function (color) {
                                if (color && color.hex) {
                                    setAttributes({ accentColor: color.hex });
                                }
                            },
                            disableAlpha: true
                        }),
                        attributes.accentColor
                            ? createElement(
                                  Button,
                                  {
                                      variant: 'link',
                                      isDestructive: true,
                                      onClick: function () {
                                          setAttributes({ accentColor: '' });
                                      }
                                  },
                                  __('Usar color global', 'boletin-express')
                              )
                            : null
                    )
                ),
                createElement(
                    'div',
                    blockProps,
                    createElement(ServerSideRender, {
                        block: 'boletin-express/subscribe-form',
                        attributes: attributes
                    })
                )
            );
        },
        save: function () {
            return null;
        }
    });
})(window.wp);
