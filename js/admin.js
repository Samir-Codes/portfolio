/**
 * js/admin.js
 * -----------
 * Interactive behavior for the admin dashboard:
 * 1. Dark / Light mode toggle
 * 2. Tab switching (General, Hero, About, Skills, Projects, Contact, Theme)
 * 3. Live Font Awesome icon preview next to icon input fields
 * 4. Delete / destructive action confirmation prompts
 * 5. Theme color picker hex readout & reset button
 * 6. Profile photo "Adjust and crop" modal powered by Cropper.js 1.6.2
 */

document.addEventListener('DOMContentLoaded', () => {
    initAdminThemeToggle();
    initAdminTabs();
    initLiveIconPreviews();
    initConfirmDialogs();
    initColorPickers();
    initProfileCropModal();
});

/**
 * 1. Dark / Light Mode Toggle
 */
function initAdminThemeToggle() {
    const root = document.documentElement;
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const isDark = root.classList.toggle('dark');
            localStorage.setItem('portfolio_theme', isDark ? 'dark' : 'light');
        });
    });
}

/**
 * 2. Tab Navigation
 * Switches visible panels and keeps the URL ?tab= query parameter in sync.
 */
function initAdminTabs() {
    const buttons = document.querySelectorAll('[data-tab-btn]');
    const panels = document.querySelectorAll('[data-tab-panel]');

    if (!buttons.length || !panels.length) return;

    const activeClasses = ['bg-teal', 'text-white', 'border-teal'];
    const inactiveClasses = [
        'bg-white',
        'dark:bg-slate-800/70',
        'text-slate-700',
        'dark:text-slate-300',
        'border-slate-200',
        'dark:border-slate-700',
        'hover:border-teal'
    ];

    buttons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.tabBtn;

            buttons.forEach((b) => {
                const isMatch = b.dataset.tabBtn === target;
                b.setAttribute('aria-selected', String(isMatch));
                b.classList.remove(...activeClasses, ...inactiveClasses);
                b.classList.add(...(isMatch ? activeClasses : inactiveClasses));
            });

            panels.forEach((panel) => {
                panel.classList.toggle('hidden', panel.dataset.tabPanel !== target);
            });

            // Update URL without reloading so refreshing stays on the current tab
            const url = new URL(window.location.href);
            url.searchParams.set('tab', target);
            window.history.replaceState({}, '', url.toString());
        });
    });
}

/**
 * 3. Live Font Awesome Icon Preview
 * Updates the preview <i> element's className whenever the user types.
 */
function initLiveIconPreviews() {
    document.querySelectorAll('[data-icon-input]').forEach((input) => {
        const selector = input.dataset.iconPreviewTarget;
        const previewEl = selector ? document.querySelector(selector) : null;
        if (!previewEl) return;

        input.addEventListener('input', () => {
            const cleaned = input.value.replace(/[^A-Za-z0-9\-\s]/g, '').trim();
            previewEl.className = cleaned || 'fa-solid fa-code';
        });
    });
}

/**
 * 4. Delete Confirmation Prompts
 * Any form with data-confirm="..." asks for confirmation before submitting.
 */
function initConfirmDialogs() {
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.dataset.confirm || 'Are you sure you want to delete this item?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });
}

/**
 * 5. Theme Color Pickers & Reset Button
 */
function initColorPickers() {
    const pickers = document.querySelectorAll('[data-color-picker]');

    pickers.forEach((picker) => {
        const hexLabel = picker.parentElement?.querySelector('[data-color-hex]');
        if (!hexLabel) return;

        picker.addEventListener('input', () => {
            hexLabel.textContent = picker.value.toUpperCase();
        });
    });

    const resetBtn = document.getElementById('reset-theme-colors');
    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            pickers.forEach((picker) => {
                const defaultColor = picker.dataset.defaultColor;
                if (defaultColor) {
                    picker.value = defaultColor;
                    const hexLabel = picker.parentElement?.querySelector('[data-color-hex]');
                    if (hexLabel) {
                        hexLabel.textContent = defaultColor.toUpperCase();
                    }
                }
            });
        });
    }
}

/**
 * 6. Profile Photo "Adjust and crop" Modal (Cropper.js 1.6.2)
 *
 * Flow:
 * 1. Progressively replaces the raw file input with the "Add photo" / "Change photo" button.
 * 2. Validates the chosen file (JPG, PNG, WebP, up to 10 MB before cropping).
 * 3. Opens the accessible modal dialog with a 1:1 circular crop guide + zoom controls.
 * 4. On "Done", exports a 400x400 WebP (or JPEG fallback) Blob and puts it into the
 *    form's file input via DataTransfer so pressing "Save About Section" uploads only
 *    the small cropped image.
 * 5. If Cropper.js failed to load, falls back to normal file upload + preview so the
 *    server can center-crop it with GD.
 */
function initProfileCropModal() {
    const fileInput = document.getElementById('profile_image');
    const photoBtn = document.getElementById('profile-photo-btn');
    const previewImg = document.getElementById('profile-preview-img');
    const statusText = document.getElementById('profile-photo-status');
    const errorText = document.getElementById('profile-photo-error');

    const modal = document.getElementById('crop-modal');
    const modalPanel = document.getElementById('crop-modal-panel');
    const targetImg = document.getElementById('crop-target-image');
    const zoomOutBtn = document.getElementById('crop-zoom-out');
    const zoomInBtn = document.getElementById('crop-zoom-in');
    const zoomSlider = document.getElementById('crop-zoom-slider');
    const cancelBtn = document.getElementById('crop-cancel-btn');
    const closeXBtn = document.getElementById('crop-close-x');
    const doneBtn = document.getElementById('crop-done-btn');

    if (!fileInput || !photoBtn || !modal || !targetImg) return;

    // Step 1: Progressive enhancement — hide raw input and reveal the styled button
    fileInput.classList.add('sr-only');
    photoBtn.classList.remove('hidden');

    const MAX_RAW_BYTES = 10 * 1024 * 1024; // 10 MB allowed before cropping
    const ALLOWED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    let cropper = null;
    let activeObjectUrl = null;
    let previewObjectUrl = null;
    let baseZoomRatio = 1;
    let isSettingCroppedFile = false;

    const clearMessages = () => {
        if (errorText) {
            errorText.textContent = '';
            errorText.classList.add('hidden');
        }
        if (statusText) {
            statusText.textContent = '';
            statusText.classList.add('hidden');
        }
    };

    const showError = (msg) => {
        if (!errorText) return;
        errorText.textContent = msg;
        errorText.classList.remove('hidden');
    };

    const showStatus = (msg) => {
        if (!statusText) return;
        statusText.textContent = msg;
        statusText.classList.remove('hidden');
    };

    // Step 2: Open device file picker when clicking "Add photo" / "Change photo"
    photoBtn.addEventListener('click', () => {
        fileInput.click();
    });

    // Helper: close modal, clean up Cropper & memory, and restore focus to button
    const closeModal = (resetFileInput) => {
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }
        if (activeObjectUrl) {
            URL.revokeObjectURL(activeObjectUrl);
            activeObjectUrl = null;
        }
        targetImg.removeAttribute('src');
        modal.classList.add('hidden');

        if (resetFileInput) {
            fileInput.value = '';
        }

        // Accessibility: return focus to the button that opened the flow
        photoBtn.focus();
    };

    // Helper: convert cropped canvas to WebP (0.85), falling back to JPEG (0.85)
    const canvasToBlob = (canvas) => {
        return new Promise((resolve) => {
            canvas.toBlob((webpBlob) => {
                if (webpBlob && webpBlob.type === 'image/webp') {
                    resolve({ blob: webpBlob, ext: 'webp' });
                } else {
                    canvas.toBlob((jpegBlob) => {
                        resolve({ blob: jpegBlob, ext: 'jpg' });
                    }, 'image/jpeg', 0.85);
                }
            }, 'image/webp', 0.85);
        });
    };

    // Step 3: Handle file selection
    fileInput.addEventListener('change', () => {
        // Ignore the synthetic change when we assign DataTransfer
        if (isSettingCroppedFile) return;

        clearMessages();

        const file = fileInput.files && fileInput.files[0];
        if (!file) return;

        if (!ALLOWED_TYPES.includes(file.type)) {
            fileInput.value = '';
            showError('Please choose a JPG, PNG, or WebP image.');
            return;
        }

        if (file.size > MAX_RAW_BYTES) {
            fileInput.value = '';
            showError('Selected photo is larger than 10 MB. Please choose a smaller image.');
            return;
        }

        // Fallback if Cropper.js failed to load from CDN: let the form upload directly
        if (typeof Cropper === 'undefined') {
            if (file.size > 2 * 1024 * 1024) {
                fileInput.value = '';
                showError('Cropper failed to load and direct uploads are limited to 2 MB. Please choose a smaller image.');
                return;
            }
            if (previewImg) {
                if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = URL.createObjectURL(file);
                previewImg.src = previewObjectUrl;
            }
            showStatus(`Selected "${file.name}" — click Save Hero Section to upload and center-crop on the server.`);
            return;
        }

        // Load selected image into the modal and start Cropper.js
        if (activeObjectUrl) URL.revokeObjectURL(activeObjectUrl);
        activeObjectUrl = URL.createObjectURL(file);

        // Destroy any previous instance before binding a new image
        if (cropper) {
            cropper.destroy();
            cropper = null;
        }

        modal.classList.remove('hidden');
        if (zoomSlider) zoomSlider.value = '0';

        // Move keyboard focus inside the dialog when it opens
        if (zoomSlider) {
            zoomSlider.focus();
        } else if (doneBtn) {
            doneBtn.focus();
        }

        targetImg.onload = () => {
            cropper = new Cropper(targetImg, {
                aspectRatio: 1,         // Lock to 1:1 square (styled as circle in CSS)
                viewMode: 1,            // Restrict crop box within canvas bounds
                dragMode: 'move',
                autoCropArea: 0.85,
                guides: false,
                center: true,
                background: false,
                cropBoxMovable: true,
                cropBoxResizable: true,
                zoomOnWheel: true,
                zoomOnTouch: true,
                ready() {
                    const imgData = cropper.getImageData();
                    baseZoomRatio = imgData.naturalWidth > 0
                        ? imgData.width / imgData.naturalWidth
                        : 1;
                    if (zoomSlider) zoomSlider.value = '0';
                },
                zoom(event) {
                    // Sync slider position when zooming with mouse wheel, pinch, or +/- buttons
                    if (!zoomSlider || !baseZoomRatio) return;
                    const maxRatio = baseZoomRatio * 3;
                    const clamped = Math.min(Math.max(event.detail.ratio, baseZoomRatio), maxRatio);
                    const pct = ((clamped - baseZoomRatio) / (maxRatio - baseZoomRatio)) * 100;
                    zoomSlider.value = String(Math.round(pct));
                }
            });
        };

        targetImg.src = activeObjectUrl;
    });

    // Step 4: Zoom controls (+, -, and range slider)
    if (zoomInBtn) {
        zoomInBtn.addEventListener('click', () => {
            if (cropper) cropper.zoom(0.15);
        });
    }

    if (zoomOutBtn) {
        zoomOutBtn.addEventListener('click', () => {
            if (cropper) cropper.zoom(-0.15);
        });
    }

    if (zoomSlider) {
        zoomSlider.addEventListener('input', () => {
            if (!cropper || !baseZoomRatio) return;
            const pct = Number(zoomSlider.value) / 100;
            const targetRatio = baseZoomRatio + pct * (baseZoomRatio * 2);
            cropper.zoomTo(targetRatio);
        });
    }

    // Step 5: Cancel via Cancel button, X button, Escape key, or clicking outside the panel
    if (cancelBtn) cancelBtn.addEventListener('click', () => closeModal(true));
    if (closeXBtn) closeXBtn.addEventListener('click', () => closeModal(true));

    modal.addEventListener('click', (event) => {
        if (modalPanel && !modalPanel.contains(event.target)) {
            closeModal(true);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (modal.classList.contains('hidden')) return;

        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal(true);
            return;
        }

        // Keep Tab focus inside the modal dialog while it is open
        if (event.key === 'Tab') {
            const focusables = modal.querySelectorAll(
                'button:not([disabled]), input:not([disabled])'
            );
            if (!focusables.length) return;
            const first = focusables[0];
            const last = focusables[focusables.length - 1];

            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    // Step 6: "Done" — export 400x400 WebP/JPEG, attach to file input via DataTransfer, preview
    if (doneBtn) {
        doneBtn.addEventListener('click', async () => {
            if (!cropper) return;

            const canvas = cropper.getCroppedCanvas({
                width: 400,
                height: 400,
                imageSmoothingEnabled: true,
                imageSmoothingQuality: 'high'
            });

            if (!canvas) {
                closeModal(true);
                showError('Could not crop the selected image. Please try another file.');
                return;
            }

            const { blob, ext } = await canvasToBlob(canvas);
            if (!blob) {
                closeModal(true);
                showError('Could not process the cropped image in this browser.');
                return;
            }

            // Place the cropped Blob into the form's file input using DataTransfer
            const croppedFile = new File([blob], `profile.${ext}`, {
                type: blob.type,
                lastModified: Date.now()
            });
            const dataTransfer = new DataTransfer();
            dataTransfer.items.add(croppedFile);

            isSettingCroppedFile = true;
            fileInput.files = dataTransfer.files;
            isSettingCroppedFile = false;

            // Show circular preview right away (nothing is uploaded until Save is clicked)
            if (previewImg) {
                if (previewObjectUrl) URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = URL.createObjectURL(blob);
                previewImg.src = previewObjectUrl;
            }

            closeModal(false);
            showStatus('Cropped photo ready — click "Save Hero Section" to save it.');
        });
    }
}
