{{-- Shared Booking & Receipt Submission Modals (included by /booking and /portal) --}}
@php($embedded = !empty($inPortal))

  <!-- ============================================================
       SUCCESS MODAL (Internal)
       ============================================================ -->
  <div class="modal-overlay" id="successModal" role="dialog" aria-modal="true" aria-labelledby="successModalTitle">
    <div class="modal">
      <h2 id="successModalTitle">Reservation Submitted</h2>
      <p>Your reservation request has been submitted and a confirmation email has been sent to your inbox.</p>
      <div class="reference-id" id="bookingRefId">&mdash;</div>
      <p style="font-size:0.84rem;color:var(--p-muted);margin-bottom:var(--space-md);">Save this reference ID for your records.</p>
      <div class="ext-success-actions">
        <p style="font-size:0.82rem; color:var(--p-muted); max-width:340px; text-align:center; line-height:1.5;">Your request is now pending review by the <strong>Facility-In-Charge</strong>. Once approved, you will receive another email with your downloadable <strong>Official Request Form (PDF)</strong>.</p>
        <div style="display:flex; gap:var(--space-sm); flex-wrap:wrap; justify-content:center; margin-top:var(--space-sm);">
          <button type="button" class="btn btn-primary" id="goToMyBookingsFromIntBtn">View My Reservations</button>
          @if(!$embedded)
            <a href="{{ url('/portal') }}" class="btn btn-outline">Open Requester Portal</a>
          @endif
        </div>
      </div>
    </div>
  </div>

  <!-- ============================================================
       SUCCESS MODAL (External — with PDF download)
       ============================================================ -->
  <div class="modal-overlay" id="extSuccessModal" role="dialog" aria-modal="true" aria-labelledby="extSuccessModalTitle">
    <div class="modal">
      <h2 id="extSuccessModalTitle">Booking Submitted Successfully</h2>
      <p>Your booking request has been received. A PDF form has been generated for you.</p>
      <div class="reference-id" id="extBookingRefId">&mdash;</div>
      <p style="font-size:0.84rem;color:var(--p-muted);margin-bottom:var(--space-sm);">Save this reference ID for your records.</p>
      <div class="ext-success-actions">
        <button type="button" class="btn-download-pdf" id="downloadPdfBtn">Download Booking PDF</button>
        <p style="font-size:0.82rem; color:var(--p-muted); max-width:340px; text-align:center; line-height:1.5;">Please print and accomplish <strong>FOUR (4) COPIES</strong> of this form, attach the <strong>ORIGINAL COPY of the Letter of Intent</strong>, and present it to the <strong>Business Office</strong> for payment assessment. Once paid, open <strong>Upload Payment Receipt</strong> to submit your receipt.</p>
        <div style="display:flex; gap:var(--space-sm); flex-wrap:wrap; justify-content:center; margin-top:var(--space-sm);">
          <button type="button" class="btn btn-outline" id="goToReceiptTabBtn">Upload Payment Receipt</button>
          @if($embedded)
            <button type="button" class="btn btn-primary" id="goToMyBookingsFromExtBtn">View My Reservations</button>
          @else
            <a href="{{ url('/portal') }}" class="btn btn-primary">Open Requester Portal</a>
          @endif
        </div>
      </div>
    </div>
  </div>

  <!-- ============================================================
       RECEIPT UPLOAD SUCCESS MODAL
       ============================================================ -->
  <div class="modal-overlay" id="receiptSuccessModal" role="dialog" aria-modal="true" aria-labelledby="receiptSuccessModalTitle">
    <div class="modal">
      <h2 id="receiptSuccessModalTitle">Receipt Uploaded</h2>
      <p>Your payment receipt has been submitted for review. The Facility-In-Charge will verify your payment and approve your booking shortly.</p>
      <p style="font-size:0.84rem;color:var(--p-muted);margin-bottom:var(--space-md);">You will receive an email notification once your booking is approved.</p>
      <div style="display:flex; gap:var(--space-sm); flex-wrap:wrap; justify-content:center;">
        <button type="button" class="btn btn-primary" id="goToMyBookingsFromReceiptBtn">View My Reservations</button>
        @if(!$embedded)
          <a href="{{ url('/portal') }}" class="btn btn-outline">Open Requester Portal</a>
        @endif
      </div>
    </div>
  </div>
