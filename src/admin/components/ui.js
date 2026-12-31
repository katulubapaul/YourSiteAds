/**
 * Shared UI building blocks.
 */
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Spinner,
	Notice,
	Modal,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import {
	createContext,
	useContext,
	useState,
	useCallback,
	useEffect,
	useRef,
} from '@wordpress/element';
import { num, pct, STATUS_LABELS, PRESETS, presetRange } from '../lib/format';

/* ---------- Toast notifications ---------- */

const ToastContext = createContext( { notify: () => {} } );

export function ToastProvider( { children } ) {
	const [ toasts, setToasts ] = useState( [] );
	const notify = useCallback( ( message, status = 'success' ) => {
		const id = Math.random().toString( 36 ).slice( 2 );
		setToasts( ( t ) => [ ...t, { id, message, status } ] );
		setTimeout(
			() => setToasts( ( t ) => t.filter( ( x ) => x.id !== id ) ),
			status === 'error' ? 8000 : 4000
		);
	}, [] );
	return (
		<ToastContext.Provider value={ { notify } }>
			{ children }
			<div className="ysa-toasts" aria-live="polite">
				{ toasts.map( ( t ) => (
					<div
						key={ t.id }
						className={ 'ysa-toast is-' + t.status }
						role={ t.status === 'error' ? 'alert' : 'status' }
					>
						{ t.message }
						<button
							type="button"
							aria-label={ __( 'Dismiss', 'yoursiteads' ) }
							onClick={ () =>
								setToasts( ( x ) =>
									x.filter( ( y ) => y.id !== t.id )
								)
							}
						>
							×
						</button>
					</div>
				) ) }
			</div>
		</ToastContext.Provider>
	);
}

export function useToast() {
	return useContext( ToastContext ).notify;
}

/* ---------- Layout ---------- */

export function PageHeader( { title, subtitle, actions, back } ) {
	return (
		<div className="ysa-page-header">
			<div>
				{ back && (
					<Button
						variant="link"
						className="ysa-back"
						onClick={ back.onClick }
						href={ back.href }
					>
						← { back.label }
					</Button>
				) }
				<h1>{ title }</h1>
				{ subtitle && <p className="ysa-subtitle">{ subtitle }</p> }
			</div>
			{ actions && <div className="ysa-page-actions">{ actions }</div> }
		</div>
	);
}

export function Card( {
	title,
	actions,
	children,
	className = '',
	flush = false,
} ) {
	return (
		<section className={ 'ysa-card ' + className }>
			{ ( title || actions ) && (
				<header className="ysa-card__header">
					{ title && <h2>{ title }</h2> }
					{ actions && (
						<div className="ysa-card__actions">{ actions }</div>
					) }
				</header>
			) }
			<div
				className={
					flush ? 'ysa-card__body is-flush' : 'ysa-card__body'
				}
			>
				{ children }
			</div>
		</section>
	);
}

export function Loading( { label } ) {
	return (
		<div className="ysa-loading" role="status">
			<Spinner />{ ' ' }
			<span>{ label || __( 'Loading…', 'yoursiteads' ) }</span>
		</div>
	);
}

export function ErrorNotice( { error, onRetry } ) {
	if ( ! error ) {
		return null;
	}
	return (
		<Notice
			status="error"
			isDismissible={ false }
			actions={
				onRetry
					? [
							{
								label: __( 'Retry', 'yoursiteads' ),
								onClick: onRetry,
							},
					  ]
					: []
			}
		>
			{ typeof error === 'string'
				? error
				: error.message ||
				  __( 'Something went wrong.', 'yoursiteads' ) }
		</Notice>
	);
}

export function EmptyState( { icon = '📣', title, children, action } ) {
	return (
		<div className="ysa-empty">
			<div className="ysa-empty__icon" aria-hidden="true">
				{ icon }
			</div>
			<h3>{ title }</h3>
			{ children && <p>{ children }</p> }
			{ action }
		</div>
	);
}

export function Badge( { status, children } ) {
	return (
		<span className={ 'ysa-badge is-' + status }>
			{ children || STATUS_LABELS[ status ] || status }
		</span>
	);
}

export function Delta( { value, unit = '%', digits = 1 } ) {
	if ( value === null || value === undefined ) {
		return (
			<span className="ysa-delta is-none">
				{ __( 'no previous data', 'yoursiteads' ) }
			</span>
		);
	}
	const up = value >= 0;
	// Use a real sign (not only colour or an arrow glyph) so the direction is
	// readable with any font, for colour-blind users and for screen readers.
	const sign = value > 0 ? '+' : value < 0 ? '\u2212' : '';
	return (
		<span className={ 'ysa-delta ' + ( up ? 'is-up' : 'is-down' ) }>
			{ sign }
			{ Math.abs( value ).toFixed( digits ) }
			{ unit }{ ' ' }
			<span className="ysa-delta__vs">
				{ __( 'vs previous', 'yoursiteads' ) }
			</span>
		</span>
	);
}

export function StatCard( {
	label,
	value,
	delta,
	deltaUnit,
	deltaDigits,
	hint,
	accent,
} ) {
	return (
		<div className={ 'ysa-stat' + ( accent ? ' is-accent' : '' ) }>
			<span className="ysa-stat__label">{ label }</span>
			<strong className="ysa-stat__value">{ value }</strong>
			{ delta !== undefined && (
				<Delta
					value={ delta }
					unit={ deltaUnit }
					digits={ deltaDigits }
				/>
			) }
			{ hint && <span className="ysa-stat__hint">{ hint }</span> }
		</div>
	);
}

export function KpiRow( { totals, changes } ) {
	if ( ! totals ) {
		return null;
	}
	return (
		<div className="ysa-stats">
			<StatCard
				label={ __( 'Impressions', 'yoursiteads' ) }
				value={ num( totals.impressions ) }
				delta={ changes ? changes.impressions : undefined }
			/>
			<StatCard
				label={ __( 'Unique impressions', 'yoursiteads' ) }
				value={ num( totals.unique_impressions ) }
				delta={ changes ? changes.unique_impressions : undefined }
			/>
			<StatCard
				label={ __( 'Clicks', 'yoursiteads' ) }
				value={ num( totals.clicks ) }
				delta={ changes ? changes.clicks : undefined }
			/>
			<StatCard
				accent
				label={ __( 'CTR', 'yoursiteads' ) }
				value={ pct( totals.ctr ) }
				delta={ changes ? changes.ctr : undefined }
				deltaUnit={ __( 'pts', 'yoursiteads' ) }
				deltaDigits={ 2 }
			/>
		</div>
	);
}

/* ---------- Confirm ---------- */

export function useConfirm() {
	const [ state, setState ] = useState( null );
	const confirm = useCallback(
		( { title, message, confirmLabel, destructive } ) =>
			new Promise( ( resolve ) =>
				setState( {
					title,
					message,
					confirmLabel,
					destructive,
					resolve,
				} )
			),
		[]
	);
	const close = ( result ) => {
		state?.resolve( result );
		setState( null );
	};
	const dialog = state ? (
		<Modal
			title={ state.title }
			onRequestClose={ () => close( false ) }
			size="small"
		>
			<p>{ state.message }</p>
			<div className="ysa-modal-actions">
				<Button variant="tertiary" onClick={ () => close( false ) }>
					{ __( 'Cancel', 'yoursiteads' ) }
				</Button>
				<Button
					variant="primary"
					isDestructive={ state.destructive }
					onClick={ () => close( true ) }
				>
					{ state.confirmLabel || __( 'Confirm', 'yoursiteads' ) }
				</Button>
			</div>
		</Modal>
	) : null;
	return [ confirm, dialog ];
}

/* ---------- Date range ---------- */

export function DateRange( { value, onChange } ) {
	const [ preset, setPreset ] = useState( value.preset || '30' );
	return (
		<div className="ysa-daterange">
			<SelectControl
				label={ __( 'Date range', 'yoursiteads' ) }
				hideLabelFromVision
				value={ preset }
				options={ PRESETS }
				onChange={ ( p ) => {
					setPreset( p );
					if ( p !== 'custom' ) {
						onChange( { ...presetRange( p ), preset: p } );
					} else {
						onChange( { ...value, preset: p } );
					}
				} }
				__nextHasNoMarginBottom
			/>
			{ preset === 'custom' && (
				<>
					<TextControl
						type="date"
						label={ __( 'From', 'yoursiteads' ) }
						hideLabelFromVision
						value={ value.from }
						max={ value.to }
						onChange={ ( from ) =>
							from && onChange( { ...value, from, preset } )
						}
						__nextHasNoMarginBottom
					/>
					<span aria-hidden="true">–</span>
					<TextControl
						type="date"
						label={ __( 'To', 'yoursiteads' ) }
						hideLabelFromVision
						value={ value.to }
						min={ value.from }
						onChange={ ( to ) =>
							to && onChange( { ...value, to, preset } )
						}
						__nextHasNoMarginBottom
					/>
				</>
			) }
		</div>
	);
}

export function useDateRange( initial = '30' ) {
	return useState( () => ( { ...presetRange( initial ), preset: initial } ) );
}

/* ---------- Table ---------- */

export function Table( {
	columns,
	rows,
	rowKey = 'id',
	empty,
	sort,
	onSort,
	selectable,
	selected = [],
	onSelect,
} ) {
	if ( ! rows || ! rows.length ) {
		return (
			empty || (
				<p className="ysa-muted ysa-pad">
					{ __( 'No data yet.', 'yoursiteads' ) }
				</p>
			)
		);
	}
	const allSelected =
		selectable && rows.every( ( r ) => selected.includes( r[ rowKey ] ) );
	return (
		<div className="ysa-table-wrap">
			<table className="ysa-table">
				<thead>
					<tr>
						{ selectable && (
							<th className="ysa-check">
								<input
									type="checkbox"
									aria-label={ __(
										'Select all',
										'yoursiteads'
									) }
									checked={ allSelected }
									onChange={ () =>
										onSelect(
											allSelected
												? []
												: rows.map(
														( r ) => r[ rowKey ]
												  )
										)
									}
								/>
							</th>
						) }
						{ columns.map( ( c ) => {
							const active = sort && sort.orderby === c.sort;
							return (
								<th
									key={ c.key }
									className={
										c.align === 'right' ? 'is-num' : ''
									}
									aria-sort={
										active
											? sort.order === 'asc'
												? 'ascending'
												: 'descending'
											: undefined
									}
								>
									{ c.sort && onSort ? (
										<button
											type="button"
											className="ysa-sort"
											onClick={ () =>
												onSort( {
													orderby: c.sort,
													order:
														active &&
														sort.order === 'desc'
															? 'asc'
															: 'desc',
												} )
											}
										>
											{ c.label }{ ' ' }
											{ active
												? sort.order === 'asc'
													? '↑'
													: '↓'
												: '' }
										</button>
									) : (
										c.label
									) }
								</th>
							);
						} ) }
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( r, i ) => (
						<tr
							key={ r[ rowKey ] ?? i }
							className={
								selected.includes( r[ rowKey ] )
									? 'is-selected'
									: ''
							}
						>
							{ selectable && (
								<td className="ysa-check">
									<input
										type="checkbox"
										aria-label={ __(
											'Select row',
											'yoursiteads'
										) }
										checked={ selected.includes(
											r[ rowKey ]
										) }
										onChange={ () =>
											onSelect(
												selected.includes( r[ rowKey ] )
													? selected.filter(
															( x ) =>
																x !==
																r[ rowKey ]
													  )
													: [
															...selected,
															r[ rowKey ],
													  ]
											)
										}
									/>
								</td>
							) }
							{ columns.map( ( c ) => (
								<td
									key={ c.key }
									className={
										c.align === 'right' ? 'is-num' : ''
									}
									data-label={
										typeof c.label === 'string'
											? c.label
											: ''
									}
								>
									{ c.render ? c.render( r ) : r[ c.key ] }
								</td>
							) ) }
						</tr>
					) ) }
				</tbody>
			</table>
		</div>
	);
}

export function Pagination( { page, totalPages, total, onChange } ) {
	if ( totalPages <= 1 ) {
		return total ? (
			<p className="ysa-muted ysa-pager">
				{ sprintf(
					/* translators: %d: count */ __(
						'%d items',
						'yoursiteads'
					),
					total
				) }
			</p>
		) : null;
	}
	return (
		<div className="ysa-pager">
			<span className="ysa-muted">
				{ sprintf(
					/* translators: 1: total, 2: page, 3: pages */ __(
						'%1$d items · page %2$d of %3$d',
						'yoursiteads'
					),
					total,
					page,
					totalPages
				) }
			</span>
			<Button
				variant="secondary"
				size="small"
				disabled={ page <= 1 }
				onClick={ () => onChange( page - 1 ) }
			>
				{ __( 'Previous', 'yoursiteads' ) }
			</Button>
			<Button
				variant="secondary"
				size="small"
				disabled={ page >= totalPages }
				onClick={ () => onChange( page + 1 ) }
			>
				{ __( 'Next', 'yoursiteads' ) }
			</Button>
		</div>
	);
}

/* ---------- Data hook ---------- */

/**
 * useAsync( fn, deps ) → { data, error, loading, reload, setData }
 * @param fn
 * @param deps
 */
export function useAsync( fn, deps = [] ) {
	const [ state, setState ] = useState( {
		data: null,
		error: null,
		loading: true,
	} );
	const counter = useRef( 0 );
	const run = useCallback( () => {
		const id = ++counter.current;
		setState( ( s ) => ( { ...s, loading: true, error: null } ) );
		return Promise.resolve()
			.then( fn )
			.then(
				( data ) =>
					id === counter.current &&
					setState( { data, error: null, loading: false } )
			)
			.catch(
				( error ) =>
					id === counter.current &&
					setState( { data: null, error, loading: false } )
			);
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, deps );
	useEffect( () => {
		run();
	}, [ run ] );
	return {
		...state,
		reload: run,
		setData: ( data ) => setState( ( s ) => ( { ...s, data } ) ),
	};
}

export function Field( { label, help, error, children } ) {
	return (
		<div className={ 'ysa-field' + ( error ? ' has-error' : '' ) }>
			{ label && <span className="ysa-field__label">{ label }</span> }
			{ children }
			{ error ? (
				<p className="ysa-field__error">{ error }</p>
			) : (
				help && <p className="ysa-field__help">{ help }</p>
			) }
		</div>
	);
}

export function CopyField( { value, label } ) {
	const notify = useToast();
	return (
		<div className="ysa-copy">
			{ label && <span className="ysa-field__label">{ label }</span> }
			<div className="ysa-copy__row">
				<code>{ value }</code>
				<Button
					variant="secondary"
					size="small"
					onClick={ () => {
						if ( navigator.clipboard ) {
							navigator.clipboard
								.writeText( value )
								.then( () =>
									notify(
										__(
											'Copied to clipboard.',
											'yoursiteads'
										)
									)
								);
						}
					} }
				>
					{ __( 'Copy', 'yoursiteads' ) }
				</Button>
			</div>
		</div>
	);
}
