<?php
/**
 * Automated traffic detection.
 *
 * @package YourWordpressAd
 */

namespace YourWordpressAd\Tracking;

defined( 'ABSPATH' ) || exit;

/**
 * User-agent based bot filter.
 */
final class BotDetector {

	/**
	 * Pattern for known crawlers, monitors, headless browsers and HTTP libraries.
	 */
	private const PATTERN = '/bot\b|bot[\/;\-_ ]|crawl|spider|slurp|mediapartners|adsbot|facebookexternalhit|embedly|quora link|outbrain|pinterest|vkshare|w3c_validator|whatsapp|telegram|discord|skype|preview|headless|phantomjs|selenium|puppeteer|playwright|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|statuscake|site24x7|newrelic|datadog|curl|wget|python|java\/|go-http|okhttp|libwww|httpclient|axios|node-fetch|guzzle|scrapy|feed|rss|archive\.org|ia_archiver|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|claudebot|ccbot|yandex|baidu|duckduck|bingpreview|applebot|amazonbot/i';

	/**
	 * Whether the UA looks automated.
	 *
	 * @param string $user_agent UA.
	 */
	public static function is_bot( string $user_agent ): bool {
		$ua     = trim( $user_agent );
		$is_bot = '' === $ua || strlen( $ua ) < 12 || (bool) preg_match( self::PATTERN, $ua );
		/**
		 * Filters bot detection.
		 *
		 * @param bool   $is_bot     Result.
		 * @param string $user_agent UA.
		 */
		return (bool) apply_filters( 'ywa_is_bot', $is_bot, $ua );
	}
}
