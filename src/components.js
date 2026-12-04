/**
 * Pieces shared by the views: the same header, cards, lists and settings sections as
 * Concierge, Chiaro, Agenda and Postino.
 */
import { Children, useEffect, useState } from '@wordpress/element';
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCopyToClipboard } from '@wordpress/compose';
import { __, sprintf } from '@wordpress/i18n';

import { config, pageUrl } from './api';

/** Field props every form control gets: no bottom margin, the 40px size. */
export const common = {
	__nextHasNoMarginBottom: true,
	__next40pxDefaultSize: true,
};

/** The tabs a user may open: the editor is reached from the list, not from a tab. */
const tabList = () =>
	[
		[ 'links', __( 'Links', 'qr-redirect' ), true ],
		[ 'stats', __( 'Statistics', 'qr-redirect' ), true ],
		[ 'settings', __( 'Settings', 'qr-redirect' ), config.canManage ],
	].filter( ( [ , , allowed ] ) => allowed );

/** The header: icon, name, the page's title, and the views as tabs. */
export function Header( { view, title, actions } ) {
	return (
		<header className="qr-redirect-header">
			<div className="qr-redirect-header__top">
				<div className="qr-redirect-brand">
					<img src={ config.icon } alt="" width="44" height="44" />
					<div>
						<span className="qr-redirect-brand__kicker">
							{ sprintf(
								/* translators: %s: site name. */
								__( 'QR Redirect · %s', 'qr-redirect' ),
								config.site
							) }
						</span>
						<h1 className="qr-redirect-brand__title">{ title }</h1>
					</div>
				</div>
				{ actions && (
					<div className="qr-redirect-header__actions">
						{ actions }
					</div>
				) }
			</div>
			<nav
				className="qr-redirect-tabs"
				aria-label={ __( 'QR Redirect sections', 'qr-redirect' ) }
			>
				{ tabList().map( ( [ key, label ] ) => {
					const active =
						key === view || ( key === 'links' && view === 'edit' );
					return (
						<a
							key={ key }
							href={ pageUrl( key ) }
							className={
								'qr-redirect-tab' +
								( active ? ' is-active' : '' )
							}
							aria-current={ active ? 'page' : undefined }
						>
							{ label }
						</a>
					);
				} ) }
			</nav>
		</header>
	);
}

export function Card( {
	title,
	subtitle,
	actions,
	children,
	className = '',
	flush = false,
} ) {
	return (
		<section className={ `qr-redirect-card ${ className }` }>
			{ ( title || actions ) && (
				<div className="qr-redirect-card__head">
					<div>
						{ title && (
							<h2 className="qr-redirect-card__title">
								{ title }
							</h2>
						) }
						{ subtitle && (
							<p className="qr-redirect-card__subtitle">
								{ subtitle }
							</p>
						) }
					</div>
					{ actions && (
						<div className="qr-redirect-card__actions">
							{ actions }
						</div>
					) }
				</div>
			) }
			{ Children.toArray( children ).length > 0 && (
				<div
					className={
						flush
							? 'qr-redirect-card__body is-flush'
							: 'qr-redirect-card__body'
					}
				>
					{ children }
				</div>
			) }
		</section>
	);
}

export function Loading( { label = __( 'Loading…', 'qr-redirect' ) } ) {
	return (
		<div className="qr-redirect-loading">
			<Spinner />
			<span>{ label }</span>
		</div>
	);
}

export function Empty( { title, children, action } ) {
	return (
		<div className="qr-redirect-empty">
			<p className="qr-redirect-empty__title">{ title }</p>
			{ children && (
				<p className="qr-redirect-empty__text">{ children }</p>
			) }
			{ action }
		</div>
	);
}

/** A pill: `tone` is one of neutral, good, warn, bad, brand. */
export function Badge( { tone = 'neutral', children, title } ) {
	return (
		<span className={ `qr-redirect-badge is-${ tone }` } title={ title }>
			{ children }
		</span>
	);
}

export function Copy( { text, label, variant = 'secondary', size } ) {
	const [ copied, setCopied ] = useState( false );
	const ref = useCopyToClipboard( text, () => {
		setCopied( true );
		setTimeout( () => setCopied( false ), 1500 );
	} );
	return (
		<Button variant={ variant } size={ size } ref={ ref }>
			{ copied
				? __( 'Copied', 'qr-redirect' )
				: label ?? __( 'Copy', 'qr-redirect' ) }
		</Button>
	);
}

/** Previous / next for a paged list, with where you are. Nothing when there is one page. */
export function Pager( { page, pages, onChange } ) {
	if ( ! pages || pages <= 1 ) {
		return null;
	}
	return (
		<div className="qr-redirect-pager">
			<span>
				{ sprintf(
					/* translators: 1: page, 2: pages. */ __(
						'Page %1$d of %2$d',
						'qr-redirect'
					),
					page,
					pages
				) }
			</span>
			<div>
				<Button
					variant="secondary"
					size="small"
					disabled={ page <= 1 }
					onClick={ () => onChange( page - 1 ) }
				>
					{ __( 'Previous', 'qr-redirect' ) }
				</Button>
				<Button
					variant="secondary"
					size="small"
					disabled={ page >= pages }
					onClick={ () => onChange( page + 1 ) }
				>
					{ __( 'Next', 'qr-redirect' ) }
				</Button>
			</div>
		</div>
	);
}

/** Sections on the side, one at a time, remembered in the URL's hash: the siblings' Settings. */
export function Sections( { sections, label, children } ) {
	const keys = sections.map( ( [ key ] ) => key );
	const fromHash = window.location.hash.slice( 1 );
	const [ section, setSection ] = useState(
		keys.includes( fromHash ) ? fromHash : keys[ 0 ]
	);
	useEffect( () => {
		window.history.replaceState( {}, '', `#${ section }` );
	}, [ section ] );
	return (
		<div className="qr-redirect-settings">
			<nav className="qr-redirect-side" aria-label={ label }>
				{ sections.map( ( [ key, name ] ) => (
					<button
						key={ key }
						type="button"
						className={
							'qr-redirect-side__item' +
							( section === key ? ' is-active' : '' )
						}
						aria-current={ section === key ? 'true' : undefined }
						onClick={ () => setSection( key ) }
					>
						{ name }
					</button>
				) ) }
			</nav>
			<div className="qr-redirect-settings__main">
				{ children( section ) }
			</div>
		</div>
	);
}

/** The notice under the header: success or error, dismissible. */
export function PageNotice( { notice, onRemove } ) {
	if ( ! notice ) {
		return null;
	}
	return (
		<Notice
			status={ notice.status }
			onRemove={ onRemove }
			className="qr-redirect-notice"
		>
			{ notice.text }
		</Notice>
	);
}

/** Leaving with unsaved changes asks first, as Postino's composer and Concierge's settings do. */
export function useLeaveWarning( dirty ) {
	useEffect( () => {
		const warn = ( e ) => {
			if ( dirty ) {
				e.preventDefault();
				e.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => window.removeEventListener( 'beforeunload', warn );
	}, [ dirty ] );
}

/** A yes/no question in a modal, instead of the browser's confirm(): the siblings' dialogs. */
export { default as Confirm } from './Confirm';
