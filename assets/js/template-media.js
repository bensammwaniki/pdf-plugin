jQuery(function ($) {
	$('#cld-select-pdf-template').on('click', function () {
		const frame = wp.media({ title: 'Select certificate PDF', library: { type: 'application/pdf' }, multiple: false });
		frame.on('select', function () {
			const file = frame.state().get('selection').first().toJSON();
			$('#cld-pdf-template-id').val(file.id);
			$('#cld-pdf-template-name').text(file.filename);
		});
		frame.open();
	});
});
