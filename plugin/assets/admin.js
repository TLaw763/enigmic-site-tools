/* Enigmic Site Tools migration wizard: drives the job one tick per request until it needs input. */
( function () {
	'use strict';

	const cfg = window.enigmicMigration;
	const root = document.getElementById( 'enigmic-migrate' );
	if ( ! cfg || ! root ) {
		return;
	}

	const $ = ( sel ) => root.querySelector( sel );
	const el = ( tag, attrs = {}, text = '' ) => {
		const node = document.createElement( tag );
		Object.entries( attrs ).forEach( ( [ k, v ] ) => node.setAttribute( k, v ) );
		if ( text ) {
			node.textContent = text;
		}
		return node;
	};
	const size = ( bytes ) => {
		const units = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
		let i = 0;
		let n = Number( bytes ) || 0;
		while ( n >= 1024 && i < units.length - 1 ) {
			n /= 1024;
			i++;
		}
		return ( i ? n.toFixed( 1 ) : n ) + ' ' + units[ i ];
	};

	let running = false;
	let failures = 0;

	async function call( action, data = {} ) {
		const body = new URLSearchParams( { action: 'enigmic_' + action, _ajax_nonce: cfg.nonce, ...data } );
		const response = await fetch( cfg.ajax, { method: 'POST', body, credentials: 'same-origin' } );
		let json = null;
		try {
			json = await response.json();
		} catch ( e ) {
			throw new Error( 'The server returned an unexpected response (HTTP ' + response.status + ').' );
		}
		if ( ! json.success ) {
			const err = new Error( ( json.data && json.data.message ) || 'Request failed.' );
			err.fatal = true;
			throw err;
		}
		return json.data;
	}

	function showError( message ) {
		const box = $( '.enigmic-error' );
		box.textContent = message || '';
		box.hidden = ! message;
	}

	function render( job ) {
		$( '.enigmic-start' ).hidden = true;
		$( '.enigmic-job' ).hidden = false;

		const current = job.steps.findIndex( ( s ) => s.id === job.step );
		const done = job.status === 'done' || ( job.status === 'rolled_back' && job.undone && ! job.error );
		const steps = $( '.enigmic-steps' );
		steps.replaceChildren(
			...job.steps.map( ( s, i ) => {
				let cls = '';
				if ( done || i < current ) {
					cls = 'is-done';
				} else if ( i === current ) {
					cls = [ 'failed', 'rolled_back' ].includes( job.status ) ? 'is-failed' : 'is-current';
				}
				return el( 'li', { class: cls }, s.label );
			} )
		);

		renderProgress( job );
		renderPanel( job );
		renderActions( job );

		const log = $( '.enigmic-log' );
		log.replaceChildren(
			...job.log.map( ( l ) =>
				el( 'div', { class: 'is-' + l.level }, new Date( l.t * 1000 ).toLocaleTimeString() + '  ' + l.msg )
			)
		);
		log.scrollTop = log.scrollHeight;
	}

	function renderProgress( job ) {
		const p = job.progress || {};
		const box = $( '.enigmic-progress' );
		const parts = [];
		if ( p.bytes_total ) {
			parts.push( [ 'Files', p.bytes_done / p.bytes_total, `${ p.files_done || 0 } of ${ p.files_total } files · ${ size( p.bytes_done ) } of ${ size( p.bytes_total ) }` ] );
		} else if ( p.manifest_files ) {
			parts.push( [ 'Listing files', 0, `${ p.manifest_files } files listed so far` ] );
		}
		if ( p.core_bytes_total ) {
			parts.push( [ 'WordPress core', p.core_bytes_done / p.core_bytes_total, `${ p.core_files_done || 0 } of ${ p.core_files_total } files · ${ size( p.core_bytes_done ) } of ${ size( p.core_bytes_total ) }` ] );
		}
		if ( p.tables_total && ( job.step === 'database' || p.tables_done ) ) {
			parts.push( [ 'Database', ( p.tables_done || 0 ) / p.tables_total, `${ p.tables_done || 0 } of ${ p.tables_total } tables · ${ ( p.rows_done || 0 ).toLocaleString() } rows` ] );
		}
		box.replaceChildren(
			...parts.flatMap( ( [ label, ratio, text ] ) => {
				const bar = el( 'div', { class: 'enigmic-bar' } );
				bar.append( el( 'span', { style: 'width:' + Math.min( 100, Math.round( ratio * 100 ) ) + '%' } ) );
				return [ el( 'strong', {}, label ), bar, el( 'p', {}, text ) ];
			} )
		);
	}

	function list( title, items, cls = '' ) {
		const frag = document.createDocumentFragment();
		if ( ! items.length ) {
			return frag;
		}
		frag.append( el( 'p', cls ? { class: cls } : {}, title ) );
		const ul = el( 'ul' );
		items.forEach( ( i ) => ul.append( el( 'li', {}, i ) ) );
		frag.append( ul );
		return frag;
	}

	function renderPanel( job ) {
		const s = job.summary;
		const panel = $( '.enigmic-panel' );
		panel.replaceChildren();

		if ( job.status === 'waiting' ) {
			panel.append( el( 'h2', {}, 'Ready to go live' ) );
			panel.append( el( 'p', {}, `Everything from ${ s.source } is downloaded and staged. Going live replaces this site (${ s.destination }) with it. Visitors see a maintenance page for the few minutes the swap takes.` ) );
			panel.append( list( 'URLs that will be rewritten:', Object.entries( s.urls ).map( ( [ a, b ] ) => `${ a } → ${ b }` ) ) );
			panel.append( el( 'p', {}, `Kept from this site: user accounts and passwords (${ s.kept.join( ', ' ) }). ${ s.tables } tables come from the source.` ) );
			if ( s.core ) {
				panel.append( el( 'p', { class: 'enigmic-warn' }, `WordPress core is replaced too: this site goes from WordPress ${ s.core.from } to ${ s.core.to } (the source's version). wp-config.php and server files stay; the current core is kept in the snapshot.` ) );
			}
			panel.append( list( 'Active plugins here that the source does not have (they will be gone):', s.removed_plugins, 'enigmic-warn' ) );
			panel.append( list( 'Database tables only this site has (moved into the snapshot, not deleted):', s.dest_only, 'enigmic-warn' ) );
			if ( ! s.source_blog_public && s.dest_blog_public ) {
				panel.append( el( 'p', { class: 'enigmic-warn' }, 'The source discourages search engines (normal for staging). This site\'s setting (visible to search engines) is kept.' ) );
			}
			if ( s.php ) {
				panel.append( el( 'p', { class: 'enigmic-warn' }, `This site runs PHP ${ s.php.dest }; the source runs PHP ${ s.php.source }. After going live, the new site runs on PHP ${ s.php.dest } until you upgrade PHP on this host. Check that the source's theme and plugins support PHP ${ s.php.dest }, or be ready to upgrade PHP straight after the swap.` ) );
			}
			if ( s.broken_serialized ) {
				panel.append( el( 'p', { class: 'enigmic-warn' }, `${ s.broken_serialized } values on the source were already-broken serialized data; URLs in them were replaced as plain text.` ) );
			}
			panel.append( el( 'p', {}, 'This site is kept as a snapshot: you can undo afterwards.' ) );
		} else if ( job.status === 'done' ) {
			panel.append( el( 'h2', {}, job.discarded ? 'Migration complete (snapshot deleted)' : 'Migration complete' ) );
			const checks = Object.entries( s.verify ).map( ( [ name, r ] ) => `${ name }: ${ r.detail }${ r.ok === false ? ' ✗' : r.ok ? ' ✓' : '' }` );
			panel.append( list( 'Checks from this server:', checks, Object.values( s.verify ).some( ( r ) => r.ok === false ) ? 'enigmic-bad' : '' ) );
			if ( s.core ) {
				panel.append( el( 'p', {}, `WordPress core: ${ s.core.from } → ${ s.core.to }.` ) );
			}
			if ( s.reassigned_posts ) {
				panel.append( el( 'p', {}, `${ s.reassigned_posts } posts by source accounts that don't exist here were assigned to you.` ) );
			}
			const link = el( 'a', { href: cfg.home, target: '_blank', rel: 'noopener' }, 'View the site' );
			const p = el( 'p', {}, 'Check the site now. ' );
			p.append( link );
			panel.append( p );
			if ( ! job.discarded ) {
				panel.append( el( 'p', {}, 'Undo restores the previous site exactly (anything changed since the migration is set aside, not deleted). When you are happy, delete the snapshot to free the disk space.' ) );
			}
		} else if ( job.status === 'failed' ) {
			panel.append( el( 'h2', { class: 'enigmic-bad' }, 'Stopped' ) );
			panel.append( el( 'p', {}, job.error ? job.error.message : 'The migration stopped.' ) );
			panel.append( el( 'p', {}, 'The live site was not changed. Fix the problem and retry, or cancel.' ) );
		} else if ( job.status === 'rolled_back' ) {
			panel.append( el( 'h2', {}, job.error ? 'Restored after an error' : 'Undone' ) );
			if ( job.error ) {
				panel.append( el( 'p', { class: 'enigmic-bad' }, job.error.message ) );
			}
			panel.append( el( 'p', {}, job.discarded ? 'This site is back to how it was before the migration. The migrated copy has been deleted.' : 'This site is back to how it was before the migration. The migrated version is kept aside until you delete it.' ) );
		} else if ( job.status === 'aborted' ) {
			panel.append( el( 'p', {}, 'Cancelled. The live site was not changed.' ) );
		}

		if ( job.emergency && [ 'waiting', 'running', 'done' ].includes( job.status ) ) {
			panel.append( emergencyLink( job ) );
		}
	}

	// Works without WordPress, so it can restore the old site even if the new one breaks wp-admin.
	function emergencyLink( job ) {
		const box = el( 'div', { class: 'enigmic-emergency' } );
		box.append( el( 'h3', {}, 'Emergency restore link' ) );
		box.append(
			el(
				'p',
				{},
				job.status === 'waiting'
					? 'Save this link somewhere outside this site before going live. If the new site breaks so badly that this screen won\'t load, open it to put the current site back.'
					: 'If the site breaks so badly that this screen won\'t load, open this link to put the previous site back. It stops working when you undo or delete the snapshot.'
			)
		);
		const input = el( 'input', { type: 'text', readonly: '', class: 'large-text code', value: job.emergency } );
		input.addEventListener( 'focus', () => input.select() );
		const copy = el( 'button', { type: 'button', class: 'button' }, 'Copy' );
		copy.addEventListener( 'click', async () => {
			input.select();
			try {
				await navigator.clipboard.writeText( job.emergency );
				copy.textContent = 'Copied';
			} catch ( e ) {
				document.execCommand( 'copy' );
			}
		} );
		const row = el( 'p', { class: 'enigmic-emergency-row' } );
		row.append( input, copy );
		box.append( row );
		return box;
	}

	function button( label, action, opts = {} ) {
		const b = el( 'button', { type: 'button', class: 'button' + ( opts.primary ? ' button-primary' : '' ) + ( opts.danger ? ' button-link-delete' : '' ) }, label );
		b.addEventListener( 'click', () => act( action, opts.confirm ) );
		return b;
	}

	function renderActions( job ) {
		const box = $( '.enigmic-actions' );
		box.replaceChildren();
		if ( job.status === 'waiting' ) {
			box.append( button( 'Go live now', 'confirm', { primary: true, confirm: 'Replace this site with the source now?' } ) );
		}
		if ( job.status === 'failed' ) {
			box.append( button( 'Retry', 'retry', { primary: true } ) );
		}
		if ( [ 'running', 'waiting', 'failed' ].includes( job.status ) && ! job.past_swap ) {
			box.append( button( 'Cancel migration', 'abort', { confirm: 'Cancel and delete everything downloaded so far? The live site is not affected.' } ) );
		}
		if ( job.status === 'done' && ! job.discarded ) {
			box.append( button( 'Undo migration', 'undo', { confirm: 'Restore the site as it was before the migration?' } ) );
			box.append( button( 'Delete snapshot', 'discard', { danger: true, confirm: 'Permanently delete the previous site\'s snapshot? Undo will no longer be possible.' } ) );
		}
		if ( job.status === 'rolled_back' || job.status === 'aborted' || job.discarded ) {
			if ( job.status === 'rolled_back' && ! job.discarded ) {
				box.append( button( 'Delete migrated copy', 'discard', { danger: true, confirm: 'Permanently delete the set-aside migrated copy?' } ) );
			}
			const again = el( 'button', { type: 'button', class: 'button' }, 'New migration' );
			again.addEventListener( 'click', () => window.location.reload() );
			box.append( again );
		}
	}

	async function act( action, question ) {
		if ( question && ! window.confirm( question ) ) {
			return;
		}
		showError( '' );
		$( '.enigmic-actions' ).querySelectorAll( 'button' ).forEach( ( b ) => ( b.disabled = true ) );
		try {
			const job = await call( action );
			render( job );
			if ( action === 'confirm' || action === 'retry' ) {
				loop();
			}
		} catch ( e ) {
			showError( e.message );
			$( '.enigmic-actions' ).querySelectorAll( 'button' ).forEach( ( b ) => ( b.disabled = false ) );
		}
	}

	// The source host answered HTTP 429: wait it out instead of asking again right away.
	async function countdown( seconds ) {
		for ( let left = seconds; left > 0 && running; left-- ) {
			const time = left >= 60 ? Math.floor( left / 60 ) + ' min ' + ( left % 60 ) + ' s' : left + ' s';
			showError( `The source host is limiting requests (HTTP 429). Trying again in ${ time }…` );
			await new Promise( ( r ) => setTimeout( r, 1000 ) );
		}
		showError( '' );
	}

	async function loop() {
		if ( running ) {
			return;
		}
		running = true;
		while ( running ) {
			let job;
			try {
				job = await call( 'tick' );
				failures = 0;
				showError( '' );
			} catch ( e ) {
				// Hosts sometimes kill or time out a request; the job resumes from its saved cursor.
				if ( e.fatal || ++failures > 20 ) {
					showError( e.message );
					break;
				}
				showError( `Connection hiccup (${ e.message }) — retrying (${ failures }/20)…` );
				await new Promise( ( r ) => setTimeout( r, 3000 ) );
				continue;
			}
			render( job );
			if ( job.status !== 'running' ) {
				break;
			}
			if ( job.wait > 0 ) {
				await countdown( job.wait );
			}
		}
		running = false;
	}

	window.addEventListener( 'beforeunload', ( e ) => {
		if ( running ) {
			e.preventDefault();
			e.returnValue = '';
		}
	} );

	root.querySelector( '[data-enigmic="start"]' ).addEventListener( 'click', async () => {
		showError( '' );
		try {
			render( await call( 'start', { key: $( '#enigmic-key' ).value } ) );
			loop();
		} catch ( e ) {
			showError( e.message );
		}
	} );

	if ( root.dataset.hasJob === '1' ) {
		call( 'status' )
			.then( ( job ) => {
				render( job );
				if ( job.status === 'running' ) {
					loop();
				}
			} )
			.catch( ( e ) => showError( e.message ) );
	}
} )();
