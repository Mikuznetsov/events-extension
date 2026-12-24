/**
 * Изолированная AJAX-подгрузка карточек для каждого блока `.evext-events` на странице.
 */
( function () {
	'use strict';

	const config = window.evextConfig || {};
	const i18n = config.i18n || {};

	if ( ! config.ajaxUrl || ! config.nonce || ! config.action ) {
		return;
	}

	function setStatus( statusEl, message, isError ) {
		if ( ! statusEl ) {
			return;
		}

		statusEl.textContent = message;
		statusEl.hidden = '' === message;
		statusEl.classList.toggle( 'is-error', Boolean( isError ) );
	}

	/**
	 * Вешает обработчик пагинации на конкретный инстанс шорткода с защитой от двойного клика.
	 */
	function initContainer( container ) {
		const listEl = container.querySelector( '.evext-list' );
		const button = container.querySelector( '.evext-load-more' );
		const statusEl = container.querySelector( '.evext-status' );

		if ( ! listEl || ! button ) {
			return;
		}

		let isLoading = false;

		button.addEventListener( 'click', async () => {
			if ( isLoading ) {
				return;
			}

			const nextPage = parseInt( button.dataset.nextPage || '2', 10 );
			const perPage = parseInt( container.dataset.perPage || '3', 10 );
			const mapProvider = container.dataset.map || 'yandex';

			isLoading = true;
			button.disabled = true;
			button.setAttribute( 'aria-busy', 'true' );
			button.textContent = i18n.loading || 'Загрузка…';
			setStatus( statusEl, '', false );

			const body = new FormData();
			body.append( 'action', config.action );
			body.append( 'nonce', config.nonce );
			body.append( 'page', String( nextPage ) );
			body.append( 'per_page', String( perPage ) );
			body.append( 'map', mapProvider );

			try {
				const response = await fetch( config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body,
				} );

				let payload = null;
				try {
					payload = await response.json();
				} catch {
					payload = null;
				}

				if ( ! response.ok || ! payload || ! payload.success || ! payload.data ) {
					const serverMsg = payload && payload.data && typeof payload.data.message === 'string'
						? payload.data.message
						: '';
					const error = new Error( serverMsg || i18n.error || 'Error' );
					error.isUserFacing = true;
					throw error;
				}

				if ( payload.data.html ) {
					listEl.insertAdjacentHTML( 'beforeend', payload.data.html );
				}

				if ( payload.data.hasMore ) {
					button.dataset.nextPage = String( payload.data.nextPage || nextPage + 1 );
					button.disabled = false;
					button.textContent = i18n.more || 'Показать больше';
				} else {
					button.remove();
					if ( ! payload.data.html ) {
						setStatus( statusEl, i18n.empty || '', false );
					}
				}
			} catch ( err ) {
				const msg = err && err.isUserFacing && err.message
					? err.message
					: ( i18n.error || 'Error' );
				setStatus( statusEl, msg, true );
				button.disabled = false;
				button.textContent = i18n.more || 'Показать больше';
			} finally {
				isLoading = false;
				button.removeAttribute( 'aria-busy' );
			}
		} );
	}

	document.querySelectorAll( '.evext-events' ).forEach( initContainer );
}() );
