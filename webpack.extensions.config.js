/**
 * The build of OrillaCart Extensions' scripts: the shop's own (webpack.config.js), with the words in the plugin's text
 * domain. A script has one file of translations, its plugin's, and the parts it shares with the shop's screens are built
 * into it, so their words move with them.
 */
const path = require( 'path' );
const shop = require( './webpack.config' );

module.exports = {
	...shop,
	module: {
		...shop.module,
		rules: [
			...shop.module.rules,
			{
				test: /\.tsx?$/,
				include: path.resolve( __dirname, 'assets' ),
				enforce: 'pre',
				use: {
					loader: require.resolve( './tools/webpack/text-domain' ),
					options: {
						from: 'orillacart',
						to: 'orillacart-extensions',
					},
				},
			},
		],
	},
};
