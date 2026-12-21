/**
 * Accessible to Agents: WebMCP tools for AI agents in the visitor's browser.
 *
 * Registers the site's read-only tools (search, read this page, FAQs…) with
 * document.modelContext, when the browser supports WebMCP. Each tool runs on
 * the server through admin-ajax.php. Does nothing in other browsers.
 *
 * Add-ons can add their own tools, and run the site's tools from them:
 *   window.accessibleToAgentsWebMcp.registerTool( { name, description, inputSchema, execute } );
 *   window.accessibleToAgentsWebMcp.runTool( 'get-product', { sku: 'MUG' } ) → Promise of the result.
 *
 * Config (printed by Mcp\WebMcp): window.accessibleToAgentsWebMcp = { endpoint, action, tools }.
 *
 * To check it in the browser console: Object.keys( accessibleToAgentsWebMcp.registered )
 * lists the tools the browser accepted, accessibleToAgentsWebMcp.failed any it refused.
 */
( function () {
	'use strict';

	var config = window.accessibleToAgentsWebMcp;
	// document.modelContext in the current draft; navigator.modelContext in earlier browser builds.
	var modelContext = document.modelContext || navigator.modelContext;
	if ( ! config ) {
		return;
	}

	// For checking in the browser console: which tools the browser accepted, and why any failed.
	config.registered = {};
	config.failed = {};

	/** Register one tool, if the browser supports WebMCP. Returns whether it did. */
	config.registerTool = function ( tool ) {
		if ( ! modelContext || typeof modelContext.registerTool !== 'function' ) {
			return false;
		}
		try {
			modelContext.registerTool( tool );
			config.registered[ tool.name ] = tool;
			return true;
		} catch ( error ) {
			config.failed[ tool.name ] = String( ( error && error.message ) || error );
			// E.g. a tool with this name is already registered by the page.
			if ( window.console ) {
				window.console.warn( 'Accessible to Agents: could not register WebMCP tool "' + tool.name + '":', error );
			}
			return false;
		}
	};

	/** A plain-text tool result, in the MCP shape. */
	config.textResult = function ( text, isError ) {
		return { content: [ { type: 'text', text: String( text ) } ], isError: !! isError };
	};

	/** Run one of the site's tools on the server. */
	function runOnServer( name, input, signal ) {
		var body = new FormData();
		body.append( 'action', config.action );
		body.append( 'tool', name );
		body.append( 'input', JSON.stringify( input || {} ) );
		return fetch( config.endpoint, { method: 'POST', body: body, credentials: 'same-origin', signal: signal } )
			.then( function ( response ) {
				return response.json();
			} )
			.catch( function ( error ) {
				return config.textResult( 'The site could not run this tool: ' + error.message, true );
			} );
	}

	config.runTool = function ( name, input ) {
		return runOnServer( name, input );
	};

	( config.tools || [] ).forEach( function ( tool ) {
		config.registerTool( {
			name: tool.name,
			title: tool.title,
			description: tool.description,
			inputSchema: tool.inputSchema,
			annotations: { readOnlyHint: true },
			execute: function ( input, options ) {
				input = Object.assign( {}, input || {} );
				if ( tool.currentPage && ! input.url ) {
					input.url = window.location.href; // "This page".
				}
				return runOnServer( tool.name, input, options && options.signal );
			},
		} );
	} );
} )();
