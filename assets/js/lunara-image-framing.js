(function () {
	'use strict';

	function clamp(val, min, max) {
		var n = Math.round(Number(val));
		if (isNaN(n)) return min;
		return Math.max(min, Math.min(max, n));
	}

	function initStudio(root) {
		var stage = root.querySelector('[data-framing-stage]');
		var crosshair = root.querySelector('[data-framing-crosshair]');
		var inputX = root.querySelector('[data-framing-x]');
		var inputY = root.querySelector('[data-framing-y]');
		var inputZoom = root.querySelector('[data-framing-zoom]');
		var zoomLabel = root.querySelector('[data-framing-zoom-label]');
		var inputFit = root.querySelector('[data-framing-fit]');
		var resetBtn = root.querySelector('[data-framing-reset]');
		var defaultX = clamp(root.getAttribute('data-default-x') || 50, 0, 100);
		var defaultY = clamp(root.getAttribute('data-default-y') || 30, 0, 100);

		if (!stage || !inputX || !inputY || !inputZoom || !inputFit) {
			return;
		}

		function applyState() {
			var x = clamp(inputX.value, 0, 100);
			var y = clamp(inputY.value, 0, 100);
			var zoom = clamp(inputZoom.value, 100, 160);
			var fit = inputFit.value === 'contain' ? 'contain' : 'cover';

			inputX.value = String(x);
			inputY.value = String(y);
			inputZoom.value = String(zoom);
			if (zoomLabel) {
				zoomLabel.textContent = zoom + '%';
			}
			if (crosshair) {
				crosshair.style.left = x + '%';
				crosshair.style.top = y + '%';
			}

			var imgs = root.querySelectorAll('[data-framing-preview-img]');
			Array.prototype.forEach.call(imgs, function (img) {
				img.style.objectPosition = x + '% ' + y + '%';
				img.style.objectFit = fit;
				if (fit === 'cover' && zoom > 100) {
					img.style.transformOrigin = x + '% ' + y + '%';
					img.style.transform = 'scale(' + (zoom / 100).toFixed(2) + ')';
				} else {
					img.style.transformOrigin = '';
					img.style.transform = '';
				}
			});
		}

		function setFromPointer(event) {
			var target = stage.querySelector('[data-framing-source]') || stage;
			var rect = target.getBoundingClientRect();
			if (!rect.width || !rect.height) return;
			var relX = ((event.clientX - rect.left) / rect.width) * 100;
			var relY = ((event.clientY - rect.top) / rect.height) * 100;
			inputX.value = String(clamp(relX, 0, 100));
			inputY.value = String(clamp(relY, 0, 100));
			applyState();
		}

		var dragging = false;
		stage.addEventListener('pointerdown', function (event) {
			if (event.button !== 0) return;
			dragging = true;
			if (stage.setPointerCapture) {
				try { stage.setPointerCapture(event.pointerId); } catch (e) {}
			}
			setFromPointer(event);
		});
		stage.addEventListener('pointermove', function (event) {
			if (!dragging) return;
			setFromPointer(event);
		});
		stage.addEventListener('pointerup', function () { dragging = false; });
		stage.addEventListener('pointercancel', function () { dragging = false; });

		stage.addEventListener('keydown', function (event) {
			var step = event.shiftKey ? 5 : 1;
			if (event.key === 'ArrowLeft') { event.preventDefault(); inputX.value = String(clamp(Number(inputX.value) - step, 0, 100)); applyState(); }
			else if (event.key === 'ArrowRight') { event.preventDefault(); inputX.value = String(clamp(Number(inputX.value) + step, 0, 100)); applyState(); }
			else if (event.key === 'ArrowUp') { event.preventDefault(); inputY.value = String(clamp(Number(inputY.value) - step, 0, 100)); applyState(); }
			else if (event.key === 'ArrowDown') { event.preventDefault(); inputY.value = String(clamp(Number(inputY.value) + step, 0, 100)); applyState(); }
		});

		inputX.addEventListener('input', applyState);
		inputY.addEventListener('input', applyState);
		inputZoom.addEventListener('input', applyState);
		inputFit.addEventListener('change', applyState);

		if (resetBtn) {
			resetBtn.addEventListener('click', function () {
				inputX.value = String(defaultX);
				inputY.value = String(defaultY);
				inputZoom.value = '100';
				inputFit.value = 'cover';
				applyState();
			});
		}

		applyState();
	}

	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-lunara-framing-studio]'), initStudio);
	}

	if (document.readyState !== 'loading') {
		boot();
	} else {
		document.addEventListener('DOMContentLoaded', boot);
	}
})();
