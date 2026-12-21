/**
 * Accessible to Agents settings page behaviour. Plain JS, no build step.
 */
( function () {
	'use strict';

	// Show a warning when a risky toggle (e.g. "Exclude comments") is switched off.
	document.querySelectorAll( '[data-warning-off]' ).forEach( function ( checkbox ) {
		var warning = document.getElementById( checkbox.getAttribute( 'data-warning-off' ) );
		checkbox.addEventListener( 'change', function () {
			if ( warning ) {
				warning.hidden = checkbox.checked;
			}
		} );
	} );

	// Rows marked data-show-if='{"search_engine":["semantic"]}' only show when
	// every listed setting has one of the listed values.
	var conditionalRows = document.querySelectorAll( 'tr[data-show-if]' );
	function updateConditionalRows() {
		conditionalRows.forEach( function ( row ) {
			var conditions = JSON.parse( row.getAttribute( 'data-show-if' ) );
			row.hidden = Object.keys( conditions ).some( function ( key ) {
				var input = document.getElementById( 'accessible-to-agents-' + key );
				return input && conditions[ key ].indexOf( input.value ) === -1;
			} );
		} );
	}
	if ( conditionalRows.length ) {
		document.addEventListener( 'change', updateConditionalRows );
		updateConditionalRows();
	}

	// Changing any per-bot rule switches the crawler policy to "custom".
	var presetSelect = document.getElementById( 'accessible-to-agents-crawler_preset' );
	document.querySelectorAll( '[data-bot-rule]' ).forEach( function ( select ) {
		select.addEventListener( 'change', function () {
			if ( presetSelect ) {
				presetSelect.value = 'custom';
			}
		} );
	} );
} )();
