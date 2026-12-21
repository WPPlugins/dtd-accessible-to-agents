/**
 * Accessible to Agents block editor panel.
 *
 * Adds an "AI agents" panel to the post sidebar with:
 *  - Agent summary and key facts fields (post meta)
 *  - Manual "FAQs for agents" field (post meta)
 *  - "Hide from AI agents" toggle
 *  - "See what agents see" preview (Markdown, token estimate, detected FAQs,
 *    agent accessibility problems)
 *
 * Plain JavaScript using wp.element.createElement, so no build step is needed.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useSelect = wp.data.useSelect;
	var useDispatch = wp.data.useDispatch;
	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;
	var components = wp.components;

	// wp.editor is the current home of the panel; wp.editPost is the older one.
	var PluginDocumentSettingPanel =
		( wp.editor && wp.editor.PluginDocumentSettingPanel ) ||
		( wp.editPost && wp.editPost.PluginDocumentSettingPanel );

	var config = window.accessibleToAgentsEditor || {};

	/** Readable names for where a FAQ was found (the "source" from the REST route). */
	var SOURCE_LABELS = {
		'json-ld': __( 'FAQ structured data (JSON-LD)', 'dtd-accessible-to-agents' ),
		microdata: __( 'FAQ microdata', 'dtd-accessible-to-agents' ),
		details: __( 'Details / summary block', 'dtd-accessible-to-agents' ),
		aria: __( 'Accessible accordion', 'dtd-accessible-to-agents' ),
		custom: __( 'Custom selectors', 'dtd-accessible-to-agents' ),
		heading: __( 'Heading ending in "?"', 'dtd-accessible-to-agents' ),
		manual: __( 'FAQs for agents field', 'dtd-accessible-to-agents' ),
	};

	function sourceLabel( source ) {
		if ( SOURCE_LABELS[ source ] ) {
			return SOURCE_LABELS[ source ];
		}
		if ( source.indexOf( 'builder:' ) === 0 ) {
			return __( 'Page builder: ', 'dtd-accessible-to-agents' ) + source.slice( 'builder:'.length );
		}
		return source;
	}

	/**
	 * Answer HTML as plain text. DOMParser builds an inert document (no scripts
	 * run, no images load), so this is safe for any HTML.
	 */
	function htmlToText( html ) {
		var doc = new window.DOMParser().parseFromString( html, 'text/html' );
		return ( doc.body.textContent || '' ).replace( /\s+/g, ' ' ).trim();
	}

	/**
	 * "Agent accessibility" list in the preview modal: problems on the
	 * published page that make it harder for agents to understand.
	 */
	function AccessibilityList( props ) {
		var report = props.report;
		var body;
		if ( report.error ) {
			body = el( 'p', null, __( 'Could not check the page: ', 'dtd-accessible-to-agents' ) + report.error );
		} else if ( ! report.checked ) {
			body = el( 'p', null, __( 'Checked once the page is published.', 'dtd-accessible-to-agents' ) );
		} else if ( report.findings.length === 0 ) {
			body = el( 'p', null, __( 'No problems found.', 'dtd-accessible-to-agents' ) );
		} else {
			body = el(
				'ul',
				{ style: { listStyle: 'disc', paddingLeft: '20px' } },
				report.findings.map( function ( finding, index ) {
					return el(
						'li',
						{ key: index, style: { marginBottom: '8px' } },
						el( 'strong', null, finding.label + ' (' + finding.count + ')' ),
						el( 'br' ),
						el( 'span', null, finding.fix ),
						finding.examples.length > 0 && el( 'br' ),
						finding.examples.length > 0 &&
							el( 'small', { style: { color: '#646970' } }, finding.examples.join( ' · ' ) )
					);
				} )
			);
		}
		return el(
			'div',
			{ style: { marginBottom: '16px' } },
			el( 'h3', null, __( 'Agent accessibility', 'dtd-accessible-to-agents' ) ),
			body
		);
	}

	/**
	 * "Detected FAQs" list in the preview modal.
	 */
	function FaqList( props ) {
		var faqs = props.faqs;
		return el(
			'div',
			{ style: { marginBottom: '16px' } },
			el( 'h3', null, __( 'Detected FAQs', 'dtd-accessible-to-agents' ) + ' (' + faqs.length + ')' ),
			faqs.length === 0
				? el( 'p', null, __( 'No FAQs found on this page.', 'dtd-accessible-to-agents' ) )
				: el(
						'ol',
						null,
						faqs.map( function ( faq, index ) {
							var answer = htmlToText( faq.answer_html );
							return el(
								'li',
								{ key: index, style: { marginBottom: '8px' } },
								el( 'strong', null, faq.question ),
								el( 'br' ),
								el( 'span', null, answer.length > 160 ? answer.slice( 0, 160 ) + '…' : answer ),
								el( 'br' ),
								el(
									'small',
									{ style: { color: '#646970' } },
									sourceLabel( faq.source ) + ' · ' + __( 'confidence', 'dtd-accessible-to-agents' ) + ' ' + Math.round( faq.confidence * 100 ) + '%'
								)
							);
						} )
				  )
		);
	}

	/**
	 * Modal showing the Markdown agents receive.
	 */
	function PreviewModal( props ) {
		var result = props.result;

		var body;
		if ( props.loading ) {
			body = el( components.Spinner );
		} else if ( props.error ) {
			body = el( components.Notice, { status: 'error', isDismissible: false }, props.error );
		} else if ( result ) {
			body = el(
				Fragment,
				null,
				result.excluded &&
					el(
						components.Notice,
						{ status: 'warning', isDismissible: false },
						__( 'Agents cannot see this post. ', 'dtd-accessible-to-agents' ) + result.excluded_reason
					),
				props.isDirty &&
					el(
						components.Notice,
						{ status: 'info', isDismissible: false },
						__( 'This preview shows the last saved version. Save to see your latest changes.', 'dtd-accessible-to-agents' )
					),
				el(
					'p',
					null,
					__( 'Estimated tokens: ', 'dtd-accessible-to-agents' ),
					el( 'strong', null, String( result.tokens ) ),
					result.markdown_url && ' · ',
					result.markdown_url &&
						el( 'a', { href: result.markdown_url, target: '_blank', rel: 'noopener noreferrer' }, __( 'Open Markdown URL', 'dtd-accessible-to-agents' ) )
				),
				Array.isArray( result.faqs ) && el( FaqList, { faqs: result.faqs } ),
				result.accessibility && el( AccessibilityList, { report: result.accessibility } ),
				el(
					'pre',
					{
						style: {
							whiteSpace: 'pre-wrap',
							background: '#f6f7f7',
							padding: '12px',
							maxHeight: '60vh',
							overflow: 'auto',
							fontSize: '12px',
						},
					},
					result.markdown
				)
			);
		}

		return el(
			components.Modal,
			{ title: __( 'What agents see', 'dtd-accessible-to-agents' ), onRequestClose: props.onClose, size: 'large' },
			body
		);
	}

	/**
	 * The sidebar panel.
	 */
	function AgentsPanel() {
		var post = useSelect( function ( select ) {
			var editor = select( 'core/editor' );
			return {
				id: editor.getCurrentPostId(),
				meta: editor.getEditedPostAttribute( 'meta' ) || {},
				isDirty: editor.isEditedPostDirty(),
			};
		}, [] );
		var editPost = useDispatch( 'core/editor' ).editPost;

		var previewState = useState( { open: false, loading: false, result: null, error: '' } );
		var preview = previewState[ 0 ];
		var setPreview = previewState[ 1 ];

		function setMeta( key, value ) {
			var meta = {};
			meta[ key ] = value;
			editPost( { meta: meta } );
		}

		function openPreview() {
			setPreview( { open: true, loading: true, result: null, error: '' } );
			apiFetch( { path: '/accessible-to-agents/v1/preview/' + post.id } )
				.then( function ( result ) {
					setPreview( { open: true, loading: false, result: result, error: '' } );
				} )
				.catch( function ( error ) {
					setPreview( { open: true, loading: false, result: null, error: error.message || __( 'Preview failed.', 'dtd-accessible-to-agents' ) } );
				} );
		}

		return el(
			PluginDocumentSettingPanel,
			{ name: 'dtd-accessible-to-agents', title: __( 'AI agents', 'dtd-accessible-to-agents' ) },

			config.agentFields &&
				el( components.TextareaControl, {
					label: __( 'Agent summary', 'dtd-accessible-to-agents' ),
					help: __( 'One or two sentences agents see first.', 'dtd-accessible-to-agents' ),
					value: post.meta.accessible_to_agents_summary || '',
					onChange: function ( value ) {
						setMeta( 'accessible_to_agents_summary', value );
					},
				} ),

			config.agentFields &&
				el( components.TextareaControl, {
					label: __( 'Key facts', 'dtd-accessible-to-agents' ),
					help: __( 'One per line, e.g. prices, dates, opening hours.', 'dtd-accessible-to-agents' ),
					value: post.meta.accessible_to_agents_key_facts || '',
					onChange: function ( value ) {
						setMeta( 'accessible_to_agents_key_facts', value );
					},
				} ),

			config.manualFaqs &&
				el( components.TextareaControl, {
					label: __( 'FAQs for agents', 'dtd-accessible-to-agents' ),
					help: __( 'Question on the first line, answer below it. Leave a blank line between FAQs.', 'dtd-accessible-to-agents' ),
					rows: 6,
					value: post.meta.accessible_to_agents_faqs || '',
					onChange: function ( value ) {
						setMeta( 'accessible_to_agents_faqs', value );
					},
				} ),

			el( components.ToggleControl, {
				label: __( 'Hide from AI agents', 'dtd-accessible-to-agents' ),
				checked: !! post.meta.accessible_to_agents_exclude,
				onChange: function ( value ) {
					setMeta( 'accessible_to_agents_exclude', value );
				},
			} ),

			el(
				'p',
				{ style: { marginTop: '16px' } },
				el( components.Button, { variant: 'secondary', onClick: openPreview }, __( 'See what agents see', 'dtd-accessible-to-agents' ) )
			),

			preview.open &&
				el( PreviewModal, {
					loading: preview.loading,
					result: preview.result,
					error: preview.error,
					isDirty: post.isDirty,
					onClose: function () {
						setPreview( { open: false, loading: false, result: null, error: '' } );
					},
				} )
		);
	}

	if ( PluginDocumentSettingPanel ) {
		wp.plugins.registerPlugin( 'accessible-to-agents', { render: AgentsPanel } );
	}
} )( window.wp );
