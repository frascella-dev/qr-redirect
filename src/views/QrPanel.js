/**
 * The QR panel of the editor: a live preview drawn by the server (the same code that makes
 * the downloads), the grid it gives, and the print checks — contrast, module size,
 * inverted colours. A component the sibling plugins do not have, drawn with their cards,
 * fields and notices.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import {
	Button,
	Notice,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';

import { config, errorMessage, formatNumber, post, restUrl } from '../api';
import { Card, common } from '../components';

const ECC = () =>
	[
		[ 'L', 7 ],
		[ 'M', 15 ],
		[ 'Q', 25 ],
		[ 'H', 30 ],
	].map( ( [ value, percent ] ) => ( {
		value,
		label:
			value === 'Q'
				? sprintf(
						/* translators: 1: error correction level (L, M, Q, H), 2: percentage. */
						__(
							'%1$s — %2$d%% can be damaged (recommended)',
							'qr-redirect'
						),
						value,
						percent
				  )
				: sprintf(
						/* translators: 1: error correction level (L, M, Q, H), 2: percentage. */
						__( '%1$s — %2$d%% can be damaged', 'qr-redirect' ),
						value,
						percent
				  ),
	} ) );

/** The options as query parameters of /links/{id}/qr. */
const asQuery = ( o ) => ( {
	ecc: o.ecc,
	style: o.module_style,
	finder: o.finder_style,
	fg: o.fg.replace( '#', '' ),
	bg: o.bg.replace( '#', '' ),
	invert: o.invert ? 1 : 0,
	transparent: o.transparent ? 1 : 0,
	margin: o.margin,
	upper: o.uppercase ? 1 : 0,
	src: o.src,
} );

function Swatch( { label, value, onChange } ) {
	const id =
		'qr-redirect-colour-' + label.replace( /\W+/g, '-' ).toLowerCase();
	return (
		<div className="qr-redirect-swatch">
			<div>
				<label htmlFor={ id }>{ label }</label>
				<input
					id={ id }
					type="color"
					value={ value }
					onChange={ ( e ) => onChange( e.target.value ) }
				/>
			</div>
			<code>{ value }</code>
		</div>
	);
}

export default function QrPanel( { linkId, slug, options, onChange } ) {
	const [ preview, setPreview ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( null );
	const [ srcOn, setSrcOn ] = useState( !! options.src );
	const timer = useRef();

	useEffect( () => {
		clearTimeout( timer.current );
		setBusy( true );
		timer.current = setTimeout( () => {
			post( '/qr/preview', { slug, options } )
				.then(
					( r ) => {
						setPreview( r );
						setError( null );
					},
					( e ) => setError( errorMessage( e ) )
				)
				.finally( () => setBusy( false ) );
		}, 250 );
		return () => clearTimeout( timer.current );
	}, [ slug, JSON.stringify( options ) ] ); // eslint-disable-line react-hooks/exhaustive-deps

	const set = ( patch ) => onChange( { ...options, ...patch } );
	const meta = preview?.meta;

	const downloadSvg = () => {
		if ( ! preview ) {
			return;
		}
		const blob = new Blob(
			[ '<?xml version="1.0" encoding="UTF-8"?>\n' + preview.svg ],
			{ type: 'image/svg+xml' }
		);
		const a = document.createElement( 'a' );
		a.href = URL.createObjectURL( blob );
		a.download = `qr-${ slug || 'link' }.svg`;
		a.click();
		setTimeout( () => URL.revokeObjectURL( a.href ), 1000 );
	};

	return (
		<Card
			className="qr-redirect-panel"
			title={ __( 'QR code', 'qr-redirect' ) }
			subtitle={ __(
				'Changes here are saved with the link. Print the SVG: it stays sharp at any size.',
				'qr-redirect'
			) }
		>
			<div
				className={ 'qr-redirect-qr' + ( busy ? ' is-busy' : '' ) }
				aria-live="polite"
			>
				{ preview ? (
					<div
						dangerouslySetInnerHTML={ { __html: preview.svg } }
						role="img"
						aria-label={ sprintf(
							/* translators: %s: the encoded text. */ __(
								'QR code for %s',
								'qr-redirect'
							),
							meta.text
						) }
					/>
				) : (
					<span className="qr-redirect-hint">
						{ __( 'Drawing…', 'qr-redirect' ) }
					</span>
				) }
			</div>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			{ meta && (
				<dl className="qr-redirect-qr-facts">
					<dt>{ __( 'Reads', 'qr-redirect' ) }</dt>
					<dd>
						<code>{ meta.text }</code>
					</dd>
					<dt>{ __( 'Grid', 'qr-redirect' ) }</dt>
					<dd>
						{ sprintf(
							/* translators: 1: modules per side, 2: QR version. */ __(
								'%1$d×%1$d modules (version %2$d)',
								'qr-redirect'
							),
							meta.modules,
							meta.version
						) }
					</dd>
					<dt>{ __( 'Recoverable', 'qr-redirect' ) }</dt>
					<dd>
						{ sprintf(
							/* translators: %d: percentage. */ __(
								'%d%% of the code',
								'qr-redirect'
							),
							meta.recovery
						) }
					</dd>
					<dt>{ __( 'Module', 'qr-redirect' ) }</dt>
					<dd>
						{ sprintf(
							/* translators: %s: size in millimetres. */ __(
								'%s mm at the print size',
								'qr-redirect'
							),
							formatNumber( meta.module_mm )
						) }
					</dd>
				</dl>
			) }

			<div className="qr-redirect-fields">
				<SelectControl
					{ ...common }
					label={ __( 'Error correction', 'qr-redirect' ) }
					value={ options.ecc }
					options={ ECC() }
					onChange={ ( ecc ) => set( { ecc } ) }
					help={ __(
						'More correction survives scratches and logos, but needs a bigger grid.',
						'qr-redirect'
					) }
				/>

				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Address in upper case, for a smaller QR',
						'qr-redirect'
					) }
					checked={ options.uppercase }
					onChange={ ( uppercase ) => set( { uppercase } ) }
					help={
						meta &&
						( options.uppercase
							? sprintf(
									/* translators: 1: modules with upper case, 2: modules with lower case. */ __(
										'Upper case: %1$d×%1$d modules. Lower case would be %2$d×%2$d. Phones open both the same.',
										'qr-redirect'
									),
									meta.modules,
									meta.other_modules
							  )
							: sprintf(
									/* translators: 1: modules with lower case, 2: modules with upper case. */ __(
										'Lower case: %1$d×%1$d modules. Upper case would be %2$d×%2$d.',
										'qr-redirect'
									),
									meta.modules,
									meta.other_modules
							  ) )
					}
				/>

				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Add ?src= to tell this QR apart',
						'qr-redirect'
					) }
					help={ __(
						'For several QR codes to the same link (card, flyer, window): the statistics show each one.',
						'qr-redirect'
					) }
					checked={ srcOn }
					onChange={ ( on ) => {
						setSrcOn( on );
						set( { src: on ? options.src || 'card' : '' } );
					} }
				/>
				{ srcOn && (
					<TextControl
						{ ...common }
						label={ __( 'src value', 'qr-redirect' ) }
						value={ options.src }
						onChange={ ( src ) =>
							set( {
								src: src
									.toLowerCase()
									.replace( /[^a-z0-9_-]/g, '' )
									.slice( 0, 40 ),
							} )
						}
					/>
				) }

				<div className="qr-redirect-fields-row">
					<SelectControl
						{ ...common }
						label={ __( 'Modules', 'qr-redirect' ) }
						value={ options.module_style }
						options={ [
							{
								value: 'square',
								label: __( 'Squares', 'qr-redirect' ),
							},
							{
								value: 'dots',
								label: __( 'Dots', 'qr-redirect' ),
							},
						] }
						onChange={ ( module_style ) => set( { module_style } ) }
					/>
					<SelectControl
						{ ...common }
						label={ __( 'Corners', 'qr-redirect' ) }
						value={ options.finder_style }
						options={ [
							{
								value: 'square',
								label: __( 'Square', 'qr-redirect' ),
							},
							{
								value: 'rounded',
								label: __( 'Rounded', 'qr-redirect' ),
							},
						] }
						onChange={ ( finder_style ) => set( { finder_style } ) }
					/>
				</div>

				<div className="qr-redirect-swatches">
					<Swatch
						label={ __( 'Modules', 'qr-redirect' ) }
						value={ options.fg }
						onChange={ ( fg ) => set( { fg } ) }
					/>
					<Swatch
						label={ __( 'Background', 'qr-redirect' ) }
						value={ options.bg }
						onChange={ ( bg ) => set( { bg } ) }
					/>
				</div>
				{ meta && meta.contrast < 4 && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %s: contrast ratio, e.g. 2.1. */ __(
								'Low contrast between the two colours (%s:1): some phones will not read it. Keep the modules much darker than the background.',
								'qr-redirect'
							),
							formatNumber( meta.contrast )
						) }
					</Notice>
				) }
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __(
						'Inverted colours (light modules on dark)',
						'qr-redirect'
					) }
					checked={ options.invert }
					onChange={ ( invert ) => set( { invert } ) }
				/>
				{ options.invert && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'Some scanning apps do not read inverted QR codes: try it with several phones before printing.',
							'qr-redirect'
						) }
					</Notice>
				) }
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Transparent background', 'qr-redirect' ) }
					help={ __(
						'For printing on a light surface. Not used with inverted colours.',
						'qr-redirect'
					) }
					checked={ options.transparent }
					onChange={ ( transparent ) => set( { transparent } ) }
				/>

				<RangeControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ __(
						'Margin (quiet zone), in modules',
						'qr-redirect'
					) }
					help={ __(
						'Scanners need empty space around the code: 4 modules is the standard. 0 only if the design leaves that space already.',
						'qr-redirect'
					) }
					min={ 0 }
					max={ 8 }
					value={ options.margin }
					onChange={ ( margin ) => set( { margin: margin ?? 4 } ) }
				/>

				<TextControl
					type="number"
					{ ...common }
					label={ __(
						'Printed size, margin included (mm)',
						'qr-redirect'
					) }
					min={ 5 }
					max={ 2000 }
					step={ 0.5 }
					value={ options.size_mm }
					onChange={ ( v ) => set( { size_mm: Number( v ) || 25 } ) }
				/>
				{ meta?.too_small && (
					<Notice status="warning" isDismissible={ false }>
						{ sprintf(
							/* translators: %s: module size in mm. */ __(
								'Each module would be %s mm: below 0.4 mm many phones cannot read it. Print it bigger, or use a lower error correction or the upper-case address for a smaller grid.',
								'qr-redirect'
							),
							formatNumber( meta.module_mm )
						) }
					</Notice>
				) }
			</div>

			<div className="qr-redirect-buttons">
				<Button
					variant="secondary"
					onClick={ downloadSvg }
					disabled={ ! preview }
				>
					{ __( 'Download SVG', 'qr-redirect' ) }
				</Button>
				{ config.png && (
					<Button
						variant="secondary"
						href={
							linkId
								? restUrl( `/links/${ linkId }/qr`, {
										format: 'png',
										download: 1,
										...asQuery( options ),
								  } )
								: undefined
						}
						disabled={ ! linkId }
						title={
							linkId
								? undefined
								: __( 'Save the link first', 'qr-redirect' )
						}
					>
						{ __( 'Download PNG (1024 px)', 'qr-redirect' ) }
					</Button>
				) }
			</div>
		</Card>
	);
}
