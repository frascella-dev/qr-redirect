/**
 * The REST API (qr-redirect/v1) through WordPress's apiFetch (nonce included), the page's
 * config, and the formats every view shares. As Concierge's api.js.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

const base = '/qr-redirect/v1';

export const config = window.qrRedirectAdmin || {};

/** The admin user's locale, as WordPress declares it on <html> (e.g. "it-IT"). */
export const locale = document.documentElement.lang || 'en-US';

const query = ( q ) =>
	q
		? '?' +
		  new URLSearchParams(
				Object.entries( q ).filter(
					( [ , v ] ) =>
						v !== '' && v !== undefined && v !== null && v !== false
				)
		  )
		: '';

export const get = ( path, q ) =>
	apiFetch( { path: base + path + query( q ) } );
export const post = ( path, data ) =>
	apiFetch( { path: base + path, method: 'POST', data } );
export const patch = ( path, data ) =>
	apiFetch( { path: base + path, method: 'PATCH', data } );
export const del = ( path ) =>
	apiFetch( { path: base + path, method: 'DELETE' } );

/** A URL to open or download (CSV, SVG, PNG): the cookie with the REST nonce. */
export const restUrl = ( path, q = {} ) =>
	`${ config.restRoot }qr-redirect/v1${ path }${ query( {
		...q,
		_wpnonce: config.nonce,
	} ) }`;

/** The API's error message, or a generic one when the server gave none. */
export function errorMessage( error ) {
	return (
		error?.message ||
		__( 'Something went wrong. Please try again.', 'qr-redirect' )
	);
}

export function pageUrl( view, params = {} ) {
	const url = new URL( config.pages?.[ view ] || window.location.href );
	Object.entries( params ).forEach( ( [ k, v ] ) =>
		url.searchParams.set( k, v )
	);
	return url.toString();
}

/** A short link's address, as the server builds it. */
export function shortUrl( slug, prefix = config.prefix ) {
	return `${ config.home }/${ prefix ? prefix + '/' : '' }${ slug }`;
}

const numberFormat = new Intl.NumberFormat( locale );
export const formatNumber = ( n ) => numberFormat.format( n || 0 );

/** The server stores UTC as "Y-m-d H:i:s". */
const parse = ( utc ) =>
	utc ? new Date( utc.replace( ' ', 'T' ) + 'Z' ) : null;

export function formatDate( utc, withTime = true ) {
	const date = parse( utc );
	if ( ! date ) {
		return '—';
	}
	return new Intl.DateTimeFormat( locale, {
		day: 'numeric',
		month: 'short',
		year: 'numeric',
		...( withTime ? { hour: '2-digit', minute: '2-digit' } : {} ),
	} ).format( date );
}

/** "3 minutes ago" for recent moments; the date itself for older ones. */
export function formatAgo( utc ) {
	const date = parse( utc );
	if ( ! date ) {
		return '—';
	}
	const diff = ( Date.now() - date.getTime() ) / 1000;
	const rtf = new Intl.RelativeTimeFormat( locale, { numeric: 'auto' } );
	if ( diff < 3600 ) {
		return rtf.format( -Math.max( 1, Math.round( diff / 60 ) ), 'minute' );
	}
	if ( diff < 86400 ) {
		return rtf.format( -Math.round( diff / 3600 ), 'hour' );
	}
	if ( diff < 86400 * 14 ) {
		return rtf.format( -Math.round( diff / 86400 ), 'day' );
	}
	return formatDate( utc, false );
}

/** A site day "Y-m-d" (the stats' days), in the user's words. */
export const dayLabel = ( iso, opts ) =>
	new Intl.DateTimeFormat( locale, opts ).format(
		new Date( `${ iso }T12:00:00` )
	);

/** Today and n days ago, as "Y-m-d" in the browser's time zone (the site's, almost always). */
export function isoDay( offsetDays = 0 ) {
	const d = new Date();
	d.setDate( d.getDate() + offsetDays );
	return `${ d.getFullYear() }-${ String( d.getMonth() + 1 ).padStart(
		2,
		'0'
	) }-${ String( d.getDate() ).padStart( 2, '0' ) }`;
}
