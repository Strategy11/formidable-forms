/**
 * Choose or remove an image from the media library (image options, style background images).
 */

function addImageToOption( event ) {
	const imagePreview = event.target.closest( '.frm_image_preview_wrapper' );
	if ( ! wp?.media || imagePreview?.dataset.upgrade ) {
		return;
	}

	event.preventDefault();

	wp.media.model.settings.post.id = 0;

	const fileFrame = wp.media.frames.file_frame = wp.media( {
		multiple: false,
		library: {
			type: [ 'image' ]
		}
	} );

	fileFrame.on( 'select', function() {
		const attachment = fileFrame.state().get( 'selection' ).first().toJSON();
		const img = imagePreview.querySelector( 'img' );

		img.setAttribute( 'src', attachment.url );
		img.classList.remove( 'frm_hidden' );
		img.removeAttribute( 'srcset' ); // Prevent the old image from sticking around.

		imagePreview.querySelector( '.frm_image_preview_frame' ).style.display = 'block';
		imagePreview.querySelector( '.frm_image_preview_title' ).textContent = attachment.filename;
		imagePreview.querySelector( '.frm_choose_image_box' ).style.display = 'none';

		const $imagePreview = jQuery( imagePreview );
		$imagePreview.siblings( 'input[name*="[label]"]' ).data( 'frmimgurl', attachment.url );
		$imagePreview.find( 'input.frm_image_id' ).val( attachment.id ).trigger( 'change' );
		wp.media.model.settings.post.id = 0;
	} );

	fileFrame.open();
}

function removeImageFromOption( event ) {
	const $this = jQuery( this );
	const previewWrapper = $this.closest( '.frm_image_preview_wrapper' );

	event.preventDefault();
	event.stopPropagation();

	previewWrapper.find( 'img' ).attr( 'src', '' );
	previewWrapper.find( '.frm_image_preview_frame' ).hide();
	previewWrapper.find( '.frm_choose_image_box' ).show();
	previewWrapper.find( 'input.frm_image_id' ).val( 0 ).trigger( 'change' );
}

module.exports = {
	addImageToOption,
	removeImageFromOption,
};
