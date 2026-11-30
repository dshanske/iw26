/**
 * Primary menu: the menu toggle on small screens, dropdown buttons for submenus, and
 * submenu access by touch and keyboard. Plain JavaScript, no dependencies.
 *
 * Strings and the dropdown icon come from wp_localize_script() as screenReaderText.
 */
( function () {
	'use strict';

	var strings = window.screenReaderText || {};
	var navigation = document.querySelector( '.main-navigation' );
	if ( ! navigation ) {
		return;
	}
	var parentLinks = '.menu-item-has-children > a, .page_item_has_children > a';

	// A button after each parent item's link that shows and hides its submenu.
	function dropdownToggle( expanded ) {
		var button = document.createElement( 'button' );
		button.className = 'dropdown-toggle' + ( expanded ? ' toggled-on' : '' );
		button.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
		// The icon is the theme's own SVG markup.
		button.innerHTML = strings.icon || '';
		var label = document.createElement( 'span' );
		label.className = 'screen-reader-text';
		label.textContent = expanded ? strings.collapse : strings.expand;
		button.appendChild( label );
		return button;
	}

	navigation.querySelectorAll( parentLinks ).forEach( function ( link ) {
		var item = link.parentElement;
		var current = item.classList.contains( 'current-menu-ancestor' );
		var submenu = item.querySelector( ':scope > .sub-menu, :scope > .children' );
		if ( current && submenu ) {
			submenu.classList.add( 'toggled-on' );
		}
		link.after( dropdownToggle( current ) );
	} );

	navigation.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.dropdown-toggle' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		var expanded = 'true' !== button.getAttribute( 'aria-expanded' );
		button.classList.toggle( 'toggled-on', expanded );
		button.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
		var submenu = button.nextElementSibling;
		if ( submenu && submenu.matches( '.children, .sub-menu' ) ) {
			submenu.classList.toggle( 'toggled-on', expanded );
		}
		var label = button.querySelector( '.screen-reader-text' );
		if ( label ) {
			label.textContent = expanded ? strings.collapse : strings.expand;
		}
	} );

	// The menu toggle on small screens.
	var menuToggle = document.querySelector( '#masthead .menu-toggle' );
	if ( menuToggle ) {
		menuToggle.setAttribute( 'aria-expanded', 'false' );
		menuToggle.addEventListener( 'click', function () {
			var open = navigation.classList.toggle( 'toggled-on' );
			menuToggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
	}

	var menu = navigation.querySelector( ':scope > div > ul' );
	if ( ! menu || ! menu.children.length ) {
		return;
	}

	// Keyboard: keep a parent item open while focus is inside it.
	menu.querySelectorAll( 'a' ).forEach( function ( link ) {
		function toggleFocus() {
			var item = link.parentElement;
			while ( item && item !== menu ) {
				if ( item.matches( '.menu-item, .page_item' ) ) {
					item.classList.toggle( 'focus' );
				}
				item = item.parentElement;
			}
		}
		link.addEventListener( 'focus', toggleFocus );
		link.addEventListener( 'blur', toggleFocus );
	} );

	// Touch screens with the full menu showing: the first tap on a parent opens its
	// submenu, the second follows the link; a tap elsewhere closes it.
	if ( ! ( 'ontouchstart' in window ) ) {
		return;
	}
	function fullMenuShowing() {
		return ! menuToggle || 'none' === window.getComputedStyle( menuToggle ).display;
	}
	document.body.addEventListener( 'touchstart', function ( event ) {
		if ( ! fullMenuShowing() ) {
			return;
		}
		var link = event.target.closest( parentLinks );
		if ( link && menu.contains( link ) ) {
			var item = link.parentElement;
			if ( ! item.classList.contains( 'focus' ) ) {
				event.preventDefault();
				item.classList.add( 'focus' );
				Array.prototype.forEach.call( item.parentElement.children, function ( sibling ) {
					if ( sibling !== item ) {
						sibling.classList.remove( 'focus' );
					}
				} );
			}
			return;
		}
		if ( ! event.target.closest( '.main-navigation li' ) ) {
			navigation.querySelectorAll( 'li.focus' ).forEach( function ( item ) {
				item.classList.remove( 'focus' );
			} );
		}
	}, { passive: false } );
}() );
