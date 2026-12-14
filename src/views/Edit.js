/**
 * The editor: a new link, or ?link=ID. The address with a live check against the site's
 * pages, the destination, the code (301 only with its warning), UTM with the final address
 * as you type, and the QR panel beside it. One Save in the header, as the siblings' forms.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import {
	Button,
	Notice,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { SelectField } from '@frascella-dev/banco-wp-ui-kit';

import {
	config,
	del,
	errorMessage,
	get,
	pageUrl,
	patch,
	post,
	shortUrl,
} from '../api';
import {
	Card,
	Confirm,
	Copy,
	Header,
	Loading,
	PageNotice,
	common,
	useLeaveWarning,
} from '../components';
import QrPanel from './QrPanel';

const UTM = [
	'utm_source',
	'utm_medium',
	'utm_campaign',
	'utm_content',
	'utm_term',
];
const SLUG = /^[a-z0-9][a-z0-9-]{0,63}$/;

const blank = () => ( {
	slug: '',
	target_url: '',
	status_code: config.defaultStatus || 302,
	is_active: true,
	pass_query: false,
	note: '',
	utm_source: '',
	utm_medium: '',
	utm_campaign: '',
	utm_content: '',
	utm_term: '',
	qr_options: { ...config.qrDefaults },
} );

/** What a stored link becomes in the form: nulls as empty strings. */
const toDraft = ( link ) => {
	const d = { ...blank(), ...link };
	[ ...UTM, 'note' ].forEach( ( k ) => ( d[ k ] = d[ k ] ?? '' ) );
	return d;
};

const isUrl = ( v ) => /^https?:\/\/[^\s/?#]+[^\s]*$/i.test( v.trim() );

/**
 * The destination with the UTM it does not have yet, as the server adds them (RFC 3986).
 * Returns [before, added, fragment] so the added part can be highlighted.
 */
function finalUrl( target, draft ) {
	if ( ! isUrl( target ) ) {
		return null;
	}
	const hash = target.indexOf( '#' );
	const base = hash === -1 ? target : target.slice( 0, hash );
	const fragment = hash === -1 ? '' : target.slice( hash );
	const q = base.indexOf( '?' );
	const existing = new URLSearchParams( q === -1 ? '' : base.slice( q + 1 ) );
	const add = UTM.filter(
		( k ) => draft[ k ].trim() !== '' && ! existing.has( k )
	).map( ( k ) => `${ k }=${ encodeURIComponent( draft[ k ].trim() ) }` );
	if ( add.length === 0 ) {
		return [ base, '', fragment ];
	}
	const glue =
		q === -1
			? '?'
			: base.endsWith( '?' ) || base.endsWith( '&' )
			? ''
			: '&';
	return [ base, glue + add.join( '&' ), fragment ];
}

export default function Edit() {
	const id =
		Number( new URLSearchParams( window.location.search ).get( 'link' ) ) ||
		0;
	const [ linkId, setLinkId ] = useState( id );
	const [ saved, setSaved ] = useState( id ? null : blank() );
	const [ draft, setDraft ] = useState( id ? null : blank() );
	const [ slugState, setSlugState ] = useState( null ); // { ok, message, checking }
	const [ notice, setNotice ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ confirm, setConfirm ] = useState( false );
	const timer = useRef();

	useEffect( () => {
		if ( id ) {
			get( `/links/${ id }` ).then(
				( link ) => {
					setSaved( toDraft( link ) );
					setDraft( toDraft( link ) );
				},
				( e ) =>
					setNotice( { status: 'error', text: errorMessage( e ) } )
			);
		}
	}, [ id ] );

	// The slug, checked as it is typed: format here, conflicts on the server.
	useEffect( () => {
		if ( ! draft ) {
			return;
		}
		clearTimeout( timer.current );
		const slug = draft.slug.trim().toLowerCase();
		if ( slug === '' ) {
			setSlugState( null );
			return;
		}
		if ( ! SLUG.test( slug ) ) {
			setSlugState( {
				ok: false,
				message: __(
					'Use lower-case letters, digits and dashes, starting with a letter or a digit (up to 64).',
					'qr-redirect'
				),
			} );
			return;
		}
		if ( saved && slug === saved.slug ) {
			setSlugState( { ok: true } );
			return;
		}
		setSlugState( { checking: true } );
		timer.current = setTimeout( () => {
			get( '/slug-check', { slug, id: linkId } ).then(
				( r ) =>
					setSlugState( {
						ok: r.ok,
						message: r.message,
						edit: r.edit,
					} ),
				() => setSlugState( null )
			);
		}, 350 );
		return () => clearTimeout( timer.current );
	}, [ draft?.slug ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const dirty =
		!! draft && JSON.stringify( draft ) !== JSON.stringify( saved );
	useLeaveWarning( dirty );

	if ( ! config.canManage ) {
		return null;
	}

	const set = ( p ) => setDraft( ( d ) => ( { ...d, ...p } ) );
	const targetOk = draft && isUrl( draft.target_url );
	const canSave =
		draft &&
		dirty &&
		slugState?.ok !== false &&
		! slugState?.checking &&
		SLUG.test( draft.slug ) &&
		targetOk;

	const save = async () => {
		setBusy( true );
		try {
			const link = linkId
				? await patch( `/links/${ linkId }`, draft )
				: await post( '/links', draft );
			setSaved( toDraft( link ) );
			setDraft( toDraft( link ) );
			if ( ! linkId ) {
				setLinkId( link.id );
				window.history.replaceState(
					{},
					'',
					pageUrl( 'edit', { link: link.id } )
				);
			}
			setNotice( {
				status: 'success',
				text: sprintf(
					/* translators: %s: short link address. */ __(
						'Saved. %s sends people to the new destination from now on.',
						'qr-redirect'
					),
					link.short_url
				),
			} );
		} catch ( e ) {
			setNotice( { status: 'error', text: errorMessage( e ) } );
		}
		setBusy( false );
	};

	const remove = () => {
		setBusy( true );
		del( `/links/${ linkId }` ).then(
			() => {
				setSaved( draft );
				window.location.href = pageUrl( 'links' );
			},
			( e ) => {
				setNotice( { status: 'error', text: errorMessage( e ) } );
				setBusy( false );
				setConfirm( false );
			}
		);
	};

	const final = draft && finalUrl( draft.target_url, draft );
	const slug = draft?.slug.trim().toLowerCase() || '';

	return (
		<div className="banco-app">
			<Header
				view="edit"
				title={
					linkId
						? sprintf(
								/* translators: %s: slug. */ __(
									'Edit /%s',
									'qr-redirect'
								),
								saved?.slug || ''
						  )
						: __( 'Add link', 'qr-redirect' )
				}
				actions={
					draft && (
						<>
							{ linkId > 0 && (
								<Button
									variant="tertiary"
									href={ pageUrl( 'stats', {
										link: linkId,
									} ) }
								>
									{ __( 'Statistics', 'qr-redirect' ) }
								</Button>
							) }
							<Button
								variant="primary"
								onClick={ save }
								isBusy={ busy }
								disabled={ busy || ! canSave }
							>
								{ dirty || ! linkId
									? linkId
										? __( 'Save changes', 'qr-redirect' )
										: __( 'Create link', 'qr-redirect' )
									: __( 'Saved', 'qr-redirect' ) }
							</Button>
						</>
					)
				}
			/>
			<PageNotice
				notice={ notice }
				onRemove={ () => setNotice( null ) }
			/>
			{ ! draft ? (
				<Loading />
			) : (
				<div className="qr-redirect-editor">
					<div>
						<Card
							title={ __(
								'Address and destination',
								'qr-redirect'
							) }
						>
							<div className="banco-fields">
								<div className="qr-redirect-slug">
									<TextControl
										{ ...common }
										label={ __(
											'Short link',
											'qr-redirect'
										) }
										help={ __(
											'Lower-case letters, digits and dashes. /QR and /qr open the same link.',
											'qr-redirect'
										) }
										value={ draft.slug }
										onChange={ ( v ) =>
											set( {
												slug: v
													.toLowerCase()
													.replace( /\s+/g, '-' ),
											} )
										}
										placeholder="qr"
									/>
									{ slug && (
										<div
											className={
												'qr-redirect-slug__status ' +
												( slugState?.checking
													? 'is-checking'
													: slugState?.ok === false
													? 'is-bad'
													: 'is-ok' )
											}
											aria-live="polite"
										>
											{ slugState?.checking &&
												__(
													'Checking…',
													'qr-redirect'
												) }
											{ slugState?.ok === false && (
												<span>
													{ slugState.message }{ ' ' }
													{ slugState.edit && (
														<a
															href={
																slugState.edit
															}
														>
															{ __(
																'Open it',
																'qr-redirect'
															) }
														</a>
													) }
												</span>
											) }
											{ slugState?.ok && (
												<>
													<code>
														{ shortUrl( slug ) }
													</code>
													<Copy
														text={ shortUrl(
															slug
														) }
														size="small"
														variant="tertiary"
													/>
												</>
											) }
										</div>
									) }
								</div>

								<TextControl
									{ ...common }
									type="url"
									label={ __( 'Destination', 'qr-redirect' ) }
									help={
										draft.target_url && ! targetOk
											? __(
													'A full address starting with https:// or http://.',
													'qr-redirect'
											  )
											: __(
													'Change it whenever you like: printed QR codes follow.',
													'qr-redirect'
											  )
									}
									value={ draft.target_url }
									onChange={ ( target_url ) =>
										set( { target_url } )
									}
									placeholder="https://"
								/>

								<SelectField
									{ ...common }
									label={ __(
										'Redirect code',
										'qr-redirect'
									) }
									value={ String( draft.status_code ) }
									options={ [
										{
											value: '302',
											label: __(
												'302 — temporary (recommended)',
												'qr-redirect'
											),
										},
										{
											value: '307',
											label: __(
												'307 — temporary, keeps the method',
												'qr-redirect'
											),
										},
										{
											value: '301',
											label: __(
												'301 — permanent',
												'qr-redirect'
											),
										},
									] }
									onChange={ ( v ) =>
										set( { status_code: Number( v ) } )
									}
								/>
								{ draft.status_code === 301 && (
									<Notice
										status="warning"
										isDismissible={ false }
									>
										{ __(
											'Browsers remember a 301: later openings from the same device no longer pass through the site, so they are not counted and a change of destination does not reach them.',
											'qr-redirect'
										) }
									</Notice>
								) }

								<ToggleControl
									__nextHasNoMarginBottom
									label={ __( 'Active', 'qr-redirect' ) }
									help={ __(
										'Off: the link stops redirecting (or goes to the fallback address of the settings).',
										'qr-redirect'
									) }
									checked={ draft.is_active }
									onChange={ ( is_active ) =>
										set( { is_active } )
									}
								/>
							</div>
						</Card>

						<Card
							title={ __( 'Campaign (UTM)', 'qr-redirect' ) }
							subtitle={ __(
								'Added to the destination when it does not have them already, so your analytics know where people came from.',
								'qr-redirect'
							) }
						>
							<div className="banco-fields">
								<div className="qr-redirect-fields-row">
									{ UTM.map( ( key ) => (
										<TextControl
											key={ key }
											{ ...common }
											label={ key }
											value={ draft[ key ] }
											onChange={ ( v ) =>
												set( { [ key ]: v } )
											}
											placeholder={
												{
													utm_source: 'biglietto',
													utm_medium: 'qr',
													utm_campaign: 'cinetico',
												}[ key ] || ''
											}
										/>
									) ) }
								</div>
								<ToggleControl
									__nextHasNoMarginBottom
									label={ __(
										'Forward the link’s own parameters',
										'qr-redirect'
									) }
									help={ __(
										'yoursite.com/qr?x=1 adds x=1 to the destination (never replacing one it has). src is kept for the statistics.',
										'qr-redirect'
									) }
									checked={ draft.pass_query }
									onChange={ ( pass_query ) =>
										set( { pass_query } )
									}
								/>
								<div>
									<div className="components-base-control__label banco-field__label">
										{ __(
											'Where people land',
											'qr-redirect'
										) }
									</div>
									<div className="qr-redirect-url">
										{ final ? (
											<>
												{ final[ 0 ] }
												{ final[ 1 ] && (
													<mark>{ final[ 1 ] }</mark>
												) }
												{ final[ 2 ] }
											</>
										) : (
											<span className="banco-hint">
												{ __(
													'Type the destination to see it.',
													'qr-redirect'
												) }
											</span>
										) }
									</div>
								</div>
							</div>
						</Card>

						<Card title={ __( 'Note', 'qr-redirect' ) }>
							<TextareaControl
								__nextHasNoMarginBottom
								label={ __(
									'For you, never shown to visitors',
									'qr-redirect'
								) }
								placeholder={ __(
									'e.g. QR on the business cards, printed December 2026',
									'qr-redirect'
								) }
								rows={ 3 }
								value={ draft.note }
								onChange={ ( note ) => set( { note } ) }
							/>
						</Card>

						{ linkId > 0 && (
							<Card
								title={ __( 'Delete', 'qr-redirect' ) }
								subtitle={ __(
									'Its statistics go too. Printed QR codes stop working: switching it off may be enough.',
									'qr-redirect'
								) }
							>
								<Button
									variant="secondary"
									isDestructive
									onClick={ () => setConfirm( true ) }
								>
									{ __( 'Delete this link', 'qr-redirect' ) }
								</Button>
							</Card>
						) }
					</div>

					<QrPanel
						linkId={ linkId }
						slug={ SLUG.test( slug ) ? slug : '' }
						options={ draft.qr_options }
						onChange={ ( qr_options ) => set( { qr_options } ) }
					/>
				</div>
			) }

			{ confirm && (
				<Confirm
					title={ sprintf(
						/* translators: %s: slug. */ __(
							'Delete /%s?',
							'qr-redirect'
						),
						saved.slug
					) }
					confirmLabel={ __( 'Delete', 'qr-redirect' ) }
					busy={ busy }
					onCancel={ () => setConfirm( false ) }
					onConfirm={ remove }
				>
					<p>
						{ __(
							'The statistics go with it. A QR code already printed will stop working (or lead to the fallback address, if you set one).',
							'qr-redirect'
						) }
					</p>
				</Confirm>
			) }
		</div>
	);
}
