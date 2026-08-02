jQuery(function ($) {
	$('#cld-select-template-image').on('click', function () {
		const frame = wp.media({ title: 'Select certificate image', library: { type: 'image' }, multiple: false });
		frame.on('select', function () {
			const file = frame.state().get('selection').first().toJSON();
			$('#cld-template-image-id').val(file.id);
			$('#cld-template-image-name').text(file.filename);
		});
		frame.open();
	});
});
