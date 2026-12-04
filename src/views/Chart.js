/**
 * Openings and unique visitors over time: two lines on one axis (both are counts), drawn
 * at the card's real width so text never scales, with a crosshair that snaps to the
 * nearest day and one tooltip for both series. Keyboard: focus the chart, arrows move.
 * Hand-written SVG, as Agenda's chart: one chart does not justify a library.
 */
import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { dayLabel, formatNumber } from '../api';

const H = 220;
const PAD = { top: 12, right: 16, bottom: 28, left: 40 };

/** Series, in a fixed order: the colour follows the series, never its rank. */
export const series = () => [
	{
		key: 'hits',
		label: __( 'Openings', 'qr-redirect' ),
		className: 'is-hits',
	},
	{
		key: 'visitors',
		label: __( 'Unique visitors', 'qr-redirect' ),
		className: 'is-visitors',
	},
];

/** A clean axis top and its ticks: 0 and three steps of 1, 2, 2.5 or 5 × 10ⁿ. */
function axis( max ) {
	if ( max <= 3 ) {
		return { top: 3, ticks: [ 0, 1, 2, 3 ] };
	}
	const raw = max / 3;
	const pow = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
	const step =
		[ 1, 2, 2.5, 5, 10 ]
			.map( ( m ) => m * pow )
			.find( ( s ) => s >= raw && Number.isInteger( s ) ) ||
		Math.ceil( raw );
	return { top: step * 3, ticks: [ 0, step, step * 2, step * 3 ] };
}

/** A point of the series named: a day, the week starting on it, a month. */
export function pointLabel( iso, group, long ) {
	if ( group === 'month' ) {
		return dayLabel( iso, {
			month: long ? 'long' : 'short',
			year: 'numeric',
		} );
	}
	if ( group === 'week' && long ) {
		return sprintf(
			/* translators: %s: a day, e.g. "Monday 7 December". */ __(
				'week of %s',
				'qr-redirect'
			),
			dayLabel( iso, { day: 'numeric', month: 'long' } )
		);
	}
	return long
		? dayLabel( iso, { weekday: 'long', day: 'numeric', month: 'long' } )
		: dayLabel( iso, { day: 'numeric', month: 'short' } );
}

function useWidth( ref ) {
	const [ width, setWidth ] = useState( 0 );
	useLayoutEffect( () => {
		const node = ref.current;
		if ( ! node ) {
			return;
		}
		setWidth( node.clientWidth );
		const observer = new window.ResizeObserver( ( entries ) =>
			setWidth( Math.floor( entries[ 0 ].contentRect.width ) )
		);
		observer.observe( node );
		return () => observer.disconnect();
	}, [ ref ] );
	return width;
}

export default function Chart( { data, group = 'day' } ) {
	const box = useRef();
	const width = useWidth( box );
	const [ active, setActive ] = useState( null );
	useEffect( () => setActive( null ), [ data ] );

	const n = data.length;
	const innerW = Math.max( 0, width - PAD.left - PAD.right );
	const innerH = H - PAD.top - PAD.bottom;
	const { top, ticks } = axis(
		Math.max( 0, ...data.map( ( d ) => Math.max( d.hits, d.visitors ) ) )
	);
	const x = ( i ) =>
		PAD.left + ( n <= 1 ? innerW / 2 : ( i / ( n - 1 ) ) * innerW );
	const y = ( v ) => PAD.top + innerH - ( v / top ) * innerH;
	const path = ( key ) =>
		data
			.map(
				( d, i ) =>
					`${ i === 0 ? 'M' : 'L' }${ x( i ).toFixed( 1 ) } ${ y(
						d[ key ]
					).toFixed( 1 ) }`
			)
			.join( '' );
	const area =
		n > 1
			? `${ path( 'hits' ) }L${ x( n - 1 ).toFixed( 1 ) } ${ y(
					0
			  ) }L${ x( 0 ).toFixed( 1 ) } ${ y( 0 ) }Z`
			: '';

	// About one x label per 90 px, always the first and the last.
	const every = Math.max(
		1,
		Math.ceil( n / Math.max( 2, Math.floor( innerW / 90 ) ) )
	);
	const xTicks = data
		.map( ( d, i ) => i )
		.filter(
			( i ) =>
				i === n - 1 || ( i % every === 0 && n - 1 - i >= every * 0.6 )
		);

	const pick = ( clientX ) => {
		const rect = box.current.getBoundingClientRect();
		const rel = clientX - rect.left - PAD.left;
		setActive(
			Math.max(
				0,
				Math.min(
					n - 1,
					Math.round( n <= 1 ? 0 : ( rel / innerW ) * ( n - 1 ) )
				)
			)
		);
	};
	const onKey = ( e ) => {
		const moves = { ArrowLeft: -1, ArrowRight: 1, Home: -n, End: n };
		if ( moves[ e.key ] !== undefined ) {
			e.preventDefault();
			setActive( ( a ) =>
				Math.max(
					0,
					Math.min( n - 1, ( a ?? n - 1 ) + moves[ e.key ] )
				)
			);
		}
	};

	const point = active !== null ? data[ active ] : null;
	// Visitors first, so the openings (the main series) stay on top where the lines meet.
	const drawOrder = [ ...series() ].reverse();
	const tipLeft = point
		? Math.min( Math.max( x( active ), 90 ), width - 90 )
		: 0;
	const anchor = ( i ) => {
		if ( n > 1 && i === 0 ) {
			return 'start';
		}
		return n > 1 && i === n - 1 ? 'end' : 'middle';
	};

	return (
		<div className="qr-redirect-chart" ref={ box }>
			{ width > 0 && (
				<svg
					width={ width }
					height={ H }
					role="img"
					tabIndex={ 0 }
					aria-label={ sprintf(
						/* translators: 1: total openings, 2: from (a day), 3: to (a day). */
						__(
							'Openings and unique visitors per day, %2$s to %3$s: %1$s openings in total. Use the arrow keys to read each day.',
							'qr-redirect'
						),
						formatNumber(
							data.reduce( ( s, d ) => s + d.hits, 0 )
						),
						n ? pointLabel( data[ 0 ].day, group, true ) : '',
						n ? pointLabel( data[ n - 1 ].day, group, true ) : ''
					) }
					onPointerMove={ ( e ) => pick( e.clientX ) }
					onPointerLeave={ () => setActive( null ) }
					onKeyDown={ onKey }
					onBlur={ () => setActive( null ) }
				>
					{ ticks.map( ( t ) => (
						<g key={ t }>
							<line
								className={
									'qr-redirect-chart__grid' +
									( t === 0 ? ' is-base' : '' )
								}
								x1={ PAD.left }
								x2={ width - PAD.right }
								y1={ y( t ) }
								y2={ y( t ) }
							/>
							<text
								className="qr-redirect-chart__tick"
								x={ PAD.left - 10 }
								y={ y( t ) }
								dy="0.32em"
								textAnchor="end"
							>
								{ formatNumber( t ) }
							</text>
						</g>
					) ) }
					{ xTicks.map( ( i ) => (
						<text
							key={ i }
							className="qr-redirect-chart__tick"
							x={ x( i ) }
							y={ H - 8 }
							textAnchor={ anchor( i ) }
						>
							{ pointLabel( data[ i ].day, group, false ) }
						</text>
					) ) }
					{ area && (
						<path className="qr-redirect-chart__area" d={ area } />
					) }
					{ drawOrder.map( ( s ) => (
						<path
							key={ s.key }
							className={ `qr-redirect-chart__line ${ s.className }` }
							d={ path( s.key ) }
						/>
					) ) }
					{ point && (
						<line
							className="qr-redirect-chart__cross"
							x1={ x( active ) }
							x2={ x( active ) }
							y1={ PAD.top }
							y2={ y( 0 ) }
						/>
					) }
					{ n > 0 &&
						drawOrder.map( ( s ) => {
							// The hovered day, or (at rest) the last one: where the eye ends.
							const i = point ? active : n - 1;
							return (
								<circle
									key={ s.key }
									className={ `qr-redirect-chart__dot ${ s.className }` }
									cx={ x( i ) }
									cy={ y( data[ i ][ s.key ] ) }
									r={ 4 }
								/>
							);
						} ) }
				</svg>
			) }
			{ point && (
				<div
					className="qr-redirect-chart__tip"
					style={ { left: tipLeft } }
					aria-live="polite"
				>
					<div className="qr-redirect-chart__tip-title">
						{ pointLabel( point.day, group, true ) }
					</div>
					{ series().map( ( s ) => (
						<div
							key={ s.key }
							className="qr-redirect-chart__tip-row"
						>
							<span
								className={ `qr-redirect-chart__key ${ s.className }` }
								aria-hidden="true"
							/>
							<strong>{ formatNumber( point[ s.key ] ) }</strong>
							<span>{ s.label }</span>
						</div>
					) ) }
				</div>
			) }
		</div>
	);
}

/** The same numbers as a table: what the chart shows, without hovering. */
export function ChartTable( { data, group } ) {
	const first =
		{
			day: __( 'Day', 'qr-redirect' ),
			week: __( 'Week', 'qr-redirect' ),
			month: __( 'Month', 'qr-redirect' ),
		}[ group ] || __( 'Day', 'qr-redirect' );
	return (
		<div className="qr-redirect-chart-table">
			<table className="qr-redirect-table">
				<thead>
					<tr>
						<th>{ first }</th>
						{ series().map( ( s ) => (
							<th key={ s.key } className="is-number">
								{ s.label }
							</th>
						) ) }
					</tr>
				</thead>
				<tbody>
					{ [ ...data ].reverse().map( ( d ) => (
						<tr key={ d.day }>
							<td>{ pointLabel( d.day, group, true ) }</td>
							<td className="is-number">
								{ formatNumber( d.hits ) }
							</td>
							<td className="is-number">
								{ formatNumber( d.visitors ) }
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}
