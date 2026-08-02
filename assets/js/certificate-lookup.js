jQuery(document).ready(function ($) {
	const $form = $('.cld-lookup__form');
	if (!$form.length) {
		return;
	}

	$form.on('submit', function (e) {
		if (typeof cldVars === 'undefined' || !cldVars.ajaxUrl) {
			return; // Fallback to standard POST form submit
		}

		e.preventDefault();
		const $numberInput = $form.find('input[name="certificate_number"]');
		const certNumber = $.trim($numberInput.val());
		if (!certNumber) {
			return;
		}

		const $submitBtn = $form.find('button[type="submit"]');
		const $resultContainer = $('.cld-lookup__panel');
		const $previewContainer = $('.cld-lookup__preview');

		$submitBtn.prop('disabled', true).addClass('is-loading');

		$.ajax({
			url: cldVars.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: {
				action: 'cld_lookup',
				certificate_number: certNumber,
				nonce: cldVars.nonce
			},
			success: function (response) {
				$submitBtn.prop('disabled', false).removeClass('is-loading');

				// Remove previous result messages
				$resultContainer.find('.cld-lookup__result').remove();

				if (response.success && response.data) {
					const downloadUrl = response.data.download_url;
					const htmlResult = `
						<div class="cld-lookup__result cld-lookup__result--success">
							<strong>${cldVars.i18n.foundTitle}</strong>
							<span>${cldVars.i18n.foundText}</span>
							<a class="cld-download" href="${downloadUrl}">${cldVars.i18n.downloadBtn}</a>
						</div>
					`;
					$resultContainer.append(htmlResult);
					if (response.data.preview_html) {
						$previewContainer.html(response.data.preview_html + '<span class="cld-lookup__preview-badge">' + cldVars.i18n.verifiedBadge + '</span>');
					}
				} else {
					const errorMsg = (response.data && response.data.message) ? response.data.message : cldVars.i18n.notFoundText;
					const htmlResult = `
						<p class="cld-lookup__result cld-lookup__result--error">${errorMsg}</p>
					`;
					$resultContainer.append(htmlResult);
					if (response.data && response.data.preview_html) {
						$previewContainer.html(response.data.preview_html);
					}
				}
			},
			error: function () {
				$submitBtn.prop('disabled', false).removeClass('is-loading');
			}
		});
	});
});
