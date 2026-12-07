/**
 * Synenia in the block editor (#170): when the AI changes the page open here, a notice says so,
 * with a button to reload (#177: after the reload WordPress offers the autosave of the AI). It rides on the heartbeat WordPress already sends for
 * the edit lock: no request and no timer of its own.
 */
( function ( $, wp, cfg ) {
	'use strict';
	if ( ! $ || ! wp || ! wp.data || ! cfg ) {
		return;
	}
	var since = parseInt( cfg.since, 10 ) || 0;

	function dirty() {
		var editor = wp.data.select( 'core/editor' );
		return !! ( editor && editor.isEditedPostDirty && editor.isEditedPostDirty() );
	}

	function show( id, text, actions ) {
		wp.data.dispatch( 'core/notices' ).createWarningNotice( text, { id: id, isDismissible: true, actions: actions } );
	}

	$( document ).on( 'heartbeat-send', function ( event, data ) {
		data.synenia_ai_watch = { post: cfg.post, since: since };
	} );

	$( document ).on( 'heartbeat-tick', function ( event, data ) {
		var news = data && data.synenia_ai_watch;
		var last = since;
		if ( ! news ) {
			return;
		}
		if ( news.changed ) {
			var text = cfg.text.changed.replace( '%s', news.changed.at ) + ( dirty() ? ' ' + cfg.text.unsaved : '' );
			// The editor itself warns before leaving a page with unsaved changes.
			show( 'synenia-ai-changed', text, [ { label: cfg.text.reload, onClick: function () { window.location.reload(); } } ] );
			last = Math.max( last, parseInt( news.changed.time, 10 ) || 0 );
		}
		since = last;
	} );
}( window.jQuery, window.wp, window.synenia_editor_watch ) );
