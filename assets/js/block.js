/**
 * Nas Reveal & Compare block (shiftctrlnas/peel): the editor. Its title,
 * attributes and supports come from block.json.
 *
 * Extension points for the Pro add-on (wp.hooks filters):
 *   shiftctrlnas.peel.layoutOptions   the Layout options (gets the list)
 *   shiftctrlnas.peel.triggerOptions  the Trigger options (gets the list)
 *   shiftctrlnas.peel.compareImages   the second image field of the comparison slider ({a, set, mediaField})
 *   shiftctrlnas.peel.compareOptions  the "Slider Options" panel ({a, set, mediaField})
 */
(function (blocks, blockEditor, components, data, i18n, element, serverSideRender, hooks) {
    var el               = element.createElement;
    var __               = i18n.__;
    var registerBlockType= blocks.registerBlockType;
    var InspectorControls= blockEditor.InspectorControls;
    var useBlockProps    = blockEditor.useBlockProps;
    var MediaUpload      = blockEditor.MediaUpload;
    var MediaUploadCheck = blockEditor.MediaUploadCheck;
    var PanelBody        = components.PanelBody;
    var SelectControl    = components.SelectControl;
    var TextControl      = components.TextControl;
    var TextareaControl  = components.TextareaControl;
    var Button           = components.Button;
    var Placeholder      = components.Placeholder;
    var ExternalLink     = components.ExternalLink;
    var proUrl           = (window.shiftctrlnasPeel && window.shiftctrlnasPeel.proUrl) || '';
    var useSelect        = data.useSelect;
    var applyFilters     = hooks.applyFilters;

    // ── Option lists ────────────────────────────────────────────
    var widthOptions = [
        { label: __('Default (from the reveal or the settings)', 'shiftctrlnas-nas-peel-reveal'), value: '' },
        { label: __('Full width', 'shiftctrlnas-nas-peel-reveal'), value: 'full' },
        { label: '400 px',  value: '400'  },
        { label: '600 px',  value: '600'  },
        { label: '800 px',  value: '800'  },
        { label: '1200 px', value: '1200' },
        { label: __('Custom…', 'shiftctrlnas-nas-peel-reveal'), value: 'custom' },
    ];

    var ratioOptions = [
        { label: __('Default (from the reveal or the settings)', 'shiftctrlnas-nas-peel-reveal'), value: '' },
        { label: __('16:9 wide', 'shiftctrlnas-nas-peel-reveal'),         value: '16/9' },
        { label: __('9:16 tall (story)', 'shiftctrlnas-nas-peel-reveal'), value: '9/16' },
        { label: __('1:1 square', 'shiftctrlnas-nas-peel-reveal'),        value: '1/1'  },
        { label: __('4:3 classic', 'shiftctrlnas-nas-peel-reveal'),       value: '4/3'  },
        { label: '3:4',                                                   value: '3/4'  },
        { label: __('3:2 photo', 'shiftctrlnas-nas-peel-reveal'),         value: '3/2'  },
        { label: '2:3',                                                   value: '2/3'  },
    ];

    var directionOptions = [
        { label: __('Default (from the reveal or the settings)', 'shiftctrlnas-nas-peel-reveal'), value: '' },
        { label: __('← Left',           'shiftctrlnas-nas-peel-reveal'),    value: 'left'   },
        { label: __('→ Right',          'shiftctrlnas-nas-peel-reveal'),    value: 'right'  },
        { label: __('↑ Top',            'shiftctrlnas-nas-peel-reveal'),    value: 'top'    },
        { label: __('↓ Bottom',         'shiftctrlnas-nas-peel-reveal'),    value: 'bottom' },
        { label: __('⌞ Corner (diagonal)', 'shiftctrlnas-nas-peel-reveal'), value: 'corner' },
    ];

    // Free options only; the Pro add-on adds its own through the filters (read in edit(), so a later add-on script counts).
    var triggerOptions = [
        { label: __('Default (from the reveal or the settings)', 'shiftctrlnas-nas-peel-reveal'), value: '' },
        { label: __('Hover', 'shiftctrlnas-nas-peel-reveal'), value: 'hover' },
    ];

    var layoutOptions = [
        { label: __('From the saved reveal', 'shiftctrlnas-nas-peel-reveal'), value: ''     },
        { label: __('Peel Reveal',           'shiftctrlnas-nas-peel-reveal'), value: 'peel' },
    ];

    var speedOptions = [
        { label: __('Default (from the reveal or the settings)', 'shiftctrlnas-nas-peel-reveal'), value: '' },
        { label: __('Slow (1 s)',              'shiftctrlnas-nas-peel-reveal'), value: 'slow'    },
        { label: __('Normal (0.65 s)',         'shiftctrlnas-nas-peel-reveal'), value: 'normal'  },
        { label: __('Fast (0.35 s)',           'shiftctrlnas-nas-peel-reveal'), value: 'fast'    },
        { label: __('Instant (0.15 s)',        'shiftctrlnas-nas-peel-reveal'), value: 'instant' },
    ];

    // ── Block ────────────────────────────────────────────────────
    registerBlockType('shiftctrlnas/peel', {
        attributes: {
            peelId:           { type: 'number', default: 0   },
            layout:           { type: 'string', default: ''       },
            customImage:      { type: 'string', default: ''  },
            customImageAfter: { type: 'string', default: ''  },
            customTitle:      { type: 'string', default: ''  },
            customBody:       { type: 'string', default: ''  },
            width:            { type: 'string', default: ''  },
            customW:          { type: 'string', default: ''  },
            customH:          { type: 'string', default: ''  },
            ratio:            { type: 'string', default: ''  },
            direction:        { type: 'string', default: ''  },
            trigger:          { type: 'string', default: ''  },
            speed:            { type: 'string', default: ''  },
            handleColor:      { type: 'string', default: ''  },
        },

        edit: function (props) {
            var a  = props.attributes;
            var set = props.setAttributes;
            // apiVersion 3: the block's own wrapper, so the editor can select, move and outline it.
            var blockProps = useBlockProps({ className: 'nas-peel-block-editor' });

            // Load saved reveals for the dropdown
            var reveals = useSelect(function (select) {
                return select('core').getEntityRecords('postType', 'shiftctrlnas_peel', { per_page: -1 });
            }, []);

            var revealOptions = [{ label: __('— Select saved item —', 'shiftctrlnas-nas-peel-reveal'), value: 0 }];
            if (reveals) reveals.forEach(function (r) {
                revealOptions.push({ label: r.title.rendered, value: r.id });
            });

            var isCompare = a.layout === 'compare';

            // ── Media upload helper ──
            function mediaField(label, attrKey) {
                return el(MediaUploadCheck, {},
                    el(MediaUpload, {
                        onSelect: function (m) { var v = {}; v[attrKey] = m.url; set(v); },
                        allowedTypes: ['image'],
                        value: a[attrKey],
                        render: function (obj) {
                            return el('div', { style: { marginBottom: '12px' } },
                                el(TextControl, {
                                    label: label,
                                    value: a[attrKey],
                                    onChange: function (v) { var x = {}; x[attrKey] = v; set(x); }
                                }),
                                el(Button, { isSecondary: true, onClick: obj.open }, __('Upload / Library', 'shiftctrlnas-nas-peel-reveal'))
                            );
                        }
                    })
                );
            }

            var proCtx = { a: a, set: set, mediaField: mediaField };

            // ── Inspector panels ──
            var inspector = el(InspectorControls, {},

                // Content
                el(PanelBody, { title: __('Content', 'shiftctrlnas-nas-peel-reveal'), initialOpen: true },
                    el(SelectControl, {
                        label: __('Select saved reveal', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.peelId, options: revealOptions,
                        onChange: function (v) { set({ peelId: parseInt(v) }); }
                    }),
                    el(SelectControl, {
                        label: __('Layout', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.layout,
                        options: applyFilters('shiftctrlnas.peel.layoutOptions', layoutOptions.slice()),
                        onChange: function (v) { set({ layout: v }); }
                    }),
                    el('hr'),
                    mediaField(__('Image 1 — Before / Top Layer', 'shiftctrlnas-nas-peel-reveal'), 'customImage'),
                    isCompare && applyFilters('shiftctrlnas.peel.compareImages', null, proCtx),
                    !isCompare && el(TextControl, {
                        label: __('Override Title', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.customTitle,
                        onChange: function (v) { set({ customTitle: v }); }
                    }),
                    !isCompare && el(TextareaControl, {
                        label: __('Override Body', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.customBody,
                        onChange: function (v) { set({ customBody: v }); }
                    })
                ),

                // Size
                el(PanelBody, { title: __('Size', 'shiftctrlnas-nas-peel-reveal'), initialOpen: false },
                    el(SelectControl, {
                        label: __('Width', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.width, options: widthOptions,
                        onChange: function (v) { set({ width: v }); }
                    }),
                    a.width === 'custom' && el('div', { style: { display: 'flex', gap: '8px', alignItems: 'center', marginBottom: '12px' } },
                        el(TextControl, {
                            label: __('W (px)', 'shiftctrlnas-nas-peel-reveal'),
                            type: 'number', value: a.customW,
                            onChange: function (v) { set({ customW: v }); },
                            style: { width: '80px' }
                        }),
                        el('span', { style: { paddingTop: '24px', color: '#aaa' } }, '×'),
                        el(TextControl, {
                            label: __('H (px)', 'shiftctrlnas-nas-peel-reveal'),
                            type: 'number', value: a.customH,
                            onChange: function (v) { set({ customH: v }); },
                            style: { width: '80px' }
                        })
                    ),
                    el(SelectControl, {
                        label: __('Aspect Ratio', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.ratio, options: ratioOptions,
                        onChange: function (v) { set({ ratio: v }); }
                    })
                ),

                // Peel options
                !isCompare && el(PanelBody, { title: __('Peel Options', 'shiftctrlnas-nas-peel-reveal'), initialOpen: false },
                    el(SelectControl, {
                        label: __('Direction', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.direction, options: directionOptions,
                        onChange: function (v) { set({ direction: v }); }
                    }),
                    el(SelectControl, {
                        label: __('Trigger', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.trigger, options: applyFilters('shiftctrlnas.peel.triggerOptions', triggerOptions.slice()),
                        onChange: function (v) { set({ trigger: v }); }
                    }),
                    el(SelectControl, {
                        label: __('Speed', 'shiftctrlnas-nas-peel-reveal'),
                        value: a.speed, options: speedOptions,
                        onChange: function (v) { set({ speed: v }); }
                    })
                ),

                // Compare options (added by the Pro add-on)
                isCompare && applyFilters('shiftctrlnas.peel.compareOptions', null, proCtx),

                // Without the Pro add-on: one link to it, at the bottom.
                proUrl && el(PanelBody, null,
                    el(ExternalLink, { href: proUrl }, __('More with Pro', 'shiftctrlnas-nas-peel-reveal'))
                )
            );

            // ── Canvas ──
            var canvas;
            if (a.peelId > 0 || a.customImage) {
                canvas = el(serverSideRender, { block: 'shiftctrlnas/peel', attributes: a });
            } else {
                canvas = el(Placeholder, { icon: 'art', label: __('Nas Reveal & Compare', 'shiftctrlnas-nas-peel-reveal'),
                    instructions: __('Choose a saved reveal from the sidebar, or upload an image to get started.', 'shiftctrlnas-nas-peel-reveal') },
                    el(SelectControl, {
                        value: a.peelId, options: revealOptions,
                        onChange: function (v) { set({ peelId: parseInt(v) }); }
                    })
                );
            }

            return el('div', blockProps, inspector, canvas);
        },

        save: function () { return null; } // server-side render
    });

})(
    window.wp.blocks,
    window.wp.blockEditor || window.wp.editor,
    window.wp.components,
    window.wp.data,
    window.wp.i18n,
    window.wp.element,
    window.wp.serverSideRender,
    window.wp.hooks
);
