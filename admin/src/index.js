/* global requestAnimationFrame, cancelAnimationFrame */
import './admin.css';
import apiFetch from '@wordpress/api-fetch';
import {
	Button,
	CheckboxControl,
	Notice,
	Spinner,
	TabPanel,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import {
	createElement, // eslint-disable-line no-unused-vars -- Used by JSX.
	createRoot,
	Fragment,
	RawHTML,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';

const call = ( path, method = 'GET', data = undefined ) =>
	apiFetch( { path: `/dyneoz-geo/v1${ path }`, method, data } );

// Keep in sync with Dyneoz_Geo_Settings::FIXES in class-settings.php.
const ALL_FIXES = {
	robots: true,
	llms: true,
	schema: true,
	article: true,
	indexnow: true,
};

/* ── Gamification helpers ──────────────────────────────────── */

function burst() {
	const canvas = document.createElement( 'canvas' );
	canvas.style.cssText =
		'position:fixed;inset:0;pointer-events:none;z-index:99999;width:100%;height:100%';
	canvas.width = window.innerWidth;
	canvas.height = window.innerHeight;
	document.body.appendChild( canvas );
	const ctx = canvas.getContext( '2d' );
	const ox = canvas.width / 2;
	const oy = canvas.height * 0.35;
	const COLORS = [
		'#5b4cf2',
		'#a78bfa',
		'#00a32a',
		'#fbbf24',
		'#4a3cd8',
		'#f97316',
		'#ec4899',
	];
	const particles = Array.from( { length: 56 }, () => ( {
		x: ox,
		y: oy,
		vx: ( Math.random() - 0.5 ) * 18,
		vy: -Math.random() * 16 - 3,
		color: COLORS[ Math.floor( Math.random() * COLORS.length ) ],
		w: Math.random() * 10 + 4,
		h: Math.random() * 5 + 3,
		alpha: 1,
		rot: Math.random() * Math.PI * 2,
		rv: ( Math.random() - 0.5 ) * 0.28,
	} ) );
	let start = null;
	const draw = ( ts ) => {
		if ( ! start ) {
			start = ts;
		}
		ctx.clearRect( 0, 0, canvas.width, canvas.height );
		let alive = false;
		particles.forEach( ( p ) => {
			p.x += p.vx;
			p.y += p.vy;
			p.vy += 0.55;
			p.vx *= 0.99;
			p.rot += p.rv;
			p.alpha -= 0.015;
			if ( p.alpha <= 0 ) {
				return;
			}
			alive = true;
			ctx.save();
			ctx.globalAlpha = Math.max( 0, p.alpha );
			ctx.fillStyle = p.color;
			ctx.translate( p.x, p.y );
			ctx.rotate( p.rot );
			ctx.fillRect( -p.w / 2, -p.h / 2, p.w, p.h );
			ctx.restore();
		} );
		if ( alive && ts - start < 2600 ) {
			requestAnimationFrame( draw );
		} else {
			canvas.remove();
		}
	};
	requestAnimationFrame( draw );
}

function getSectorBenchmark( sector ) {
	const s = ( sector || '' ).toLowerCase();
	if ( /restaurant|food|cafe|bar|bistro|boulanger|traiteur/.test( s ) ) {
		return { avg: 52, top: 76 };
	}
	if ( /shop|store|boutique|commerce|retail|magasin|e.?commerce/.test( s ) ) {
		return { avg: 55, top: 80 };
	}
	if ( /law|legal|avocat|attorney|notaire|droit/.test( s ) ) {
		return { avg: 61, top: 85 };
	}
	if (
		/health|medical|doctor|dentist|clinic|santé|médecin|pharmacie/.test( s )
	) {
		return { avg: 59, top: 83 };
	}
	if ( /tech|software|saas|digital|web|logiciel|développ/.test( s ) ) {
		return { avg: 64, top: 88 };
	}
	if ( /real.?estate|immobilier|property|agence immo/.test( s ) ) {
		return { avg: 56, top: 79 };
	}
	if ( /coach|consultant|conseil|formation/.test( s ) ) {
		return { avg: 60, top: 84 };
	}
	return { avg: 58, top: 82 };
}

const STREAK_KEY = 'wsai_streak_v1';

function getStreak() {
	try {
		return (
			JSON.parse( localStorage.getItem( STREAK_KEY ) ) || {
				days: [],
				count: 0,
			}
		);
	} catch {
		return { days: [], count: 0 };
	}
}

function recordStreak() {
	const today = new Date().toISOString().slice( 0, 10 );
	const data = getStreak();
	if ( data.days.includes( today ) ) {
		return data;
	}
	data.days = [ ...data.days.slice( -6 ), today ];
	let count = 0;
	for ( let i = 0; i < 7; i++ ) {
		const d = new Date();
		d.setDate( d.getDate() - i );
		if ( data.days.includes( d.toISOString().slice( 0, 10 ) ) ) {
			count++;
		} else {
			break;
		}
	}
	data.count = count;
	try {
		localStorage.setItem( STREAK_KEY, JSON.stringify( data ) );
	} catch {}
	return data;
}

function FlameIcon( { hot } ) {
	return (
		<svg
			width="12"
			height="13"
			viewBox="0 0 12 13"
			fill="currentColor"
			style={ { color: hot ? '#f97316' : 'var(--wsai-text-light)' } }
			aria-hidden="true"
		>
			<path d="M6 1C4.5 3 7 4.5 6.5 7 6 5.5 5 5 5 3.5 3.5 5 2.5 6.5 2.5 8.5a3.5 3.5 0 0 0 7 0C9.5 5.5 7.5 3 6 1Z" />
		</svg>
	);
}

function Logo() {
	return (
		<svg
			className="wsai-logo"
			viewBox="0 0 32 32"
			width="40"
			height="40"
			aria-hidden="true"
			focusable="false"
		>
			<rect width="32" height="32" rx="8" fill="#5b4cf2" />
			<path
				d="M6 10L10.5 22L16 14L21.5 22L26 10"
				stroke="#fff"
				strokeWidth="2.5"
				strokeLinecap="round"
				strokeLinejoin="round"
				fill="none"
			/>
			<circle cx="21.5" cy="22" r="1.5" fill="#fff" opacity="0.65" />
		</svg>
	);
}

function TopBar( { account, streak } ) {
	return (
		<header className="wsai-topbar">
			<div className="wsai-brand">
				<Logo />
				<div>
					<p className="wsai-brand-name">Wordsearch AI</p>
					<p className="wsai-brand-tag">
						{ __(
							'Get recommended by AI assistants',
							'dyneoz-wordsearch-ai'
						) }
					</p>
				</div>
			</div>
			{ account && (
				<div className="wsai-topbar-side">
					<StreakBadge streak={ streak } />
					<CreditsBadge account={ account } />
				</div>
			) }
		</header>
	);
}

function SparkleIcon() {
	return (
		<svg
			width="12"
			height="12"
			viewBox="0 0 12 12"
			fill="currentColor"
			aria-hidden="true"
		>
			<path d="M6 0 7.1 4.4 12 6 7.1 7.6 6 12 4.9 7.6 0 6 4.9 4.4Z" />
		</svg>
	);
}

function Connect( { act, busy, state } ) {
	const [ key, setKey ] = useState( '' );
	return (
		<>
			<p>
				{ __(
					'Connect your site to check it from the outside, the way AI does. It is free. Your domain and your WordPress version are sent to Wordsearch AI.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
			<Button variant="primary" href={ state.connectUrl }>
				{ __( 'See how AI sees you — free', 'dyneoz-wordsearch-ai' ) }
			</Button>
			<details>
				<summary>
					{ __(
						"The button doesn't work? Use a key",
						'dyneoz-wordsearch-ai'
					) }
				</summary>
				<form
					onSubmit={ ( event ) => {
						event.preventDefault();
						act( '/key', 'POST', { key } );
					} }
				>
					<TextControl
						label={ __(
							'Key from your Wordsearch AI account',
							'dyneoz-wordsearch-ai'
						) }
						type="password"
						autoComplete="off"
						value={ key }
						onChange={ setKey }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<Button
						variant="secondary"
						type="submit"
						disabled={ busy || ! key }
					>
						{ __( 'Use this key', 'dyneoz-wordsearch-ai' ) }
					</Button>{ ' ' }
					<a
						href={ state.accountUrl }
						target="_blank"
						rel="noopener noreferrer"
					>
						{ __( 'Get a key', 'dyneoz-wordsearch-ai' ) }
					</a>
				</form>
			</details>
		</>
	);
}

function ScoreGauge( { score } ) {
	const [ display, setDisplay ] = useState( 0 );
	const [ fill, setFill ] = useState( 0 );
	const rafRef = useRef( null );

	useEffect( () => {
		const target = score;
		const duration = 1400;
		const t0 = performance.now();
		const tick = ( now ) => {
			const t = Math.min( ( now - t0 ) / duration, 1 );
			const eased = 1 - Math.pow( 1 - t, 3 );
			setDisplay( Math.round( target * eased ) );
			setFill( target * eased );
			if ( t < 1 ) {
				rafRef.current = requestAnimationFrame( tick );
			}
		};
		rafRef.current = requestAnimationFrame( tick );
		return () => {
			if ( rafRef.current ) {
				cancelAnimationFrame( rafRef.current );
			}
		};
	}, [ score ] );

	const SIZE = 160;
	const STROKE = 14;
	const R = ( SIZE - STROKE ) / 2;
	const C = 2 * Math.PI * R;
	const offset = C * ( 1 - fill / 100 );
	let color = '#c5261e';
	if ( score >= 67 ) {
		color = '#00a32a';
	} else if ( score >= 34 ) {
		color = '#dba617';
	}
	let label = __( 'Poor', 'dyneoz-wordsearch-ai' );
	if ( score >= 67 ) {
		label = __( 'Good', 'dyneoz-wordsearch-ai' );
	} else if ( score >= 34 ) {
		label = __( 'Needs work', 'dyneoz-wordsearch-ai' );
	}

	return (
		<div className="wsai-gauge">
			<svg
				width={ SIZE }
				height={ SIZE }
				viewBox={ `0 0 ${ SIZE } ${ SIZE }` }
				aria-hidden="true"
			>
				<circle
					cx={ SIZE / 2 }
					cy={ SIZE / 2 }
					r={ R }
					fill="none"
					style={ { stroke: 'var(--wsai-border)' } }
					strokeWidth={ STROKE }
				/>
				<circle
					cx={ SIZE / 2 }
					cy={ SIZE / 2 }
					r={ R }
					fill="none"
					stroke={ color }
					strokeWidth={ STROKE }
					strokeLinecap="round"
					strokeDasharray={ C }
					strokeDashoffset={ offset }
					transform={ `rotate(-90 ${ SIZE / 2 } ${ SIZE / 2 })` }
				/>
				<text
					x={ SIZE / 2 }
					y={ SIZE / 2 - 10 }
					textAnchor="middle"
					dominantBaseline="middle"
					fontSize="40"
					fontWeight="700"
					style={ { fill: 'var(--wsai-text-dark)' } }
				>
					{ display }
				</text>
				<text
					x={ SIZE / 2 }
					y={ SIZE / 2 + 20 }
					textAnchor="middle"
					fontSize="12"
					style={ { fill: 'var(--wsai-text-mid)' } }
				>
					{ __( '/ 100', 'dyneoz-wordsearch-ai' ) }
				</text>
			</svg>
			<strong className="wsai-gauge-status" style={ { color } }>
				{ label }
			</strong>
			<span className="wsai-gauge-name">
				{ __( 'Internal score', 'dyneoz-wordsearch-ai' ) }
			</span>
		</div>
	);
}

function levelColor( score ) {
	if ( score >= 67 ) {
		return '#00a32a';
	}
	return score >= 34 ? '#dba617' : '#c5261e';
}

// AI visibility index: what AI answers (external score) weighs most, the site itself (internal score) the rest.
function VisibilityIndex( { internal, answers, weight = 70, buyUrl } ) {
	const external =
		answers && answers.total > 0
			? Math.round( ( 100 * answers.named ) / answers.total )
			: null;
	const index =
		external === null
			? null
			: Math.round(
					( weight * external + ( 100 - weight ) * internal ) / 100
				);
	return (
		<div className="wsai-card wsai-index">
			<h3>{ __( 'AI visibility index', 'dyneoz-wordsearch-ai' ) }</h3>
			{ index !== null ? (
				<p className="wsai-index-value">
					<strong style={ { color: levelColor( index ) } }>
						{ index }
					</strong>
					{ __( '/ 100', 'dyneoz-wordsearch-ai' ) }
				</p>
			) : (
				<p className="wsai-index-value wsai-index-pending">
					<strong>?</strong>
					{ __( '/ 100', 'dyneoz-wordsearch-ai' ) }
				</p>
			) }
			{ index === null && (
				<p>
					{ __(
						'Your internal score shows whether your site is ready. To know whether AI recommends you, measure what it answers your customers.',
						'dyneoz-wordsearch-ai'
					) }{ ' ' }
					{ buyUrl && (
						<a
							href={ buyUrl }
							target="_blank"
							rel="noopener noreferrer"
						>
							{ __(
								'Measure my visibility',
								'dyneoz-wordsearch-ai'
							) }
						</a>
					) }
				</p>
			) }
			<ul className="wsai-index-parts">
				<li>
					<span>
						{ __(
							'External score: does AI name you?',
							'dyneoz-wordsearch-ai'
						) }
					</span>
					<strong
						style={
							external === null
								? undefined
								: { color: levelColor( external ) }
						}
					>
						{ external === null
							? __( 'Not measured yet', 'dyneoz-wordsearch-ai' )
							: sprintf(
									/* translators: %d: percentage of customer questions where AI names the site. */
									__(
										'%d%% of questions',
										'dyneoz-wordsearch-ai'
									),
									external
								) }
					</strong>
				</li>
				<li>
					<span>
						{ __(
							'Internal score: is your site ready?',
							'dyneoz-wordsearch-ai'
						) }
					</span>
					<strong style={ { color: levelColor( internal ) } }>
						{ sprintf(
							/* translators: %d: score from 0 to 100. */
							__( '%d / 100', 'dyneoz-wordsearch-ai' ),
							internal
						) }
					</strong>
				</li>
			</ul>
		</div>
	);
}

function Webmaster( { account } ) {
	const [ email, setEmail ] = useState( account?.webmaster ?? '' );
	const [ saved, setSaved ] = useState( null );
	const [ error, setError ] = useState( null );
	useEffect( () => {
		setEmail( account?.webmaster ?? '' );
	}, [ account?.webmaster ] );
	const save = async () => {
		setSaved( null );
		setError( null );
		try {
			const result = await call( '/webmaster', 'POST', { email } );
			setEmail( result.webmaster ?? '' );
			setSaved( true );
		} catch ( e ) {
			setError( e.message );
		}
	};
	return (
		<>
			<TextControl
				type="email"
				label={ __(
					"Your webmaster or agency's email",
					'dyneoz-wordsearch-ai'
				) }
				help={ __(
					'One more address that receives the reports on this website. Leave empty to remove it.',
					'dyneoz-wordsearch-ai'
				) }
				value={ email }
				onChange={ setEmail }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
			<Button variant="secondary" onClick={ save }>
				{ __( 'Save', 'dyneoz-wordsearch-ai' ) }
			</Button>
			{ saved && (
				<Notice status="success" isDismissible={ false }>
					{ __( 'Saved.', 'dyneoz-wordsearch-ai' ) }
				</Notice>
			) }
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
		</>
	);
}

function WizardProgress( { current } ) {
	const labels = [
		__( 'Connect', 'dyneoz-wordsearch-ai' ),
		__( 'Your business', 'dyneoz-wordsearch-ai' ),
		__( 'Your score', 'dyneoz-wordsearch-ai' ),
	];
	return (
		<ol
			className="wsai-steps"
			aria-label={ __( 'Setup progress', 'dyneoz-wordsearch-ai' ) }
		>
			{ labels.map( ( label, i ) => {
				let cls = '';
				if ( i < current ) {
					cls = 'wsai-step-done';
				} else if ( i === current ) {
					cls = 'wsai-step-active';
				}
				return (
					<li
						key={ i }
						className={ cls }
						aria-current={ i === current ? 'step' : undefined }
					>
						<span className="wsai-step-num" aria-hidden="true">
							{ i < current ? '✓' : i + 1 }
						</span>
						<span className="wsai-step-label">{ label }</span>
					</li>
				);
			} ) }
		</ol>
	);
}

// The sheet prepared by the service replaces what it found, and only that.
// profiles is stored as string[] but the form uses a textarea (one line each);
// the reverse transformation (split + filter) happens in the form's onSubmit.
const prefill = ( { business, sheet } ) => {
	const found = Object.fromEntries(
		Object.entries( sheet ).filter( ( [ , value ] ) =>
			Array.isArray( value ) ? value.length : value
		)
	);
	return {
		...business,
		...found,
		is_local: business.is_local || !! ( found.street && found.hours ),
		profiles: business.profiles.join( '\n' ),
	};
};

function Business( { state, act, busy, label, after, full } ) {
	const [ form, setForm ] = useState( () => prefill( state ) );
	// Stable onChange factory — avoids creating a new closure on each render.
	const setField = useCallback(
		( name ) => ( value ) =>
			setForm( ( prev ) => ( { ...prev, [ name ]: value } ) ),
		[]
	);
	const field = ( name, text, Control = TextControl, props = {} ) => (
		<Control
			label={ text }
			value={ form[ name ] }
			onChange={ setField( name ) }
			__nextHasNoMarginBottom
			{ ...( Control === TextControl && {
				__next40pxDefaultSize: true,
			} ) }
			{ ...props }
		/>
	);
	return (
		<form
			onSubmit={ async ( event ) => {
				event.preventDefault();
				const business = {
					...form,
					profiles: form.profiles.split( '\n' ).filter( Boolean ),
				};
				if (
					( await act( '/settings', 'POST', { business } ) ) &&
					after
				) {
					after();
				}
			} }
		>
			{ field( 'name', __( 'Business name', 'dyneoz-wordsearch-ai' ) ) }
			{ field(
				'description',
				__(
					'What you do, in one or two sentences',
					'dyneoz-wordsearch-ai'
				),
				TextareaControl
			) }
			{ field(
				'sector',
				__( 'Your trade or industry', 'dyneoz-wordsearch-ai' )
			) }
			{ field(
				'logo',
				__( 'Logo address (URL)', 'dyneoz-wordsearch-ai' ),
				TextControl,
				{
					type: 'url',
				}
			) }
			{ field(
				'profiles',
				__(
					'Your social pages, one address per line',
					'dyneoz-wordsearch-ai'
				),
				TextareaControl
			) }
			{ full && (
				<>
					<Services
						services={ form.services }
						setServices={ ( services ) =>
							setForm( ( prev ) => ( { ...prev, services } ) )
						}
					/>
					{ field(
						'area',
						__(
							'Towns or regions you serve, separated by commas',
							'dyneoz-wordsearch-ai'
						)
					) }
					{ field(
						'email',
						__( 'Public email address', 'dyneoz-wordsearch-ai' ),
						TextControl,
						{ type: 'email' }
					) }
					{ field(
						'proofs',
						__( 'Your proofs', 'dyneoz-wordsearch-ai' ),
						TextareaControl,
						{
							rows: 6,
							help: __(
								'Real figures, customer quotes and results you stand behind, one per line. For example: "Over 1,200 boilers repaired since 2015." or "Marie D., Lyon: they came within the hour." Rewritten pages use them, word for word, and never invent others.',
								'dyneoz-wordsearch-ai'
							),
						}
					) }
				</>
			) }
			{ field( 'phone', __( 'Phone', 'dyneoz-wordsearch-ai' ) ) }
			<ToggleControl
				label={ __( 'Customers can visit us', 'dyneoz-wordsearch-ai' ) }
				checked={ form.is_local }
				onChange={ setField( 'is_local' ) }
				__nextHasNoMarginBottom
			/>
			{ form.is_local && (
				<>
					{ field(
						'street',
						__( 'Street', 'dyneoz-wordsearch-ai' )
					) }
					{ field(
						'postcode',
						__( 'Postcode', 'dyneoz-wordsearch-ai' )
					) }
					{ field( 'city', __( 'City', 'dyneoz-wordsearch-ai' ) ) }
					{ field(
						'country',
						__( 'Country', 'dyneoz-wordsearch-ai' )
					) }
					{ full && (
						<Hours
							hours={ form.hours }
							setHours={ ( hours ) =>
								setForm( ( prev ) => ( { ...prev, hours } ) )
							}
						/>
					) }
				</>
			) }
			<Button variant="primary" type="submit" disabled={ busy }>
				{ label }
			</Button>
		</form>
	);
}

function Details( { children } ) {
	return (
		<details>
			<summary>
				{ __( 'See the details', 'dyneoz-wordsearch-ai' ) }
			</summary>
			{ children }
		</details>
	);
}

function Score( { report, sector } ) {
	const benchmark = useMemo(
		() => ( sector ? getSectorBenchmark( sector ) : null ),
		[ sector ]
	);
	const [ benchFill, setBenchFill ] = useState( 0 );
	useEffect( () => {
		const id = requestAnimationFrame( () => setBenchFill( report.score ) );
		return () => cancelAnimationFrame( id );
	}, [ report.score ] );
	return (
		<>
			{ /* Visually hidden live region: announces the score to screen readers. */ }
			<span
				className="screen-reader-text"
				role="status"
				aria-live="polite"
				aria-atomic="true"
			>
				{ sprintf(
					/* translators: %d: score from 0 to 100. */
					__(
						'Internal score: %d out of 100',
						'dyneoz-wordsearch-ai'
					),
					report.score
				) }
			</span>
			<ScoreGauge score={ report.score } />
			{ report.score === 100 && (
				<p className="wsai-score-perfect">
					{ __(
						'Perfect internal score: your site is ready for AI.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
			) }
			{ benchmark && (
				<div className="wsai-benchmark">
					<span>
						{ sprintf(
							/* translators: %d: average score for this sector. */
							__(
								'Average for your sector: %d',
								'dyneoz-wordsearch-ai'
							),
							benchmark.avg
						) }
						{ ' — ' }
						{ sprintf(
							/* translators: %d: top-10%% score for this sector. */
							__( 'Top 10%%: %d', 'dyneoz-wordsearch-ai' ),
							benchmark.top
						) }
					</span>
					<div className="wsai-benchmark-bar" role="presentation">
						<div
							className="wsai-benchmark-fill"
							style={ { width: `${ benchFill }%` } }
						/>
						<div
							className="wsai-benchmark-marker"
							style={ { left: `${ benchmark.avg }%` } }
							title={ __(
								'Sector average',
								'dyneoz-wordsearch-ai'
							) }
						/>
						<div
							className="wsai-benchmark-marker wsai-benchmark-marker--top"
							style={ { left: `${ benchmark.top }%` } }
							title={ __( 'Top 10%', 'dyneoz-wordsearch-ai' ) }
						/>
					</div>
					{ report.score < benchmark.avg && (
						<span
							className="wsai-benchmark-msg"
							style={ { color: 'var(--wsai-red)' } }
						>
							{ sprintf(
								/* translators: %d: points gap to sector average. */
								__(
									'You are %d points below the average — AI is recommending your competitors first.',
									'dyneoz-wordsearch-ai'
								),
								benchmark.avg - report.score
							) }
						</span>
					) }
					{ report.score >= benchmark.avg &&
						report.score < benchmark.top && (
							<span
								className="wsai-benchmark-msg"
								style={ { color: 'var(--wsai-yellow)' } }
							>
								{ sprintf(
									/* translators: %d: points gap to top 10%%. */
									__(
										'You are %d points from the top 10%% — keep going.',
										'dyneoz-wordsearch-ai'
									),
									benchmark.top - report.score
								) }
							</span>
						) }
					{ report.score >= benchmark.top && (
						<span
							className="wsai-benchmark-msg"
							style={ { color: 'var(--wsai-green)' } }
						>
							{ __(
								'You are in the top 10%% of your sector.',
								'dyneoz-wordsearch-ai'
							) }
						</span>
					) }
				</div>
			) }
			{ report.running && (
				<p role="status">
					<Spinner />{ ' ' }
					{ __(
						'We are still checking your site from the outside. The score may change.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
			) }
		</>
	);
}

const SCAN_STEPS = () => [
	__( 'Checking AI access…', 'dyneoz-wordsearch-ai' ),
	__( 'Checking how AI tools are welcomed…', 'dyneoz-wordsearch-ai' ),
	__( 'Testing from outside your server…', 'dyneoz-wordsearch-ai' ),
	__( 'Analyzing your page content…', 'dyneoz-wordsearch-ai' ),
	__( 'Checking how AI sees your business…', 'dyneoz-wordsearch-ai' ),
];

function checkStatus( check ) {
	if ( check.points === null ) {
		return 'na';
	}
	if ( check.points >= check.max ) {
		return 'ok';
	}
	return check.points > 0 ? 'partial' : 'bad';
}

function Checks( { state, act, busy, account } ) {
	const { report } = state;
	const [ diagRunning, setDiagRunning ] = useState( false );
	const scanSteps = useMemo( SCAN_STEPS, [] );
	const score100Done = useRef( false );

	useEffect( () => {
		if ( report?.score === 100 && ! score100Done.current ) {
			score100Done.current = true;
			burst();
		}
	}, [ report?.score ] );

	const diagnose = async () => {
		setDiagRunning( true );
		const isFirst = ! report;
		await act( '/diagnostic', 'POST' );
		setDiagRunning( false );
		if ( isFirst ) {
			burst();
		}
	};

	return (
		<>
			{ report && ! diagRunning && (
				<div className="wsai-hero">
					<VisibilityIndex
						internal={ report.score }
						answers={ account?.answers }
						weight={ state.externalWeight }
						buyUrl={ account?.buyUrl }
					/>
					<div className="wsai-card wsai-score-card">
						<Score
							report={ report }
							sector={ state.business?.sector }
						/>
					</div>
				</div>
			) }
			{ account?.answers && (
				<>
					<p>
						{ sprintf(
							/* translators: 1: number of questions where AI names the site, 2: number of questions. */
							__(
								'AI names you on %1$d questions out of %2$d',
								'dyneoz-wordsearch-ai'
							),
							account.answers.named,
							account.answers.total
						) }
					</p>
					<Drop
						{ ...{ account } }
						change={ account.answers.change }
					/>
				</>
			) }
			{ ! report && ! diagRunning && (
				<p>
					{ __(
						'Without this check, you have no idea whether AI assistants can find and recommend your site. It takes 30 seconds.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
			) }
			{ diagRunning && (
				<ul className="wsai-steps-diag" aria-live="polite">
					{ scanSteps.map( ( step, i ) => (
						<li
							key={ i }
							style={ { animationDelay: `${ i * 200 }ms` } }
						>
							<span
								className="wsai-step-scan-icon"
								aria-hidden="true"
							>
								›
							</span>
							{ step }
						</li>
					) ) }
				</ul>
			) }
			<div className="wsai-toolbar">
				<Button
					variant="primary"
					disabled={ busy }
					onClick={ diagnose }
				>
					{ report
						? __( 'Check again', 'dyneoz-wordsearch-ai' )
						: __( 'Check my site', 'dyneoz-wordsearch-ai' ) }
				</Button>
				{ report?.date && (
					<span className="wsai-muted">{ report.date }</span>
				) }
			</div>
			{ report && (
				<div key={ report.date }>
					{ [
						[
							__( 'To fix', 'dyneoz-wordsearch-ai' ),
							report.checks.filter(
								( c ) => checkStatus( c ) !== 'ok'
							),
						],
						[
							__( 'Already in place', 'dyneoz-wordsearch-ai' ),
							report.checks.filter(
								( c ) => checkStatus( c ) === 'ok'
							),
						],
					]
						.filter( ( [ , checks ] ) => checks.length > 0 )
						.map( ( [ title, checks ] ) => (
							<Fragment key={ title }>
								<h3 className="wsai-group-title">
									{ title } <span>{ checks.length }</span>
								</h3>
								<ul className="wsai-list">
									{ checks.map( ( check, index ) => (
										<li
											key={ check.code }
											className={ `wsai-check-item wsai-check--${ checkStatus(
												check
											) }` }
											style={ {
												animationDelay: `${ index * 70 }ms`,
											} }
										>
											<span className="wsai-points">
												{ check.points === null
													? __(
															'Not checked',
															'dyneoz-wordsearch-ai'
														)
													: `${ check.points } / ${ check.max }` }
											</span>
											<div>
												<strong>{ check.label }</strong>
												{ check.points !== check.max &&
													check.help && (
														<p>{ check.help }</p>
													) }
												{ check.details.length > 0 && (
													<p>
														{ check.details.join(
															', '
														) }
													</p>
												) }
												{ check.points === 0 &&
													check.link && (
														<a href={ check.link }>
															{ __(
																'Open the setting',
																'dyneoz-wordsearch-ai'
															) }
														</a>
													) }
												{ check.points !== null &&
													check.points < check.max &&
													check.fix &&
													! state.fixes[
														check.fix
													] && (
														<Button
															variant="secondary"
															disabled={ busy }
															onClick={ async () =>
																( await act(
																	'/settings',
																	'POST',
																	{
																		fixes: {
																			[ check.fix ]: true,
																		},
																	}
																) ) &&
																diagnose()
															}
														>
															{ __(
																'Fix it',
																'dyneoz-wordsearch-ai'
															) }
														</Button>
													) }
											</div>
										</li>
									) ) }
								</ul>
							</Fragment>
						) ) }
				</div>
			) }
			{ ! state.connected && <Connect { ...{ state, act, busy } } /> }
		</>
	);
}

function Fixes( { state, act, busy } ) {
	const [ llms, setLlms ] = useState( state.llms || state.previews.llms );
	const toggle = ( fix, label, help ) => (
		<ToggleControl
			label={ label }
			help={ help }
			checked={ !! state.fixes[ fix ] }
			disabled={ busy }
			onChange={ ( value ) =>
				act( '/settings', 'POST', { fixes: { [ fix ]: value } } )
			}
			__nextHasNoMarginBottom
		/>
	);
	return (
		<>
			<p>
				{ __(
					'Turn a fix off and your site is exactly as it was.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
			<section>
				{ state.robotsFile ? (
					<p>
						<strong>
							{ __(
								'Open your site to AI assistants',
								'dyneoz-wordsearch-ai'
							) }
						</strong>
						<br />
						{ __(
							'Your site already has its own access file. We never change it. Ask your webmaster to add these lines:',
							'dyneoz-wordsearch-ai'
						) }
					</p>
				) : (
					toggle(
						'robots',
						__(
							'Open your site to AI assistants',
							'dyneoz-wordsearch-ai'
						),
						__(
							'Lets ChatGPT, Perplexity and Google AI visit your site.',
							'dyneoz-wordsearch-ai'
						)
					)
				) }
				<Details>
					<pre
						tabIndex="0"
						aria-label={ __(
							'Lines to add',
							'dyneoz-wordsearch-ai'
						) }
					>
						{ state.previews.robots }
					</pre>
				</Details>
			</section>
			<section>
				{ toggle(
					'llms',
					__(
						'Create your AI introduction file',
						'dyneoz-wordsearch-ai'
					),
					__(
						'Publishes a short introduction of your business for AI assistants.',
						'dyneoz-wordsearch-ai'
					)
				) }
				<Details>
					<TextareaControl
						label={ __(
							'Introduction text',
							'dyneoz-wordsearch-ai'
						) }
						rows={ 10 }
						value={ llms }
						onChange={ setLlms }
						__nextHasNoMarginBottom
					/>
					<Button
						variant="secondary"
						disabled={ busy }
						onClick={ () =>
							act( '/settings', 'POST', {
								llms: llms === state.previews.llms ? '' : llms,
							} )
						}
					>
						{ __( 'Save', 'dyneoz-wordsearch-ai' ) }
					</Button>{ ' ' }
					<Button
						variant="tertiary"
						disabled={ busy }
						onClick={ async () => {
							const prev = llms;
							setLlms( state.previews.llms );
							if (
								! ( await act( '/settings', 'POST', {
									llms: '',
								} ) )
							) {
								setLlms( prev );
							}
						} }
					>
						{ __(
							'Back to the automatic text',
							'dyneoz-wordsearch-ai'
						) }
					</Button>
				</Details>
			</section>
			<section>
				{ toggle(
					'schema',
					__(
						'Tell AI your business identity',
						'dyneoz-wordsearch-ai'
					),
					state.seoPlugin
						? sprintf(
								/* translators: %s: name of an SEO plugin. */
								__(
									'Completes the business details already published by %s.',
									'dyneoz-wordsearch-ai'
								),
								state.seoPlugin
							)
						: __(
								'Tells AI your business name, type and location, without changing what visitors see.',
								'dyneoz-wordsearch-ai'
							)
				) }
				{ ! state.seoPlugin &&
					toggle(
						'article',
						__(
							'Add authorship to your articles',
							'dyneoz-wordsearch-ai'
						),
						__(
							'Helps AI trust and credit your articles.',
							'dyneoz-wordsearch-ai'
						)
					) }
			</section>
			<section>
				{ toggle(
					'indexnow',
					__(
						'Tell search engines about changes right away',
						'dyneoz-wordsearch-ai'
					),
					__(
						'When you publish or update a page, Bing and the AI assistants that rely on it hear about it within minutes, not weeks.',
						'dyneoz-wordsearch-ai'
					)
				) }
			</section>
		</>
	);
}

function ScoreDelta( { delta, score, onDone } ) {
	useEffect( () => {
		const id = setTimeout( onDone, 3200 );
		return () => clearTimeout( id );
	}, [ onDone ] );
	return (
		<p className="wsai-delta" role="status" aria-live="polite">
			<span className="wsai-delta-pts">
				{ sprintf(
					/* translators: %d: points gained. */
					__( '+%d pts', 'dyneoz-wordsearch-ai' ),
					delta
				) }
			</span>{ ' ' }
			{ sprintf(
				/* translators: %d: new score. */
				__( 'Your score is now %d', 'dyneoz-wordsearch-ai' ),
				score
			) }
		</p>
	);
}

function StreakBadge( { streak } ) {
	const { days, count } = streak;
	const dots = Array.from( { length: 7 }, ( _, i ) => {
		const d = new Date();
		d.setDate( d.getDate() - ( 6 - i ) );
		return days.includes( d.toISOString().slice( 0, 10 ) );
	} );
	return (
		<span className="wsai-streak">
			<FlameIcon hot={ count > 1 } />
			<span className="wsai-streak-dots" aria-hidden="true">
				{ dots.map( ( on, i ) => (
					<span
						key={ i }
						className={ `wsai-streak-dot${ on ? ' wsai-streak-dot--on' : '' }` }
					/>
				) ) }
			</span>
			{ count > 1
				? sprintf(
						/* translators: %d: number of consecutive days. */
						__( '%d day streak', 'dyneoz-wordsearch-ai' ),
						count
					)
				: __( 'First visit today', 'dyneoz-wordsearch-ai' ) }
		</span>
	);
}

function CreditsBadge( { account } ) {
	const total = ( account.pages || 0 ) + ( account.updates || 0 );
	let cls = 'wsai-credits-badge';
	if ( total === 0 ) {
		cls = 'wsai-credits-badge wsai-credits-empty';
	} else if ( total <= 2 ) {
		cls = 'wsai-credits-badge wsai-credits-low';
	}
	return (
		<a
			href={ account.buyUrl }
			target="_blank"
			rel="noreferrer"
			className={ cls }
		>
			<SparkleIcon />
			{ total === 0
				? __( 'No rewrites left — get more', 'dyneoz-wordsearch-ai' )
				: sprintf(
						/* translators: %d: number of rewrites remaining. */
						_n(
							'%d rewrite left',
							'%d rewrites left',
							total,
							'dyneoz-wordsearch-ai'
						),
						total
					) }
		</a>
	);
}

function Plans( { account } ) {
	return (
		account && (
			<a href={ account.buyUrl } target="_blank" rel="noreferrer">
				{ __( 'Plans and prices', 'dyneoz-wordsearch-ai' ) }
			</a>
		)
	);
}

function Review( { id, act, busy, close } ) {
	const [ page, setPage ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ checked, setChecked ] = useState( [] );
	const diffRef = useRef( null );
	useEffect( () => {
		call( `/pages/${ id }` ).then( setPage, ( problem ) =>
			setError( problem.message )
		);
	}, [ id ] );
	// Move keyboard focus to the diff region once the content loads.
	useEffect( () => {
		if ( page && diffRef.current ) {
			diffRef.current.focus();
		}
	}, [ page ] );
	const decide = async ( action ) =>
		( await act( `/pages/${ id }`, 'POST', { action } ) ) && close();
	const back = (
		<Button variant="link" onClick={ close }>
			{ __( 'Back to my pages', 'dyneoz-wordsearch-ai' ) }
		</Button>
	);
	if ( ! page ) {
		return (
			<>
				{ back }
				{ error ? (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) : (
					<p role="status">
						<Spinner />
					</p>
				) }
			</>
		);
	}
	return (
		<>
			{ back }
			<h2>{ page.title }</h2>
			<p>{ page.summary }</p>
			<div
				ref={ diffRef }
				className="wsai-diff"
				tabIndex="0"
				role="region"
				aria-label={ __( 'Before and after', 'dyneoz-wordsearch-ai' ) }
			>
				{ /* Diff HTML is generated and sanitized server-side by wp_kses before storage. */ }
				<RawHTML>{ page.diff }</RawHTML>
			</div>
			{ page.toVerify.length > 0 && (
				<section>
					<h3>
						{ __(
							'Check these sentences',
							'dyneoz-wordsearch-ai'
						) }
					</h3>
					<p>
						{ __(
							'We are not sure they are true. Tick each one that is.',
							'dyneoz-wordsearch-ai'
						) }
					</p>
					{ page.toVerify.map( ( sentence, index ) => (
						<CheckboxControl
							key={ index }
							label={ sentence }
							checked={ checked.includes( index ) }
							onChange={ ( on ) =>
								setChecked(
									on
										? [ ...checked, index ]
										: checked.filter( ( i ) => i !== index )
								)
							}
							__nextHasNoMarginBottom
						/>
					) ) }
				</section>
			) }
			<p className="wsai-actions">
				<Button
					variant="primary"
					disabled={ busy || checked.length < page.toVerify.length }
					accessibleWhenDisabled
					onClick={ () => decide( 'approve' ) }
				>
					{ __( 'Publish this version', 'dyneoz-wordsearch-ai' ) }
				</Button>
				{ page.editUrl && (
					<Button variant="secondary" href={ page.editUrl }>
						{ __( 'Edit it first', 'dyneoz-wordsearch-ai' ) }
					</Button>
				) }
				{ page.canRetry && (
					<Button
						variant="secondary"
						disabled={ busy }
						onClick={ () => decide( 'retry' ) }
					>
						{ __(
							'Try another version (free, once)',
							'dyneoz-wordsearch-ai'
						) }
					</Button>
				) }
				<Button
					variant="tertiary"
					disabled={ busy }
					onClick={ () => decide( 'reject' ) }
				>
					{ __( 'Keep my page as it is', 'dyneoz-wordsearch-ai' ) }
				</Button>
			</p>
			<p>
				{ __(
					'You can put the old version back at any time.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
		</>
	);
}

// Deferred so __() is called inside a render, after translations are loaded.
const getStatuses = () => ( {
	working: __(
		'We are working on it. It takes about 2 minutes.',
		'dyneoz-wordsearch-ai'
	),
	done: __( 'New version published', 'dyneoz-wordsearch-ai' ),
	failed: __(
		"It didn't work. This page wasn't counted: you can try again.",
		'dyneoz-wordsearch-ai'
	),
} );

function pageStatus( score ) {
	if ( score === null ) {
		return 'na';
	}
	if ( score >= 67 ) {
		return 'ok';
	}
	return score >= 34 ? 'partial' : 'bad';
}

function Pages( { state, act, busy } ) {
	const [ picked, setPicked ] = useState( [] );
	const [ open, setOpen ] = useState( null );
	if ( ! state.report ) {
		return (
			<p>{ __( 'Check your site first.', 'dyneoz-wordsearch-ai' ) }</p>
		);
	}
	if ( open ) {
		return (
			<Review
				{ ...{ act, busy } }
				id={ open }
				close={ () => setOpen( null ) }
			/>
		);
	}
	const { pages } = state.report;
	const ready = ( page ) =>
		! page.builder && ! [ 'working', 'review' ].includes( page.status );
	const ids = picked.filter( ( id ) =>
		pages.some( ( page ) => page.id === id && ready( page ) )
	);
	const lowScore = pages.filter(
		( p ) => p.score !== null && p.score < 60
	).length;
	const statuses = getStatuses();
	return (
		<>
			{ state.connected && ! state.business?.proofs && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Pages quoted by AI give precise figures and real customer words. Add your proofs in Settings, under "Your business", before improving your pages.',
						'dyneoz-wordsearch-ai'
					) }
				</Notice>
			) }
			{ state.connected ? (
				<>
					<p>
						{ __(
							'Choose pages. We rewrite them so AI can quote them, and nothing changes until you approve. Their public text and your business details are sent to Wordsearch AI.',
							'dyneoz-wordsearch-ai'
						) }
					</p>
					<Button
						variant="primary"
						disabled={ busy || ! ids.length }
						accessibleWhenDisabled
						onClick={ async () =>
							( await act( '/pages', 'POST', { ids } ) ) &&
							setPicked( [] )
						}
					>
						{ __(
							'Improve the chosen pages',
							'dyneoz-wordsearch-ai'
						) }
					</Button>
				</>
			) : (
				<>
					{ lowScore > 0 && (
						<Notice status="warning" isDismissible={ false }>
							{ sprintf(
								/* translators: %d: number of pages with a low score. */
								_n(
									'%d of your pages scores under 60 — AI assistants are ignoring it. Connect to rewrite it in one click.',
									'%d of your pages score under 60 — AI assistants are ignoring them. Connect to rewrite them in one click.',
									lowScore,
									'dyneoz-wordsearch-ai'
								),
								lowScore
							) }
						</Notice>
					) }
					<Connect { ...{ state, act, busy } } />
				</>
			) }
			{ pages.length === 0 && (
				<p>
					{ __(
						'No pages were found on your site.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
			) }
			<ul className="wsai-list">
				{ pages.map( ( page ) => {
					const title =
						page.title ||
						__( '(no title)', 'dyneoz-wordsearch-ai' );
					return (
						<li
							key={ page.id }
							className={ `wsai-page wsai-check--${ pageStatus(
								page.score
							) }` }
						>
							<span className="wsai-points">
								{ page.score === null
									? '–'
									: `${ page.score } / 100` }
							</span>
							<div>
								{ state.connected && ready( page ) ? (
									<CheckboxControl
										label={ title }
										checked={ ids.includes( page.id ) }
										onChange={ ( on ) =>
											setPicked(
												on
													? [ ...ids, page.id ]
													: ids.filter(
															( id ) =>
																id !== page.id
														)
											)
										}
										__nextHasNoMarginBottom
									/>
								) : (
									<strong>{ title }</strong>
								) }
								<span className="wsai-links">
									<a href={ page.edit }>
										{ __( 'Edit', 'dyneoz-wordsearch-ai' ) }
										<span className="screen-reader-text">{ ` ${ title }` }</span>
									</a>
									{ page.view && (
										<a
											href={ page.view }
											target="_blank"
											rel="noreferrer"
										>
											{ __(
												'View',
												'dyneoz-wordsearch-ai'
											) }
											<span className="screen-reader-text">{ ` ${ title }` }</span>
										</a>
									) }
								</span>
								{ statuses[ page.status ] && (
									<p>
										{ page.status === 'working' && (
											<Spinner />
										) }{ ' ' }
										{ statuses[ page.status ] }
									</p>
								) }
								{ page.status === 'review' && (
									<p>
										<Button
											variant="primary"
											onClick={ () => setOpen( page.id ) }
										>
											{ __(
												'See the new version',
												'dyneoz-wordsearch-ai'
											) }
										</Button>
									</p>
								) }
								{ page.restore && page.status !== 'working' && (
									<p>
										<Button
											variant="secondary"
											disabled={ busy }
											onClick={ () =>
												act(
													`/pages/${ page.id }`,
													'POST',
													{ action: 'restore' }
												)
											}
										>
											{ __(
												'Put the old version back',
												'dyneoz-wordsearch-ai'
											) }
										</Button>
									</p>
								) }
								{ page.builder && (
									<p>
										{ sprintf(
											/* translators: %s: name of a page builder. */
											__(
												"This page was built with %s. We can't rework it yet.",
												'dyneoz-wordsearch-ai'
											),
											page.builder
										) }
									</p>
								) }
								{ page.problems.length > 0 && (
									<ul className="wsai-chips">
										{ page.problems.map( ( problem ) => (
											<li key={ problem }>{ problem }</li>
										) ) }
									</ul>
								) }
							</div>
						</li>
					);
				} ) }
			</ul>
		</>
	);
}

function Drafts( { drafts } ) {
	const statuses = {
		...getStatuses(),
		working: __(
			'We are writing it. It takes about 2 minutes.',
			'dyneoz-wordsearch-ai'
		),
		written: __(
			'Draft ready. Read it before publishing.',
			'dyneoz-wordsearch-ai'
		),
		publish: __( 'Published', 'dyneoz-wordsearch-ai' ),
	};
	return (
		<ul className="wsai-list">
			{ drafts.map( ( draft ) => (
				<li key={ draft.id }>
					<span>{ draft.status === 'working' && <Spinner /> }</span>
					<div>
						<strong>{ draft.title }</strong>
						<p>{ statuses[ draft.status ] }</p>
						{ draft.toVerify.length > 0 &&
							draft.status === 'written' && (
								<>
									<p>
										{ __(
											'Check these sentences: we are not sure they are true.',
											'dyneoz-wordsearch-ai'
										) }
									</p>
									<ul className="wsai-bullets">
										{ draft.toVerify.map( ( sentence ) => (
											<li key={ sentence }>
												{ sentence }
											</li>
										) ) }
									</ul>
								</>
							) }
						{ draft.edit &&
							[ 'written', 'publish' ].includes(
								draft.status
							) && (
								<a href={ draft.edit }>
									{ __(
										'Open the page',
										'dyneoz-wordsearch-ai'
									) }
									<span className="screen-reader-text">{ ` ${ draft.title }` }</span>
								</a>
							) }
					</div>
				</li>
			) ) }
		</ul>
	);
}

function NewPages( { state, act, busy, account } ) {
	const [ topics, setTopics ] = useState( null );
	const [ topic, setTopic ] = useState( '' );
	const { connected, drafts } = state;
	useEffect( () => {
		if ( connected ) {
			call( '/new-pages' ).then(
				( data ) => setTopics( data.topics ),
				() => setTopics( [] )
			);
		}
	}, [ connected ] ); // drafts.length removed — topics reload on reconnect only
	if ( ! connected ) {
		return <Connect { ...{ state, act, busy } } />;
	}
	const write = ( subject ) =>
		act( '/new-pages', 'POST', { topic: subject } );
	const disabled = busy || ! account?.newPages;
	return (
		<>
			<p>
				{ __(
					'We write a page from what your site already says. It stays a draft until you publish it.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
			{ account && (
				<p>
					{ sprintf(
						/* translators: %d: number of pages. */
						_n(
							'You can ask for %d new page.',
							'You can ask for %d new pages.',
							account.newPages,
							'dyneoz-wordsearch-ai'
						),
						account.newPages
					) }{ ' ' }
					<Plans account={ account } />
				</p>
			) }
			{ topics?.length > 0 && (
				<>
					<h2>
						{ __(
							'Questions where AI never names you',
							'dyneoz-wordsearch-ai'
						) }
					</h2>
					<p>
						{ __(
							'Your competitors answer these questions — AI recommends them. Write these pages to close the gap.',
							'dyneoz-wordsearch-ai'
						) }
					</p>
					<ul className="wsai-list">
						{ topics.map( ( subject ) => (
							<li key={ subject }>
								<Button
									variant="secondary"
									disabled={ disabled }
									accessibleWhenDisabled
									onClick={ () => write( subject ) }
									aria-label={ `${ __(
										'Write this page',
										'dyneoz-wordsearch-ai'
									) }: ${ subject }` }
								>
									{ __( 'Write', 'dyneoz-wordsearch-ai' ) }
								</Button>
								<span>{ subject }</span>
							</li>
						) ) }
					</ul>
				</>
			) }
			<form
				onSubmit={ async ( event ) => {
					event.preventDefault();
					if ( await write( topic ) ) {
						setTopic( '' );
					}
				} }
			>
				<TextControl
					label={ __(
						'Write a page on a custom topic',
						'dyneoz-wordsearch-ai'
					) }
					value={ topic }
					onChange={ setTopic }
					maxLength={ 300 }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				<Button
					variant="primary"
					type="submit"
					disabled={ disabled || topic.trim().length < 5 }
					accessibleWhenDisabled
				>
					{ __( 'Write this page', 'dyneoz-wordsearch-ai' ) }
				</Button>
			</form>
			<Drafts drafts={ drafts } />
		</>
	);
}

function Questions( { report, send, busy } ) {
	const [ text, setText ] = useState(
		report.questions.map( ( question ) => question.text ).join( '\n' )
	);
	const questions = text.split( '\n' ).filter( ( line ) => line.trim() );
	return (
		<>
			<TextareaControl
				label={ __(
					'Questions your customers could ask, one per line (50 at most)',
					'dyneoz-wordsearch-ai'
				) }
				help={ __(
					'They stay the same after the first report, so that you can compare.',
					'dyneoz-wordsearch-ai'
				) }
				rows={ 15 }
				value={ text }
				onChange={ setText }
				__nextHasNoMarginBottom
			/>
			<p>
				<Button
					variant="primary"
					disabled={
						busy || ! questions.length || questions.length > 50
					}
					accessibleWhenDisabled
					onClick={ async () => {
						if ( await send( { questions } ) ) {
							await send( { run: true } );
						}
					} }
				>
					{ __( 'Ask AI these questions', 'dyneoz-wordsearch-ai' ) }
				</Button>
			</p>
		</>
	);
}

function Measures( { report } ) {
	return (
		<ul className="wsai-list">
			{ report.measures.map( ( measure ) => (
				<li key={ measure.date }>
					<span>
						{ new Date( measure.date ).toLocaleDateString(
							document.documentElement.lang || undefined
						) }
					</span>
					<div>
						{ measure.status === 'done' ? (
							<>
								<strong>
									{ sprintf(
										/* translators: 1: number of questions where AI names the site, 2: number of questions. */
										__(
											'AI names you on %1$d questions out of %2$d',
											'dyneoz-wordsearch-ai'
										),
										measure.named,
										report.questions?.length ?? 0
									) }
								</strong>
								<progress
									max="100"
									value={ measure.score }
									aria-hidden="true"
								/>
							</>
						) : (
							__( 'Next check', 'dyneoz-wordsearch-ai' )
						) }
					</div>
				</li>
			) ) }
		</ul>
	);
}

function Answers( { state, act, busy, account } ) {
	const [ report, setReport ] = useState( null );
	const [ error, setError ] = useState( '' );
	const [ sending, setSending ] = useState( false );
	const [ lastRefreshed, setLastRefreshed ] = useState( null );
	const { connected } = state;
	const load = () =>
		call( '/answers' ).then(
			( data ) => {
				setReport( data );
				setLastRefreshed( new Date() );
			},
			( problem ) => setError( problem.message )
		);
	const send = async ( data ) => {
		setSending( true );
		setError( '' );
		try {
			setReport( await call( '/answers', 'POST', data ) );
			return true;
		} catch ( problem ) {
			setError( problem.message );
			return false;
		} finally {
			setSending( false );
		}
	};
	useEffect( () => {
		if ( connected ) {
			load();
		}
	}, [ connected ] );
	const running = report?.measures.some(
		( { date, status } ) =>
			status === 'running' ||
			( status === 'scheduled' && new Date( date ) < new Date() )
	);
	const waiting = running || report?.preparing;
	useEffect( () => {
		if ( ! waiting ) {
			return undefined;
		}
		const timer = setInterval( load, 10000 );
		return () => clearInterval( timer );
	}, [ waiting ] );

	if ( ! connected ) {
		return (
			<div className="wsai-blur-wrap">
				<div className="wsai-blur-content" aria-hidden="true">
					<ul className="wsai-list">
						{ [
							[ '8 / 10', 80 ],
							[ '2 / 10', 20 ],
							[ '5 / 10', 50 ],
						].map( ( [ label, val ], i ) => (
							<li key={ i }>
								<span className="wsai-points">{ label }</span>
								<div>
									<strong>
										{ '█'.repeat( 22 + i * 4 ) }
									</strong>
									<progress
										max="100"
										value={ val }
										aria-hidden="true"
									/>
								</div>
							</li>
						) ) }
					</ul>
				</div>
				<div className="wsai-blur-overlay">
					<strong>
						{ __(
							'Is AI naming you when customers ask?',
							'dyneoz-wordsearch-ai'
						) }
					</strong>
					<p>
						{ __(
							'Connect to see which questions name you — and which ones send your customers to competitors instead.',
							'dyneoz-wordsearch-ai'
						) }
					</p>
					<Connect { ...{ state, act, busy } } />
				</div>
			</div>
		);
	}
	if ( ! report ) {
		return <p role="status">{ error ? error : <Spinner /> }</p>;
	}
	const done = report.measures.some( ( { status } ) => status === 'done' );
	return (
		<>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			<p>
				{ __(
					'We ask several AI tools the questions your customers could ask, and see whether they name you.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
			{ waiting && (
				<p role="status">
					<Spinner />{ ' ' }
					{ running
						? __(
								'We are asking the questions. It can take 30 minutes: we will email you.',
								'dyneoz-wordsearch-ai'
							)
						: __(
								'We are reading your site to prepare the questions. It takes about 2 minutes.',
								'dyneoz-wordsearch-ai'
							) }
				</p>
			) }
			{ ! waiting && lastRefreshed && (
				<span
					className="screen-reader-text"
					role="status"
					aria-live="polite"
				>
					{ sprintf(
						/* translators: %s: time of the last score refresh. */
						__( 'Score updated at %s', 'dyneoz-wordsearch-ai' ),
						lastRefreshed.toLocaleTimeString(
							document.documentElement.lang || undefined
						)
					) }
				</span>
			) }
			{ ! waiting && report.editable && report.reports_left > 0 && (
				<>
					{ report.questions.length > 0 ? (
						<Questions
							key={ report.questions.length }
							{ ...{ report, send } }
							busy={ sending }
						/>
					) : (
						<>
							<p>
								{ __(
									'We read your public pages and write 50 questions. You can change them before they are asked.',
									'dyneoz-wordsearch-ai'
								) }
							</p>
							<Button
								variant="primary"
								disabled={ sending }
								onClick={ () => send( {} ) }
							>
								{ __(
									'Prepare my questions',
									'dyneoz-wordsearch-ai'
								) }
							</Button>
						</>
					) }
				</>
			) }
			{ report.editable && ! report.reports_left && account && (
				<p>
					<Button
						variant="primary"
						href={ account.buyUrl }
						target="_blank"
						rel="noreferrer"
					>
						{ __( 'Get credits →', 'dyneoz-wordsearch-ai' ) }
					</Button>
				</p>
			) }
			<Measures report={ report } />
			{ ! report.editable && ! waiting && report.reports_left > 0 && (
				<Button
					variant="primary"
					disabled={ sending }
					onClick={ () => send( { run: true } ) }
				>
					{ __( 'Check again now', 'dyneoz-wordsearch-ai' ) }
				</Button>
			) }
			{ done && (
				<>
					<Drop { ...{ account } } change={ report.change } />
					{ report.competitors.length > 0 && (
						<p>
							{ sprintf(
								/* translators: %s: list of websites. */
								__(
									'Competitors AI cites most: %s',
									'dyneoz-wordsearch-ai'
								),
								report.competitors.join( ', ' )
							) }
						</p>
					) }
					<Sources sources={ report.sources || [] } />
					<p>
						{ __(
							'AI answers change from one try to the next, and from one person to another. Look at the trend, not at one answer.',
							'dyneoz-wordsearch-ai'
						) }
					</p>
					{ report.questions.map( ( question ) => (
						<details key={ question.text }>
							<summary>
								{ question.text }{ ' ' }
								<strong>
									{ question.named
										? __(
												"You're named",
												'dyneoz-wordsearch-ai'
											)
										: __(
												"You're missing",
												'dyneoz-wordsearch-ai'
											) }
								</strong>
							</summary>
							{ question.answers.map( ( answer ) => (
								<Answer key={ answer.ai } answer={ answer } />
							) ) }
						</details>
					) ) }
				</>
			) }
		</>
	);
}

function sourceAdvice( kind ) {
	switch ( kind ) {
		case 'directory':
			return __(
				'Create your listing, or complete it: services, area, hours, photos.',
				'dyneoz-wordsearch-ai'
			);
		case 'reviews':
			return __(
				'Ask your happy customers to leave a review there.',
				'dyneoz-wordsearch-ai'
			);
		case 'forum':
			return __(
				"Answer people's questions there under your own name. Help first, never advertise.",
				'dyneoz-wordsearch-ai'
			);
		case 'video':
			return __(
				'Publish a short video that answers the question.',
				'dyneoz-wordsearch-ai'
			);
		case 'encyclopedia':
			return __(
				'Only if your business is well known: add facts with their sources, never promotional text.',
				'dyneoz-wordsearch-ai'
			);
		case 'social':
			return __(
				'Keep your page complete and share useful answers there.',
				'dyneoz-wordsearch-ai'
			);
		default:
			return __(
				'Ask the author to add you. Give a real reason: a fact, a price, a customer story.',
				'dyneoz-wordsearch-ai'
			);
	}
}

function pageLabel( url ) {
	try {
		const page = new URL( url );
		const path = ( page.pathname + page.search ).replace(
			/^\/+|\/+$/g,
			''
		);
		return path.length > 60
			? `${ path.slice( 0, 57 ) }…`
			: path || page.hostname;
	} catch {
		return '';
	}
}

function Sources( { sources } ) {
	if ( sources.length === 0 ) {
		return null;
	}
	return (
		<>
			<h3>{ __( 'Where to appear', 'dyneoz-wordsearch-ai' ) }</h3>
			<p>
				{ __(
					"When AI doesn't name you, it relies on these sites. Being present on them gives you more chances to be named next time.",
					'dyneoz-wordsearch-ai'
				) }
			</p>
			<ol>
				{ sources.map( ( source ) => {
					const pages = source.pages.filter(
						( url ) =>
							/^https?:\/\//.test( url ) && pageLabel( url )
					);
					return (
						<li key={ source.domain }>
							<strong>{ source.domain }</strong>
							{ ' · ' }
							{ source.ais.join( ', ' ) }
							{ ' · ' }
							{ sprintf(
								/* translators: %d: number of questions. */
								_n(
									'%d question',
									'%d questions',
									source.questions,
									'dyneoz-wordsearch-ai'
								),
								source.questions
							) }
							<br />
							{ sourceAdvice( source.kind ) }
							{ pages.length > 0 && (
								<>
									<br />
									{ __(
										'Pages cited:',
										'dyneoz-wordsearch-ai'
									) }
									{ pages.map( ( url, index ) => (
										<Fragment key={ url }>
											{ index > 0 ? ', ' : ' ' }
											<a
												href={ url }
												target="_blank"
												rel="noreferrer"
											>
												{ pageLabel( url ) }
											</a>
										</Fragment>
									) ) }
								</>
							) }
						</li>
					);
				} ) }
			</ol>
		</>
	);
}

function Trend( { now, before } ) {
	if ( ! before ) {
		return null;
	}
	const change = Math.round( ( ( now - before ) / before ) * 100 );
	return (
		<span className="wsai-visits-trend">
			{ ' ' }
			{ sprintf(
				/* translators: %s: change in percent, with its sign, compared with the 30 days before. */
				__( '(%s%% vs the 30 days before)', 'dyneoz-wordsearch-ai' ),
				change > 0 ? `+${ change }` : String( change )
			) }
		</span>
	);
}

function Visits( { state } ) {
	const visits = state.visits || {};
	const reads = ( visits.sources || [] ).filter( ( s ) => s.kind === 'read' );
	const sent = ( visits.sources || [] ).filter( ( s ) => s.kind === 'visit' );
	const list = ( items ) =>
		items.map( ( item ) => `${ item.source } ${ item.hits }` ).join( ', ' );
	return (
		<>
			<h2>{ __( 'AI visits, last 30 days', 'dyneoz-wordsearch-ai' ) }</h2>
			{ ! visits.reads && ! visits.visits && (
				<p>
					{ __(
						'No AI visit counted yet. Counting started when this version was installed; the first numbers can take a few days.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
			) }
			<p>
				<strong>
					{ sprintf(
						/* translators: %d: number of pages read. */
						_n(
							'AI tools read %d page of your site.',
							'AI tools read %d pages of your site.',
							visits.reads || 0,
							'dyneoz-wordsearch-ai'
						),
						visits.reads || 0
					) }
				</strong>
				<Trend
					now={ visits.reads || 0 }
					before={ visits.before?.reads }
				/>
				{ reads.length > 0 && (
					<>
						<br />
						{ list( reads ) }
					</>
				) }
			</p>
			<p>
				<strong>
					{ sprintf(
						/* translators: %d: number of visitors. */
						_n(
							'AI assistants sent you %d visitor.',
							'AI assistants sent you %d visitors.',
							visits.visits || 0,
							'dyneoz-wordsearch-ai'
						),
						visits.visits || 0
					) }
				</strong>
				<Trend
					now={ visits.visits || 0 }
					before={ visits.before?.visits }
				/>
				{ sent.length > 0 && (
					<>
						<br />
						{ list( sent ) }
					</>
				) }
			</p>
			{ visits.pages?.length > 0 && (
				<>
					<h3>
						{ __(
							'Pages AI cares about most',
							'dyneoz-wordsearch-ai'
						) }
					</h3>
					<ol>
						{ visits.pages.map( ( page ) => (
							<li key={ page.path }>
								{ page.path }{ ' ' }
								<span className="wsai-visits-trend">
									({ page.hits })
								</span>
							</li>
						) ) }
					</ol>
				</>
			) }
			<p className="description">
				{ __(
					'Counted on your site only, without cookies or personal data. Pages served by a cache plugin may be missed, so the real numbers can be higher.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
		</>
	);
}

function Answer( { answer } ) {
	const sources = answer.sources.filter( ( url ) =>
		/^https?:\/\//.test( url )
	);
	const named =
		Array.isArray( answer.named ) && answer.named.length > 0
			? answer.named[ answer.named.length - 1 ]
			: false;
	return (
		<>
			<p>
				<strong>{ answer.ai }</strong>{ ' ' }
				{ named
					? __( 'names you', 'dyneoz-wordsearch-ai' )
					: __( "doesn't name you", 'dyneoz-wordsearch-ai' ) }
				{ answer.rank &&
					` (${ sprintf(
						/* translators: %d: position among the sources of an answer. */
						__( 'source number %d', 'dyneoz-wordsearch-ai' ),
						answer.rank
					) })` }
			</p>
			{ sources.length > 0 && (
				<p>
					{ __( 'Sources:', 'dyneoz-wordsearch-ai' ) }
					{ sources.map( ( url ) => {
						let hostname;
						try {
							hostname = new URL( url ).hostname;
						} catch {
							return null;
						}
						return (
							<Fragment key={ url }>
								{ ' ' }
								<a
									href={ url }
									target="_blank"
									rel="noreferrer"
								>
									{ hostname }
								</a>
							</Fragment>
						);
					} ) }
				</p>
			) }
		</>
	);
}

function Drop( { change, account } ) {
	return (
		change !== null &&
		change <= -10 && (
			<div className="wsai-drop" role="alert">
				<span className="wsai-drop-icon" aria-hidden="true">
					↓
				</span>
				<span>
					{ sprintf(
						/* translators: %d: number of points lost. */
						__(
							'Your AI ranking dropped %d points — act before competitors pull further ahead.',
							'dyneoz-wordsearch-ai'
						),
						-change
					) }{ ' ' }
					<Plans account={ account } />
				</span>
			</div>
		)
	);
}

function Services( { services, setServices } ) {
	const change = ( index, changes ) =>
		setServices(
			services.map( ( service, i ) =>
				i === index ? { ...service, ...changes } : service
			)
		);
	return (
		<fieldset>
			<legend>{ __( 'What you sell', 'dyneoz-wordsearch-ai' ) }</legend>
			{ services.map( ( service, index ) => (
				<div className="wsai-service" key={ index }>
					<TextControl
						label={ __(
							'Service or product',
							'dyneoz-wordsearch-ai'
						) }
						value={ service.name }
						onChange={ ( name ) => change( index, { name } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<TextControl
						label={ __(
							'Details or price',
							'dyneoz-wordsearch-ai'
						) }
						value={ service.details }
						onChange={ ( details ) => change( index, { details } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<Button
						variant="tertiary"
						onClick={ () =>
							setServices(
								services.filter( ( _, i ) => i !== index )
							)
						}
						aria-label={ `${ __( 'Remove', 'dyneoz-wordsearch-ai' ) } ${
							service.name ||
							__( 'this service', 'dyneoz-wordsearch-ai' )
						}` }
					>
						{ __( 'Remove', 'dyneoz-wordsearch-ai' ) }
					</Button>
				</div>
			) ) }
			<Button
				variant="secondary"
				onClick={ () =>
					setServices( [ ...services, { name: '', details: '' } ] )
				}
			>
				{ __( 'Add a service', 'dyneoz-wordsearch-ai' ) }
			</Button>
		</fieldset>
	);
}

function Hours( { hours, setHours } ) {
	// Deferred so __() runs inside a render, after translations are loaded.
	const days = [
		__( 'Monday', 'dyneoz-wordsearch-ai' ),
		__( 'Tuesday', 'dyneoz-wordsearch-ai' ),
		__( 'Wednesday', 'dyneoz-wordsearch-ai' ),
		__( 'Thursday', 'dyneoz-wordsearch-ai' ),
		__( 'Friday', 'dyneoz-wordsearch-ai' ),
		__( 'Saturday', 'dyneoz-wordsearch-ai' ),
		__( 'Sunday', 'dyneoz-wordsearch-ai' ),
	];
	return (
		<fieldset>
			<legend>{ __( 'Opening hours', 'dyneoz-wordsearch-ai' ) }</legend>
			<p>
				{ __(
					'Example: 09:00–12:00, 14:00–18:00. Leave closed days empty.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
			{ days.map( ( day, index ) => (
				<TextControl
					key={ day }
					label={ day }
					value={ hours[ index ] || '' }
					onChange={ ( value ) =>
						setHours(
							days.map( ( _, i ) =>
								i === index ? value : hours[ i ] || ''
							)
						)
					}
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			) ) }
		</fieldset>
	);
}

function Sheet( { state, act, busy, account } ) {
	const { sheet } = state;
	if ( ! sheet ) {
		return null;
	}
	if ( sheet.working ) {
		return (
			<p role="status">
				<Spinner />{ ' ' }
				{ __(
					'We are reading your site. It takes about 2 minutes.',
					'dyneoz-wordsearch-ai'
				) }
			</p>
		);
	}
	return (
		<>
			{ sheet.failed && (
				<p role="status">
					{ __(
						"We couldn't read your site. This wasn't counted: you can try again.",
						'dyneoz-wordsearch-ai'
					) }
				</p>
			) }
			{ sheet.services && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'We filled in the form from your site. Check each line, then save. Nothing is public before that.',
						'dyneoz-wordsearch-ai'
					) }
				</Notice>
			) }
			{ account?.sheet > 0 && ! sheet.services && (
				<p>
					{ __(
						'We can read your public pages and fill in this form for you.',
						'dyneoz-wordsearch-ai'
					) }{ ' ' }
					<Button
						variant="secondary"
						disabled={ busy }
						onClick={ () => act( '/sheet', 'POST' ) }
					>
						{ __( 'Fill it in for me', 'dyneoz-wordsearch-ai' ) }
					</Button>
				</p>
			) }
		</>
	);
}

function Settings( { state, act, busy, account } ) {
	return (
		<>
			<h2>{ __( 'Connection', 'dyneoz-wordsearch-ai' ) }</h2>
			{ state.connected ? (
				<p>
					{ sprintf(
						/* translators: %s: email address. */
						__(
							'Connected to the account %s.',
							'dyneoz-wordsearch-ai'
						),
						state.email
					) }{ ' ' }
					<Button
						variant="secondary"
						disabled={ busy }
						onClick={ () => act( '/key', 'DELETE' ) }
					>
						{ __( 'Disconnect', 'dyneoz-wordsearch-ai' ) }
					</Button>
				</p>
			) : (
				<Connect { ...{ state, act, busy } } />
			) }
			{ state.connected && account && <Webmaster account={ account } /> }
			<h2>{ __( 'Your business', 'dyneoz-wordsearch-ai' ) }</h2>
			<Sheet { ...{ state, act, busy, account } } />
			<Business
				key={ state.sheet?.services ? 'prefilled' : 'empty' }
				{ ...{ state, act, busy } }
				label={ __( 'Save', 'dyneoz-wordsearch-ai' ) }
				full
			/>
			<h2>{ __( 'Your data', 'dyneoz-wordsearch-ai' ) }</h2>
			<ToggleControl
				label={ __(
					'Delete everything when I delete the plugin',
					'dyneoz-wordsearch-ai'
				) }
				checked={ state.deleteData }
				disabled={ busy }
				onChange={ ( deleteData ) =>
					act( '/settings', 'POST', { deleteData } )
				}
				__nextHasNoMarginBottom
			/>
			<h2>{ __( 'Activity log', 'dyneoz-wordsearch-ai' ) }</h2>
			<History />
		</>
	);
}

function History() {
	const [ lines, setLines ] = useState( null );
	useEffect( () => {
		call( '/log' ).then( setLines, () => setLines( [] ) );
	}, [] );
	if ( ! lines ) {
		return <Spinner />;
	}
	return lines.length ? (
		<ul className="wsai-list">
			{ lines.map( ( line ) => (
				<li key={ line.id }>
					<span>{ line.date }</span>
					<div>
						<strong>{ line.action }</strong> { line.detail }
						<p>{ line.user }</p>
					</div>
				</li>
			) ) }
		</ul>
	) : (
		<p>{ __( 'Nothing yet.', 'dyneoz-wordsearch-ai' ) }</p>
	);
}

function Wizard( { state, act, busy } ) {
	const [ step, setStep ] = useState(
		state.connected ? 'business' : 'connect'
	);
	const finish = ( fixes ) =>
		act( '/settings', 'POST', { fixes, onboarded: true } );
	useEffect( () => {
		if ( state.connected ) {
			setStep( ( current ) =>
				current === 'connect' ? 'business' : current
			);
		}
	}, [ state.connected ] );

	let stepIndex = 2;
	if ( step === 'connect' ) {
		stepIndex = 0;
	} else if ( step === 'business' ) {
		stepIndex = 1;
	}

	if ( step === 'connect' ) {
		return (
			<>
				<WizardProgress current={ stepIndex } />
				<h2>
					{ __(
						'Is AI recommending you to your customers?',
						'dyneoz-wordsearch-ai'
					) }
				</h2>
				<p>
					{ __(
						'Connect your site to check it from the outside, the way ChatGPT and Perplexity do. Free, takes 30 seconds.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
				<Connect { ...{ state, act, busy } } />
				<Button
					variant="tertiary"
					onClick={ () => setStep( 'business' ) }
				>
					{ __(
						'Continue without connecting',
						'dyneoz-wordsearch-ai'
					) }
				</Button>
			</>
		);
	}
	if ( step === 'business' ) {
		return (
			<>
				<WizardProgress current={ stepIndex } />
				<h2>{ __( 'Tell AI who you are', 'dyneoz-wordsearch-ai' ) }</h2>
				<p>
					{ __(
						'This takes 2 minutes. It is used to generate every improvement.',
						'dyneoz-wordsearch-ai'
					) }
				</p>
				<Business
					{ ...{ state, act, busy } }
					label={ __( 'Get my score', 'dyneoz-wordsearch-ai' ) }
					after={ () => {
						setStep( 'score' );
						act( '/diagnostic', 'POST' );
					} }
				/>
			</>
		);
	}
	return state.report ? (
		<>
			<WizardProgress current={ stepIndex } />
			<Score report={ state.report } sector={ state.business?.sector } />
			<p>
				{ ( () => {
					const s = state.report.score;
					if ( s >= 67 ) {
						return __(
							'Good start — you are ahead of most sites. Apply the last fixes to reach the top 10%% of your sector.',
							'dyneoz-wordsearch-ai'
						);
					}
					if ( s >= 34 ) {
						return sprintf(
							/* translators: %d: points left before 100. */
							__(
								'You are leaving %d points on the table. Each fix below takes one click and directly raises what AI reads about you.',
								'dyneoz-wordsearch-ai'
							),
							100 - s
						);
					}
					return __(
						'AI is currently not recommending your site. Without these fixes, ChatGPT and Perplexity will keep sending your customers to competitors.',
						'dyneoz-wordsearch-ai'
					);
				} )() }
			</p>
			<Button
				variant="primary"
				disabled={ busy }
				onClick={ async () =>
					( await finish( ALL_FIXES ) ) &&
					act( '/diagnostic', 'POST' )
				}
			>
				{ __( 'Apply all fixes now', 'dyneoz-wordsearch-ai' ) }
			</Button>{ ' ' }
			<Button
				variant="tertiary"
				disabled={ busy }
				onClick={ () => finish( {} ) }
			>
				{ __( 'I will do it later', 'dyneoz-wordsearch-ai' ) }
			</Button>
		</>
	) : (
		<p role="status">
			<Spinner /> { __( 'Checking your site…', 'dyneoz-wordsearch-ai' ) }
		</p>
	);
}

function App() {
	const [ state, setState ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ account, setAccount ] = useState( null );
	const [ scoreDelta, setScoreDelta ] = useState( null );
	const prevScoreRef = useRef( null );
	const [ error, setError ] = useState(
		new URLSearchParams( window.location.search ).has( 'connection' )
			? __(
					"The connection didn't work. Try again.",
					'dyneoz-wordsearch-ai'
				)
			: ''
	);

	// Sends a change, shows the new state, fires confetti when score improves.
	const act = async ( path, method, data ) => {
		setBusy( true );
		setError( '' );
		try {
			const next = await call( path, method, data );
			const newScore = next?.report?.score;
			if ( newScore !== undefined ) {
				if (
					prevScoreRef.current !== null &&
					newScore > prevScoreRef.current
				) {
					burst();
					setScoreDelta( {
						delta: newScore - prevScoreRef.current,
						score: newScore,
					} );
				}
				prevScoreRef.current = newScore;
			}
			setState( next );
			return true;
		} catch ( problem ) {
			setError( problem.message );
			return false;
		} finally {
			setBusy( false );
		}
	};

	const load = () =>
		call( '/state' ).then(
			( data ) => {
				if (
					prevScoreRef.current === null &&
					data?.report?.score !== undefined
				) {
					prevScoreRef.current = data.report.score;
				}
				setState( data );
			},
			( problem ) => setError( problem.message )
		);

	useEffect( () => {
		load();
	}, [] );

	// The outside checks take up to a few minutes.
	const running =
		state?.report?.running ||
		state?.sheet?.working ||
		state?.drafts?.some( ( { status } ) => status === 'working' ) ||
		state?.report?.pages?.some( ( { status } ) => status === 'working' );
	useEffect( () => {
		if ( ! running ) {
			return undefined;
		}
		const timer = setInterval( load, 5000 );
		return () => clearInterval( timer );
	}, [ running ] );

	const connected = state?.connected;

	// Set up focus listener once per connection session (re-read account when
	// the user comes back from the payment page).
	useEffect( () => {
		if ( ! connected ) {
			return;
		}
		const read = () =>
			call( '/account' ).then( setAccount, () => setAccount( null ) );
		window.addEventListener( 'focus', read );
		return () => window.removeEventListener( 'focus', read );
	}, [ connected ] );

	// Refresh account balance after each action completes.
	useEffect( () => {
		if ( busy || ! connected ) {
			return;
		}
		call( '/account' ).then( setAccount, () => setAccount( null ) );
	}, [ busy, connected ] );

	// Tabs with live badge counts — deferred so __() runs after translations load.
	const TABS = useMemo( () => {
		const checksFailed =
			state?.report?.checks?.filter(
				( c ) => c.points !== c.max && c.points !== null
			).length || 0;
		const fixesPending = state
			? Object.keys( ALL_FIXES ).length -
				Object.values( state.fixes ).filter( Boolean ).length
			: 0;
		const pagesLow =
			state?.report?.pages?.filter(
				( p ) => p.score !== null && p.score < 60
			).length || 0;

		const badge = ( n, variant ) =>
			n > 0 ? (
				<span
					className={ `wsai-tab-badge${ variant ? ` wsai-tab-badge--${ variant }` : '' }` }
					aria-label={ String( n ) }
				>
					{ n }
				</span>
			) : null;

		return {
			score: [
				<>
					{ __( 'My score', 'dyneoz-wordsearch-ai' ) }
					{ badge( checksFailed, 'red' ) }
				</>,
				Checks,
			],
			fixes: [
				<>
					{ __( 'Basic fixes', 'dyneoz-wordsearch-ai' ) }
					{ badge( fixesPending, 'red' ) }
				</>,
				Fixes,
			],
			pages: [
				<>
					{ __( 'My pages', 'dyneoz-wordsearch-ai' ) }
					{ badge( pagesLow, 'orange' ) }
				</>,
				Pages,
			],
			newPages: [ __( 'New pages', 'dyneoz-wordsearch-ai' ), NewPages ],
			answers: [ __( 'AI answers', 'dyneoz-wordsearch-ai' ), Answers ],
			visits: [ __( 'AI visits', 'dyneoz-wordsearch-ai' ), Visits ],
			settings: [ __( 'Settings', 'dyneoz-wordsearch-ai' ), Settings ],
		};
	}, [ state ] );

	const [ streak ] = useState( () => recordStreak() );

	const props = { state, act, busy, account };
	return (
		<>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			<TopBar account={ account } streak={ streak } />
			{ scoreDelta && (
				<ScoreDelta
					delta={ scoreDelta.delta }
					score={ scoreDelta.score }
					onDone={ () => setScoreDelta( null ) }
				/>
			) }
			{ ! state && ! error && <Spinner /> }
			{ state && ! state.onboarded && <Wizard { ...props } /> }
			{ state?.onboarded && (
				<TabPanel
					tabs={ Object.entries( TABS ).map(
						( [ name, [ title ] ] ) => ( {
							name,
							title,
						} )
					) }
				>
					{ ( { name } ) => {
						const Screen = TABS[ name ][ 1 ];
						return <Screen { ...props } />;
					} }
				</TabPanel>
			) }
		</>
	);
}

createRoot( document.getElementById( 'wordsearch-ai-admin' ) ).render(
	<App />
);
