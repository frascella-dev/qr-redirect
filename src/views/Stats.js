/**
 * Statistics: for one link (?link=ID) or all of them, over 7 days, 30 days, 12 months or a
 * period of your choice.
 *
 *   filters      period first, then the link: one row, scoping everything below
 *   totals       openings and visitors against the period before, automatic and repeats
 *   over time    openings and unique visitors per day, as a chart or a table
 *   breakdowns   links, where people came from, which QR, devices, systems, browsers,
 *                countries, languages: ranked bars, one hue, the tail folded into "Other"
 */
import { useEffect, useState } from '@wordpress/element';
import { Button, SelectControl, TextControl } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';

import {
	config,
	dayLabel,
	errorMessage,
	formatNumber,
	get,
	isoDay,
	pageUrl,
	restUrl,
} from '../api';
import {
	Badge,
	Card,
	Copy,
	Empty,
	Header,
	Loading,
	PageNotice,
	common,
} from '../components';
import Chart, { ChartTable, series } from './Chart';

const ROWS = 6;

const periods = () => [
	[ '7', __( '7 days', 'qr-redirect' ) ],
	[ '30', __( '30 days', 'qr-redirect' ) ],
	[ '365', __( '12 months', 'qr-redirect' ) ],
	[ 'custom', __( 'Custom', 'qr-redirect' ) ],
];

const breakdownTitles = () => ( {
	referrer_host: __( 'Came from', 'qr-redirect' ),
	src: __( 'QR (src)', 'qr-redirect' ),
	device: __( 'Device', 'qr-redirect' ),
	os: __( 'System', 'qr-redirect' ),
	browser: __( 'Browser', 'qr-redirect' ),
	country: __( 'Country', 'qr-redirect' ),
	lang: __( 'Language', 'qr-redirect' ),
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
		if ( column === 'country' || column === 'lang' ) {
			const name =
				new Intl.DisplayNames(
					[ document.documentElement.lang || 'en' ],
					{
						type: column === 'country' ? 'region' : 'language',
					}
				).of( value ) || value;
			// "italiano" → "Italiano": a row label starts with a capital.
			return name.charAt( 0 ).toLocaleUpperCase() + name.slice( 1 );
		}
	} catch ( e ) {}
	return value;
}

/** Ranked rows, each bar its share of the total; past ROWS, one row for all the others. */
function Bars( { rows, total } ) {
	const shown = rows.slice( 0, ROWS );
	const rest = Math.max(
		0,
		total - shown.reduce( ( s, r ) => s + r.hits, 0 )
	);
	const list =
		rest > 0 && rows.length > ROWS
			? [
					...shown,
					{
						key: '__other',
						label: __( 'All the others', 'qr-redirect' ),
						hits: rest,
					},
			  ]
			: shown;
	return (
		<ul className="qr-redirect-bars">
			{ list.map( ( r ) => (
				<li key={ r.key }>
					<span className="qr-redirect-bars__label" title={ r.label }>
						{ r.href ? (
							<a href={ r.href }>{ r.label }</a>
						) : (
							r.label
						) }
					</span>
					<span className="qr-redirect-bars__value">
						<strong>{ formatNumber( r.hits ) }</strong>{ ' ' }
						{ Math.round(
							( r.hits / Math.max( 1, total ) ) * 100
						) }
						%
					</span>
					<span
						className="qr-redirect-bars__track"
						aria-hidden="true"
					>
						<span
							className="qr-redirect-bars__fill"
							style={ {
								width: `${
									( r.hits / Math.max( 1, total ) ) * 100
								}%`,
							} }
						/>
					</span>
				</li>
			) ) }
		</ul>
	);
}

/** A total, and how it compares with the same number of days before. */
function Tile( { label, value, previous, days, note } ) {
	let delta = null;
	if ( previous !== undefined && previous !== null ) {
		const before = sprintf(
			/* translators: %d: number of days. */ _n(
				'the day before',
				'the %d days before',
				days,
				'qr-redirect'
			),
			days
		);
		if ( previous === 0 ) {
			delta = (
				<span className="qr-redirect-stat__note">
					{ value === 0
						? sprintf(
								/* translators: %s: "the 30 days before". */ __(
									'None in %s either',
									'qr-redirect'
								),
								before
						  )
						: sprintf(
								/* translators: %s: "the 30 days before". */ __(
									'None in %s',
									'qr-redirect'
								),
								before
						  ) }
				</span>
			);
		} else {
			const pct = Math.round( ( ( value - previous ) / previous ) * 100 );
			let tone = 'neutral';
			let arrow = '';
			if ( pct > 0 ) {
				tone = 'good';
				arrow = '↑ +';
			} else if ( pct < 0 ) {
				tone = 'bad';
				arrow = '↓ ';
			}
			delta = (
				<span className="qr-redirect-stat__note">
					<Badge tone={ tone }>{ arrow + pct + '%' }</Badge>{ ' ' }
					{ sprintf(
						/* translators: 1: a number, 2: "the 30 days before". */ __(
							'%1$s in %2$s',
							'qr-redirect'
						),
						formatNumber( previous ),
						before
					) }
				</span>
			);
		}
	}
	return (
		<div className="qr-redirect-stat">
			<span className="qr-redirect-stat__label">{ label }</span>
			<span className="qr-redirect-stat__value">
				{ formatNumber( value ) }
			</span>
			{ delta ||
				( note && (
					<span className="qr-redirect-stat__note">{ note }</span>
				) ) }
		</div>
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
	const [ busy, setBusy ] = useState( false );
	const [ asTable, setAsTable ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const range =
		period === 'custom'
			? custom
			: { from: isoDay( -( Number( period ) - 1 ) ), to: isoDay( 0 ) };
	// Past three months a point per day is noise: one per week.
	const days =
		Math.round(
			( new Date( range.to ) - new Date( range.from ) ) / 86400000
		) + 1;
	const group = days > 92 ? 'week' : 'day';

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
		// The previous numbers stay, faded, while the new ones load: no jump.
		setBusy( true );
		get( linkId ? `/links/${ linkId }/stats` : '/stats', {
			...range,
			group,
		} )
			.then( setData, ( e ) =>
				setNotice( { status: 'error', text: errorMessage( e ) } )
			)
			.finally( () => setBusy( false ) );
		window.history.replaceState(
			{},
			'',
			linkId ? pageUrl( 'stats', { link: linkId } ) : pageUrl( 'stats' )
		);
	}, [ linkId, period, custom.from, custom.to ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const totals = data?.totals;
	const link = data?.link;
	const short = { day: 'numeric', month: 'short', year: 'numeric' };
	const rangeLabel =
		data &&
		`${ dayLabel( data.from, short ) } – ${ dayLabel( data.to, short ) }`;

	const cards = [];
	if ( data && ! link && data.top_links.length > 0 ) {
		cards.push( [
			'links',
			__( 'Links', 'qr-redirect' ),
			data.top_links.map( ( t ) => ( {
				key: String( t.id ),
				label: '/' + ( t.slug || '—' ),
				hits: t.hits,
				href: pageUrl( 'stats', { link: t.id } ),
			} ) ),
		] );
	}
	if ( data ) {
		Object.entries( breakdownTitles() ).forEach( ( [ column, title ] ) => {
			cards.push( [
				column,
				title,
				data.breakdowns[ column ].map( ( r ) => ( {
					key: r.value ?? '—',
					label: valueLabel( column, r.value ),
					hits: r.hits,
				} ) ),
			] );
		} );
	}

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

			<div className="qr-redirect-stats-filters">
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
					<div className="qr-redirect-stats-filters__dates">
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
						<span aria-hidden="true">–</span>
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
					</div>
				) }
				<SelectControl
					{ ...common }
					className="qr-redirect-stats-filters__link"
					hideLabelFromVision
					label={ __( 'Link', 'qr-redirect' ) }
					value={ String( linkId ) }
					options={ [
						{ value: '0', label: __( 'All links', 'qr-redirect' ) },
						...links.map( ( l ) => ( {
							value: String( l.id ),
							label: '/' + l.slug,
						} ) ),
					] }
					onChange={ ( v ) => setLinkId( Number( v ) ) }
				/>
				{ rangeLabel && (
					<span className="qr-redirect-stats-filters__range">
						{ rangeLabel }
					</span>
				) }
			</div>

			{ ! data ? (
				<Loading />
			) : (
				<div
					className={
						'qr-redirect-stats' + ( busy ? ' is-busy' : '' )
					}
				>
					{ link && (
						<p className="qr-redirect-stats__link">
							<code>
								{ link.short_url.replace( /^https?:\/\//, '' ) }
							</code>
							<span aria-hidden="true">→</span>
							<span
								className="qr-redirect-stats__target"
								title={ link.target_url }
							>
								{ link.target_url }
							</span>
							<Copy
								text={ link.short_url }
								size="small"
								variant="tertiary"
							/>
						</p>
					) }

					<div className="qr-redirect-kpis">
						<Tile
							label={ __( 'Openings', 'qr-redirect' ) }
							value={ totals.hits }
							previous={ data.previous?.hits }
							days={ data.days }
						/>
						<Tile
							label={ __( 'Unique visitors', 'qr-redirect' ) }
							value={ totals.visitors }
							previous={ data.previous?.visitors }
							days={ data.days }
						/>
						<Tile
							label={
								data.exclude_bots
									? __(
											'Automatic openings left out',
											'qr-redirect'
									  )
									: __(
											'Automatic openings included',
											'qr-redirect'
									  )
							}
							value={ totals.automatic }
							note={ __(
								'Link previews (WhatsApp, Telegram…), search engines, prefetches, scripts.',
								'qr-redirect'
							) }
						/>
						<Tile
							label={ __(
								'Repeated scans merged',
								'qr-redirect'
							) }
							value={ totals.repeats }
							note={ __(
								'The same person on the same link within 30 seconds counts once.',
								'qr-redirect'
							) }
						/>
					</div>

					<Card
						className="qr-redirect-over-time"
						title={ __(
							'Openings and unique visitors',
							'qr-redirect'
						) }
						subtitle={
							data.group === 'week'
								? __(
										'Per week. Unique visitors are counted day by day and added up: the same person on two days is two.',
										'qr-redirect'
								  )
								: __(
										'Per day. Unique visitors are counted day by day: the same person on two days is two.',
										'qr-redirect'
								  )
						}
						actions={
							<div className="qr-redirect-over-time__actions">
								<ul className="qr-redirect-legend">
									{ series().map( ( s ) => (
										<li key={ s.key }>
											<span
												className={ `qr-redirect-chart__key ${ s.className }` }
												aria-hidden="true"
											/>
											{ s.label }
										</li>
									) ) }
								</ul>
								<Button
									variant="tertiary"
									size="small"
									onClick={ () => setAsTable( ! asTable ) }
									aria-pressed={ asTable }
								>
									{ asTable
										? __( 'Show chart', 'qr-redirect' )
										: __( 'Show table', 'qr-redirect' ) }
								</Button>
							</div>
						}
					>
						{ totals.hits === 0 && totals.automatic === 0 && (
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
						) }
						{ ( totals.hits > 0 || totals.automatic > 0 ) &&
							asTable && (
								<ChartTable
									data={ data.series }
									group={ data.group }
								/>
							) }
						{ ( totals.hits > 0 || totals.automatic > 0 ) &&
							! asTable && (
								<Chart
									data={ data.series }
									group={ data.group }
								/>
							) }
					</Card>

					{ totals.hits > 0 && (
						<div className="qr-redirect-breakdowns">
							{ cards.map( ( [ key, title, rows ] ) => (
								<Card key={ key } title={ title }>
									{ rows.length === 0 ? (
										<p className="qr-redirect-hint">
											{ __(
												'Nothing yet.',
												'qr-redirect'
											) }
										</p>
									) : (
										<Bars
											rows={ rows }
											total={ totals.hits }
										/>
									) }
								</Card>
							) ) }
						</div>
					) }
				</div>
			) }
		</div>
	);
}
