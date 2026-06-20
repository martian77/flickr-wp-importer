/* global flickrImporterBackfill */
( function () {
	var btn      = document.getElementById( 'flickr-backfill-start' );
	var wrap     = document.getElementById( 'flickr-backfill-progress-wrap' );
	var bar      = document.getElementById( 'flickr-backfill-bar' );
	var label    = document.getElementById( 'flickr-backfill-label' );

	if ( ! btn ) {
		return;
	}

	btn.addEventListener( 'click', function () {
		var limit    = parseInt( document.getElementById( 'backfill_limit' ).value || '0', 10 );
		var dateFrom = document.getElementById( 'backfill_date_from' ).value || '';

		btn.disabled       = true;
		wrap.style.display = '';
		bar.value          = 0;
		label.textContent  = 'Starting…';

		runBatch( 1, 0, limit, dateFrom );
	} );

	function runBatch( page, alreadyImported, limit, dateFrom ) {
		var data = new window.FormData();
		data.append( 'action', 'flickr_importer_backfill_batch' );
		data.append( '_ajax_nonce', flickrImporterBackfill.nonce );
		data.append( 'page', page );
		data.append( 'limit', limit );
		data.append( 'already_imported', alreadyImported );
		data.append( 'date_from', dateFrom );

		window.fetch( flickrImporterBackfill.ajaxUrl, { method: 'POST', body: data } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( response ) {
				if ( ! response.success ) {
					label.textContent = 'Error: ' + response.data.message;
					btn.disabled      = false;
					return;
				}

				var d          = response.data;
				var totalSoFar = alreadyImported + d.imported;

				bar.value         = d.total_pages > 0 ? d.page / d.total_pages : 1;
				label.textContent = totalSoFar + ' photo(s) imported…';

				if ( d.done ) {
					bar.value         = 1;
					label.textContent = 'Done — ' + totalSoFar + ' photo(s) imported.';
					btn.disabled      = false;
					return;
				}

				runBatch( d.page + 1, totalSoFar, limit, dateFrom );
			} )
			.catch( function () {
				label.textContent = 'Request failed. Check your connection and try again.';
				btn.disabled      = false;
			} );
	}
}() );
