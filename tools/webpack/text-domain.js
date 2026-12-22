/**
 * A webpack loader: gives the words of a source file another plugin's text domain, the last argument of `__()` and its
 * kind. Options: `from` and `to`.
 *
 * @param {string} source
 * @return {string} the source, its words in the other domain
 */
module.exports = function textDomain( source ) {
	const { from, to } = this.getOptions();
	return source.replace(
		new RegExp( `(,\\s*)'${ from }'(\\s*,?\\s*\\))`, 'g' ),
		`$1'${ to }'$2`
	);
};
