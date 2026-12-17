(function () {
	'use strict';

	var config = window.LunaraImageFraming || {};

	var ASPECT_RATIOS = {
		'16:9': [16, 9],
		'4:3': [4, 3],
		'2:3': [2, 3],
		'3:4': [3, 4],
		'1:1': [1, 1],
		'16:10': [16, 10]
	};

	function clamp(val, min, max) {
		var n = Math.round(Number(val));
		if (isNaN(n)) return min;
		return Math.max(min, Math.min(max, n));
	}

	function parseJsonSafe(raw, fallback) {
		if (!raw || typeof raw !== 'string') return fallback;
		try {
			var parsed = JSON.parse(raw);
			return parsed && typeof parsed === 'object' ? parsed : fallback;
		} catch (e) {
			return fallback;
		}
	}

	function strings(key, fallback) {
		return (config.strings && config.strings[key]) || fallback;
	}

	function computeCropRect(srcW, srcH, aspect, fx, fy, zoom, fit) {
		srcW = Math.max(1, Math.round(Number(srcW) || 1));
		srcH = Math.max(1, Math.round(Number(srcH) || 1));
		var ratio = ASPECT_RATIOS[aspect] || null;

		if (fit === 'contain' && !ratio) {
			return { x: 0, y: 0, w: srcW, h: srcH };
		}

		var baseW = srcW;
		var baseH = srcH;
		if (ratio) {
			var targetRatio = ratio[0] / ratio[1];
			var sourceRatio = srcW / srcH;
			if (sourceRatio >= targetRatio) {
				baseH = srcH;
				baseW = Math.max(1, Math.min(srcW, Math.round(srcH * targetRatio)));
			} else {
				baseW = srcW;
				baseH = Math.max(1, Math.min(srcH, Math.round(srcW / targetRatio)));
			}
		}

		var scale = (fit === 'cover' || ratio) ? Math.max(1.0, Math.min(1.6, clamp(zoom, 100, 160) / 100)) : 1.0;
		var w = Math.max(1, Math.min(srcW, Math.round(baseW / scale)));
		var h = Math.max(1, Math.min(srcH, Math.round(baseH / scale)));
		var x = Math.max(0, Math.min(srcW - w, Math.round((srcW - w) * (clamp(fx, 0, 100) / 100))));
		var y = Math.max(0, Math.min(srcH - h, Math.round((srcH - h) * (clamp(fy, 0, 100) / 100))));
		return { x: x, y: y, w: w, h: h };
	}

	function clampExplicitRect(rect, srcW, srcH) {
		srcW = Math.max(1, Math.round(Number(srcW) || 1));
		srcH = Math.max(1, Math.round(Number(srcH) || 1));
		var w = Math.max(1, Math.min(srcW, Math.round(Number(rect.w || srcW))));
		var h = Math.max(1, Math.min(srcH, Math.round(Number(rect.h || srcH))));
		var x = Math.max(0, Math.min(srcW - w, Math.round(Number(rect.x || 0))));
		var y = Math.max(0, Math.min(srcH - h, Math.round(Number(rect.y || 0))));
		return { x: x, y: y, w: w, h: h };
	}

	function initStudio(root) {
		if (!root || root.getAttribute('data-framing-ready') === '1') {
			return;
		}
		root.setAttribute('data-framing-ready', '1');

		var stage = root.querySelector('[data-framing-stage]');
		var canvas = root.querySelector('[data-framing-canvas]');
		var sourceImg = root.querySelector('[data-framing-source]');
		var emptyState = root.querySelector('[data-framing-empty]');
		var crosshair = root.querySelector('[data-framing-crosshair]');
		var cropBox = root.querySelector('[data-framing-crop-box]');
		var inputX = root.querySelector('[data-framing-x]');
		var inputY = root.querySelector('[data-framing-y]');
		var inputZoom = root.querySelector('[data-framing-zoom]');
		var zoomLabel = root.querySelector('[data-framing-zoom-label]');
		var inputFit = root.querySelector('[data-framing-fit]');
		var resetBtn = root.querySelector('[data-framing-reset]');
		var slotsInput = root.querySelector('[data-framing-slots-input]');
		var slotTabs = Array.prototype.slice.call(root.querySelectorAll('[data-framing-slot-tab]'));
		var aspectBtns = Array.prototype.slice.call(root.querySelectorAll('[data-framing-aspect-btn]'));
		var dimsLabel = root.querySelector('[data-framing-source-dims]');
		var targetWInput = root.querySelector('[data-framing-target-w]');
		var targetHInput = root.querySelector('[data-framing-target-h]');
		var applyCropBtn = root.querySelector('[data-framing-apply-crop]');
		var statusEl = root.querySelector('[data-framing-crop-status]');

		var defaultX = clamp(root.getAttribute('data-default-x') || 50, 0, 100);
		var defaultY = clamp(root.getAttribute('data-default-y') || 30, 0, 100);
		var postId = Number(root.getAttribute('data-post-id') || 0);
		var activeSlot = String(root.getAttribute('data-active-slot') || 'hero_banner');

		if (!stage || !inputX || !inputY || !inputZoom || !inputFit) {
			return;
		}

		var slotsState = parseJsonSafe(slotsInput ? slotsInput.value : '{}', {});
		var slotMap = parseJsonSafe(root.getAttribute('data-slot-sources') || '{}', {});

		// Fallback for minimal fixtures that omit data-slot-sources.
		if (!slotMap[activeSlot]) {
			var fallbackUrl = sourceImg ? (sourceImg.getAttribute('src') || '') : '';
			slotMap[activeSlot] = {
				slot: activeSlot,
				aspect: '16:9',
				mode: fallbackUrl ? 'auto' : 'none',
				source_url: fallbackUrl,
				url: fallbackUrl,
				attachment_id: 0,
				source_width: 0,
				source_height: 0,
				is_cropped: false,
				has_override: Boolean(slotsState[activeSlot]),
				framing: {
					focal_x: clamp(inputX.value, 0, 100),
					focal_y: clamp(inputY.value, 0, 100),
					zoom: clamp(inputZoom.value, 100, 160),
					fit: inputFit.value === 'contain' ? 'contain' : 'cover'
				}
			};
		}

		function ensureSlotRecord(slot) {
			if (!slotMap[slot]) {
				slotMap[slot] = {
					slot: slot,
					aspect: slot === 'card' ? '2:3' : (slot === 'featured' ? '3:4' : (slot === 'journal_hero' ? '4:3' : '16:9')),
					mode: 'auto',
					source_url: '',
					url: '',
					attachment_id: 0,
					source_width: 0,
					source_height: 0,
					is_cropped: false,
					has_override: Boolean(slotsState[slot]),
					framing: {
						focal_x: defaultX,
						focal_y: defaultY,
						zoom: 100,
						fit: 'cover'
					}
				};
			}
			return slotMap[slot];
		}

		function activeSlotData() {
			return ensureSlotRecord(activeSlot);
		}

		function getEffectiveDims(slotData) {
			var w = Number(slotData.source_width || 0);
			var h = Number(slotData.source_height || 0);
			if ((!w || !h) && sourceImg && sourceImg.naturalWidth > 0 && sourceImg.naturalHeight > 0) {
				var curSrc = sourceImg.getAttribute('src') || '';
				if (curSrc && (curSrc === slotData.source_url || curSrc === slotData.url)) {
					w = sourceImg.naturalWidth;
					h = sourceImg.naturalHeight;
					slotData.source_width = w;
					slotData.source_height = h;
				}
			}
			return { w: w, h: h };
		}

		function persistSlotsInput() {
			if (!slotsInput) return;
			var nextJson = JSON.stringify(slotsState);
			if (slotsInput.value !== nextJson) {
				slotsInput.value = nextJson;
			}
		}

		function syncGutenbergMeta() {
			if (!window.wp || !window.wp.data || typeof window.wp.data.select !== 'function' || typeof window.wp.data.dispatch !== 'function') {
				return;
			}
			var editorSelect = window.wp.data.select('core/editor');
			var editorDispatch = window.wp.data.dispatch('core/editor');
			if (!editorSelect || !editorDispatch || typeof editorSelect.getCurrentPostId !== 'function' || typeof editorDispatch.editPost !== 'function') {
				return;
			}
			var currentId = editorSelect.getCurrentPostId();
			if (!currentId) {
				return;
			}
			editorDispatch.editPost({
				meta: {
					_lunara_focal_x: clamp(inputX.value, 0, 100),
					_lunara_focal_y: clamp(inputY.value, 0, 100),
					_lunara_image_zoom: clamp(inputZoom.value, 100, 160),
					_lunara_image_fit: inputFit.value === 'contain' ? 'contain' : 'cover',
					_lunara_image_framing_slots: slotsState
				}
			});
		}

		function updateStageMedia(slotData) {
			var mediaUrl = slotData.mode === 'off' ? '' : String(slotData.source_url || slotData.url || '');
			if (mediaUrl) {
				if (!sourceImg && canvas) {
					sourceImg = document.createElement('img');
					sourceImg.className = 'lunara-framing-studio__source';
					sourceImg.setAttribute('data-framing-source', '');
					sourceImg.setAttribute('alt', '');
					sourceImg.setAttribute('draggable', 'false');
					canvas.insertBefore(sourceImg, canvas.firstChild);
					bindSourceImageEvents(sourceImg);
				}
				if (sourceImg && sourceImg.getAttribute('src') !== mediaUrl) {
					sourceImg.setAttribute('src', mediaUrl);
				}
				if (canvas) canvas.hidden = false;
				if (emptyState) emptyState.hidden = true;
				stage.classList.remove('is-empty');
			} else {
				if (sourceImg) {
					sourceImg.removeAttribute('src');
				}
				if (canvas) canvas.hidden = true;
				if (emptyState) {
					emptyState.hidden = false;
					emptyState.textContent = slotData.mode === 'off'
						? strings('slotOff', 'This slot is currently set to Off in Lunara Film Review Image Studio.')
						: strings('missingImage', 'Select or import an image first to preview and crop.');
				}
				stage.classList.add('is-empty');
			}
		}

		function renderDimsAndResizeBounds(slotData, rect) {
			var dims = getEffectiveDims(slotData);
			if (dimsLabel) {
				if (dims.w > 0 && dims.h > 0) {
					dimsLabel.textContent = 'Source: ' + dims.w + ' × ' + dims.h + ' px';
				} else if (slotData.url && !slotData.attachment_id) {
					dimsLabel.textContent = strings('remotePending', 'Remote URL — saving a crop will import it into the Media Library first.');
				} else {
					dimsLabel.textContent = 'Source dimensions load from media';
				}
			}
			var maxW = dims.w > 0 ? Math.min(dims.w, rect ? rect.w : dims.w) : 0;
			var maxH = dims.h > 0 ? Math.min(dims.h, rect ? rect.h : dims.h) : 0;
			if (targetWInput) {
				if (maxW > 0) {
					targetWInput.max = String(maxW);
					if (!targetWInput.value || Number(targetWInput.value) > maxW) {
						targetWInput.value = String(maxW);
					}
				} else {
					targetWInput.removeAttribute('max');
				}
			}
			if (targetHInput) {
				if (maxH > 0) {
					targetHInput.max = String(maxH);
					if (!targetHInput.value || Number(targetHInput.value) > maxH) {
						targetHInput.value = String(maxH);
					}
				} else {
					targetHInput.removeAttribute('max');
				}
			}
		}

		function renderCropOverlay(slotData, x, y, zoom, fit) {
			if (!cropBox) return;
			var dims = getEffectiveDims(slotData);
			var srcW = dims.w > 0 ? dims.w : 1000;
			var srcH = dims.h > 0 ? dims.h : 562;
			var rect = slotData.explicit_rect
				? clampExplicitRect(slotData.explicit_rect, srcW, srcH)
				: computeCropRect(srcW, srcH, slotData.aspect || '16:9', x, y, zoom, fit);

			slotData.computed_rect = rect;
			cropBox.style.left = ((rect.x / srcW) * 100).toFixed(3) + '%';
			cropBox.style.top = ((rect.y / srcH) * 100).toFixed(3) + '%';
			cropBox.style.width = ((rect.w / srcW) * 100).toFixed(3) + '%';
			cropBox.style.height = ((rect.h / srcH) * 100).toFixed(3) + '%';
			renderDimsAndResizeBounds(slotData, dims.w > 0 ? rect : null);
		}

		function updateAspectButtons(aspect) {
			aspectBtns.forEach(function (btn) {
				var match = btn.getAttribute('data-framing-aspect-btn') === aspect;
				btn.classList.toggle('is-active', match);
				btn.setAttribute('aria-pressed', match ? 'true' : 'false');
			});
		}

		function applyPreviewStyles(x, y, zoom, fit) {
			var imgs = root.querySelectorAll('[data-framing-preview-img]');
			Array.prototype.forEach.call(imgs, function (img) {
				var pSlot = img.getAttribute('data-preview-slot') || '';
				var pData = pSlot ? ensureSlotRecord(pSlot) : null;
				var useActive = !pSlot || pSlot === activeSlot || !(pData && (pData.has_override || slotsState[pSlot]));

				var fx = useActive ? x : clamp((pData && pData.framing && pData.framing.focal_x) || x, 0, 100);
				var fy = useActive ? y : clamp((pData && pData.framing && pData.framing.focal_y) || y, 0, 100);
				var fz = useActive ? zoom : clamp((pData && pData.framing && pData.framing.zoom) || zoom, 100, 160);
				var ff = useActive ? fit : ((pData && pData.framing && pData.framing.fit === 'contain') ? 'contain' : 'cover');
				var cropped = pData ? Boolean(pData.is_cropped) : false;

				if (pData && pData.mode === 'off') {
					img.hidden = true;
				} else if (pData && (pData.url || pData.source_url)) {
					img.hidden = false;
					var nextUrl = String(pData.url || pData.source_url);
					if (img.getAttribute('src') !== nextUrl) {
						img.setAttribute('src', nextUrl);
					}
				}

				img.style.objectPosition = fx + '% ' + fy + '%';
				img.style.objectFit = ff;
				if (!cropped && ff === 'cover' && fz > 100) {
					img.style.transformOrigin = fx + '% ' + fy + '%';
					img.style.transform = 'scale(' + (fz / 100).toFixed(2) + ')';
				} else {
					img.style.transformOrigin = '';
					img.style.transform = '';
				}
			});
		}

		function applyState(opts) {
			var options = opts || {};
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

			var sData = activeSlotData();
			sData.framing = Object.assign({}, sData.framing || {}, {
				focal_x: x,
				focal_y: y,
				zoom: zoom,
				fit: fit
			});

			if (options.userEdited) {
				sData.has_override = true;
				var existing = slotsState[activeSlot] && typeof slotsState[activeSlot] === 'object' ? slotsState[activeSlot] : {};
				slotsState[activeSlot] = Object.assign({}, existing, {
					focal_x: x,
					focal_y: y,
					zoom: zoom,
					fit: fit,
					aspect: sData.aspect || '16:9'
				});
				if (sData.attachment_id > 0) {
					slotsState[activeSlot].attachment_id = sData.attachment_id;
				}
				if (sData.explicit_rect) {
					slotsState[activeSlot].crop_rect = sData.explicit_rect;
				}
				persistSlotsInput();
				syncGutenbergMeta();
			}

			renderCropOverlay(sData, x, y, zoom, fit);
			applyPreviewStyles(x, y, zoom, fit);
		}

		function switchSlot(slot) {
			if (!slot) return;
			activeSlot = slot;
			root.setAttribute('data-active-slot', slot);
			slotTabs.forEach(function (tab) {
				var selected = tab.getAttribute('data-framing-slot-tab') === slot;
				tab.classList.toggle('is-active', selected);
				tab.setAttribute('aria-selected', selected ? 'true' : 'false');
			});

			var sData = activeSlotData();
			var f = sData.framing || {};
			inputX.value = String(clamp(typeof f.focal_x !== 'undefined' ? f.focal_x : defaultX, 0, 100));
			inputY.value = String(clamp(typeof f.focal_y !== 'undefined' ? f.focal_y : defaultY, 0, 100));
			inputZoom.value = String(clamp(typeof f.zoom !== 'undefined' ? f.zoom : 100, 100, 160));
			inputFit.value = f.fit === 'contain' ? 'contain' : 'cover';

			if (targetWInput && targetHInput) {
				targetWInput.value = sData.source_width ? String(sData.source_width) : '';
				targetHInput.value = sData.source_height ? String(sData.source_height) : '';
			}
			updateAspectButtons(sData.aspect || '16:9');
			updateStageMedia(sData);
			if (statusEl) {
				if (sData.is_cropped && sData.width && sData.height) {
					statusEl.textContent = 'Active crop derivative: ' + sData.width + ' × ' + sData.height + ' px';
				} else {
					statusEl.textContent = '';
				}
			}
			applyState({ userEdited: false });
		}

		function bindSourceImageEvents(img) {
			img.addEventListener('load', function () {
				var sData = activeSlotData();
				if (img.naturalWidth > 0 && img.naturalHeight > 0) {
					sData.source_width = img.naturalWidth;
					sData.source_height = img.naturalHeight;
					applyState({ userEdited: false });
				}
			});
		}

		if (sourceImg) {
			bindSourceImageEvents(sourceImg);
		}

		function setFromPointer(event) {
			var target = (canvas && !canvas.hidden ? (canvas.querySelector('[data-framing-source]') || canvas) : stage);
			var rect = target.getBoundingClientRect();
			if (!rect.width || !rect.height) return;
			var relX = ((event.clientX - rect.left) / rect.width) * 100;
			var relY = ((event.clientY - rect.top) / rect.height) * 100;
			var sData = activeSlotData();
			delete sData.explicit_rect;
			inputX.value = String(clamp(relX, 0, 100));
			inputY.value = String(clamp(relY, 0, 100));
			applyState({ userEdited: true });
		}

		var interaction = null;

		stage.addEventListener('pointerdown', function (event) {
			if (event.button !== 0) return;
			var handleBtn = event.target && event.target.closest ? event.target.closest('[data-crop-handle]') : null;
			var insideCrop = event.target && event.target.closest ? event.target.closest('[data-framing-crop-box]') : null;
			var target = (canvas && !canvas.hidden ? (canvas.querySelector('[data-framing-source]') || canvas) : stage);
			var rect = target.getBoundingClientRect();
			if (!rect.width || !rect.height) return;

			if (stage.setPointerCapture) {
				try { stage.setPointerCapture(event.pointerId); } catch (e) {}
			}

			var sData = activeSlotData();
			var dims = getEffectiveDims(sData);
			var srcW = dims.w > 0 ? dims.w : 1000;
			var srcH = dims.h > 0 ? dims.h : 562;
			var curBox = sData.computed_rect || computeCropRect(srcW, srcH, sData.aspect || '16:9', inputX.value, inputY.value, inputZoom.value, inputFit.value);

			if (handleBtn) {
				event.preventDefault();
				interaction = {
					mode: 'resize',
					handle: handleBtn.getAttribute('data-crop-handle'),
					startX: event.clientX,
					startY: event.clientY,
					stageRect: rect,
					srcW: srcW,
					srcH: srcH,
					startBox: Object.assign({}, curBox)
				};
				return;
			}

			if (insideCrop && cropBox) {
				interaction = {
					mode: 'pending-move',
					startX: event.clientX,
					startY: event.clientY,
					stageRect: rect,
					srcW: srcW,
					srcH: srcH,
					startBox: Object.assign({}, curBox)
				};
				return;
			}

			interaction = { mode: 'focus' };
			setFromPointer(event);
		});

		stage.addEventListener('pointermove', function (event) {
			if (!interaction) return;
			if (interaction.mode === 'focus') {
				setFromPointer(event);
				return;
			}

			var dxPx = event.clientX - interaction.startX;
			var dyPx = event.clientY - interaction.startY;
			if (interaction.mode === 'pending-move') {
				if (Math.hypot(dxPx, dyPx) <= 4) {
					return;
				}
				interaction.mode = 'move';
			}

			var scaleX = interaction.srcW / Math.max(1, interaction.stageRect.width);
			var scaleY = interaction.srcH / Math.max(1, interaction.stageRect.height);
			var dSrcX = dxPx * scaleX;
			var dSrcY = dyPx * scaleY;
			var sData = activeSlotData();
			var sb = interaction.startBox;
			var minSize = Math.max(16, Math.round(Math.min(interaction.srcW, interaction.srcH) * 0.08));

			if (interaction.mode === 'move') {
				var nx = Math.max(0, Math.min(interaction.srcW - sb.w, Math.round(sb.x + dSrcX)));
				var ny = Math.max(0, Math.min(interaction.srcH - sb.h, Math.round(sb.y + dSrcY)));
				sData.explicit_rect = { x: nx, y: ny, w: sb.w, h: sb.h };
				var maxX = interaction.srcW - sb.w;
				var maxY = interaction.srcH - sb.h;
				inputX.value = String(maxX > 0 ? clamp((nx / maxX) * 100, 0, 100) : 50);
				inputY.value = String(maxY > 0 ? clamp((ny / maxY) * 100, 0, 100) : 30);
				applyState({ userEdited: true });
				return;
			}

			if (interaction.mode === 'resize') {
				var right = sb.x + sb.w;
				var bottom = sb.y + sb.h;
				var left = sb.x;
				var top = sb.y;

				if (interaction.handle === 'nw' || interaction.handle === 'sw') {
					left = Math.max(0, Math.min(right - minSize, Math.round(sb.x + dSrcX)));
				}
				if (interaction.handle === 'ne' || interaction.handle === 'se') {
					right = Math.min(interaction.srcW, Math.max(left + minSize, Math.round(sb.x + sb.w + dSrcX)));
				}
				if (interaction.handle === 'nw' || interaction.handle === 'ne') {
					top = Math.max(0, Math.min(bottom - minSize, Math.round(sb.y + dSrcY)));
				}
				if (interaction.handle === 'sw' || interaction.handle === 'se') {
					bottom = Math.min(interaction.srcH, Math.max(top + minSize, Math.round(sb.y + sb.h + dSrcY)));
				}

				var nw = Math.max(minSize, right - left);
				var nh = Math.max(minSize, bottom - top);
				var ratio = ASPECT_RATIOS[sData.aspect || 'custom'] || null;
				if (ratio) {
					var targetRatio = ratio[0] / ratio[1];
					if (nw / nh > targetRatio) {
						nw = Math.max(minSize, Math.round(nh * targetRatio));
					} else {
						nh = Math.max(minSize, Math.round(nw / targetRatio));
					}
					if (interaction.handle === 'nw' || interaction.handle === 'sw') {
						left = Math.max(0, right - nw);
					}
					if (interaction.handle === 'nw' || interaction.handle === 'ne') {
						top = Math.max(0, bottom - nh);
					}
					nw = Math.min(nw, interaction.srcW - left);
					nh = Math.min(nh, interaction.srcH - top);
				}

				sData.explicit_rect = { x: left, y: top, w: nw, h: nh };
				var centerX = ((left + nw / 2) / interaction.srcW) * 100;
				var centerY = ((top + nh / 2) / interaction.srcH) * 100;
				inputX.value = String(clamp(centerX, 0, 100));
				inputY.value = String(clamp(centerY, 0, 100));
				if (targetWInput && targetHInput && sData.source_width > 0) {
					targetWInput.value = String(nw);
					targetHInput.value = String(nh);
				}
				applyState({ userEdited: true });
			}
		});

		function finishPointer(event) {
			if (!interaction) return;
			if (interaction.mode === 'pending-move') {
				setFromPointer(event);
			}
			interaction = null;
		}

		stage.addEventListener('pointerup', finishPointer);
		stage.addEventListener('pointercancel', function () { interaction = null; });

		stage.addEventListener('keydown', function (event) {
			var step = event.shiftKey ? 5 : 1;
			if (event.key === 'ArrowLeft') { event.preventDefault(); inputX.value = String(clamp(Number(inputX.value) - step, 0, 100)); applyState({ userEdited: true }); }
			else if (event.key === 'ArrowRight') { event.preventDefault(); inputX.value = String(clamp(Number(inputX.value) + step, 0, 100)); applyState({ userEdited: true }); }
			else if (event.key === 'ArrowUp') { event.preventDefault(); inputY.value = String(clamp(Number(inputY.value) - step, 0, 100)); applyState({ userEdited: true }); }
			else if (event.key === 'ArrowDown') { event.preventDefault(); inputY.value = String(clamp(Number(inputY.value) + step, 0, 100)); applyState({ userEdited: true }); }
		});

		inputX.addEventListener('input', function () {
			delete activeSlotData().explicit_rect;
			applyState({ userEdited: true });
		});
		inputY.addEventListener('input', function () {
			delete activeSlotData().explicit_rect;
			applyState({ userEdited: true });
		});
		inputZoom.addEventListener('input', function () {
			delete activeSlotData().explicit_rect;
			applyState({ userEdited: true });
		});
		inputFit.addEventListener('change', function () {
			delete activeSlotData().explicit_rect;
			applyState({ userEdited: true });
		});

		if (resetBtn) {
			resetBtn.addEventListener('click', function () {
				var sData = activeSlotData();
				delete sData.explicit_rect;
				sData.is_cropped = false;
				sData.url = sData.source_url || sData.url;
				delete slotsState[activeSlot];
				sData.has_override = false;
				persistSlotsInput();

				inputX.value = String(defaultX);
				inputY.value = String(defaultY);
				inputZoom.value = '100';
				inputFit.value = 'cover';
				if (statusEl) statusEl.textContent = '';
				applyState({ userEdited: false });
				syncGutenbergMeta();
			});
		}

		slotTabs.forEach(function (tab) {
			tab.addEventListener('click', function () {
				switchSlot(tab.getAttribute('data-framing-slot-tab'));
			});
		});

		aspectBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				var aspect = btn.getAttribute('data-framing-aspect-btn') || 'custom';
				var sData = activeSlotData();
				sData.aspect = aspect;
				delete sData.explicit_rect;
				updateAspectButtons(aspect);
				if (targetWInput && targetHInput) {
					targetWInput.value = '';
					targetHInput.value = '';
				}
				applyState({ userEdited: true });
			});
		});

		function enforceTargetClamping(changedField) {
			var sData = activeSlotData();
			var dims = getEffectiveDims(sData);
			if (!dims.w || !dims.h) return;
			var box = sData.computed_rect || { w: dims.w, h: dims.h };
			var maxW = Math.min(dims.w, box.w);
			var maxH = Math.min(dims.h, box.h);
			var clamped = false;

			if (targetWInput && targetWInput.value !== '') {
				var tw = Math.round(Number(targetWInput.value));
				if (tw > maxW) {
					targetWInput.value = String(maxW);
					clamped = true;
				}
				if (changedField === 'w' && targetHInput && maxW > 0 && box.w > 0) {
					var ratioH = Math.max(1, Math.min(maxH, Math.round(Number(targetWInput.value) * (box.h / box.w))));
					targetHInput.value = String(ratioH);
				}
			}
			if (targetHInput && targetHInput.value !== '') {
				var th = Math.round(Number(targetHInput.value));
				if (th > maxH) {
					targetHInput.value = String(maxH);
					clamped = true;
				}
				if (changedField === 'h' && targetWInput && maxH > 0 && box.h > 0) {
					var ratioW = Math.max(1, Math.min(maxW, Math.round(Number(targetHInput.value) * (box.w / box.h))));
					targetWInput.value = String(ratioW);
				}
			}
			if (clamped && statusEl) {
				statusEl.textContent = strings('upscaleClamp', 'Clamped to source dimensions (zero upscaling).');
			}
		}

		if (targetWInput) {
			targetWInput.addEventListener('change', function () { enforceTargetClamping('w'); });
		}
		if (targetHInput) {
			targetHInput.addEventListener('change', function () { enforceTargetClamping('h'); });
		}

		function sendCropRequest(payload) {
			var ajaxUrl = root.getAttribute('data-ajax-url') || config.ajaxUrl || '';
			var cropNonce = root.getAttribute('data-crop-nonce') || config.cropNonce || '';
			var restUrl = root.getAttribute('data-rest-url') || config.restUrl || '';
			var restNonce = root.getAttribute('data-rest-nonce') || config.restNonce || '';

			if (ajaxUrl && cropNonce) {
				var body = new window.URLSearchParams();
				body.set('action', config.cropAction || 'lunara_crop_image');
				body.set('nonce', cropNonce);
				body.set('post_id', String(payload.post_id || 0));
				body.set('attachment_id', String(payload.attachment_id || 0));
				body.set('slot', String(payload.slot || ''));
				body.set('aspect', String(payload.aspect || 'custom'));
				body.set('focal_x', String(payload.focal_x));
				body.set('focal_y', String(payload.focal_y));
				body.set('zoom', String(payload.zoom));
				body.set('fit', String(payload.fit));
				if (payload.crop_rect) {
					body.set('crop_rect', JSON.stringify(payload.crop_rect));
				}
				if (payload.target_width > 0) body.set('target_width', String(payload.target_width));
				if (payload.target_height > 0) body.set('target_height', String(payload.target_height));

				return window.fetch(ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				}).then(function (resp) {
					return resp.json().then(function (json) {
						if (!resp.ok || !json || json.success !== true) {
							throw new Error((json && json.data && json.data.message) || strings('cropFailed', 'Could not crop this image.'));
						}
						return json.data;
					});
				});
			}

			if (restUrl) {
				return window.fetch(restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': restNonce
					},
					body: JSON.stringify(payload)
				}).then(function (resp) {
					return resp.json().then(function (json) {
						if (!resp.ok || !json || json.code) {
							throw new Error((json && json.message) || strings('cropFailed', 'Could not crop this image.'));
						}
						return json;
					});
				});
			}

			return Promise.reject(new Error(strings('cropFailed', 'Could not crop this image.')));
		}

		if (applyCropBtn) {
			applyCropBtn.addEventListener('click', function () {
				var sData = activeSlotData();
				if (sData.mode === 'off' || !(sData.source_url || sData.url)) {
					if (statusEl) statusEl.textContent = strings('missingImage', 'Select or import an image first to preview and crop.');
					return;
				}
				enforceTargetClamping('');
				var dims = getEffectiveDims(sData);
				var payload = {
					post_id: postId,
					attachment_id: Number(sData.attachment_id || 0),
					slot: activeSlot,
					aspect: sData.aspect || '16:9',
					focal_x: clamp(inputX.value, 0, 100),
					focal_y: clamp(inputY.value, 0, 100),
					zoom: clamp(inputZoom.value, 100, 160),
					fit: inputFit.value === 'contain' ? 'contain' : 'cover',
					crop_rect: (dims.w > 0 && dims.h > 0) ? (sData.explicit_rect || sData.computed_rect || null) : null,
					target_width: targetWInput && targetWInput.value ? Math.max(0, Math.round(Number(targetWInput.value))) : 0,
					target_height: targetHInput && targetHInput.value ? Math.max(0, Math.round(Number(targetHInput.value))) : 0
				};

				applyCropBtn.disabled = true;
				if (statusEl) statusEl.textContent = strings('cropping', 'Cropping & saving Lunara Film derivative…');

				sendCropRequest(payload).then(function (result) {
					sData.attachment_id = Number(result.attachment_id || sData.attachment_id || 0);
					sData.source_width = Number(result.source_width || sData.source_width || 0);
					sData.source_height = Number(result.source_height || sData.source_height || 0);
					sData.url = String(result.url || sData.url);
					sData.width = Number(result.width || 0);
					sData.height = Number(result.height || 0);
					sData.is_cropped = true;
					sData.has_override = true;
					if (result.crop_rect) {
						sData.explicit_rect = result.crop_rect;
					}

					slotsState[activeSlot] = {
						focal_x: Number(result.focal_x),
						focal_y: Number(result.focal_y),
						zoom: Number(result.zoom),
						fit: String(result.fit),
						aspect: String(result.aspect || sData.aspect),
						attachment_id: sData.attachment_id,
						crop_rect: result.crop_rect || undefined,
						crop_url: sData.url,
						crop_width: sData.width,
						crop_height: sData.height,
						crop_file: String(result.file || '')
					};
					persistSlotsInput();
					syncGutenbergMeta();

					var previewCard = root.querySelector('[data-framing-preview-card="' + activeSlot + '"]');
					if (previewCard) {
						var fig = previewCard.querySelector('figcaption');
						var badge = previewCard.querySelector('[data-preview-crop-badge]');
						if (!badge && fig) {
							badge = document.createElement('span');
							badge.className = 'lunara-framing-preview__badge';
							badge.setAttribute('data-preview-crop-badge', '');
							fig.appendChild(badge);
						}
						if (badge && sData.width && sData.height) {
							badge.textContent = sData.width + '×' + sData.height;
						}
					}

					applyState({ userEdited: false });
					if (statusEl) {
						var msg = strings('cropped', 'Saved non-destructive crop derivative:') + ' ' + sData.width + '×' + sData.height + ' px.';
						if (result.upscale_prevented) {
							msg += ' ' + strings('upscaleClamp', 'Clamped to source dimensions (zero upscaling).');
						}
						statusEl.textContent = msg;
					}
				}).catch(function (err) {
					if (statusEl) {
						statusEl.textContent = (err && err.message) ? err.message : strings('cropFailed', 'Could not crop this image.');
					}
				}).finally(function () {
					applyCropBtn.disabled = false;
				});
			});
		}

		// Live source synchronization (Review Image Studio, Film Dossier, Featured Image, Gutenberg).
		function applyExternalSource(slot, payload) {
			var targetSlot = slot || activeSlot;
			var sData = ensureSlotRecord(targetSlot);
			sData.mode = payload.mode || 'custom';
			sData.attachment_id = Number(payload.attachmentId || 0);
			sData.source_url = String(payload.url || '');
			sData.url = String(payload.url || '');
			sData.source_width = Number(payload.width || 0);
			sData.source_height = Number(payload.height || 0);
			sData.is_cropped = false;
			delete sData.explicit_rect;

			if (targetSlot === activeSlot) {
				updateStageMedia(sData);
				if (targetWInput && targetHInput) {
					targetWInput.value = sData.source_width ? String(sData.source_width) : '';
					targetHInput.value = sData.source_height ? String(sData.source_height) : '';
				}
			}
			applyState({ userEdited: false });
		}

		document.addEventListener('lunara:image-source-changed', function (event) {
			var detail = event && event.detail ? event.detail : null;
			if (!detail) return;
			applyExternalSource(detail.slot || activeSlot, detail);
		});

		document.addEventListener('lunara:workspace-tab-activated', function (event) {
			var detail = event && event.detail ? event.detail : null;
			if (detail && detail.tab === 'images') {
				applyState({ userEdited: false });
			}
		});

		if (typeof window.ResizeObserver === 'function') {
			var ro = new window.ResizeObserver(function () {
				renderCropOverlay(activeSlotData(), inputX.value, inputY.value, inputZoom.value, inputFit.value);
			});
			ro.observe(stage);
		}

		// Classic Editor Featured Image sync (#_thumbnail_id / wp.media.featuredImage).
		function syncFeaturedAttachment(attId) {
			var id = Number(attId || 0);
			var targetSlots = root.getAttribute('data-post-type') === 'review' ? ['card'] : ['card', 'featured', 'journal_hero'];
			if (id <= 0) {
				targetSlots.forEach(function (sl) {
					if (slotMap[sl] && slotMap[sl].mode !== 'custom') {
						applyExternalSource(sl, { mode: 'auto', attachmentId: 0, url: '', width: 0, height: 0 });
					}
				});
				return;
			}
			if (window.wp && window.wp.media && typeof window.wp.media.attachment === 'function') {
				var att = window.wp.media.attachment(id);
				var finish = function () {
					var json = typeof att.toJSON === 'function' ? att.toJSON() : att;
					if (json && json.url) {
						targetSlots.forEach(function (sl) {
							applyExternalSource(sl, {
								mode: 'custom',
								attachmentId: id,
								url: String(json.url),
								width: Number(json.width || 0),
								height: Number(json.height || 0)
							});
						});
					}
				};
				if (typeof att.get === 'function' && att.get('url')) {
					finish();
				} else if (typeof att.fetch === 'function') {
					att.fetch().then(finish);
				}
			}
		}

		var thumbInput = document.getElementById('_thumbnail_id');
		if (thumbInput) {
			thumbInput.addEventListener('change', function () {
				syncFeaturedAttachment(thumbInput.value);
			});
		}
		var postImageDiv = document.getElementById('postimagediv');
		if (postImageDiv && typeof window.MutationObserver === 'function') {
			var lastThumbVal = thumbInput ? String(thumbInput.value || '') : '';
			var thumbObs = new window.MutationObserver(function () {
				var curInput = document.getElementById('_thumbnail_id');
				var nextVal = curInput ? String(curInput.value || '') : '';
				if (nextVal !== lastThumbVal) {
					lastThumbVal = nextVal;
					syncFeaturedAttachment(nextVal);
				}
			});
			thumbObs.observe(postImageDiv, { childList: true, subtree: true });
		}

		// Gutenberg featured_media subscription (read-only until user edits framing).
		if (window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function' && typeof window.wp.data.select === 'function') {
			var initialEditor = window.wp.data.select('core/editor');
			var lastFeaturedMedia = (initialEditor && typeof initialEditor.getEditedPostAttribute === 'function')
				? initialEditor.getEditedPostAttribute('featured_media')
				: undefined;
			window.wp.data.subscribe(function () {
				var editor = window.wp.data.select('core/editor');
				if (!editor || typeof editor.getEditedPostAttribute !== 'function') return;
				var mediaId = editor.getEditedPostAttribute('featured_media');
				if (typeof mediaId === 'undefined' || mediaId === lastFeaturedMedia) return;
				var hadInitial = (typeof lastFeaturedMedia !== 'undefined' && lastFeaturedMedia !== null);
				lastFeaturedMedia = mediaId;
				if (!hadInitial && (!mediaId || mediaId === activeSlotData().attachment_id)) return;
				var coreSelect = window.wp.data.select('core');
				var mediaRecord = mediaId && coreSelect && typeof coreSelect.getMedia === 'function' ? coreSelect.getMedia(mediaId) : null;
				if (mediaRecord && mediaRecord.source_url) {
					var details = mediaRecord.media_details || {};
					applyExternalSource(activeSlot, {
						mode: 'custom',
						attachmentId: Number(mediaId),
						url: String(mediaRecord.source_url),
						width: Number(details.width || 0),
						height: Number(details.height || 0)
					});
				} else {
					syncFeaturedAttachment(mediaId);
				}
			});
		}

		applyState({ userEdited: false });
	}

	function initAttachmentFraming(container) {
		if (!container || container.getAttribute('data-attachment-framing-ready') === '1') {
			return;
		}
		container.setAttribute('data-attachment-framing-ready', '1');

		var stage = container.querySelector('[data-attachment-framing-stage]');
		var crosshair = container.querySelector('[data-attachment-framing-crosshair]');
		var inputX = container.querySelector('[data-attachment-x]');
		var inputY = container.querySelector('[data-attachment-y]');
		var inputZoom = container.querySelector('[data-attachment-zoom]');
		var inputFit = container.querySelector('[data-attachment-fit]');
		var aspectSelect = container.querySelector('[data-attachment-aspect]');
		var cropBtn = container.querySelector('[data-attachment-crop-btn]');
		var statusEl = container.querySelector('[data-attachment-crop-status]');
		var cropsList = container.querySelector('[data-attachment-crops-list]');
		var attachmentId = Number(container.getAttribute('data-attachment-id') || 0);

		function triggerAttachmentChange() {
			if (!inputX) return;
			inputX.dispatchEvent(new window.Event('change', { bubbles: true }));
		}

		if (stage && crosshair && inputX && inputY) {
			stage.addEventListener('pointerdown', function (event) {
				if (event.button !== 0) return;
				var img = stage.querySelector('img') || stage;
				var rect = img.getBoundingClientRect();
				if (!rect.width || !rect.height) return;
				var rx = clamp(((event.clientX - rect.left) / rect.width) * 100, 0, 100);
				var ry = clamp(((event.clientY - rect.top) / rect.height) * 100, 0, 100);
				inputX.value = String(rx);
				inputY.value = String(ry);
				crosshair.style.left = rx + '%';
				crosshair.style.top = ry + '%';
				triggerAttachmentChange();
			});
		}

		if (cropBtn) {
			cropBtn.addEventListener('click', function () {
				var ajaxUrl = container.getAttribute('data-ajax-url') || config.ajaxUrl || '';
				var cropNonce = container.getAttribute('data-crop-nonce') || config.cropNonce || '';
				if (!ajaxUrl || !cropNonce || !attachmentId) {
					if (statusEl) statusEl.textContent = strings('cropFailed', 'Could not crop this image.');
					return;
				}
				var body = new window.URLSearchParams();
				body.set('action', config.cropAction || 'lunara_crop_image');
				body.set('nonce', cropNonce);
				body.set('attachment_id', String(attachmentId));
				body.set('aspect', aspectSelect ? aspectSelect.value : '16:9');
				body.set('focal_x', String(clamp(inputX ? inputX.value : 50, 0, 100)));
				body.set('focal_y', String(clamp(inputY ? inputY.value : 30, 0, 100)));
				body.set('zoom', String(clamp(inputZoom ? inputZoom.value : 100, 100, 160)));
				body.set('fit', inputFit && inputFit.value === 'contain' ? 'contain' : 'cover');

				cropBtn.disabled = true;
				if (statusEl) statusEl.textContent = strings('cropping', 'Cropping & saving Lunara Film derivative…');

				window.fetch(ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				}).then(function (resp) {
					return resp.json().then(function (json) {
						if (!resp.ok || !json || json.success !== true) {
							throw new Error((json && json.data && json.data.message) || strings('cropFailed', 'Could not crop this image.'));
						}
						return json.data;
					});
				}).then(function (data) {
					if (statusEl) {
						statusEl.textContent = strings('cropped', 'Saved non-destructive crop derivative:') + ' ' + data.width + '×' + data.height + ' px.';
					}
					if (!cropsList) {
						cropsList = document.createElement('ul');
						cropsList.className = 'lunara-attachment-framing__crops';
						cropsList.setAttribute('data-attachment-crops-list', '');
						container.appendChild(cropsList);
					}
					var item = document.createElement('li');
					item.textContent = data.aspect + ' (' + data.width + '×' + data.height + ' px)';
					cropsList.appendChild(item);
				}).catch(function (err) {
					if (statusEl) statusEl.textContent = (err && err.message) ? err.message : strings('cropFailed', 'Could not crop this image.');
				}).finally(function () {
					cropBtn.disabled = false;
				});
			});
		}
	}

	function boot() {
		Array.prototype.forEach.call(document.querySelectorAll('[data-lunara-framing-studio]'), initStudio);
		Array.prototype.forEach.call(document.querySelectorAll('[data-lunara-attachment-framing]'), initAttachmentFraming);

		if (document.body && typeof window.MutationObserver === 'function') {
			var obs = new window.MutationObserver(function () {
				Array.prototype.forEach.call(document.querySelectorAll('[data-lunara-attachment-framing]:not([data-attachment-framing-ready])'), initAttachmentFraming);
			});
			obs.observe(document.body, { childList: true, subtree: true });
		}
	}

	if (document.readyState !== 'loading') {
		boot();
	} else {
		document.addEventListener('DOMContentLoaded', boot);
	}
})();
