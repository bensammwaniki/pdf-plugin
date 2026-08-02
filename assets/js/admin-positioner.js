jQuery(document).ready(function ($) {
	const $canvas = $('#cld-admin-preview-canvas');
	const $tableBody = $('#cld-mappings-table-body');
	if (!$canvas.length || !$tableBody.length) {
		return;
	}

	const pageWidth = parseFloat($canvas.data('page-width')) || 297;
	const pageHeight = parseFloat($canvas.data('page-height')) || 210;

	// Render overlay elements on preview canvas based on table inputs
	function updatePreviewOverlays() {
		$canvas.find('.cld-drag-item').remove();

		$tableBody.find('tr.cld-mapping-row').each(function (index) {
			const $row = $(this);
			const templateVal = $row.find('.cld-input-template').val() || '{field}';
			const xVal = parseFloat($row.find('.cld-input-x').val()) || 0;
			const yVal = parseFloat($row.find('.cld-input-y').val()) || 0;
			const sizeVal = parseFloat($row.find('.cld-input-size').val()) || 12;
			const colorVal = $row.find('.cld-input-color').val() || '#1d2939';
			const alignVal = ($row.find('.cld-input-align').val() || 'L').toUpperCase();

			const leftPercent = (xVal / pageWidth) * 100;
			const topPercent = (yVal / pageHeight) * 100;
			const fontSizeCqw = (sizeVal * 0.352778 / pageWidth) * 100;

			let transformX = '0%';
			let textAlign = 'left';
			if (alignVal === 'C') {
				transformX = '-50%';
				textAlign = 'center';
			} else if (alignVal === 'R') {
				transformX = '-100%';
				textAlign = 'right';
			}

			const $dragItem = $('<div class="cld-drag-item" data-row-index="' + index + '"></div>');
			$dragItem.text(templateVal);
			$dragItem.css({
				position: 'absolute',
				left: leftPercent + '%',
				top: topPercent + '%',
				transform: 'translate(' + transformX + ', -50%)',
				'text-align': textAlign,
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
			makeDraggable($dragItem, $row);
		});
	}

	function makeDraggable($item, $row) {
		let isDragging = false;
		let startX, startY, origLeft, origTop;

		$item.on('mousedown touchstart', function (e) {
			e.preventDefault();
			isDragging = true;
			$item.addClass('is-dragging');

			const evt = e.originalEvent.touches ? e.originalEvent.touches[0] : e;
			startX = evt.clientX;
			startY = evt.clientY;

			const canvasOffset = $canvas.offset();
			const canvasW = $canvas.width();
			const canvasH = $canvas.height();

			origLeft = parseFloat($item.css('left')) || 0;
			origTop = parseFloat($item.css('top')) || 0;

			$(document).on('mousemove.clddrag touchmove.clddrag', function (moveEvent) {
				if (!isDragging) return;
				const moveEvt = moveEvent.originalEvent.touches ? moveEvent.originalEvent.touches[0] : moveEvent;
				const deltaX = moveEvt.clientX - startX;
				const deltaY = moveEvt.clientY - startY;

				const deltaXPercent = (deltaX / canvasW) * 100;
				const deltaYPercent = (deltaY / canvasH) * 100;

				let newLeftPercent = Math.max(0, Math.min(100, (origLeft / canvasW * 100) + deltaXPercent));
				let newTopPercent = Math.max(0, Math.min(100, (origTop / canvasH * 100) + deltaYPercent));

				// If item position is stored in %, compute mm
				const newXmm = Math.round((newLeftPercent / 100) * pageWidth * 10) / 10;
				const newYmm = Math.round((newTopPercent / 100) * pageHeight * 10) / 10;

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
		const rowCount = $tableBody.find('tr.cld-mapping-row').length;
		const templateRow = `
			<tr class="cld-mapping-row">
				<td><input type="text" name="field_mappings[${rowCount}][template]" class="cld-input-template" placeholder="{firstname} {lastname}" required></td>
				<td><input type="number" step="0.1" name="field_mappings[${rowCount}][x]" class="cld-input-x" value="40" required></td>
				<td><input type="number" step="0.1" name="field_mappings[${rowCount}][y]" class="cld-input-y" value="100" required></td>
				<td><input type="number" step="0.5" name="field_mappings[${rowCount}][size]" class="cld-input-size" value="16" required></td>
				<td>
					<select name="field_mappings[${rowCount}][align]" class="cld-input-align">
						<option value="L">Left</option>
						<option value="C" selected>Center</option>
						<option value="R">Right</option>
					</select>
				</td>
				<td><input type="text" name="field_mappings[${rowCount}][font]" class="cld-input-font" placeholder="dejavusans or Google Font"></td>
				<td><input type="color" name="field_mappings[${rowCount}][color]" class="cld-input-color" value="#1d2939"></td>
				<td><button type="button" class="button cld-remove-mapping-row">&times;</button></td>
			</tr>
		`;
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
