/**
 * Webpack configuration.
 *
 * Extends the @wordpress/scripts default: the editor bundle (src/blocks.js) plus
 * the frontend view script for the vendor website link.
 *
 * @package
 */

const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const path = require( 'path' );

module.exports = {
	...defaultConfig,
	entry: {
		blocks: path.resolve( __dirname, 'src/blocks.js' ),
		'vendor-store-website-view': path.resolve(
			__dirname,
			'blocks/vendor-store-website/src/view.js'
		),
	},
};
