/* ============================================================
   Email Service — San Isidro College Reservation System
   Service Layer (resources/js/services/email-service.js)
   Dispatches reservation confirmation & status emails through
   Laravel's guarded Mail endpoint (/api/send-email) with rich
   HTML + direct PDF attachments.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'EmailService';
  const ALLOWED_HOSTS = new Set([
    'sicreservations.com',
    'www.sicreservations.com',
    'thebalance2.github.io',
    'localhost',
    '127.0.0.1'
  ]);
  const SUBMISSION_COOLDOWN_MS = 3 * 1000;
  const MAX_SESSION_SUBMISSION_EMAILS = 25;
  const SESSION_COUNT_KEY = 'sic_email_sub_count';
  const SESSION_LAST_TS_KEY = 'sic_email_last_ts';
  const DEFAULT_FIC_CONTACT_EMAIL = 'rgantalao@sic.edu.ph';

  let initialized = false;
  let cachedFicContactEmail = '';

  function setFicContactEmail(email) {
    const cleaned = String(email || '').trim();
    if (cleaned && Utils.isValidEmail(cleaned)) {
      cachedFicContactEmail = cleaned;
    }
  }

  async function resolveFicContactEmail() {
    if (cachedFicContactEmail && Utils.isValidEmail(cachedFicContactEmail)) {
      return cachedFicContactEmail;
    }
    try {
      if (typeof SettingsModel !== 'undefined' && typeof SettingsModel.getSignatories === 'function') {
        const sigs = await SettingsModel.getSignatories();
        const email = String((sigs && sigs.ficContactEmail) || '').trim();
        if (email && Utils.isValidEmail(email)) {
          cachedFicContactEmail = email;
          return cachedFicContactEmail;
        }
      }
    } catch (_) {}
    return DEFAULT_FIC_CONTACT_EMAIL;
  }

  function isAllowedOrigin() {
    if (typeof window === 'undefined' || !window.location) return false;
    const host = String(window.location.hostname || '').toLowerCase();
    if (!host) return false;
    let configuredHost = '';
    try {
      if (window.APP_PUBLIC_BASE_URL) {
        configuredHost = new URL(window.APP_PUBLIC_BASE_URL, window.location.origin).hostname.toLowerCase();
      }
    } catch (_) {}
    return (
      ALLOWED_HOSTS.has(host) ||
      (configuredHost && host === configuredHost) ||
      host.endsWith('.github.io') ||
      host.endsWith('.hostingersite.com')
    );
  }

  function canSendPublicSubmissionEmail() {
    try {
      const now = Date.now();
      const lastTs = Number(sessionStorage.getItem(SESSION_LAST_TS_KEY) || 0);
      const count  = Number(sessionStorage.getItem(SESSION_COUNT_KEY) || 0);
      if (now - lastTs < SUBMISSION_COOLDOWN_MS) return false;
      if (count >= MAX_SESSION_SUBMISSION_EMAILS) return false;
      sessionStorage.setItem(SESSION_LAST_TS_KEY, String(now));
      sessionStorage.setItem(SESSION_COUNT_KEY, String(count + 1));
      return true;
    } catch (_) {
      return true;
    }
  }

  function init() {
    if (initialized || !isAllowedOrigin()) return;
    initialized = true;
  }

  async function dispatchEmail(payload) {
    if (!window.ApiClient) return { sent: false, rejected: false };
    try {
      const res = await ApiClient.post('/api/send-email', payload, { skipStaffRedirect: true });
      if (res && res.ok) {
        Logger.info(LAYER, 'Email dispatched (' + (res.provider || 'laravel-mail') + ') to', payload.to_email);
        return { sent: true, rejected: false };
      }
      return { sent: false, rejected: Boolean(res && res.blocked) };
    } catch (err) {
      Logger.warn(LAYER, 'Email endpoint error:', err && err.message ? err.message : err);
      const isClientRejection = err && err.status >= 400 && err.status < 500;
      return { sent: false, rejected: isClientRejection || Boolean(err && err.data && err.data.blocked) };
    }
  }

  function resolvePdfAttachmentPayload(rawPdf, fallbackFilename = '') {
    if (!rawPdf) {
      return { base64: '', fileName: fallbackFilename };
    }
    if (typeof rawPdf === 'string') {
      return { base64: rawPdf, fileName: fallbackFilename };
    }
    if (typeof rawPdf === 'object') {
      const str = String(rawPdf.dataUri || rawPdf.base64 || '').trim();
      const name = String(rawPdf.fileName || fallbackFilename || '').trim();
      return { base64: str, fileName: name };
    }
    return { base64: '', fileName: fallbackFilename };
  }

  async function sendSubmissionConfirmation(data) {
    if (!isAllowedOrigin() || !data || !data.email) return;
    if (!canSendPublicSubmissionEmail()) {
      Logger.warn(LAYER, 'Rate limit reached for this session — skipping duplicate confirmation email.');
      return;
    }

    const isInternal = data.userType === 'Internal';
    const recipientName = (data.contactPerson || data.name) || Utils.getBookingRequesterName(data);

    let pdfBase64 = '';
    let pdfFilename = '';
    let pdfDownloadUrl = '';
    if (!isInternal && window.PdfService) {
      if (typeof PdfService.buildBookingPdfDownloadUrl === 'function') {
        pdfDownloadUrl = PdfService.buildBookingPdfDownloadUrl(data);
      }
      if (typeof PdfService.getBookingPdfFilename === 'function') {
        pdfFilename = PdfService.getBookingPdfFilename('External', data.referenceId);
      }
      if (typeof PdfService.getBookingPdfDataUri === 'function') {
        try {
          const pdfResult = await PdfService.getBookingPdfDataUri(data);
          const extracted = resolvePdfAttachmentPayload(pdfResult, pdfFilename);
          pdfBase64 = extracted.base64;
          if (!pdfFilename && extracted.fileName) {
            pdfFilename = extracted.fileName;
          }
        } catch (err) {
          Logger.warn(LAYER, 'Could not build External PDF attachment for submission email:', err);
        }
      }
    }

    const extPdfLinkLine = (!isInternal && pdfDownloadUrl)
      ? `\n\nClick the link below to open and download your Official Request Form (PDF):\n${pdfDownloadUrl}`
      : '';

    const ficContactEmail = await resolveFicContactEmail();
    const contactFooterNote = `\n\nFor questions or clarifications regarding your reservation, please contact the Facility-In-Charge at ${ficContactEmail}.`;

    const submissionMessage = (isInternal
      ? 'Your reservation request (Ref: ' + data.referenceId + ') has been submitted successfully and is currently pending review. You will receive an email notification with your official Request Form (PDF) once your reservation is approved.'
      : 'Your reservation request (Ref: ' + data.referenceId + ') has been submitted successfully. Your Official Request for the Use of Facilities Form (PDF) is attached to this email so you can secure your Office Head\'s signature early. Please print FOUR (4) copies of the form, attach the original copy of your Letter of Intent, and present them to the Business Office of San Isidro College for payment assessment. After paying, return to the booking page and upload your receipt to confirm your reservation.' + extPdfLinkLine) + contactFooterNote;

    const isVehicleReq = Utils.isVehicleBooking(data);
    const cleanFacility = isVehicleReq
      ? 'Vehicle Request'
      : Utils.getBookingLocation(data, data.facility || '—').replace(/\s*\/\s*/g, ' - ');
    const vehicleList = isVehicleReq ? (Utils.formatVehicleList(data.vehicle) || '—') : '—';
    const destinationText = isVehicleReq ? (String(data.destination || '').trim() || '—') : '—';

    const payload = {
      to_email:          data.email,
      to_name:           recipientName,
      facility:          cleanFacility,
      vehicle:           vehicleList,
      destination:       destinationText,
      driver_name:       '—',
      driver_phone:      '—',
      date:              data.date,
      start_time:        Utils.formatTime12(data.startTime),
      end_time:          Utils.formatTime12(data.endTime),
      purpose:           data.purpose,
      status:            'Booking Submitted',
      reference_id:      data.referenceId,
      email_token:       data.emailToken || '',
      message:           submissionMessage,
      contact_email:     ficContactEmail,
      pdf_download_url:  pdfDownloadUrl,
      download_link:     pdfDownloadUrl,
      pdf_url:           pdfDownloadUrl,
      pdf_base64:        pdfBase64,
      pdf_filename:      pdfFilename || (isInternal ? '' : 'External-SIC-Request-Form.pdf'),
      booking_form:      '',
      booking_form_name: ''
    };

    await dispatchEmail(payload);
  }

  async function sendStatusNotification(bookingData, status, pdfAttachment = null) {
    if (!isAllowedOrigin() || !bookingData || !bookingData.email) return;

    const isInternal = bookingData.userType === 'Internal';
    const driverInfoText = (status === 'Approved' && bookingData.assignedDriverName)
      ? ` Assigned Driver: ${bookingData.assignedDriverName}${bookingData.assignedDriverPhone ? ' (Contact: ' + bookingData.assignedDriverPhone + ')' : ''}.`
      : '';

    const pdfDownloadUrl = (status === 'Approved' && window.PdfService && typeof PdfService.buildBookingPdfDownloadUrl === 'function')
      ? PdfService.buildBookingPdfDownloadUrl(bookingData)
      : '';
    const pdfLinkLine = pdfDownloadUrl
      ? `\n\nClick the link below to open and download your Official Request Form (PDF):\n${pdfDownloadUrl}`
      : '';

    const ficContactEmail = await resolveFicContactEmail();
    const denialReason = (status !== 'Approved')
      ? String(bookingData.denialReason || '').trim()
      : '';
    const denialReasonLine = denialReason
      ? `\n\nReason for Denial:\n${denialReason}`
      : '';
    const contactFooterNote = `\n\nFor questions or clarifications regarding your reservation, please contact the Facility-In-Charge at ${ficContactEmail}.`;

    const copiesInstruction = isInternal
      ? ' Please download, print, and accomplish TWO (2) copies of your official Request for the Use of Facilities Form (Requesting Person, Facility In-Charge) and secure the required signatures before your scheduled use.'
      : ' Please download, print, and accomplish FOUR (4) copies of your official Request for the Use of Facilities Form (Requesting Person, School Guard, Facility In-Charge, Comptroller) and attach the original copy of your Letter of Intent.';
    const messageText = (status === 'Approved'
      ? 'Your reservation request (Ref: ' + (bookingData.referenceId || '—') + ') has been APPROVED by the Facility-In-Charge.' + driverInfoText + copiesInstruction + pdfLinkLine
      : 'Your reservation request (Ref: ' + (bookingData.referenceId || '—') + ') has been DENIED by the Facility-In-Charge.' + denialReasonLine) + contactFooterNote;

    const formattedDate = (bookingData.startDate && bookingData.endDate && typeof Utils !== 'undefined' && typeof Utils.formatDateRange === 'function')
      ? Utils.formatDateRange(bookingData.startDate, bookingData.endDate)
      : bookingData.date;

    let { base64: pdfBase64, fileName: pdfFilename } = resolvePdfAttachmentPayload(pdfAttachment, '');
    if (status === 'Approved' && window.PdfService) {
      if (typeof PdfService.getBookingPdfFilename === 'function') {
        pdfFilename = pdfFilename || PdfService.getBookingPdfFilename(bookingData.userType, bookingData.referenceId);
      }
      if (!pdfBase64 && typeof PdfService.getBookingPdfDataUri === 'function') {
        try {
          const pdfResult = await PdfService.getBookingPdfDataUri(bookingData);
          const extracted = resolvePdfAttachmentPayload(pdfResult, pdfFilename);
          pdfBase64 = extracted.base64;
          if (!pdfFilename && extracted.fileName) {
            pdfFilename = extracted.fileName;
          }
        } catch (err) {
          Logger.warn(LAYER, 'Could not build PDF attachment for email:', err);
        }
      }
    }

    const isVehicleReq = Utils.isVehicleBooking(bookingData);
    const cleanFacility = isVehicleReq
      ? 'Vehicle Request'
      : Utils.getBookingLocation(bookingData).replace(/\s*\/\s*/g, ' - ');
    const vehicleList = isVehicleReq ? (Utils.formatVehicleList(bookingData.vehicle) || '—') : '—';
    const destinationText = isVehicleReq ? (String(bookingData.destination || '').trim() || '—') : '—';

    const payload = {
      to_email:         bookingData.email,
      to_name:          bookingData.name || bookingData.contactPerson || Utils.getBookingRequesterName(bookingData),
      facility:         cleanFacility,
      vehicle:          vehicleList,
      destination:      destinationText,
      driver_name:      bookingData.assignedDriverName || '—',
      driver_phone:     bookingData.assignedDriverPhone || '—',
      date:             formattedDate,
      start_time:       Utils.formatTime12(bookingData.startTime),
      end_time:         Utils.formatTime12(bookingData.endTime),
      purpose:          bookingData.purpose,
      reference_id:     bookingData.referenceId || '—',
      status:           status,
      message:          messageText,
      denial_reason:    denialReason,
      contact_email:    ficContactEmail,
      pdf_download_url: pdfDownloadUrl,
      download_link:    pdfDownloadUrl,
      pdf_url:          pdfDownloadUrl,
      pdf_base64:       pdfBase64,
      pdf_filename:     pdfFilename || 'SIC-Request-Form.pdf'
    };

    await dispatchEmail(payload);
  }

  window.EmailService = {
    init,
    setFicContactEmail,
    sendSubmissionConfirmation,
    sendStatusNotification
  };
})();
