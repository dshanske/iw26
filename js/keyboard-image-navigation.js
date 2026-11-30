/**
 * Attachment pages: the ← and → keys go to the previous and next image, except while
 * typing in a field. Plain JavaScript, no dependencies.
 */
( function () {
	'use strict';

	document.addEventListener( 'keydown', function ( event ) {
		var selector;
		if ( 'ArrowLeft' === event.key ) {
			selector = '.nav-previous a';
		} else if ( 'ArrowRight' === event.key ) {
			selector = '.nav-next a';
		} else {
			return;
		}
		if ( event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || event.defaultPrevented ) {
			return;
		}
		var active = document.activeElement;
		if ( active && ( active.isContentEditable || active.matches( 'input, textarea, select' ) ) ) {
			return;
		}
		var link = document.querySelector( selector );
		if ( link && link.href ) {
			window.location.href = link.href;
		}
	} );
}() );
