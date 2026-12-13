{{-- Shared External Payment Receipt Upload Section (included by /booking and /portal) --}}
    <div class="receipt-upload-section" id="receiptUploadSection" style="display:none;">
      <div class="receipt-upload-card">
        <h2>External User: Upload Payment Receipt</h2>
        <p class="form-subtitle">Already submitted an External Reservation and paid at the Business Office? Enter your Reference ID and Email below to upload your Official Payment Receipt.</p>

        <div class="receipt-steps">
          <div class="receipt-step">
            <div class="step-number">1</div>
            <div class="step-text">
              <strong>Submit Booking</strong>
              Fill out the external booking form.
            </div>
          </div>
          <div class="receipt-step">
            <div class="step-number">2</div>
            <div class="step-text">
              <strong>Pay at Business Office</strong>
              Print the PDF and present it to the Business Office.
            </div>
          </div>
          <div class="receipt-step">
            <div class="step-number">3</div>
            <div class="step-text">
              <strong>Upload Receipt</strong>
              Upload the receipt you received from the Business Office.
            </div>
          </div>
        </div>

        <form id="receiptUploadForm" novalidate>
          <div class="form-grid">
            <div class="form-group">
              <label for="receiptRefId">Reference ID <span class="required">*</span></label>
              <input type="text" id="receiptRefId" name="referenceId" spellcheck="false" class="input-uppercase" autocapitalize="characters" placeholder="e.g. SIC-2026-001" required>
              <span class="error-message" id="receiptRefIdError">Please enter your booking Reference ID</span>
            </div>
            <div class="form-group">
              <label for="receiptEmail">Email Address <span class="required">*</span></label>
              <input type="email" id="receiptEmail" name="email" spellcheck="false" placeholder="e.g. contact@org.com" readonly class="input-readonly" required>
              <span class="error-message" id="receiptEmailError">Please enter the email used during booking</span>
            </div>
            <div class="form-group full-width">
              <label for="receiptFileInput">Payment Receipt <span class="required">*</span></label>
              <div class="receipt-file-upload" id="receiptDropZone" role="button" tabindex="0" aria-label="Upload payment receipt image" onclick="document.getElementById('receiptFileInput').click()" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();document.getElementById('receiptFileInput').click();}">
                <div class="upload-icon" aria-hidden="true">&#128196;</div>
                <p class="upload-text"><strong>Click to upload</strong> or drag &amp; drop your receipt</p>
                <p style="font-size:0.78rem; color:var(--p-muted); margin-top:4px;">Supports: JPG, PNG, WebP (Max 5 MB)</p>
                <div class="receipt-file-name" id="receiptFileName" style="display:none;"></div>
              </div>
              <input type="file" id="receiptFileInput" accept="image/*" style="display:none;">
              <span class="error-message" id="receiptFileError">Please upload your payment receipt</span>
            </div>
          </div>
          <div class="form-actions">
            <button type="reset" class="btn btn-outline">Clear</button>
            <button type="submit" class="btn btn-primary" id="receiptSubmitBtn">
              Submit Receipt
            </button>
          </div>
        </form>
      </div>
    </div>
