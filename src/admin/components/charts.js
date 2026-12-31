/**
 * Lightweight SVG charts (no external chart library).
 */
import { useState, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { num, pct, short, periodLabel } from '../lib/format';

export const COLORS = [
	'#2563eb',
	'#f59e0b',
	'#10b981',
	'#ef4444',
	'#8b5cf6',
	'#06b6d4',
];

function niceMax( v ) {
	if ( v <= 4 ) {
		return 4;
	}
	const exp = Math.pow( 10, Math.floor( Math.log10( v ) ) );
	const f = v / exp;
	for ( const n of [ 1, 2, 2.5, 4, 5, 10 ] ) {
		if ( f <= n ) {
			return n * exp;
		}
	}
	return 10 * exp;
}

/**
 * Time-series chart.
 *
 * @param {Object} props
 * @param {Array}  props.data   Rows with `period` and metric keys.
 * @param {Array}  props.series [{ key, label, color, axis: 'left'|'right', type: 'bar'|'line', format }]
 * @param {number} props.height Height.
 */
export function TimeChart( { data = [], series, height = 260 } ) {
	const [ hover, setHover ] = useState( null );
	const ref = useRef();
	const W = 800;
	const H = height;
	const pad = {
		l: 48,
		r: series.some( ( s ) => s.axis === 'right' ) ? 48 : 16,
		t: 12,
		b: 30,
	};
	const cw = W - pad.l - pad.r;
	const ch = H - pad.t - pad.b;
	const n = Math.max( 1, data.length );
	const slot = cw / n;

	const maxFor = ( axis ) =>
		niceMax(
			Math.max(
				1,
				...series
					.filter( ( s ) => ( s.axis || 'left' ) === axis )
					.flatMap( ( s ) =>
						data.map( ( d ) => Number( d[ s.key ] ) || 0 )
					)
			)
		);
	const max = { left: maxFor( 'left' ), right: maxFor( 'right' ) };
	const y = ( v, axis = 'left' ) =>
		pad.t + ch - ( ch * ( Number( v ) || 0 ) ) / max[ axis ];
	const xc = ( i ) => pad.l + i * slot + slot / 2;
	const bars = series.filter( ( s ) => s.type === 'bar' );
	const barW = Math.max( 1.5, ( slot * 0.7 ) / Math.max( 1, bars.length ) );
	const labelStep = Math.max( 1, Math.ceil( n / 10 ) );

	if ( ! data.length ) {
		return (
			<p className="ywa-muted ywa-pad">
				{ __( 'No data for this period.', 'yourwordpressad' ) }
			</p>
		);
	}

	const onMove = ( e ) => {
		const rect = ref.current.getBoundingClientRect();
		const x = ( ( e.clientX - rect.left ) / rect.width ) * W;
		const i = Math.floor( ( x - pad.l ) / slot );
		setHover( i >= 0 && i < n ? i : null );
	};

	return (
		<div className="ywa-chart">
			<div className="ywa-legend">
				{ series.map( ( s ) => (
					<span key={ s.key }>
						<i
							style={ { background: s.color } }
							className={ s.type === 'line' ? 'is-line' : '' }
						/>
						{ s.label }
					</span>
				) ) }
			</div>
			<svg
				ref={ ref }
				viewBox={ `0 0 ${ W } ${ H }` }
				role="img"
				aria-label={ series.map( ( s ) => s.label ).join( ', ' ) }
				onMouseMove={ onMove }
				onMouseLeave={ () => setHover( null ) }
			>
				{ [ 0, 1, 2, 3, 4 ].map( ( g ) => {
					const gy = pad.t + ch - ( ch * g ) / 4;
					return (
						<g key={ g }>
							<line
								x1={ pad.l }
								x2={ pad.l + cw }
								y1={ gy }
								y2={ gy }
								stroke="#e5e7eb"
							/>
							<text
								x={ pad.l - 6 }
								y={ gy + 4 }
								textAnchor="end"
								className="ywa-axis"
							>
								{ short( ( max.left * g ) / 4 ) }
							</text>
							{ pad.r > 16 && (
								<text
									x={ pad.l + cw + 6 }
									y={ gy + 4 }
									className="ywa-axis"
								>
									{ series.find( ( s ) => s.axis === 'right' )
										?.format === 'pct'
										? ( ( max.right * g ) / 4 ).toFixed(
												1
										  ) + '%'
										: short( ( max.right * g ) / 4 ) }
								</text>
							) }
						</g>
					);
				} ) }
				{ hover !== null && (
					<rect
						x={ pad.l + hover * slot }
						y={ pad.t }
						width={ slot }
						height={ ch }
						fill="#f1f5f9"
					/>
				) }
				{ bars.map( ( s, bi ) =>
					data.map( ( d, i ) => {
						const v = Number( d[ s.key ] ) || 0;
						const top = y( v, s.axis );
						return v > 0 ? (
							<rect
								key={ s.key + i }
								x={
									pad.l +
									i * slot +
									( slot - barW * bars.length ) / 2 +
									bi * barW
								}
								y={ top }
								width={ barW }
								height={ pad.t + ch - top }
								fill={ s.color }
								opacity={ 0.85 }
								rx={ Math.min( 2, barW / 4 ) }
							/>
						) : null;
					} )
				) }
				{ series
					.filter( ( s ) => s.type !== 'bar' )
					.map( ( s ) => (
						<g key={ s.key }>
							<polyline
								fill="none"
								stroke={ s.color }
								strokeWidth="2.2"
								strokeLinejoin="round"
								points={ data
									.map(
										( d, i ) =>
											`${ xc( i ) },${ y(
												d[ s.key ],
												s.axis
											) }`
									)
									.join( ' ' ) }
							/>
							{ n <= 45 &&
								data.map( ( d, i ) => (
									<circle
										key={ i }
										cx={ xc( i ) }
										cy={ y( d[ s.key ], s.axis ) }
										r={ hover === i ? 4 : 2.5 }
										fill={ s.color }
									/>
								) ) }
						</g>
					) ) }
				{ data.map( ( d, i ) =>
					i % labelStep === 0 ? (
						<text
							key={ 'l' + i }
							x={ xc( i ) }
							y={ H - 10 }
							textAnchor="middle"
							className="ywa-axis"
						>
							{ periodLabel( d.period ) }
						</text>
					) : null
				) }
			</svg>
			{ hover !== null && data[ hover ] && (
				<div
					className="ywa-tooltip"
					style={ {
						left: `${
							( ( pad.l + hover * slot + slot / 2 ) / W ) * 100
						}%`,
					} }
				>
					<strong>{ periodLabel( data[ hover ].period ) }</strong>
					{ series.map( ( s ) => (
						<span key={ s.key }>
							<i style={ { background: s.color } } /> { s.label }:{ ' ' }
							{ s.format === 'pct'
								? pct( data[ hover ][ s.key ] )
								: num( data[ hover ][ s.key ] ) }
						</span>
					) ) }
				</div>
			) }
		</div>
	);
}

/**
 * Impressions (bars) + clicks (line) preset.
 * @param root0
 * @param root0.data
 * @param root0.height
 */
export function PerformanceChart( { data, height } ) {
	return (
		<TimeChart
			data={ data }
			height={ height }
			series={ [
				{
					key: 'impressions',
					label: __( 'Impressions', 'yourwordpressad' ),
					color: '#93c5fd',
					type: 'bar',
					axis: 'left',
				},
				{
					key: 'clicks',
					label: __( 'Clicks', 'yourwordpressad' ),
					color: '#f59e0b',
					type: 'line',
					axis: 'right',
				},
			] }
		/>
	);
}

export function CtrChart( { data, height = 200 } ) {
	return (
		<TimeChart
			data={ data }
			height={ height }
			series={ [
				{
					key: 'ctr',
					label: __( 'CTR %', 'yourwordpressad' ),
					color: '#10b981',
					type: 'line',
					axis: 'left',
					format: 'pct',
				},
			] }
		/>
	);
}

/**
 * Horizontal share bars.
 * @param root0
 * @param root0.rows
 * @param root0.labelKey
 * @param root0.valueKey
 * @param root0.format
 * @param root0.labels
 */
export function ShareBars( {
	rows,
	labelKey,
	valueKey = 'impressions',
	format = num,
	labels = {},
} ) {
	const total = rows.reduce(
		( s, r ) => s + ( Number( r[ valueKey ] ) || 0 ),
		0
	);
	if ( ! rows.length ) {
		return (
			<p className="ywa-muted">
				{ __( 'No data yet.', 'yourwordpressad' ) }
			</p>
		);
	}
	return (
		<ul className="ywa-sharebars">
			{ rows.map( ( r, i ) => {
				const v = Number( r[ valueKey ] ) || 0;
				const share = total ? ( v / total ) * 100 : 0;
				return (
					<li key={ r[ labelKey ] ?? i }>
						<span className="ywa-sharebars__label">
							{ labels[ r[ labelKey ] ] || r[ labelKey ] }
						</span>
						<span className="ywa-sharebars__bar">
							<span
								style={ {
									width: share + '%',
									background: COLORS[ i % COLORS.length ],
								} }
							/>
						</span>
						<span className="ywa-sharebars__value">
							{ format( v ) }{ ' ' }
							<small>({ share.toFixed( 0 ) }%)</small>
						</span>
					</li>
				);
			} ) }
		</ul>
	);
}

/**
 * Tiny inline sparkline.
 * @param root0
 * @param root0.values
 * @param root0.color
 * @param root0.width
 * @param root0.height
 */
export function Sparkline( {
	values = [],
	color = '#2563eb',
	width = 90,
	height = 24,
} ) {
	if ( values.length < 2 ) {
		return null;
	}
	const max = Math.max( 1, ...values );
	const pts = values
		.map(
			( v, i ) =>
				`${ ( i / ( values.length - 1 ) ) * width },${
					height - ( v / max ) * ( height - 2 ) - 1
				}`
		)
		.join( ' ' );
	return (
		<svg
			width={ width }
			height={ height }
			viewBox={ `0 0 ${ width } ${ height }` }
			aria-hidden="true"
			className="ywa-spark"
		>
			<polyline
				fill="none"
				stroke={ color }
				strokeWidth="1.5"
				points={ pts }
			/>
		</svg>
	);
}
