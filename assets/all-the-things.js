/**
 * All The Things global behavior (pattern menu combobox)
 */
window.addEventListener( 'DOMContentLoaded', function () {
	const menu = document.querySelector( '.all-the-things-menu' );
	if ( ! menu ) {
		return;
	}

	const input = menu.querySelector( '.all-the-things-menu__input' );
	const list = menu.querySelector( '.all-the-things-menu__list' );
	const config =
		typeof window.aquaAllTheThings === 'object' && window.aquaAllTheThings
			? window.aquaAllTheThings
			: {};
	const restUrl = config.restUrl || '';
	const nonce = config.nonce || '';
	const loadingLabel = config.loading || 'Loading...';
	const noThingsLabel = config.noThings || 'No things.';

	let options = [];
	let activeOption = null;
	let hasLoaded = false;
	let fetchGeneration = 0;

	/**
	 * Whether the listbox is open.
	 *
	 * @return {boolean}
	 */
	function isOpen() {
		return input.getAttribute( 'aria-expanded' ) === 'true';
	}

	/**
	 * Refresh the local options cache from the DOM.
	 */
	function refreshOptions() {
		options = Array.from(
			list.querySelectorAll( '.all-the-things-menu__option' )
		);
	}

	/**
	 * Whether an option can be activated / navigated to.
	 *
	 * @param {HTMLElement} option Option element.
	 * @return {boolean}
	 */
	function isSelectable( option ) {
		return (
			option &&
			option.querySelector( 'a[href]' ) &&
			! option.hasAttribute( 'hidden' ) &&
			option.getAttribute( 'aria-disabled' ) !== 'true'
		);
	}

	/**
	 * Visible selectable options.
	 *
	 * @return {HTMLElement[]}
	 */
	function visibleOptions() {
		return options.filter( isSelectable );
	}

	/**
	 * Pattern URL on the current browsing host with hide-things query arg.
	 * Rebases REST absolute links (canonical site host) onto window.location
	 * so BrowserSync / localhost proxies still work; keeps subdirectory paths.
	 *
	 * @param {string} url Pattern link from REST.
	 * @return {string}
	 */
	function withHideThings( url ) {
		try {
			const parsed = new URL( url, window.location.origin );
			const local = new URL(
				parsed.pathname + parsed.search + parsed.hash,
				window.location.origin
			);
			local.searchParams.set( 'hide-things', '' );
			return local.toString();
		} catch ( e ) {
			return '';
		}
	}

	/**
	 * Strip tags from a rendered title string.
	 *
	 * @param {string} html Possibly HTML title.
	 * @return {string}
	 */
	function plainTitle( html ) {
		return String( html || '' ).replace( /<[^>]+>/g, '' );
	}

	/**
	 * Render a non-interactive status row (Loading... / No things.).
	 *
	 * @param {string} label Status text.
	 * @param {string} id    Element id suffix.
	 */
	function renderStatus( label, id ) {
		list.innerHTML = '';
		const item = document.createElement( 'li' );
		item.setAttribute( 'role', 'option' );
		item.className =
			'all-the-things-menu__option all-the-things-menu__option--status';
		item.id = 'all-the-things-option-' + id;
		item.setAttribute( 'aria-selected', 'false' );
		item.setAttribute( 'aria-disabled', 'true' );
		item.textContent = label;
		list.appendChild( item );
		refreshOptions();
		clearActive();
	}

	/**
	 * Render pattern options from REST records.
	 *
	 * @param {Array} patterns REST collection items.
	 */
	function renderPatterns( patterns ) {
		list.innerHTML = '';
		patterns.forEach( function ( pattern ) {
			const id = pattern.id;
			const title =
				( pattern.title && pattern.title.rendered
					? plainTitle( pattern.title.rendered )
					: '' ) || String( id );
			const link = pattern.link ? withHideThings( pattern.link ) : '';
			if ( ! link ) {
				return;
			}
			const item = document.createElement( 'li' );
			item.setAttribute( 'role', 'option' );
			item.className = 'all-the-things-menu__option';
			item.id = 'all-the-things-option-' + id;
			item.setAttribute( 'aria-selected', 'false' );

			const anchor = document.createElement( 'a' );
			anchor.href = link;
			anchor.textContent = title;
			item.appendChild( anchor );

			list.appendChild( item );
		} );
		refreshOptions();
		if ( ! options.length ) {
			renderStatus( noThingsLabel, 'empty' );
			return;
		}
		filterOptions();
	}

	/**
	 * Fetch patterns from the REST API and update the list.
	 *
	 * @param {boolean} showLoading When true, replace list with Loading... first.
	 * @return {Promise<void>}
	 */
	function fetchPatterns( showLoading ) {
		if ( ! restUrl ) {
			renderStatus( noThingsLabel, 'empty' );
			return Promise.resolve();
		}

		const generation = ++fetchGeneration;
		if ( showLoading ) {
			renderStatus( loadingLabel, 'loading' );
		}

		const endpoint = new URL( restUrl, window.location.origin );
		endpoint.searchParams.set( 'per_page', '999' );
		endpoint.searchParams.set( 'orderby', 'title' );
		endpoint.searchParams.set( 'order', 'asc' );
		endpoint.searchParams.set( '_fields', 'id,title,link' );

		const headers = {
			Accept: 'application/json',
		};
		if ( nonce ) {
			headers['X-WP-Nonce'] = nonce;
		}

		return fetch( endpoint.toString(), {
			credentials: 'same-origin',
			headers: headers,
		} )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'REST request failed' );
				}
				return response.json();
			} )
			.then( function ( data ) {
				if ( generation !== fetchGeneration ) {
					return;
				}
				hasLoaded = true;
				const patterns = Array.isArray( data ) ? data : [];
				if ( ! patterns.length ) {
					renderStatus( noThingsLabel, 'empty' );
					return;
				}
				renderPatterns( patterns );
			} )
			.catch( function () {
				if ( generation !== fetchGeneration ) {
					return;
				}
				hasLoaded = true;
				renderStatus( noThingsLabel, 'empty' );
			} );
	}

	/**
	 * Clear the active descendant highlight.
	 */
	function clearActive() {
		options.forEach( function ( option ) {
			option.setAttribute( 'aria-selected', 'false' );
			option.classList.remove( 'is-active' );
		} );
		input.setAttribute( 'aria-activedescendant', '' );
		activeOption = null;
	}

	/**
	 * Set the active option element.
	 *
	 * @param {HTMLElement|null} option Option to activate.
	 */
	function setActiveOption( option ) {
		clearActive();
		if ( ! isSelectable( option ) ) {
			return;
		}
		activeOption = option;
		option.setAttribute( 'aria-selected', 'true' );
		option.classList.add( 'is-active' );
		input.setAttribute( 'aria-activedescendant', option.id );
		option.scrollIntoView( { block: 'nearest' } );
	}

	/**
	 * Move the active highlight by delta within visible options.
	 *
	 * @param {number} delta Direction (+1 / -1).
	 */
	function moveActive( delta ) {
		const visible = visibleOptions();
		if ( ! visible.length ) {
			clearActive();
			return;
		}

		let index = visible.indexOf( activeOption );
		if ( index < 0 ) {
			index = delta > 0 ? 0 : visible.length - 1;
		} else {
			index = ( index + delta + visible.length ) % visible.length;
		}
		setActiveOption( visible[ index ] );
	}

	/**
	 * Open the listbox and ensure patterns are loading / refreshing.
	 * Fetch only when transitioning from closed → open (not on each keystroke).
	 */
	function openList() {
		const wasClosed = ! isOpen();
		list.hidden = false;
		input.setAttribute( 'aria-expanded', 'true' );
		if ( ! wasClosed ) {
			return;
		}
		if ( ! hasLoaded ) {
			fetchPatterns( true );
		} else {
			// Show cached list, then refresh in the background.
			fetchPatterns( false );
		}
	}

	/**
	 * Close the listbox.
	 */
	function closeList() {
		list.hidden = true;
		input.setAttribute( 'aria-expanded', 'false' );
		clearActive();
	}

	/**
	 * Filter options with case-insensitive substring match.
	 */
	function filterOptions() {
		const query = input.value.trim().toLowerCase();
		options.forEach( function ( option ) {
			if ( option.getAttribute( 'aria-disabled' ) === 'true' ) {
				option.toggleAttribute( 'hidden', false );
				return;
			}
			const label = option.textContent.toLowerCase();
			const match = ! query || label.includes( query );
			option.toggleAttribute( 'hidden', ! match );
		} );

		const visible = visibleOptions();
		if ( ! visible.length ) {
			clearActive();
			return;
		}

		if ( query ) {
			setActiveOption( visible[ 0 ] );
		} else if ( activeOption && isSelectable( activeOption ) ) {
			setActiveOption( activeOption );
		} else {
			clearActive();
		}
	}

	refreshOptions();

	input.addEventListener( 'focus', function () {
		// Archive (and similar) can set data-silent-focus before .focus() to
		// land focus without opening — typing / arrows / click still open.
		if ( input.hasAttribute( 'data-silent-focus' ) ) {
			input.removeAttribute( 'data-silent-focus' );
			return;
		}
		openList();
		filterOptions();
	} );

	input.addEventListener( 'click', function () {
		openList();
		filterOptions();
	} );

	input.addEventListener( 'input', function () {
		openList();
		filterOptions();
	} );

	input.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'ArrowDown' ) {
			e.preventDefault();
			openList();
			moveActive( 1 );
			return;
		}

		if ( e.key === 'ArrowUp' ) {
			e.preventDefault();
			openList();
			moveActive( -1 );
			return;
		}

		if ( e.key === 'Enter' ) {
			const link =
				activeOption && activeOption.querySelector( 'a[href]' );
			if ( ! link ) {
				return;
			}
			e.preventDefault();
			// Modifiers don't apply to programmatic click(); open a tab ourselves.
			if ( e.metaKey || e.ctrlKey ) {
				window.open( link.href, '_blank' );
			} else {
				link.click();
			}
			return;
		}

		if ( e.key === 'Escape' ) {
			e.preventDefault();
			if ( isOpen() ) {
				closeList();
			} else if ( input.value ) {
				input.value = '';
				filterOptions();
			} else {
				input.blur();
			}
		}
	} );

	document.addEventListener( 'mousedown', function ( e ) {
		if ( ! menu.contains( e.target ) ) {
			closeList();
		}
	} );

	// Focus the menu with cmd/ctrl+p; blur when already focused.
	document.addEventListener( 'keydown', function ( e ) {
		if ( e.key !== 'p' || ( ! e.metaKey && ! e.ctrlKey ) ) {
			return;
		}
		e.preventDefault();
		if ( document.activeElement === input ) {
			input.blur();
			closeList();
		} else {
			input.focus();
		}
	} );
} );
