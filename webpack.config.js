/**
 * Build config: extends @wordpress/scripts with two entries.
 * - admin: the React administration app (build/admin.js, build/admin.css)
 * - block/index: the Gutenberg block editor script (build/block/*)
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	entry: {
		admin: './src/admin/index.js',
		'block/index': './src/block/index.js',
	},
};
