/* Blocks of the project page fold by a click on the title. The browser remembers which ones are closed. */
( () => {
	const KEY    = 'site-project-closed';
	const titles = document.querySelectorAll( '.site-dash__card > h2, .site-dash > h2' );
	const id     = ( title ) => title.id || title.parentElement.id;
	const read   = () => JSON.parse( localStorage.getItem( KEY ) || '[]' );

	const show = ( title, open ) => {
		title.classList.toggle( 'is-closed', ! open );
		title.firstElementChild.setAttribute( 'aria-expanded', open );
	};
	const openLinked = () => titles.forEach( ( title ) => '#' + id( title ) === location.hash && show( title, true ) );

	titles.forEach( ( title ) => {
		const button = document.createElement( 'button' );
		button.type  = 'button';
		button.className = 'site-dash__toggle';
		button.append( ...title.childNodes );
		title.append( button );
		show( title, ! read().includes( id( title ) ) );
		button.addEventListener( 'click', () => {
			const open = title.classList.contains( 'is-closed' );
			show( title, open );
			localStorage.setItem( KEY, JSON.stringify( open ? read().filter( ( one ) => one !== id( title ) ) : [ ...read(), id( title ) ] ) );
		} );
	} );
	openLinked();
	addEventListener( 'hashchange', openLinked );
} )();
