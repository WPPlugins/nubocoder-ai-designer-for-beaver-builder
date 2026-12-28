/**
 * BB AI Designer, the plugin's Tools screen (NBAI_Admin).
 *
 * - Right after ENABLE, WordPress sends the new Application Password back in
 *   the address: once the page has shown it, take it out of the address bar
 *   and the history entry.
 * - A click on the prompt selects it all.
 * - Buttons with data-nbai-confirm ask before they submit.
 */
( function () {
	if ( window.history && window.history.replaceState && window.location.search.indexOf( 'nbai_connect' ) !== -1 ) {
		window.history.replaceState( null, '', window.location.pathname + '?page=nbai-designer' );
	}
	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		if ( ! target || ! target.closest ) {
			return;
		}
		if ( target.classList.contains( 'nbai-prompt' ) ) {
			target.select();
			return;
		}
		var button = target.closest( '[data-nbai-confirm]' );
		if ( button && ! window.confirm( button.getAttribute( 'data-nbai-confirm' ) ) ) {
			event.preventDefault();
		}
	} );
}() );
