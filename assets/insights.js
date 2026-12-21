/**
 * Tooltips for the Insights charts (src/Insights/Charts.php). Plain JS, no build step.
 *
 * Any element with data-tip-title and data-tip-rows (JSON list of
 * [ label, value, colourKey ]) shows a tooltip on hover and on keyboard focus.
 * Tooltips only repeat values that are also in each chart's table view.
 */
( function () {
	'use strict';

	var tip = document.createElement( 'div' );
	tip.className = 'ata-charts ata-tooltip'; // ata-charts carries the colour variables.
	tip.hidden = true;
	tip.setAttribute( 'aria-hidden', 'true' ); // Screen readers get the mark's aria-label instead.
	document.body.appendChild( tip );

	// Fill the tooltip. Labels come from site data, so only textContent is used.
	function fill( target ) {
		tip.textContent = '';

		var title = document.createElement( 'div' );
		title.className = 'ata-tooltip-title';
		title.textContent = target.getAttribute( 'data-tip-title' );
		tip.appendChild( title );

		JSON.parse( target.getAttribute( 'data-tip-rows' ) || '[]' ).forEach( function ( row ) {
			var line = document.createElement( 'div' );
			line.className = 'ata-tooltip-row';

			if ( row[ 2 ] ) {
				var key = document.createElement( 'span' );
				key.className = 'ata-key ata-key-line ata-c-' + row[ 2 ];
				line.appendChild( key );
			}
			// The value leads; the name follows in a quieter colour.
			if ( row[ 1 ] !== '' ) {
				var value = document.createElement( 'strong' );
				value.textContent = row[ 1 ];
				line.appendChild( value );
			}
			var name = document.createElement( 'span' );
			name.className = 'ata-tooltip-name';
			name.textContent = row[ 0 ];
			line.appendChild( name );

			tip.appendChild( line );
		} );
	}

	// Place the tooltip near a point, kept inside the window.
	function place( x, y ) {
		tip.hidden = false;
		var gap = 14;
		var left = x + gap;
		var top = y + gap;
		if ( left + tip.offsetWidth > window.innerWidth - 8 ) {
			left = x - gap - tip.offsetWidth;
		}
		if ( top + tip.offsetHeight > window.innerHeight - 8 ) {
			top = y - gap - tip.offsetHeight;
		}
		tip.style.left = Math.max( 8, left ) + 'px';
		tip.style.top = Math.max( 8, top ) + 'px';
	}

	function hide() {
		tip.hidden = true;
	}

	var current = null;

	document.addEventListener( 'pointermove', function ( event ) {
		var target = event.target.closest ? event.target.closest( '[data-tip-rows]' ) : null;
		if ( ! target ) {
			current = null;
			hide();
			return;
		}
		if ( target !== current ) {
			current = target;
			fill( target );
		}
		place( event.clientX, event.clientY );
	} );

	document.addEventListener( 'focusin', function ( event ) {
		var target = event.target.closest ? event.target.closest( '[data-tip-rows]' ) : null;
		if ( ! target ) {
			return;
		}
		current = target;
		fill( target );
		var box = target.getBoundingClientRect();
		place( box.left + box.width / 2, box.top );
	} );

	document.addEventListener( 'focusout', hide );
	document.addEventListener( 'scroll', hide, true );
	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key ) {
			hide();
		}
	} );
} )();
