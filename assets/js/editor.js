/**
 * “Duplicate” button in the Summary panel of the block editor.
 *
 * The copy is made from the saved version: with unsaved changes the button
 * is disabled and says so, rather than silently leaving them out.
 */
( function ( wp, settings ) {
	if ( ! wp || ! settings || ! settings.url ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var PostStatusInfo = ( wp.editor && wp.editor.PluginPostStatusInfo ) || ( wp.editPost && wp.editPost.PluginPostStatusInfo );

	if ( ! PostStatusInfo ) {
		return;
	}

	function DuplicateButton() {
		var state = wp.data.useSelect( function ( select ) {
			var editor = select( 'core/editor' );

			return {
				isNew: editor.isEditedPostNew(),
				isDirty: editor.isEditedPostDirty(),
			};
		}, [] );

		if ( state.isNew ) {
			return null;
		}

		return el(
			PostStatusInfo,
			{ className: 'zaa-duplicate' },
			el(
				wp.components.Button,
				{
					variant: 'secondary',
					href: state.isDirty ? undefined : settings.url,
					disabled: state.isDirty,
					accessibleWhenDisabled: true,
					__next40pxDefaultSize: true,
					// A description, not a label: the visible “Duplicate” stays the accessible name.
					description: state.isDirty ? __( 'Save your changes before duplicating.', 'zaa-cc-duplicate' ) : __( 'Duplicates the last saved version.', 'zaa-cc-duplicate' ),
					showTooltip: true,
				},
				__( 'Duplicate', 'zaa-cc-duplicate' )
			)
		);
	}

	wp.plugins.registerPlugin( 'zaa-duplicate', { render: DuplicateButton } );
} )( window.wp, window.zaaDuplicate );
