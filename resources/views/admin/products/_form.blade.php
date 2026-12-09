<div class="saas-card">
    <div class="saas-card-header">
        <h3 class="h6 fw-bold mb-0">{{ $cardTitle ?? 'Product Information' }}</h3>
    </div>

    <div class="saas-card-body">
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="name" class="form-label fw-medium small mb-0">Product Name <span class="text-danger">*</span></label>
                        <span id="nameCharCount" class="small text-secondary">0 / 100</span>
                    </div>
                    <input
                        type="text"
                        id="name"
                        name="name"
                        maxlength="100"
                        value="{{ old('name', $product->name) }}"
                        class="form-control @error('name') is-invalid @enderror"
                        required
                    >
                    @error('name')
                        <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div id="nameClientError" class="invalid-feedback d-none"></div>
                    <div class="form-text small">Maximum 100 characters.</div>
                </div>
    
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label for="price" class="form-label fw-medium small">Product Price ({{ $currencySymbol }}) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" id="price" name="price" value="{{ old('price', $product->price) }}" class="form-control @error('price') is-invalid @enderror" required>
                        @error('price')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="gst_percentage" class="form-label fw-medium small">GST Percentage (%) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" max="100" id="gst_percentage" name="gst_percentage" value="{{ old('gst_percentage', $product->gst_percentage ?? 5) }}" class="form-control @error('gst_percentage') is-invalid @enderror" required>
                        @error('gst_percentage')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="discount_percentage" class="form-label fw-medium small">Discount Percentage (%) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0" max="100" id="discount_percentage" name="discount_percentage" value="{{ old('discount_percentage', $product->discount_percentage ?? 0) }}" class="form-control @error('discount_percentage') is-invalid @enderror" required>
                        @error('discount_percentage')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <!-- Live Pricing Summary -->
                <div class="border rounded-3 p-3 mb-3 bg-light">
                    <div class="small fw-semibold text-dark mb-2">
                        <i class="bi bi-calculator me-1 text-primary"></i> Price Breakdown (Live Calculation)
                    </div>
                    <div class="row g-2">
                        <div class="col-6 col-md-3">
                            <div class="p-2 bg-white border rounded-2 h-100">
                                <div class="text-secondary" style="font-size: 0.72rem;">Base Price</div>
                                <div class="fw-bold text-dark" id="calcBasePrice">{{ $currencySymbol }}0.00</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-2 bg-white border rounded-2 h-100">
                                <div class="text-secondary" style="font-size: 0.72rem;">Total Amount (Incl. GST)</div>
                                <div class="fw-bold text-primary" id="calcTotalInclGst">{{ $currencySymbol }}0.00</div>
                                <div class="text-secondary" style="font-size: 0.68rem;" id="calcBaseGstNote">GST: {{ $currencySymbol }}0.00</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-2 bg-white border rounded-2 h-100">
                                <div class="text-secondary" style="font-size: 0.72rem;">Discount Reduced</div>
                                <div class="fw-bold text-danger" id="calcDiscountAmount">-{{ $currencySymbol }}0.00</div>
                                <div class="text-secondary" style="font-size: 0.68rem;" id="calcDiscountedBaseNote">After disc.: {{ $currencySymbol }}0.00</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="p-2 bg-white border border-success-subtle rounded-2 h-100">
                                <div class="text-secondary" style="font-size: 0.72rem;">Selling Price (Incl. GST)</div>
                                <div class="fw-bold text-success" id="calcSellingPrice">{{ $currencySymbol }}0.00</div>
                                <div class="text-secondary" style="font-size: 0.68rem;" id="calcSellingGstNote">Incl. GST: {{ $currencySymbol }}0.00</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-0">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="description" class="form-label fw-medium small mb-0">Product Description</label>
                        <span id="descriptionCharCount" class="small text-secondary">0 / 200</span>
                    </div>
                    <textarea
                        id="description"
                        name="description"
                        rows="4"
                        maxlength="200"
                        class="form-control @error('description') is-invalid @enderror"
                        placeholder="Short description shown on the QR shop menu..."
                    >{{ old('description', $product->description) }}</textarea>
                    @error('description')
                        <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div id="descriptionClientError" class="invalid-feedback d-none"></div>
                    <div class="form-text small">Maximum 200 characters.</div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="mb-3">
                    <div class="small fw-bold text-uppercase text-secondary mb-2" style="letter-spacing: 0.04em;">Availability &amp; Status</div>
                    <div class="row g-2 align-items-start">
                        <div class="col-6">
                            <label for="stock_status" class="form-label fw-medium small">Stock Status <span class="text-danger">*</span></label>
                            <select id="stock_status" name="stock_status" class="form-select @error('stock_status') is-invalid @enderror" required>
                                <option value="in_stock" {{ old('stock_status', $product->stock_status) === 'in_stock' ? 'selected' : '' }}>In Stock</option>
                                <option value="out_of_stock" {{ old('stock_status', $product->stock_status) === 'out_of_stock' ? 'selected' : '' }}>Out of Stock</option>
                            </select>
                        </div>

                        <div class="col-6">
                            <label for="sort_order" class="form-label fw-medium small">Display Sort Order</label>
                            <input type="number" min="0" id="sort_order" name="sort_order" value="{{ old('sort_order', $product->sort_order ?? 0) }}" class="form-control @error('sort_order') is-invalid @enderror">
                            @error('sort_order')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="form-text small">Out of Stock items cannot be ordered by customers.</div>
                </div>

                <hr class="my-3 text-secondary opacity-25">

                <div>
                    <div class="small fw-bold text-uppercase text-secondary mb-2" style="letter-spacing: 0.04em;">Product Image</div>
                    @if ($product->image_url)
                        <div class="mb-3 text-center">
                            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" class="img-fluid rounded-3 border" style="max-height: 180px;">
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="remove_image" value="1" id="remove_image">
                            <label class="form-check-label small text-danger" for="remove_image">Remove current image</label>
                        </div>
                    @endif
                    <div id="newImagePreviewWrap" class="mb-3 text-center d-none">
                        <img id="newImagePreview" src="" alt="Selected image preview" class="img-fluid rounded-3 border mb-1" style="max-height: 180px;">
                        <div id="newImageMeta" class="text-secondary" style="font-size: 0.75rem;"></div>
                    </div>
                    <input
                        type="file"
                        name="image"
                        id="image"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        class="form-control form-control-sm @error('image') is-invalid @enderror"
                    >
                    @error('image')
                        <div class="invalid-feedback d-block server-invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div id="imageClientError" class="invalid-feedback d-none"></div>
                    <div class="form-text small">Only JPG, JPEG, PNG, or WEBP images up to 5 MB.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="saas-card-body border-top d-flex gap-2 justify-content-end bg-light bg-opacity-50" style="border-bottom-left-radius: 14px; border-bottom-right-radius: 14px;">
        <a href="{{ route('admin.products.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn btn-primary px-4">
            <i class="bi bi-check-lg me-1"></i> {{ $submitLabel ?? 'Save Product' }}
        </button>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const currency = @json($currencySymbol ?? '₹');
    const priceInput = document.getElementById('price');
    const gstInput = document.getElementById('gst_percentage');
    const discountInput = document.getElementById('discount_percentage');

    const basePriceEl = document.getElementById('calcBasePrice');
    const totalInclGstEl = document.getElementById('calcTotalInclGst');
    const baseGstNoteEl = document.getElementById('calcBaseGstNote');
    const discountAmountEl = document.getElementById('calcDiscountAmount');
    const discountedBaseNoteEl = document.getElementById('calcDiscountedBaseNote');
    const sellingPriceEl = document.getElementById('calcSellingPrice');
    const sellingGstNoteEl = document.getElementById('calcSellingGstNote');

    if (!priceInput || !gstInput || !discountInput) return;

    function round2(value) {
        return Math.round((value + Number.EPSILON) * 100) / 100;
    }

    function formatMoney(value) {
        return currency + value.toFixed(2);
    }

    function recalculatePricing() {
        const price = Math.max(0, parseFloat(priceInput.value) || 0);
        const gstPct = Math.min(100, Math.max(0, parseFloat(gstInput.value) || 0));
        const discountPct = Math.min(100, Math.max(0, parseFloat(discountInput.value) || 0));

        const baseGstAmount = round2(price * (gstPct / 100));
        const totalInclGst = round2(price + baseGstAmount);

        const discountAmount = round2(price * (discountPct / 100));
        const discountedBase = round2(Math.max(0, price - discountAmount));
        const sellingGstAmount = round2(discountedBase * (gstPct / 100));
        const sellingPrice = round2(discountedBase + sellingGstAmount);

        basePriceEl.textContent = formatMoney(price);
        totalInclGstEl.textContent = formatMoney(totalInclGst);
        baseGstNoteEl.textContent = 'GST: ' + formatMoney(baseGstAmount);
        discountAmountEl.textContent = '-' + formatMoney(discountAmount);
        discountedBaseNoteEl.textContent = 'After disc.: ' + formatMoney(discountedBase);
        sellingPriceEl.textContent = formatMoney(sellingPrice);
        sellingGstNoteEl.textContent = 'Incl. GST: ' + formatMoney(sellingGstAmount);
    }

    [priceInput, gstInput, discountInput].forEach((el) => {
        el.addEventListener('input', recalculatePricing);
        el.addEventListener('change', recalculatePricing);
    });

    recalculatePricing();

    // Character length counters & client-side validation for Name, Description, and Image
    const MAX_NAME_LENGTH = 100;
    const MAX_DESCRIPTION_LENGTH = 200;
    const MAX_IMAGE_BYTES = 5 * 1024 * 1024; // 5 MB
    const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    const ALLOWED_IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    const form = priceInput.closest('form');
    const nameInput = document.getElementById('name');
    const nameCountEl = document.getElementById('nameCharCount');
    const nameClientErrorEl = document.getElementById('nameClientError');

    const descInput = document.getElementById('description');
    const descCountEl = document.getElementById('descriptionCharCount');
    const descClientErrorEl = document.getElementById('descriptionClientError');

    const imageInput = document.getElementById('image');
    const imageClientErrorEl = document.getElementById('imageClientError');
    const removeImageCheckbox = document.getElementById('remove_image');
    const previewWrapEl = document.getElementById('newImagePreviewWrap');
    const previewImgEl = document.getElementById('newImagePreview');
    const previewMetaEl = document.getElementById('newImageMeta');
    let previewObjectUrl = null;
    let imageDecodeValidationId = 0;

    function setClientFieldError(inputEl, errorEl, message) {
        if (!inputEl || !errorEl) return;
        const serverErr = inputEl.parentElement?.querySelector('.server-invalid-feedback');
        if (serverErr) {
            serverErr.classList.add('d-none');
        }
        if (message) {
            inputEl.classList.add('is-invalid');
            errorEl.textContent = message;
            errorEl.classList.remove('d-none');
            errorEl.classList.add('d-block');
        } else {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
            errorEl.classList.remove('d-block');
            inputEl.classList.remove('is-invalid');
        }
    }

    function updateCounter(inputEl, countEl, maxLen) {
        if (!inputEl || !countEl) return;
        const len = inputEl.value.length;
        countEl.textContent = len + ' / ' + maxLen;
        countEl.classList.toggle('text-danger', len >= maxLen);
        countEl.classList.toggle('fw-semibold', len >= maxLen);
        countEl.classList.toggle('text-secondary', len < maxLen);
    }

    function validateNameField(showRequiredError) {
        if (!nameInput) return true;
        updateCounter(nameInput, nameCountEl, MAX_NAME_LENGTH);
        const trimmed = nameInput.value.trim();
        if (showRequiredError && trimmed.length === 0) {
            setClientFieldError(nameInput, nameClientErrorEl, 'Product name is required.');
            return false;
        }
        if (trimmed.length > MAX_NAME_LENGTH) {
            setClientFieldError(nameInput, nameClientErrorEl, 'Product name must not exceed 100 characters.');
            return false;
        }
        setClientFieldError(nameInput, nameClientErrorEl, '');
        return true;
    }

    function validateDescriptionField() {
        if (!descInput) return true;
        updateCounter(descInput, descCountEl, MAX_DESCRIPTION_LENGTH);
        const normalized = descInput.value.replace(/\r\n|\r/g, '\n');
        if (normalized.length > MAX_DESCRIPTION_LENGTH) {
            setClientFieldError(descInput, descClientErrorEl, 'Product description must not exceed 200 characters.');
            return false;
        }
        setClientFieldError(descInput, descClientErrorEl, '');
        return true;
    }

    function clearNewImagePreview() {
        if (previewObjectUrl) {
            URL.revokeObjectURL(previewObjectUrl);
            previewObjectUrl = null;
        }
        if (previewImgEl) previewImgEl.src = '';
        if (previewMetaEl) previewMetaEl.textContent = '';
        previewWrapEl?.classList.add('d-none');
    }

    function formatFileSize(bytes) {
        if (bytes >= 1024 * 1024) {
            return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
        }
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }

    function validateSelectedImageFile(file) {
        if (!file) return '';
        const ext = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';
        const hasAllowedExt = ALLOWED_IMAGE_EXTENSIONS.includes(ext);
        const hasAllowedMime = file.type ? ALLOWED_IMAGE_TYPES.includes(file.type.toLowerCase()) : true;

        if (!hasAllowedExt || !hasAllowedMime) {
            return 'Only JPG, JPEG, PNG, or WEBP image files are allowed.';
        }
        if (file.size <= 0) {
            return 'The selected image file is empty.';
        }
        if (file.size > MAX_IMAGE_BYTES) {
            return 'Product image size must not exceed 5 MB (selected: ' + formatFileSize(file.size) + ').';
        }
        return '';
    }

    if (nameInput) {
        nameInput.addEventListener('input', () => validateNameField(false));
        updateCounter(nameInput, nameCountEl, MAX_NAME_LENGTH);
    }

    if (descInput) {
        descInput.addEventListener('input', validateDescriptionField);
        updateCounter(descInput, descCountEl, MAX_DESCRIPTION_LENGTH);
    }

    if (imageInput) {
        imageInput.addEventListener('change', function () {
            clearNewImagePreview();
            const file = imageInput.files && imageInput.files[0];
            if (!file) {
                setClientFieldError(imageInput, imageClientErrorEl, '');
                return;
            }

            const error = validateSelectedImageFile(file);
            if (error) {
                imageInput.value = '';
                setClientFieldError(imageInput, imageClientErrorEl, error);
                return;
            }

            const currentCheckId = ++imageDecodeValidationId;
            const objectUrl = URL.createObjectURL(file);
            const probeImg = new Image();

            probeImg.onload = function () {
                if (currentCheckId !== imageDecodeValidationId) {
                    URL.revokeObjectURL(objectUrl);
                    return;
                }
                if (probeImg.naturalWidth <= 0 || probeImg.naturalHeight <= 0) {
                    URL.revokeObjectURL(objectUrl);
                    imageInput.value = '';
                    setClientFieldError(imageInput, imageClientErrorEl, 'The selected file is not a valid image.');
                    return;
                }
                previewObjectUrl = objectUrl;
                if (previewImgEl) previewImgEl.src = objectUrl;
                if (previewMetaEl) {
                    previewMetaEl.textContent = file.name + ' (' + formatFileSize(file.size) + ')';
                }
                previewWrapEl?.classList.remove('d-none');
                if (removeImageCheckbox) removeImageCheckbox.checked = false;
                setClientFieldError(imageInput, imageClientErrorEl, '');
            };

            probeImg.onerror = function () {
                URL.revokeObjectURL(objectUrl);
                if (currentCheckId !== imageDecodeValidationId) return;
                imageInput.value = '';
                setClientFieldError(imageInput, imageClientErrorEl, 'The selected file is not a valid JPG, JPEG, PNG, or WEBP image.');
            };

            probeImg.src = objectUrl;
        });
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            const nameValid = validateNameField(true);
            const descValid = validateDescriptionField();
            let imageValid = true;

            const file = imageInput?.files && imageInput.files[0];
            if (file) {
                const imgErr = validateSelectedImageFile(file);
                if (imgErr) {
                    imageInput.value = '';
                    clearNewImagePreview();
                    setClientFieldError(imageInput, imageClientErrorEl, imgErr);
                    imageValid = false;
                }
            }

            if (!nameValid || !descValid || !imageValid) {
                e.preventDefault();
                const firstInvalid = !nameValid ? nameInput : (!descValid ? descInput : imageInput);
                firstInvalid?.focus();
            }
        });
    }
})();
</script>
@endpush
