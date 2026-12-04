/**
 * Openings per day as bars, unique visitors of each day as a line, the values on hover (or
 * keyboard focus). Agenda's chart, with the second series added. Hand-written SVG: one
 * chart does not justify a library.
 */
import { createInterpolateElement, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

import { dayLabel, formatNumber } from '../api';

const W = 1100;
const H = 240;
const PAD = { top: 16, right: 8, bottom: 28, left: 36 };

/** A "round" axis maximum: twice a step of 1, 2 or 5. */
function niceMax( max ) {
	if ( max <= 4 ) {
		return 4;
	}
	const half = max / 2;
	const pow = Math.pow( 10, Math.floor( Math.log10( half ) ) );
	const n = half / pow;
	return ( n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10 ) * pow * 2;
}

/** How a point of the series is named: a day, the week starting on it, a month. */
function pointLabel( iso, group, long ) {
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

export default function Chart( { data, group = 'day' } ) {
	const [ hover, setHover ] = useState( null );
	const max = niceMax( Math.max( 0, ...data.map( ( d ) => d.hits ) ) );
	const innerW = W - PAD.left - PAD.right;
	const innerH = H - PAD.top - PAD.bottom;
	const slot = innerW / Math.max( 1, data.length );
	const barW = Math.max( 1, Math.min( 28, slot * 0.66 ) );
	const y = ( v ) => PAD.top + innerH - ( v / max ) * innerH;
	const ticks = [ 0, max / 2, max ];
	const total = data.reduce( ( s, d ) => s + d.hits, 0 );
	const active = hover !== null ? data[ hover ] : null;
	const every = Math.max( 1, Math.ceil( data.length / 8 ) );
	const line = data
		.map(
			( d, i ) =>
				`${ i === 0 ? 'M' : 'L' }${ (
					PAD.left +
					i * slot +
					slot / 2
				).toFixed( 1 ) } ${ y( d.visitors ).toFixed( 1 ) }`
		)
		.join( '' );

	return (
		<div className="qr-redirect-chart">
			<div className="qr-redirect-chart__readout" aria-live="polite">
				{ active
					? createInterpolateElement(
							sprintf(
								/* translators: 1: openings, 2: unique visitors, 3: a day, e.g. "Monday 7 December". */
								__(
									'<strong>%1$s</strong> openings · <strong>%2$s</strong> visitors · %3$s',
									'qr-redirect'
								),
								formatNumber( active.hits ),
								formatNumber( active.visitors ),
								pointLabel( active.day, group, true )
							),
							{ strong: <strong /> }
					  )
					: createInterpolateElement(
							sprintf(
								/* translators: %s: number of openings. */
								_n(
									'<strong>%s</strong> opening in the period',
									'<strong>%s</strong> openings in the period',
									total,
									'qr-redirect'
								),
								formatNumber( total )
							),
							{ strong: <strong /> }
					  ) }
			</div>
			<svg
				viewBox={ `0 0 ${ W } ${ H }` }
				role="img"
				aria-label={ sprintf(
					/* translators: %s: total openings. */ __(
						'Openings and unique visitors over the period: %s openings in total.',
						'qr-redirect'
					),
					formatNumber( total )
				) }
				onMouseLeave={ () => setHover( null ) }
			>
				{ ticks.map( ( t ) => (
					<g key={ t }>
						<line
							className="qr-redirect-chart__grid"
							x1={ PAD.left }
							x2={ W - PAD.right }
							y1={ y( t ) }
							y2={ y( t ) }
						/>
						<text
							className="qr-redirect-chart__tick"
							x={ PAD.left - 8 }
							y={ y( t ) }
							dy="0.32em"
							textAnchor="end"
						>
							{ formatNumber( t ) }
						</text>
					</g>
				) ) }
				{ data.map( ( d, i ) => {
					const x = PAD.left + i * slot + ( slot - barW ) / 2;
					const h = Math.max(
						d.hits > 0 ? 3 : 0,
						y( 0 ) - y( d.hits )
					);
					return (
						<g key={ d.day }>
							<rect
								className="qr-redirect-chart__hit"
								x={ PAD.left + i * slot }
								y={ PAD.top }
								width={ slot }
								height={ innerH }
								onMouseEnter={ () => setHover( i ) }
							/>
							<rect
								className={
									'qr-redirect-chart__bar' +
									( hover === i ? ' is-active' : '' ) +
									( d.hits === 0 ? ' is-zero' : '' )
								}
								x={ x }
								y={ d.hits > 0 ? y( 0 ) - h : y( 0 ) - 2 }
								width={ barW }
								height={ d.hits > 0 ? h : 2 }
								rx={ Math.min( 3, barW / 2 ) }
							/>
							{ ( i % every === 0 || i === data.length - 1 ) &&
								( i === data.length - 1 ||
									data.length - 1 - i >= every / 2 ) && (
									<text
										className="qr-redirect-chart__tick"
										x={ PAD.left + i * slot + slot / 2 }
										y={ H - 8 }
										textAnchor="middle"
									>
										{ pointLabel( d.day, group, false ) }
									</text>
								) }
						</g>
					);
				} ) }
				{ data.length > 1 && (
					<path className="qr-redirect-chart__line" d={ line } />
				) }
			</svg>
			<div className="qr-redirect-chart__legend">
				<span className="is-hits">
					{ __( 'Openings', 'qr-redirect' ) }
				</span>
				<span className="is-visitors">
					{ __( 'Unique visitors of the day', 'qr-redirect' ) }
				</span>
			</div>
		</div>
	);
}
