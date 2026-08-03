jQuery(document).ready(function ($) {
	const $canvas = $('#cld-admin-preview-canvas');
	const $tableBody = $('#cld-mappings-table-body');
	if (!$canvas.length || !$tableBody.length) {
		return;
	}

	const pageWidth = parseFloat($canvas.data('page-width')) || 297;
	const pageHeight = parseFloat($canvas.data('page-height')) || 210;
	const imgWidthPx = parseFloat($canvas.data('img-width')) || 1;
	const imgHeightPx = parseFloat($canvas.data('img-height')) || 1;
	const pxToMm = pageWidth / imgWidthPx;

	// Measure text width in mm using a canvas with actual image dimensions
	function measureTextMm(text, fontSizePt) {
		if (!text) return 0;
		var measureCanvas = document.createElement('canvas');
		var ctx = measureCanvas.getContext('2d');
		var fontPx = fontSizePt * (imgWidthPx / pageWidth);
		ctx.font = fontPx + 'px Arial';
		var textWidthPx = ctx.measureText(text).width;
		return textWidthPx * pxToMm;
	}

	// Render overlay elements on preview canvas based on table inputs
	function updatePreviewOverlays() {
		$canvas.find('.cld-drag-item').remove();

		$tableBody.find('tr.cld-mapping-row').each(function (index) {
			var $row = $(this);
			var templateVal = $row.find('.cld-input-template').val() || '{field}';
			var xVal = parseFloat($row.find('.cld-input-x').val()) || 0;
			var yVal = parseFloat($row.find('.cld-input-y').val()) || 0;
			var sizeVal = parseFloat($row.find('.cld-input-size').val()) || 12;
			var colorVal = $row.find('.cld-input-color').val() || '#1d2939';
			var alignVal = ($row.find('.cld-input-align').val() || 'L').toUpperCase();

			var textWidthMm = measureTextMm(templateVal, sizeVal);
			// x = center of text for all alignments
			var leftMm = xVal - (textWidthMm / 2);
			if (alignVal === 'R') {
				leftMm = xVal - textWidthMm;
			}
			leftMm = Math.max(0, leftMm);

			var leftPercent = (leftMm / pageWidth) * 100;
			var topPercent = (yVal / pageHeight) * 100;
			var fontSizeCqw = (sizeVal * 0.352778 / pageWidth) * 100;

			var $dragItem = $('<div class="cld-drag-item" data-row-index="' + index + '"></div>');
			$dragItem.text(templateVal);
			$dragItem.css({
				position: 'absolute',
				left: leftPercent + '%',
				top: topPercent + '%',
				transform: 'translateY(-50%)',
				'font-size': fontSizeCqw + 'cqw',
				color: colorVal,
				cursor: 'move',
				padding: '2px 6px',
				border: '1px dashed #f15c62',
				'border-radius': '3px',
				background: 'rgba(255, 255, 255, 0.85)',
				'user-select': 'none',
				'z-index': 10 + index
			});

			$canvas.append($dragItem);
			makeDraggable($dragItem, $row, alignVal, sizeVal);
		});
	}

	function makeDraggable($item, $row, alignVal, sizeVal) {
		var isDragging = false;
		var startX, startY, origLeftPercent, origTopPercent;

		$item.on('mousedown touchstart', function (e) {
			e.preventDefault();
			isDragging = true;
			$item.addClass('is-dragging');

			var evt = e.originalEvent.touches ? e.originalEvent.touches[0] : e;
			startX = evt.clientX;
			startY = evt.clientY;

			// Use getBoundingClientRect to get the real visual position (accounts for translateY)
			var canvasRect = $canvas[0].getBoundingClientRect();
			var itemRect = $item[0].getBoundingClientRect();
			var canvasW = canvasRect.width;
			var canvasH = canvasRect.height;
			origLeftPercent = ((itemRect.left - canvasRect.left) / canvasW) * 100;
			origTopPercent = ((itemRect.top - canvasRect.top) / canvasH) * 100;

			$(document).on('mousemove.clddrag touchmove.clddrag', function (moveEvent) {
				if (!isDragging) return;
				var moveEvt = moveEvent.originalEvent.touches ? moveEvent.originalEvent.touches[0] : moveEvent;
				var deltaX = moveEvt.clientX - startX;
				var deltaY = moveEvt.clientY - startY;

				var deltaXPercent = (deltaX / canvasW) * 100;
				var deltaYPercent = (deltaY / canvasH) * 100;

				var newLeftPercent = Math.max(0, Math.min(100, origLeftPercent + deltaXPercent));
				var newTopPercent = Math.max(0, Math.min(100, origTopPercent + deltaYPercent));

				// Convert CSS left% back to mm (this is the LEFT edge of the text)
				var leftMm = (newLeftPercent / 100) * pageWidth;
				var topMm = (newTopPercent / 100) * pageHeight;

				// Account for alignment to get center x
				var textWidthMm = measureTextMm($item.text(), sizeVal);
				var centerXmm = leftMm + (textWidthMm / 2);
				if (alignVal === 'R') {
					centerXmm = leftMm + textWidthMm;
				}

				var newXmm = Math.round(centerXmm * 10) / 10;
				var newYmm = Math.round(topMm * 10) / 10;

				$item.css({
					left: newLeftPercent + '%',
					top: newTopPercent + '%'
				});

				$row.find('.cld-input-x').val(newXmm);
				$row.find('.cld-input-y').val(newYmm);
			});

			$(document).on('mouseup.clddrag touchend.clddrag', function () {
				if (isDragging) {
					isDragging = false;
					$item.removeClass('is-dragging');
					$(document).off('.clddrag');
				}
			});
		});
	}

	// Dynamic row addition
	$('#cld-add-mapping-row').on('click', function (e) {
		e.preventDefault();
		var rowCount = $tableBody.find('tr.cld-mapping-row').length;
		var templateRow = '<tr class="cld-mapping-row">' +
			'<td><input type="text" name="field_mappings[' + rowCount + '][template]" class="cld-input-template" placeholder="{firstname} {lastname}" required></td>' +
			'<td><input type="number" step="0.1" name="field_mappings[' + rowCount + '][x]" class="cld-input-x" value="40" required></td>' +
			'<td><input type="number" step="0.1" name="field_mappings[' + rowCount + '][y]" class="cld-input-y" value="100" required></td>' +
			'<td><input type="number" step="0.5" name="field_mappings[' + rowCount + '][size]" class="cld-input-size" value="16" required></td>' +
			'<td><select name="field_mappings[' + rowCount + '][align]" class="cld-input-align">' +
			'<option value="L">Left</option><option value="C" selected>Center</option><option value="R">Right</option>' +
			'</select></td>' +
			'<td><input type="text" name="field_mappings[' + rowCount + '][font]" class="cld-input-font" placeholder="dejavusans or Google Font"></td>' +
			'<td><input type="color" name="field_mappings[' + rowCount + '][color]" class="cld-input-color" value="#1d2939"></td>' +
			'<td><button type="button" class="button cld-remove-mapping-row">&times;</button></td>' +
			'</tr>';
		$tableBody.append(templateRow);
		updatePreviewOverlays();
	});

	// Dynamic row removal
	$tableBody.on('click', '.cld-remove-mapping-row', function (e) {
		e.preventDefault();
		$(this).closest('tr').remove();
		updatePreviewOverlays();
	});

	// Live updates on form input change
	$tableBody.on('input change', 'input, select', function () {
		updatePreviewOverlays();
	});

	// Initial preview render
	updatePreviewOverlays();
});
