/**
 * Gallery viewer: opens gallery images in a native <dialog>, with previous and next
 * buttons and the arrow keys. Plain JavaScript, no dependencies.
 *
 * Gallery links carry the large image in data-iw26-* attributes (see
 * iw26_gallery_link_data()). Without this script, or without <dialog> support, the
 * links open the image or attachment page as before.
 */
( function () {
	'use strict';

	var galleries = document.querySelectorAll( '.gallery' );
	if ( ! galleries.length || 'function' !== typeof window.HTMLDialogElement ) {
		return;
	}

	var strings = window.iw26Gallery || {};
	var items = [];
	var current = 0;
	var opener = null;

	function button( className, label, symbol ) {
		var el = document.createElement( 'button' );
		el.type = 'button';
		el.className = className;
		el.setAttribute( 'aria-label', label );
		el.textContent = symbol;
		return el;
	}

	// The viewer, built once.
	var dialog = document.createElement( 'dialog' );
	dialog.className = 'gallery-viewer';
	dialog.setAttribute( 'aria-label', strings.label || 'Image viewer' );

	var figure = document.createElement( 'figure' );
	var image = document.createElement( 'img' );
	image.decoding = 'async';
	// Beside the image on wide screens, below it on small ones: caption, then details.
	var caption = document.createElement( 'figcaption' );
	var captionText = document.createElement( 'p' );
	captionText.className = 'gallery-viewer-caption';
	var details = document.createElement( 'ul' );
	details.className = 'gallery-viewer-details';
	caption.appendChild( captionText );
	caption.appendChild( details );
	figure.appendChild( image );
	figure.appendChild( caption );

	function detail( className, child ) {
		var item = document.createElement( 'li' );
		item.className = className;
		item.appendChild( child );
		details.appendChild( item );
	}

	function format( template, value ) {
		return ( template || '%s' ).replace( '%s', value );
	}

	// Lists what is known about the photo, from the link's data-iw26-* attributes.
	function showDetails( data ) {
		details.textContent = '';
		if ( data.iw26Taken && data.iw26TakenText ) {
			var time = document.createElement( 'time' );
			time.dateTime = data.iw26Taken;
			time.textContent = data.iw26TakenText;
			var taken = document.createElement( 'span' );
			var parts = ( strings.taken || 'Taken %s' ).split( '%s' );
			taken.appendChild( document.createTextNode( parts[ 0 ] ) );
			taken.appendChild( time );
			taken.appendChild( document.createTextNode( parts[ 1 ] || '' ) );
			detail( 'gallery-viewer-taken', taken );
		}
		if ( data.iw26Location ) {
			detail( 'gallery-viewer-location', document.createTextNode( data.iw26Location ) );
		}
		if ( data.iw26Credit ) {
			detail( 'gallery-viewer-credit', document.createTextNode( format( strings.credit || 'Credit: %s', data.iw26Credit ) ) );
		}
		if ( data.iw26Copyright ) {
			detail( 'gallery-viewer-copyright', document.createTextNode( data.iw26Copyright ) );
		}
		if ( data.iw26Post ) {
			var link = document.createElement( 'a' );
			link.href = data.iw26Post;
			link.textContent = data.iw26PostTitle || strings.post || 'From the post';
			detail( 'gallery-viewer-post', link );
		}
		details.hidden = ! details.children.length;
	}

	var position = document.createElement( 'p' );
	position.className = 'gallery-viewer-position';
	position.setAttribute( 'aria-live', 'polite' );

	var previous = button( 'gallery-viewer-previous', strings.previous || 'Previous image', '‹' );
	var next = button( 'gallery-viewer-next', strings.next || 'Next image', '›' );
	var close = button( 'gallery-viewer-close', strings.close || 'Close', '×' );
	close.autofocus = true; // Focus starts on Close when the viewer opens.

	dialog.appendChild( figure );
	dialog.appendChild( position );
	dialog.appendChild( previous );
	dialog.appendChild( next );
	dialog.appendChild( close );
	document.body.appendChild( dialog );

	function show( index ) {
		current = ( index + items.length ) % items.length;
		var link = items[ current ];
		var thumbnail = link.querySelector( 'img' );
		var text = link.closest( '.gallery-item' ).querySelector( '.gallery-caption' );

		image.removeAttribute( 'srcset' );
		image.src = link.dataset.iw26Full;
		if ( link.dataset.iw26Srcset ) {
			image.srcset = link.dataset.iw26Srcset;
			image.sizes = '100vw';
		}
		image.width = parseInt( link.dataset.iw26Width, 10 ) || 0;
		image.height = parseInt( link.dataset.iw26Height, 10 ) || 0;
		image.alt = thumbnail ? thumbnail.alt : '';
		captionText.textContent = text ? text.textContent.trim() : '';
		captionText.hidden = ! captionText.textContent;
		showDetails( link.dataset );
		caption.hidden = captionText.hidden && details.hidden;
		position.textContent = ( strings.position || '%1$s of %2$s' )
			.replace( '%1$s', current + 1 )
			.replace( '%2$s', items.length );
	}

	function open( gallery, link ) {
		items = Array.prototype.slice.call( gallery.querySelectorAll( 'a[data-iw26-full]' ) );
		opener = link;
		var single = items.length < 2;
		previous.hidden = single;
		next.hidden = single;
		show( items.indexOf( link ) );
		dialog.showModal();
	}

	Array.prototype.forEach.call( galleries, function ( gallery ) {
		gallery.addEventListener( 'click', function ( event ) {
			var link = event.target.closest( 'a[data-iw26-full]' );
			if ( ! link || event.ctrlKey || event.metaKey || event.shiftKey || 0 !== event.button ) {
				return; // Let modified clicks open the link as usual.
			}
			event.preventDefault();
			open( gallery, link );
		} );
	} );

	previous.addEventListener( 'click', function () {
		show( current - 1 );
	} );
	next.addEventListener( 'click', function () {
		show( current + 1 );
	} );
	close.addEventListener( 'click', function () {
		dialog.close();
	} );

	// A click on the backdrop lands on the dialog element itself.
	dialog.addEventListener( 'click', function ( event ) {
		if ( event.target === dialog ) {
			dialog.close();
		}
	} );

	dialog.addEventListener( 'keydown', function ( event ) {
		if ( items.length < 2 ) {
			return;
		}
		if ( 'ArrowLeft' === event.key ) {
			event.preventDefault();
			show( current - 1 );
		} else if ( 'ArrowRight' === event.key ) {
			event.preventDefault();
			show( current + 1 );
		}
	} );

	// Escape closes the dialog natively; return focus to the image that opened it.
	dialog.addEventListener( 'close', function () {
		image.removeAttribute( 'src' );
		image.removeAttribute( 'srcset' );
		if ( opener ) {
			opener.focus();
		}
	} );
}() );
