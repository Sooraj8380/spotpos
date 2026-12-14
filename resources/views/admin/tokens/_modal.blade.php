<!-- Token Details Modal -->
<div class="modal fade" id="tokenDetailsModal" tabindex="-1" aria-labelledby="tokenDetailsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <div class="text-secondary text-uppercase fw-bold" style="font-size: 0.68rem; letter-spacing: 0.06em;">Token Preview</div>
                    <h5 class="modal-title fw-bold text-primary mb-0 fs-5" id="tokenDetailsModalTitle">—</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 thermal-preview-stage" id="tokenDetailsModalBody">
                <div class="text-center py-4 text-secondary small">
                    <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                    Loading token preview...
                </div>
            </div>
            <div class="modal-footer border-top bg-light bg-opacity-50">
                <a href="#" target="_blank" class="btn btn-sm btn-outline-secondary d-none" id="tokenDetailsPrintPreviewBtn">
                    <i class="bi bi-ticket-perforated me-1"></i> Open Ticket View
                </a>
                <a href="#" class="btn btn-sm btn-primary d-none" id="tokenDetailsOpenOrderBtn">
                    <i class="bi bi-receipt-cutoff me-1"></i> View Order
                </a>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
