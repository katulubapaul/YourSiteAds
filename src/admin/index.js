/**
 * YourSiteAds administration app.
 */
import { createRoot } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ToastProvider } from './components/ui';
import Overview from './pages/Overview';
import Ads from './pages/Ads';
import Campaigns from './pages/Campaigns';
import Advertisers from './pages/Advertisers';
import Placements from './pages/Placements';
import Analytics from './pages/Analytics';
import Reports from './pages/Reports';
import Optimization from './pages/Optimization';
import Settings from './pages/Settings';
import Docs from './pages/Docs';
import './admin.scss';

const PAGES = {
	overview: Overview,
	ads: Ads,
	campaigns: Campaigns,
	advertisers: Advertisers,
	placements: Placements,
	analytics: Analytics,
	reports: Reports,
	optimization: Optimization,
	settings: Settings,
	docs: Docs,
};

function Nav( { current } ) {
	const pages = window.yourSiteAdsAdmin?.pages || [];
	return (
		<nav
			className="ysa-nav"
			aria-label={ __( 'YourSiteAds sections', 'yoursiteads' ) }
		>
			<a className="ysa-brand" href={ pages[ 0 ]?.url }>
				<img
					className="ysa-brand__logo"
					src={ window.yourSiteAdsAdmin?.logo }
					alt=""
					width="36"
					height="36"
				/>
				<span>
					<strong>YourSiteAds</strong>
					<small>
						{ __(
							'Your Website. Your Advertisements. Your Analytics.',
							'yoursiteads'
						) }
					</small>
				</span>
			</a>
			<ul>
				{ pages.map( ( p ) => (
					<li key={ p.key }>
						<a
							href={ p.url }
							className={ p.key === current ? 'is-active' : '' }
							aria-current={
								p.key === current ? 'page' : undefined
							}
						>
							{ p.title }
						</a>
					</li>
				) ) }
			</ul>
		</nav>
	);
}

function App( { page } ) {
	const Page = PAGES[ page ] || Overview;
	return (
		<ToastProvider>
			<div className="ysa-app">
				<Nav current={ page } />
				<main className="ysa-main">
					<Page />
				</main>
			</div>
		</ToastProvider>
	);
}

const root = document.getElementById( 'ysa-admin-root' );
if ( root ) {
	createRoot( root ).render(
		<App page={ root.dataset.page || 'overview' } />
	);
}
