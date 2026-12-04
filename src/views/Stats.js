/**
 * Statistics: for one link (?link=ID) or all of them, over 7 days, 30 days, 12 months or a
 * period of your choice. Openings and unique visitors per day, where people came from, and
 * the automatic openings left out. Export as CSV.
 */
import { useEffect, useState } from '@wordpress/element';
import { Button, SelectControl, TextControl } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import {
	config,
	errorMessage,
	formatNumber,
	get,
	isoDay,
	pageUrl,
	restUrl,
} from '../api';
import {
	Card,
	Empty,
	Header,
	Loading,
	PageNotice,
	common,
} from '../components';
import Chart from './Chart';

const periods = () => [
	[ '7', __( '7 days', 'qr-redirect' ) ],
	[ '30', __( '30 days', 'qr-redirect' ) ],
	[ '365', __( '12 months', 'qr-redirect' ) ],
	[ 'custom', __( 'Custom', 'qr-redirect' ) ],
];

const breakdownTitles = () => ( {
	device: __( 'Device', 'qr-redirect' ),
	os: __( 'System', 'qr-redirect' ),
	browser: __( 'Browser', 'qr-redirect' ),
	referrer_host: __( 'Came from', 'qr-redirect' ),
	country: __( 'Country', 'qr-redirect' ),
	lang: __( 'Language', 'qr-redirect' ),
	src: __( 'QR (src)', 'qr-redirect' ),
} );

/** Words for stored values: devices, unknowns, countries and languages by name. */
function valueLabel( column, value ) {
	if ( value === null || value === 'other' ) {
		return (
			{
				referrer_host: __( 'Direct (QR, typed, app)', 'qr-redirect' ),
				src: __( 'Without src', 'qr-redirect' ),
				country: __( 'Unknown', 'qr-redirect' ),
				lang: __( 'Unknown', 'qr-redirect' ),
			}[ column ] || __( 'Other', 'qr-redirect' )
		);
	}
	if ( column === 'device' ) {
		return (
			{
				mobile: __( 'Phone', 'qr-redirect' ),
				tablet: __( 'Tablet', 'qr-redirect' ),
				desktop: __( 'Computer', 'qr-redirect' ),
			}[ value ] || value
		);
	}
	try {
		if ( column === 'country' ) {
			return (
				new Intl.DisplayNames(
					[ document.documentElement.lang || 'en' ],
					{ type: 'region' }
				).of( value ) || value
			);
		}
		if ( column === 'lang' ) {
			return (
				new Intl.DisplayNames(
					[ document.documentElement.lang || 'en' ],
					{ type: 'language' }
				).of( value ) || value
			);
		}
	} catch ( e ) {}
	return value;
}

function Breakdown( { column, rows, total } ) {
	return (
		<Card title={ breakdownTitles()[ column ] }>
			{ rows.length === 0 ? (
				<p className="qr-redirect-hint">
					{ __( 'Nothing yet.', 'qr-redirect' ) }
				</p>
			) : (
				<ul className="qr-redirect-bars">
					{ rows.map( ( r ) => (
						<li key={ r.value ?? '—' }>
							<span className="qr-redirect-bars__label">
								{ valueLabel( column, r.value ) }
							</span>
							<span className="qr-redirect-bars__value">
								{ formatNumber( r.hits ) } ·{ ' ' }
								{ Math.round(
									( r.hits / Math.max( 1, total ) ) * 100
								) }
								%
							</span>
							<span className="qr-redirect-bars__track">
								<span
									className="qr-redirect-bars__fill"
									style={ {
										width: `${
											( r.hits /
												Math.max(
													1,
													rows[ 0 ].hits
												) ) *
											100
										}%`,
									} }
								/>
							</span>
						</li>
					) ) }
				</ul>
			) }
		</Card>
	);
}

export default function Stats() {
	const params = new URLSearchParams( window.location.search );
	const [ linkId, setLinkId ] = useState(
		Number( params.get( 'link' ) ) || 0
	);
	const [ links, setLinks ] = useState( [] );
	const [ period, setPeriod ] = useState( '30' );
	const [ custom, setCustom ] = useState( {
		from: isoDay( -29 ),
		to: isoDay( 0 ),
	} );
	const [ data, setData ] = useState( null );
	const [ notice, setNotice ] = useState( null );

	const range =
		period === 'custom'
			? custom
			: { from: isoDay( -( Number( period ) - 1 ) ), to: isoDay( 0 ) };

	useEffect( () => {
		get( '/links', { per_page: 200, orderby: 'slug', order: 'asc' } ).then(
			( r ) => setLinks( r.items ),
			() => {}
		);
	}, [] );

	useEffect( () => {
		if (
			period === 'custom' &&
			( ! custom.from || ! custom.to || custom.from > custom.to )
		) {
			return;
		}
		setData( null );
		get( linkId ? `/links/${ linkId }/stats` : '/stats', range ).then(
			setData,
			( e ) => setNotice( { status: 'error', text: errorMessage( e ) } )
		);
		window.history.replaceState(
			{},
			'',
			linkId ? pageUrl( 'stats', { link: linkId } ) : pageUrl( 'stats' )
		);
	}, [ linkId, period, custom.from, custom.to ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const totals = data?.totals;
	const link = data?.link;

	return (
		<div className="qr-redirect-app">
			<Header
				view="stats"
				title={
					link
						? sprintf(
								/* translators: %s: short link address. */ __(
									'Statistics of %s',
									'qr-redirect'
								),
								link.short_url.replace( /^https?:\/\//, '' )
						  )
						: __( 'Statistics', 'qr-redirect' )
				}
				actions={
					<>
						{ link && config.canManage && (
							<Button
								variant="tertiary"
								href={ pageUrl( 'edit', { link: link.id } ) }
							>
								{ __( 'Edit link', 'qr-redirect' ) }
							</Button>
						) }
						<Button
							variant="secondary"
							href={ restUrl( '/stats/export', {
								...range,
								link: linkId || '',
							} ) }
						>
							{ __( 'Export CSV', 'qr-redirect' ) }
						</Button>
					</>
				}
			/>
			<PageNotice
				notice={ notice }
				onRemove={ () => setNotice( null ) }
			/>

			<div className="qr-redirect-toolbar">
				<div className="qr-redirect-period">
					<div
						className="qr-redirect-filters"
						role="tablist"
						aria-label={ __( 'Period', 'qr-redirect' ) }
					>
						{ periods().map( ( [ key, label ] ) => (
							<button
								key={ key }
								type="button"
								role="tab"
								aria-selected={ period === key }
								className={
									'qr-redirect-filter' +
									( period === key ? ' is-active' : '' )
								}
								onClick={ () => setPeriod( key ) }
							>
								{ label }
							</button>
						) ) }
					</div>
					{ period === 'custom' && (
						<>
							<TextControl
								{ ...common }
								type="date"
								label={ __( 'From', 'qr-redirect' ) }
								hideLabelFromVision
								value={ custom.from }
								max={ custom.to }
								onChange={ ( from ) =>
									setCustom( { ...custom, from } )
								}
							/>
							<TextControl
								{ ...common }
								type="date"
								label={ __( 'To', 'qr-redirect' ) }
								hideLabelFromVision
								value={ custom.to }
								min={ custom.from }
								onChange={ ( to ) =>
									setCustom( { ...custom, to } )
								}
							/>
						</>
					) }
				</div>
				<div className="qr-redirect-toolbar__search">
					<SelectControl
						{ ...common }
						hideLabelFromVision
						label={ __( 'Link', 'qr-redirect' ) }
						value={ String( linkId ) }
						options={ [
							{
								value: '0',
								label: __( 'All links', 'qr-redirect' ),
							},
							...links.map( ( l ) => ( {
								value: String( l.id ),
								label: '/' + l.slug,
							} ) ),
						] }
						onChange={ ( v ) => setLinkId( Number( v ) ) }
					/>
				</div>
			</div>

			{ ! data ? (
				<Loading />
			) : (
				<>
					<div className="qr-redirect-dashboard">
						<div className="qr-redirect-stat is-accent">
							<span className="qr-redirect-stat__label">
								{ __( 'Openings', 'qr-redirect' ) }
							</span>
							<span className="qr-redirect-stat__value">
								{ formatNumber( totals.hits ) }
							</span>
							<span className="qr-redirect-stat__note">
								{ __(
									'Repeated scans within 30 seconds count once.',
									'qr-redirect'
								) }
							</span>
						</div>
						<div className="qr-redirect-stat">
							<span className="qr-redirect-stat__label">
								{ __( 'Unique visitors', 'qr-redirect' ) }
							</span>
							<span className="qr-redirect-stat__value">
								{ formatNumber( totals.visitors ) }
							</span>
							<span className="qr-redirect-stat__note">
								{ __(
									'Counted day by day: the same person on two days is two.',
									'qr-redirect'
								) }
							</span>
						</div>
						<div className="qr-redirect-stat">
							<span className="qr-redirect-stat__label">
								{ data.exclude_bots
									? __(
											'Automatic openings left out',
											'qr-redirect'
									  )
									: __(
											'Automatic openings included',
											'qr-redirect'
									  ) }
							</span>
							<span className="qr-redirect-stat__value">
								{ formatNumber( totals.automatic ) }
							</span>
							<span className="qr-redirect-stat__note">
								{ __(
									'Link previews (WhatsApp, Telegram…), search engines, prefetches, scripts.',
									'qr-redirect'
								) }
							</span>
						</div>

						<Card
							className="qr-redirect-dashboard__full"
							title={ __( 'Day by day', 'qr-redirect' ) }
						>
							{ totals.hits === 0 && totals.automatic === 0 ? (
								<Empty
									title={ __(
										'No openings in this period',
										'qr-redirect'
									) }
								>
									{ __(
										'Scan the QR code or open the link: the opening shows up here at once.',
										'qr-redirect'
									) }
								</Empty>
							) : (
								<Chart
									data={ data.series }
									group={ data.group }
								/>
							) }
						</Card>

						{ ! link && data.top_links.length > 0 && (
							<Card
								className="qr-redirect-dashboard__full"
								flush
								title={ __( 'Links', 'qr-redirect' ) }
							>
								<table className="qr-redirect-table">
									<tbody>
										{ data.top_links.map( ( t ) => (
											<tr key={ t.id }>
												<td>
													<a
														href="#top"
														onClick={ ( e ) => {
															e.preventDefault();
															setLinkId( t.id );
														} }
													>
														/{ t.slug || '—' }
													</a>
												</td>
												<td className="is-actions">
													{ formatNumber( t.hits ) }
												</td>
											</tr>
										) ) }
									</tbody>
								</table>
							</Card>
						) }

						{ Object.keys( breakdownTitles() ).map( ( column ) => (
							<Breakdown
								key={ column }
								column={ column }
								rows={ data.breakdowns[ column ] }
								total={ totals.hits }
							/>
						) ) }
					</div>
				</>
			) }
		</div>
	);
}
