/**
 * “Duplicate” in the actions menu (⋮) of a template, in the Site Editor
 * (Appearance → Editor → Templates).
 *
 * Script module of the entity action registered in PHP with
 * wp_register_entity_actions() (WordPress 7.2+): the server declares the
 * action and its label, this file provides what only JavaScript can.
 *
 * The copy is a custom template. It gets a slug of its own, so it never
 * replaces the original in the template hierarchy, and it can be assigned to
 * a page or a post from the editor. It is created through the standard REST
 * route of the templates, like a template added by hand.
 */
const { __, sprintf } = window.wp.i18n;

const ACTION = 'zaa-duplicate-template';
const PREFIX = 'wp-custom-template-';

/**
 * A title or a content, given as a string or as { raw, rendered }.
 *
 * @param {string|Object} value Field of a template record.
 * @return {string} Its raw text.
 */
function text( value ) {
	if ( 'string' === typeof value ) {
		return value;
	}

	return ( value && ( value.raw || value.rendered ) ) || '';
}

/**
 * “Name (copy)”, then “Name (copy 2)”… until the title is free.
 *
 * @param {string} title Title of the original.
 * @param {Object} taken Titles in use, as keys.
 * @return {string} Title of the copy.
 */
function copyTitle( title, taken ) {
	/* translators: %s: name of the original. */
	let name = sprintf( __( '%s (copy)', 'zaa-cc-duplicate' ), title );
	let count = 2;

	while ( taken[ name ] ) {
		/* translators: 1: name of the original, 2: copy number. */
		name = sprintf( __( '%1$s (copy %2$d)', 'zaa-cc-duplicate' ), title, count );
		count++;
	}

	return name;
}

/**
 * Slug of a custom template, free among the theme files and the database.
 *
 * The prefix is the one WordPress gives to custom templates: without it a
 * slug such as “page-copy” would apply by itself to the page “copy”.
 *
 * @param {string} slug  Slug of the original.
 * @param {Object} taken Slugs in use, as keys.
 * @return {string} Slug of the copy.
 */
function copySlug( slug, taken ) {
	let base = String( slug || 'template' ).replace( /-copy(-\d+)?$/, '' );
	let count = 2;

	base = ( base.startsWith( PREFIX ) ? base : PREFIX + base ) + '-copy';

	let candidate = base;

	while ( taken[ candidate ] ) {
		candidate = base + '-' + count;
		count++;
	}

	return candidate;
}

/**
 * Create the copy, then say so with a link to edit it.
 *
 * @param {Object[]} items   Templates the action was called on (one).
 * @param {Object}   context Given by the menu: its registry and callback.
 */
async function duplicate( items, context ) {
	const item = items && items[ 0 ];
	const data = ( context && context.registry ) || window.wp.data;

	if ( ! item ) {
		return;
	}

	try {
		const records = await data.resolveSelect( 'core' ).getEntityRecords( 'postType', 'wp_template', { per_page: -1 } );
		const slugs = {};
		const titles = {};

		( records || [] ).forEach( ( record ) => {
			slugs[ record.slug ] = true;
			titles[ text( record.title ) ] = true;
		} );

		const created = await data.dispatch( 'core' ).saveEntityRecord(
			'postType',
			'wp_template',
			{
				slug: copySlug( item.slug, slugs ),
				title: copyTitle( text( item.title ) || item.slug, titles ),
				content: text( item.content ),
				description: item.description || '',
				status: 'publish',
			},
			{ throwOnError: true }
		);

		const options = { type: 'snackbar', id: ACTION };

		if ( window.wp.url && created && created.id ) {
			options.actions = [
				{
					label: __( 'Edit it', 'zaa-cc-duplicate' ),
					url: window.wp.url.addQueryArgs( 'site-editor.php', {
						p: '/wp_template/' + created.id,
						canvas: 'edit',
					} ),
				},
			];
		}

		data.dispatch( 'core/notices' ).createSuccessNotice(
			/* translators: %s: title of the new template. */
			sprintf( __( 'Template “%s” created.', 'zaa-cc-duplicate' ), text( created && created.title ) ),
			options
		);

		if ( context && 'function' === typeof context.onActionPerformed ) {
			context.onActionPerformed( [ created ] );
		}
	} catch ( error ) {
		const known = error && error.message && 'unknown_error' !== error.code;

		data.dispatch( 'core/notices' ).createErrorNotice(
			known ? error.message : __( 'The template could not be duplicated.', 'zaa-cc-duplicate' ),
			{ type: 'snackbar', id: ACTION }
		);
	}
}

export default {
	[ ACTION ]: {
		isEligible: ( item ) => 'wp_template' === item.type && 'trash' !== item.status,
		callback: duplicate,
	},
};
