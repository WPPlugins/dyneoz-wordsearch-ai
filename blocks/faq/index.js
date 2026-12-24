import apiFetch from '@wordpress/api-fetch';
import { InnerBlocks, useBlockProps } from '@wordpress/block-editor';
import { parse, registerBlockType } from '@wordpress/blocks';
import { dispatch, select, subscribe } from '@wordpress/data';
import { createElement } from '@wordpress/element'; // eslint-disable-line no-unused-vars -- Used by JSX.
import { __, sprintf } from '@wordpress/i18n';

const TEMPLATE = [
	[ 'core/heading', { level: 2 } ],
	[ 'core/heading', { level: 3 } ],
	[ 'core/paragraph' ],
];

// Plain headings and paragraphs: the text stays on the page if the plugin is removed.
registerBlockType( 'wordsearch-ai/faq', {
	edit: function Edit() {
		return (
			<div { ...useBlockProps() }>
				<InnerBlocks template={ TEMPLATE } />
			</div>
		);
	},
	save: () => (
		<div { ...useBlockProps.save() }>
			<InnerBlocks.Content />
		</div>
	),
} );

// "Edit first": opens our version in the editor, without saving it.
async function openVersion( id ) {
	const path = `/dyneoz-geo/v1/pages/${ id }`;
	const page = await apiFetch( { path } );
	const editor = dispatch( 'core/editor' );
	editor.resetEditorBlocks( parse( page.content ) );
	dispatch( 'core/notices' ).createWarningNotice(
		[
			__(
				'This version is not live yet. Save it to publish it.',
				'dyneoz-wordsearch-ai'
			),
			page.toVerify.length > 0 &&
				sprintf(
					/* translators: %s: sentences. */
					__( 'Check these sentences: %s', 'dyneoz-wordsearch-ai' ),
					page.toVerify.join( ' ' )
				),
		]
			.filter( Boolean )
			.join( ' ' ),
		{ id: 'wordsearch-ai' }
	);
	let saving = false;
	const stop = subscribe( () => {
		const { isSavingPost, isAutosavingPost, didPostSaveRequestSucceed } =
			select( 'core/editor' );
		if ( isSavingPost() && ! isAutosavingPost() ) {
			saving = true;
		} else if ( saving && ! isSavingPost() ) {
			saving = false;
			if ( didPostSaveRequestSucceed() ) {
				stop();
				dispatch( 'core/notices' ).removeNotice(
					'dyneoz-wordsearch-ai'
				);
				apiFetch( {
					path,
					method: 'POST',
					data: { action: 'edited' },
				} );
			}
		}
	} );
}

if (
	new URLSearchParams( window.location.search ).has( 'dyneoz-wordsearch-ai' )
) {
	const stop = subscribe( () => {
		const editor = select( 'core/editor' );
		if (
			editor?.getCurrentPostId() &&
			select( 'core/block-editor' )?.getBlockCount()
		) {
			stop();
			openVersion( editor.getCurrentPostId() );
		}
	} );
}
