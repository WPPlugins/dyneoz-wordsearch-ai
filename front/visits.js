/**
 * Wordsearch AI: tells this site when a visitor arrives from an AI assistant.
 * No cookie, no identifier: only the assistant's address and the page.
 */
( () => {
	const settings = window.dyneozGeoVisits;
	if ( ! settings || ! window.navigator.sendBeacon ) {
		return;
	}
	// A reloaded page is not a new visit.
	const [ entry ] = window.performance.getEntriesByType( 'navigation' );
	if ( entry && entry.type !== 'navigate' ) {
		return;
	}
	const assistants =
		/(chatgpt\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|copilot\.microsoft\.com|mistral\.ai|meta\.ai)$/i;
	let from = '';
	try {
		from =
			new URLSearchParams( window.location.search ).get( 'utm_source' ) ||
			'';
		if ( ! from && document.referrer ) {
			const previous = new URL( document.referrer );
			if ( previous.hostname !== window.location.hostname ) {
				from = previous.origin;
			}
		}
	} catch {
		return;
	}
	const host = from.replace( /^https?:\/\//, '' ).replace( /\/.*$/, '' );
	if ( ! assistants.test( host ) ) {
		return;
	}
	const data = new window.FormData();
	data.append( 'from', from );
	data.append( 'path', window.location.pathname );
	window.navigator.sendBeacon( settings.url, data );
} )();
