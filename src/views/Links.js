/**
 * Links: every short link with its destination, code, state and openings. Search, a filter
 * by state, actions per row and on several rows at once. Read-only for people who may only
 * see the statistics.
 */
import { useEffect, useState } from '@wordpress/element';
import {
	Button,
	Dropdown,
	MenuGroup,
	MenuItem,
	TextControl,
} from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	config,
	del,
	errorMessage,
	formatAgo,
	formatDate,
	formatNumber,
	get,
	pageUrl,
	patch,
	post,
	restUrl,
} from '../api';
import {
	Badge,
	Card,
	Confirm,
	Copy,
	Empty,
	Header,
	Loading,
	PageNotice,
	Pager,
	common,
} from '../components';

const PER_PAGE = 50;

const stateFilters = () => [
	[ '', __( 'All', 'qr-redirect' ), 'all' ],
	[ 'active', __( 'Active', 'qr-redirect' ), 'active' ],
	[ 'inactive', __( 'Off', 'qr-redirect' ), 'inactive' ],
];

export default function Links() {
	const [ search, setSearch ] = useState( '' );
	const [ applied, setApplied ] = useState( { search: '', status: '' } );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ selected, setSelected ] = useState( [] );
	const [ notice, setNotice ] = useState( null );
	const [ confirm, setConfirm ] = useState( null ); // { ids, title }
	const [ busy, setBusy ] = useState( false );
	const manage = !! config.canManage;

	const load = () =>
		get( '/links', { ...applied, page, per_page: PER_PAGE } ).then(
			( r ) => {
				setData( r );
				setSelected( ( s ) =>
					s.filter( ( id ) => r.items.some( ( l ) => l.id === id ) )
				);
			},
			( e ) => setNotice( { status: 'error', text: errorMessage( e ) } )
		);
	useEffect( () => {
		load();
	}, [ page, applied ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const filter = ( next ) => {
		setPage( 1 );
		setApplied( next );
	};

	const toggle = ( link ) =>
		patch( `/links/${ link.id }`, { is_active: ! link.is_active } ).then(
			( l ) => {
				setNotice( {
					status: 'success',
					text: l.is_active
						? sprintf(
								/* translators: %s: short link address. */ __(
									'%s is active again.',
									'qr-redirect'
								),
								l.short_url
						  )
						: sprintf(
								/* translators: %s: short link address. */ __(
									'%s is off: it no longer redirects.',
									'qr-redirect'
								),
								l.short_url
						  ),
				} );
				load();
			},
			( e ) => setNotice( { status: 'error', text: errorMessage( e ) } )
		);

	const bulk = ( action, ids ) => {
		setBusy( true );
		const request =
			ids.length === 1 && action === 'delete'
				? del( `/links/${ ids[ 0 ] }` ).then( () => ( { done: ids } ) )
				: post( '/links/bulk', { action, ids } );
		request
			.then(
				( r ) => {
					const n = r.done.length;
					const text = {
						/* translators: %d: number of links. */
						activate: _n(
							'%d link activated.',
							'%d links activated.',
							n,
							'qr-redirect'
						),
						/* translators: %d: number of links. */
						deactivate: _n(
							'%d link switched off.',
							'%d links switched off.',
							n,
							'qr-redirect'
						),
						/* translators: %d: number of links. */
						delete: _n(
							'%d link deleted, with its statistics.',
							'%d links deleted, with their statistics.',
							n,
							'qr-redirect'
						),
					}[ action ];
					setNotice( {
						status: 'success',
						text: sprintf( text, n ),
					} );
					setSelected( [] );
					load();
				},
				( e ) =>
					setNotice( { status: 'error', text: errorMessage( e ) } )
			)
			.finally( () => {
				setBusy( false );
				setConfirm( null );
			} );
	};

	const askDelete = ( ids, slug ) =>
		setConfirm( {
			ids,
			title: slug
				? sprintf(
						/* translators: %s: short link address. */ __(
							'Delete %s?',
							'qr-redirect'
						),
						slug
				  )
				: sprintf(
						/* translators: %d: number of links. */ _n(
							'Delete %d link?',
							'Delete %d links?',
							ids.length,
							'qr-redirect'
						),
						ids.length
				  ),
		} );

	const pages = data ? Math.max( 1, Math.ceil( data.total / PER_PAGE ) ) : 1;
	const allChecked =
		data &&
		data.items.length > 0 &&
		data.items.every( ( l ) => selected.includes( l.id ) );
	const counts = data?.counts || {};

	return (
		<div className="qr-redirect-app">
			<Header
				view="links"
				title={ __( 'Links', 'qr-redirect' ) }
				actions={
					manage && (
						<Button variant="primary" href={ pageUrl( 'edit' ) }>
							{ __( 'Add link', 'qr-redirect' ) }
						</Button>
					)
				}
			/>
			<PageNotice
				notice={ notice }
				onRemove={ () => setNotice( null ) }
			/>

			<div className="qr-redirect-toolbar">
				<div
					className="qr-redirect-filters"
					role="tablist"
					aria-label={ __( 'State', 'qr-redirect' ) }
				>
					{ stateFilters().map( ( [ key, label, count ] ) => (
						<button
							key={ key || 'all' }
							type="button"
							role="tab"
							aria-selected={ applied.status === key }
							className={
								'qr-redirect-filter' +
								( applied.status === key ? ' is-active' : '' )
							}
							onClick={ () =>
								filter( { ...applied, status: key } )
							}
						>
							{ label }
							{ data && (
								<Badge>
									{ formatNumber( counts[ count ] ) }
								</Badge>
							) }
						</button>
					) ) }
				</div>
				<div className="qr-redirect-toolbar__search">
					<TextControl
						{ ...common }
						hideLabelFromVision
						label={ __( 'Search links', 'qr-redirect' ) }
						placeholder={ __(
							'Slug or destination',
							'qr-redirect'
						) }
						value={ search }
						onChange={ setSearch }
						onKeyDown={ ( e ) =>
							e.key === 'Enter' &&
							filter( { ...applied, search } )
						}
					/>
					<Button
						variant="secondary"
						__next40pxDefaultSize
						onClick={ () => filter( { ...applied, search } ) }
					>
						{ __( 'Search', 'qr-redirect' ) }
					</Button>
				</div>
			</div>

			<Card flush>
				{ ! data && <Loading /> }
				{ data &&
					data.items.length === 0 &&
					( applied.search || applied.status ? (
						<Empty title={ __( 'No link matches', 'qr-redirect' ) }>
							{ __(
								'Try another word, or show all links.',
								'qr-redirect'
							) }
						</Empty>
					) : (
						<Empty
							title={ __( 'No short links yet', 'qr-redirect' ) }
							action={
								manage && (
									<Button
										variant="primary"
										href={ pageUrl( 'edit' ) }
									>
										{ __(
											'Create the first link',
											'qr-redirect'
										) }
									</Button>
								)
							}
						>
							{ __(
								'A short link like yoursite.com/qr sends people where you choose, and you can change where at any time — even after the QR code is printed.',
								'qr-redirect'
							) }
						</Empty>
					) ) }
				{ data && data.items.length > 0 && (
					<>
						{ manage && selected.length > 0 && (
							<div className="qr-redirect-bulk">
								<span>
									{ sprintf(
										/* translators: %d: number of selected links. */ _n(
											'%d selected',
											'%d selected',
											selected.length,
											'qr-redirect'
										),
										selected.length
									) }
								</span>
								<Button
									variant="secondary"
									size="compact"
									disabled={ busy }
									onClick={ () =>
										bulk( 'activate', selected )
									}
								>
									{ __( 'Activate', 'qr-redirect' ) }
								</Button>
								<Button
									variant="secondary"
									size="compact"
									disabled={ busy }
									onClick={ () =>
										bulk( 'deactivate', selected )
									}
								>
									{ __( 'Switch off', 'qr-redirect' ) }
								</Button>
								<Button
									variant="secondary"
									size="compact"
									isDestructive
									disabled={ busy }
									onClick={ () => askDelete( selected ) }
								>
									{ __( 'Delete', 'qr-redirect' ) }
								</Button>
							</div>
						) }
						<table className="qr-redirect-table qr-redirect-links">
							<thead>
								<tr>
									{ manage && (
										<th className="is-check">
											<input
												type="checkbox"
												aria-label={ __(
													'Select all',
													'qr-redirect'
												) }
												checked={ !! allChecked }
												onChange={ () =>
													setSelected(
														allChecked
															? []
															: data.items.map(
																	( l ) =>
																		l.id
															  )
													)
												}
											/>
										</th>
									) }
									<th>
										{ __( 'Short link', 'qr-redirect' ) }
									</th>
									<th>{ __( 'Code', 'qr-redirect' ) }</th>
									<th>{ __( 'State', 'qr-redirect' ) }</th>
									<th className="is-number">
										{ __( 'Openings', 'qr-redirect' ) }
									</th>
									<th className="is-number">
										{ __( 'Last 30 days', 'qr-redirect' ) }
									</th>
									<th>
										{ __( 'Last opened', 'qr-redirect' ) }
									</th>
									<th className="is-actions">
										<span className="screen-reader-text">
											{ __( 'Actions', 'qr-redirect' ) }
										</span>
									</th>
								</tr>
							</thead>
							<tbody>
								{ data.items.map( ( link ) => (
									<tr
										key={ link.id }
										className={
											link.is_active ? '' : 'is-inactive'
										}
									>
										{ manage && (
											<td className="is-check">
												<input
													type="checkbox"
													aria-label={ sprintf(
														/* translators: %s: slug. */ __(
															'Select %s',
															'qr-redirect'
														),
														link.slug
													) }
													checked={ selected.includes(
														link.id
													) }
													onChange={ () =>
														setSelected(
															selected.includes(
																link.id
															)
																? selected.filter(
																		(
																			id
																		) =>
																			id !==
																			link.id
																  )
																: [
																		...selected,
																		link.id,
																  ]
														)
													}
												/>
											</td>
										) }
										<td>
											<span className="qr-redirect-links__short">
												<a
													className="qr-redirect-table__primary"
													href={
														manage
															? pageUrl( 'edit', {
																	link: link.id,
															  } )
															: pageUrl(
																	'stats',
																	{
																		link: link.id,
																	}
															  )
													}
												>
													{ link.short_url.replace(
														/^https?:\/\//,
														''
													) }
												</a>
												<Copy
													text={ link.short_url }
													size="small"
													variant="tertiary"
												/>
											</span>
											<span
												className="qr-redirect-links__target"
												title={ link.target_url }
											>
												→ { link.target_url }
											</span>
										</td>
										<td>{ link.status_code }</td>
										<td>
											{ link.is_active ? (
												<Badge tone="good">
													{ __(
														'Active',
														'qr-redirect'
													) }
												</Badge>
											) : (
												<Badge>
													{ __(
														'Off',
														'qr-redirect'
													) }
												</Badge>
											) }
										</td>
										<td className="is-number">
											{ formatNumber( link.hits_total ) }
										</td>
										<td className="is-number">
											{ formatNumber( link.hits_30d ) }
										</td>
										<td
											title={
												link.last_hit_at
													? formatDate(
															link.last_hit_at
													  )
													: undefined
											}
										>
											{ link.last_hit_at
												? formatAgo( link.last_hit_at )
												: '—' }
										</td>
										<td className="is-actions">
											<div className="qr-redirect-buttons">
												<Button
													variant="tertiary"
													size="small"
													href={ pageUrl( 'stats', {
														link: link.id,
													} ) }
												>
													{ __(
														'Statistics',
														'qr-redirect'
													) }
												</Button>
												<Dropdown
													popoverProps={ {
														placement: 'bottom-end',
													} }
													renderToggle={ ( {
														isOpen,
														onToggle,
													} ) => (
														<Button
															size="small"
															icon="ellipsis"
															label={ __(
																'More actions',
																'qr-redirect'
															) }
															onClick={ onToggle }
															aria-expanded={
																isOpen
															}
														/>
													) }
													renderContent={ ( {
														onClose,
													} ) => (
														<>
															<MenuGroup>
																{ manage && (
																	<MenuItem
																		href={ pageUrl(
																			'edit',
																			{
																				link: link.id,
																			}
																		) }
																	>
																		{ __(
																			'Edit',
																			'qr-redirect'
																		) }
																	</MenuItem>
																) }
																<MenuItem
																	href={ restUrl(
																		`/links/${ link.id }/qr`,
																		{
																			format: 'svg',
																			download: 1,
																		}
																	) }
																>
																	{ __(
																		'Download QR (SVG)',
																		'qr-redirect'
																	) }
																</MenuItem>
																{ config.png && (
																	<MenuItem
																		href={ restUrl(
																			`/links/${ link.id }/qr`,
																			{
																				format: 'png',
																				download: 1,
																			}
																		) }
																	>
																		{ __(
																			'Download QR (PNG)',
																			'qr-redirect'
																		) }
																	</MenuItem>
																) }
															</MenuGroup>
															{ manage && (
																<MenuGroup>
																	<MenuItem
																		onClick={ () => {
																			onClose();
																			toggle(
																				link
																			);
																		} }
																	>
																		{ link.is_active
																			? __(
																					'Switch off',
																					'qr-redirect'
																			  )
																			: __(
																					'Activate',
																					'qr-redirect'
																			  ) }
																	</MenuItem>
																	<MenuItem
																		isDestructive
																		onClick={ () => {
																			onClose();
																			askDelete(
																				[
																					link.id,
																				],
																				'/' +
																					link.slug
																			);
																		} }
																	>
																		{ __(
																			'Delete',
																			'qr-redirect'
																		) }
																	</MenuItem>
																</MenuGroup>
															) }
														</>
													) }
												/>
											</div>
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					</>
				) }
				{ data && (
					<Pager page={ page } pages={ pages } onChange={ setPage } />
				) }
			</Card>

			{ confirm && (
				<Confirm
					title={ confirm.title }
					confirmLabel={ __( 'Delete', 'qr-redirect' ) }
					busy={ busy }
					onCancel={ () => setConfirm( null ) }
					onConfirm={ () => bulk( 'delete', confirm.ids ) }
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
