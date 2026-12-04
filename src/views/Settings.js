/**
 * Settings: the links' address, statistics and privacy, the webhook, data on uninstall, and
 * the cache check. Sections on the side, one Save, like the siblings' Settings.
 */
import { useEffect, useState } from '@wordpress/element';
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { errorMessage, get, post } from '../api';
import {
	Card,
	Header,
	Loading,
	PageNotice,
	Sections,
	common,
	useLeaveWarning,
} from '../components';

const sectionList = () => [
	[ 'links', __( 'Links', 'qr-redirect' ) ],
	[ 'stats', __( 'Statistics and privacy', 'qr-redirect' ) ],
	[ 'webhook', __( 'Webhook', 'qr-redirect' ) ],
	[ 'cache', __( 'Cache check', 'qr-redirect' ) ],
	[ 'data', __( 'Data', 'qr-redirect' ) ],
];

function Verify() {
	const [ result, setResult ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const run = () => {
		setBusy( true );
		post( '/settings/verify', {} )
			.then( setResult, ( e ) =>
				setResult( {
					ok: false,
					message: errorMessage( e ),
					checks: [],
				} )
			)
			.finally( () => setBusy( false ) );
	};
	return (
		<Card
			title={ __( 'Cache check', 'qr-redirect' ) }
			subtitle={ __(
				'Opens one of your links as a visitor would and reads the answer: the code, where it leads, and whether a cache answered instead of WordPress. Nothing is counted.',
				'qr-redirect'
			) }
		>
			<Button
				variant="secondary"
				onClick={ run }
				isBusy={ busy }
				disabled={ busy }
			>
				{ __( 'Check', 'qr-redirect' ) }
			</Button>
			{ result && (
				<div style={ { marginTop: 16 } }>
					<Notice
						status={ result.ok ? 'success' : 'warning' }
						isDismissible={ false }
					>
						{ result.message }
						{ result.url && (
							<>
								{ ' ' }
								<code>{ result.url }</code>
							</>
						) }
					</Notice>
					{ result.checks.length > 0 && (
						<ul
							className="qr-redirect-checks is-compact"
							style={ { marginTop: 12 } }
						>
							{ result.checks.map( ( c ) => (
								<li
									key={ c.id }
									className={
										c.ok ? 'is-good' : 'is-critical'
									}
								>
									<span
										className="qr-redirect-checks__icon"
										aria-hidden="true"
									>
										{ c.ok ? '✓' : '!' }
									</span>
									<strong>{ c.label }</strong>
								</li>
							) ) }
						</ul>
					) }
				</div>
			) }
		</Card>
	);
}

export default function Settings() {
	const [ state, setState ] = useState( null );
	const [ draft, setDraft ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ conflicts, setConflicts ] = useState( [] );
	const [ busy, setBusy ] = useState( false );

	useEffect( () => {
		get( '/settings' ).then(
			( s ) => {
				setState( s );
				setDraft( { ...s.settings } );
			},
			( e ) => setNotice( { status: 'error', text: errorMessage( e ) } )
		);
	}, [] );

	const dirty =
		!! state &&
		JSON.stringify( state.settings ) !== JSON.stringify( draft );
	useLeaveWarning( dirty );
	const set = ( p ) => setDraft( ( d ) => ( { ...d, ...p } ) );

	const save = async () => {
		setBusy( true );
		try {
			const changed = Object.fromEntries(
				Object.entries( draft ).filter(
					( [ k, v ] ) =>
						JSON.stringify( v ) !==
						JSON.stringify( state.settings[ k ] )
				)
			);
			const res = await post( '/settings', changed );
			setState( res );
			setDraft( { ...res.settings } );
			setConflicts( res.conflicts || [] );
			setNotice( {
				status: 'success',
				text: __( 'Settings saved.', 'qr-redirect' ),
			} );
		} catch ( e ) {
			setNotice( { status: 'error', text: errorMessage( e ) } );
		}
		setBusy( false );
	};

	const saveButton = state && (
		<Button
			variant="primary"
			onClick={ save }
			isBusy={ busy }
			disabled={ busy || ! dirty }
		>
			{ dirty
				? __( 'Save changes', 'qr-redirect' )
				: __( 'Saved', 'qr-redirect' ) }
		</Button>
	);
	const example =
		state &&
		`${ state.home }/${
			draft.prefix ? draft.prefix.replace( /^\/+|\/+$/g, '' ) + '/' : ''
		}qr`;

	return (
		<div className="qr-redirect-app">
			<Header
				view="settings"
				title={ __( 'Settings', 'qr-redirect' ) }
				actions={ saveButton }
			/>
			<PageNotice
				notice={ notice }
				onRemove={ () => setNotice( null ) }
			/>
			{ conflicts.length > 0 && (
				<Notice
					status="warning"
					onRemove={ () => setConflicts( [] ) }
					className="qr-redirect-notice"
				>
					{ __(
						'Without the prefix, these links share an address with something on the site, and answer first:',
						'qr-redirect'
					) }
					<ul>
						{ conflicts.map( ( c ) => (
							<li key={ c.slug }>
								<code>/{ c.slug }</code> — { c.message }
							</li>
						) ) }
					</ul>
				</Notice>
			) }
			{ ! draft ? (
				<Loading />
			) : (
				<Sections
					sections={ sectionList() }
					label={ __( 'Settings sections', 'qr-redirect' ) }
				>
					{ ( section ) => (
						<>
							{ section === 'links' && (
								<Card title={ __( 'Links', 'qr-redirect' ) }>
									<div className="qr-redirect-fields">
										<TextControl
											{ ...common }
											label={ __(
												'Prefix',
												'qr-redirect'
											) }
											help={ sprintf(
												/* translators: %s: an example link address. */
												__(
													'Empty: links live at the top of the site, beside the pages. With a prefix (e.g. go) they live under it, and can never cover a page. Example: %s',
													'qr-redirect'
												),
												example
											) }
											value={ draft.prefix }
											onChange={ ( prefix ) =>
												set( {
													prefix: prefix.toLowerCase(),
												} )
											}
											placeholder={ __(
												'(none)',
												'qr-redirect'
											) }
										/>
										{ draft.prefix !==
											state.settings.prefix && (
											<Notice
												status="warning"
												isDismissible={ false }
											>
												{ __(
													'QR codes already printed keep the old address: changing the prefix breaks them.',
													'qr-redirect'
												) }
											</Notice>
										) }
										<SelectControl
											{ ...common }
											label={ __(
												'Redirect code for new links',
												'qr-redirect'
											) }
											value={ String(
												draft.default_status
											) }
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
												set( {
													default_status: Number( v ),
												} )
											}
										/>
										<ToggleControl
											__nextHasNoMarginBottom
											label={ __(
												'Recognise links with the language prefix too',
												'qr-redirect'
											) }
											help={
												state.polylang
													? sprintf(
															/* translators: %s: language codes, e.g. "it, en". */ __(
																'With Polylang: /en/qr opens the same link as /qr (languages: %s).',
																'qr-redirect'
															),
															state.languages.join(
																', '
															)
													  )
													: __(
															'Only with Polylang active.',
															'qr-redirect'
													  )
											}
											checked={ draft.language_prefix }
											disabled={
												! state.polylang &&
												! draft.language_prefix
											}
											onChange={ ( language_prefix ) =>
												set( { language_prefix } )
											}
										/>
										<TextControl
											{ ...common }
											type="url"
											label={ __(
												'Fallback address',
												'qr-redirect'
											) }
											help={ __(
												'Where a switched-off link sends people (and, with a prefix, an unknown one). Empty: the site’s normal “page not found”.',
												'qr-redirect'
											) }
											value={ draft.fallback_url }
											onChange={ ( fallback_url ) =>
												set( { fallback_url } )
											}
											placeholder="https://"
										/>
									</div>
								</Card>
							) }

							{ section === 'stats' && (
								<Card
									title={ __(
										'Statistics and privacy',
										'qr-redirect'
									) }
									subtitle={ __(
										'No cookies, no IP stored: the plugin needs no cookie banner. See the suggested text in Settings → Privacy.',
										'qr-redirect'
									) }
								>
									<div className="qr-redirect-fields">
										<ToggleControl
											__nextHasNoMarginBottom
											label={ __(
												'Leave automatic openings out of the statistics',
												'qr-redirect'
											) }
											help={ __(
												'Link previews, search engines, prefetches and scripts are still recorded, and counted apart.',
												'qr-redirect'
											) }
											checked={ draft.exclude_bots }
											onChange={ ( exclude_bots ) =>
												set( { exclude_bots } )
											}
										/>
										<SelectControl
											{ ...common }
											label={ __(
												'Keep openings for',
												'qr-redirect'
											) }
											value={ String(
												draft.retention_months
											) }
											options={ [
												1, 3, 6, 12, 13, 24, 36,
											].map( ( m ) => ( {
												value: String( m ),
												label: sprintf(
													/* translators: %d: months. */ __(
														'%d months',
														'qr-redirect'
													),
													m
												),
											} ) ) }
											onChange={ ( v ) =>
												set( {
													retention_months:
														Number( v ),
												} )
											}
										/>
										<TextControl
											{ ...common }
											label={ __(
												'Header with the visitor’s IP, behind a proxy',
												'qr-redirect'
											) }
											help={ __(
												'Only if the site is behind Cloudflare or another proxy: e.g. CF-Connecting-IP. Empty: the connection’s address (REMOTE_ADDR). Anyone can send a header, so name one only if the proxy always sets it. The IP is never stored.',
												'qr-redirect'
											) }
											value={ draft.ip_header }
											onChange={ ( ip_header ) =>
												set( { ip_header } )
											}
											placeholder="CF-Connecting-IP"
										/>
										<TextControl
											{ ...common }
											label={ __(
												'Header with the country',
												'qr-redirect'
											) }
											help={ __(
												'Two letters set by the proxy (Cloudflare: CF-IPCountry). Empty: no country.',
												'qr-redirect'
											) }
											value={ draft.country_header }
											onChange={ ( country_header ) =>
												set( { country_header } )
											}
										/>
									</div>
								</Card>
							) }

							{ section === 'webhook' && (
								<Card
									title={ __( 'Webhook', 'qr-redirect' ) }
									subtitle={ __(
										'After every counted opening, a POST with its anonymous data (JSON) to another service, e.g. your analytics. Without waiting for an answer, and without retries.',
										'qr-redirect'
									) }
								>
									<div className="qr-redirect-fields">
										<TextControl
											{ ...common }
											type="url"
											label={ __(
												'Address',
												'qr-redirect'
											) }
											value={ draft.webhook_url }
											onChange={ ( webhook_url ) =>
												set( { webhook_url } )
											}
											placeholder="https://"
										/>
										<TextControl
											{ ...common }
											label={ __(
												'Secret',
												'qr-redirect'
											) }
											help={ __(
												'Signs each request: X-QR-Redirect-Signature: sha256=HMAC of the body with this secret.',
												'qr-redirect'
											) }
											value={ draft.webhook_secret }
											onChange={ ( webhook_secret ) =>
												set( { webhook_secret } )
											}
										/>
									</div>
								</Card>
							) }

							{ section === 'cache' && <Verify /> }

							{ section === 'data' && (
								<Card title={ __( 'Data', 'qr-redirect' ) }>
									<div className="qr-redirect-fields">
										<ToggleControl
											__nextHasNoMarginBottom
											label={ __(
												'Delete links and statistics when the plugin is deleted',
												'qr-redirect'
											) }
											help={ __(
												'Off: deleting the plugin keeps them, so printed QR codes work again after a reinstall.',
												'qr-redirect'
											) }
											checked={ draft.delete_data }
											onChange={ ( delete_data ) =>
												set( { delete_data } )
											}
										/>
										<p className="qr-redirect-hint">
											{ sprintf(
												/* translators: %s: version. */ __(
													'QR Redirect %s',
													'qr-redirect'
												),
												state.version
											) }
										</p>
									</div>
								</Card>
							) }
						</>
					) }
				</Sections>
			) }
		</div>
	);
}
