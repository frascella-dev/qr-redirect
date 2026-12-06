/**
 * QR Redirect's admin app: one view per menu item, chosen by `data-view`, as in Concierge,
 * Chiaro, Agenda and Postino. Data comes from the `qr-redirect/v1` API.
 */
import domReady from '@wordpress/dom-ready';
import { mount as bancoMount } from '@frascella-dev/banco-wp-ui-kit';

import Links from './views/Links';
import Edit from './views/Edit';
import Stats from './views/Stats';
import Settings from './views/Settings';
import './admin.scss';

const VIEWS = { links: Links, edit: Edit, stats: Stats, settings: Settings };

domReady( () => {
	const mount = document.getElementById( 'qr-redirect-app' );
	if ( mount ) {
		const View = VIEWS[ mount.dataset.view ] || Links;
		bancoMount( mount.id, View, { appClass: false } );
	}
} );
