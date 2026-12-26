/**
 * Malvyn Song to Screen — form behaviour.
 *
 * Vanilla JS (no dependencies beyond the WordPress media modal).
 * Handles: the two upload / Media Library pick buttons (the
 * native wp.media modal, filtered to audio for the song and to
 * images for the performer photo; a picked or freshly uploaded
 * file's attachment id fills the form — the plugin's submit
 * uploads the files to the service itself, so there is no URL
 * route), AJAX job submission with the style, optional title and
 * lyrics, and the disclosure consent checkbox, and polling the
 * plugin's local job status endpoint so the job list — including
 * the finished video's link — updates without a page reload.
 * Server-side WP-Cron does the actual service polling and
 * import. The exact charge is computed by the service from the
 * song's probed length and confirmed in the submit response.
 */
( function () {
	'use strict';

	var TERMINAL = { imported: true, failed: true, import_failed: true };

	function onReady( fn ) {
		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	function post( data ) {
		var body = new URLSearchParams();
		Object.keys( data ).forEach( function ( key ) {
			var value = data[ key ];
			if ( Array.isArray( value ) ) {
				value.forEach( function ( v ) {
					body.append( key + '[]', v );
				} );
			} else {
				body.append( key, value );
			}
		} );
		return fetch( window.mstsWidget.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json();
		} );
	}

	function sprintf( template, value ) {
		return template.replace( '%d', String( value ) );
	}

	function initWidget( root ) {
		var form = root.querySelector( '.msts-form-musicvideo' );
		var message = root.querySelector( '.msts-message' );
		var jobList = root.querySelector( '.msts-job-list' );
		var pollTimer = null;

		function setMessage( text, kind ) {
			if ( ! message ) {
				return;
			}
			message.textContent = text || '';
			message.className = 'msts-message' + ( kind ? ' msts-message-' + kind : '' );
		}

		function pendingIds() {
			var ids = [];
			if ( ! jobList ) {
				return ids;
			}
			jobList.querySelectorAll( '.msts-job' ).forEach( function ( item ) {
				var status = item.getAttribute( 'data-status' );
				if ( status && ! TERMINAL[ status ] ) {
					ids.push( item.getAttribute( 'data-local-id' ) );
				}
			} );
			return ids;
		}

		function statusLabel( status ) {
			var strings = window.mstsWidget.strings;
			switch ( status ) {
				case 'queued':
					return strings.queued;
				case 'running':
					return strings.running;
				case 'completed':
					return strings.completed;
				case 'imported':
					return strings.imported;
				case 'failed':
					return strings.failed;
				case 'import_failed':
					return strings.importFailed;
				default:
					return status;
			}
		}

		function applyJobUpdate( job ) {
			if ( ! jobList ) {
				return;
			}
			var item = jobList.querySelector(
				'.msts-job[data-local-id="' + job.local_id + '"]'
			);
			if ( ! item ) {
				return;
			}
			item.setAttribute( 'data-status', job.status );
			item.className = 'msts-job msts-job-' + job.status;
			var statusEl = item.querySelector( '.msts-job-status' );
			if ( statusEl ) {
				statusEl.textContent = statusLabel( job.status );
			}
			if ( job.status === 'failed' ) {
				var refund = item.querySelector( '.msts-job-refund' );
				if ( ! refund ) {
					refund = document.createElement( 'p' );
					refund.className = 'msts-job-refund';
					item.appendChild( refund );
				}
				refund.textContent = sprintf(
					window.mstsWidget.strings.refunded,
					job.credits_refunded
				);
			}
			if ( job.status === 'imported' && job.files ) {
				if ( ! item.querySelector( '.msts-job-files' ) ) {
					var files = document.createElement( 'p' );
					files.className = 'msts-job-files';
					job.files.forEach( function ( file ) {
						if ( ! file.url ) {
							return;
						}
						var link = document.createElement( 'a' );
						link.className = 'msts-job-file';
						link.href = file.url;
						link.setAttribute( 'download', '' );
						link.textContent = file.label;
						files.appendChild( link );
					} );
					item.appendChild( files );
				}
			}
		}

		function schedulePolling() {
			if ( pollTimer ) {
				window.clearTimeout( pollTimer );
				pollTimer = null;
			}
			if ( pendingIds().length > 0 ) {
				pollTimer = window.setTimeout( pollOnce, window.mstsWidget.pollInterval );
			}
		}

		function pollOnce() {
			var ids = pendingIds();
			if ( ids.length === 0 ) {
				return;
			}
			post( {
				action: 'msts_job_status',
				nonce: window.mstsWidget.nonce,
				ids: ids
			} )
				.then( function ( payload ) {
					if ( payload && payload.success && payload.data.jobs ) {
						payload.data.jobs.forEach( applyJobUpdate );
					}
					schedulePolling();
				} )
				.catch( function () {
					schedulePolling();
				} );
		}

		if ( form ) {
			var audioName = form.querySelector( '.msts-audio-name' );
			var audioAttach = form.querySelector( '.msts-audio-attachment' );
			var imageName = form.querySelector( '.msts-image-name' );
			var imageAttach = form.querySelector( '.msts-image-attachment' );

			// Upload / pick buttons: open the native WordPress media
			// modal restricted to the right library type. Whichever
			// file the user lands on, its attachment id and file
			// name fill the form and the submit below runs unchanged.
			form.querySelectorAll( '.msts-pick-button' ).forEach( function ( btn ) {
				btn.addEventListener( 'click', function () {
					if ( ! window.wp || ! window.wp.media ) {
						return;
					}
					var which = btn.getAttribute( 'data-msts-pick' );
					var strings = window.mstsWidget.strings;
					var isAudio = which === 'audio';
					if ( ! btn._mstsFrame ) {
						btn._mstsFrame = window.wp.media( {
							title: isAudio ? strings.pickAudioTitle : strings.pickImageTitle,
							button: {
								text: isAudio ? strings.pickAudioButton : strings.pickImageButton
							},
							library: { type: isAudio ? 'audio' : 'image' },
							multiple: false
						} );
						btn._mstsFrame.on( 'select', function () {
							var attachment = btn._mstsFrame
								.state()
								.get( 'selection' )
								.first()
								.toJSON();
							if ( attachment && attachment.id ) {
								var nameEl = isAudio ? audioName : imageName;
								var idEl = isAudio ? audioAttach : imageAttach;
								if ( nameEl ) {
									nameEl.value = attachment.filename || attachment.title || '';
								}
								if ( idEl ) {
									idEl.value = String( attachment.id );
								}
							}
						} );
					}
					btn._mstsFrame.open();
				} );
			} );

			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				var audioId = audioAttach ? audioAttach.value : '';
				var imageId = imageAttach ? imageAttach.value : '';
				if ( ! audioId ) {
					setMessage( window.mstsWidget.strings.needAudio, 'error' );
					return;
				}
				if ( ! imageId ) {
					setMessage( window.mstsWidget.strings.needImage, 'error' );
					return;
				}
				var consentEl = form.querySelector( '.msts-media-consent' );
				if ( consentEl && ! consentEl.checked ) {
					setMessage( window.mstsWidget.strings.needConsent, 'error' );
					return;
				}
				var styleEl = form.querySelector( '.msts-style' );
				var titleEl = form.querySelector( '.msts-song-title' );
				var lyricsEl = form.querySelector( '.msts-lyrics' );
				var button = form.querySelector( '.msts-submit' );
				var originalLabel = button ? button.textContent : '';
				if ( button ) {
					button.disabled = true;
					button.textContent = window.mstsWidget.strings.submitting;
				}
				setMessage( '', '' );

				post( {
					action: 'msts_submit_job',
					nonce: window.mstsWidget.nonce,
					audio_attachment_id: audioId,
					image_attachment_id: imageId,
					style: styleEl ? styleEl.value : '',
					song_title: titleEl ? titleEl.value.trim() : '',
					lyrics: lyricsEl ? lyricsEl.value : '',
					media_consent: consentEl && consentEl.checked ? '1' : ''
				} )
					.then( function ( payload ) {
						if ( button ) {
							button.disabled = false;
							button.textContent = originalLabel;
						}
						if ( ! payload || ! payload.success ) {
							var dataErr = ( payload && payload.data ) || {};
							if ( dataErr.code === 'insufficient_credits' ) {
								setMessage(
									dataErr.message +
										' (Balance: ' +
										dataErr.balance +
										', required: ' +
										dataErr.required +
										')',
									'error'
								);
							} else {
								setMessage(
									dataErr.message || window.mstsWidget.strings.networkError,
									'error'
								);
							}
							return;
						}
						setMessage( window.mstsWidget.strings.queued, 'success' );
						if ( jobList && payload.data.html ) {
							var empty = jobList.querySelector( '.msts-job-empty' );
							if ( empty ) {
								empty.remove();
							}
							var wrapper = document.createElement( 'div' );
							wrapper.innerHTML = payload.data.html;
							var newItem = wrapper.querySelector( '.msts-job' );
							if ( newItem ) {
								jobList.insertBefore( newItem, jobList.firstChild );
							}
						}
						schedulePolling();
					} )
					.catch( function () {
						if ( button ) {
							button.disabled = false;
							button.textContent = originalLabel;
						}
						setMessage( window.mstsWidget.strings.networkError, 'error' );
					} );
			} );
		}

		schedulePolling();
	}

	onReady( function () {
		if ( ! window.mstsWidget ) {
			return;
		}
		document.querySelectorAll( '.msts-widget' ).forEach( initWidget );
	} );
} )();
