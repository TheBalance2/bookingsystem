/* ============================================================
   Email Service — San Isidro College Reservation System
   Service Layer (js/services/email-service.js)
   Dispatches reservation emails primarily through Hostinger's
   native PHP Mail/SMTP endpoint (api/send-email.php) with rich
   HTML + direct PDF attachments, falling back to EmailJS only
   if PHP mail is unreachable.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'EmailService';
  const ALLOWED_HOSTS = new Set([
    'sicreservations.com',
    'www.sicreservations.com',
    'thebalance2.github.io',
    'localhost',
    '127.0.0.1',
    'sic-booking-system.web.app',
    'sic-booking-system.firebaseapp.com'
  ]);
  const SUBMISSION_COOLDOWN_MS = 3 * 1000; // 3s cooldown between duplicate clicks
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
        configuredHost = new URL(window.APP_PUBLIC_BASE_URL).hostname.toLowerCase();
      }
    } catch (_) {}
    return (
      ALLOWED_HOSTS.has(host) ||
      (configuredHost && host === configuredHost) ||
      host.endsWith('.github.io') ||
      host.endsWith('.web.app') ||
      host.endsWith('.firebaseapp.com') ||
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
    if (initialized) return;
    if (!isAllowedOrigin()) return;
    try {
      if (typeof emailjs !== 'undefined' && typeof EMAILJS_PUBLIC_KEY !== 'undefined') {
        emailjs.init(EMAILJS_PUBLIC_KEY);
      }
      initialized = true;
    } catch (err) {
      Logger.warn(LAYER, 'EmailJS fallback init warning:', err);
    }
  }

  function getHostingerEmailEndpoint() {
    if (typeof window !== 'undefined' && window.location) {
      const host = (window.location.hostname || '').toLowerCase();
      // Use same-origin relative endpoint on Hostinger and local XAMPP so rate-limit tokens share storage
      if (host === 'sicreservations.com' || host === 'www.sicreservations.com' || host.endsWith('.hostingersite.com') || host === 'localhost' || host === '127.0.0.1') {
        return 'api/send-email.php';
      }
    }
    const base = (typeof window !== 'undefined' && window.APP_PUBLIC_BASE_URL) || 'https://sicreservations.com/';
    return (base.endsWith('/') ? base : base + '/') + 'api/send-email.php';
  }

  async function sendViaHostingerPhp(payload) {
    if (typeof fetch !== 'function') return { sent: false, rejected: false };
    const endpoint = getHostingerEmailEndpoint();
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      if (!response.ok) {
        const errData = await response.json().catch(() => ({}));
        Logger.warn(LAYER, 'Hostinger email endpoint returned HTTP ' + response.status + ':', errData.error || '');
        // Do NOT fall back to EmailJS when the server intentionally blocked or rejected the request (4xx)
        const isClientRejection = response.status >= 400 && response.status < 500;
        return { sent: false, rejected: isClientRejection || Boolean(errData && errData.blocked) };
      }
      const res = await response.json();
      if (res && res.ok) {
        Logger.info(LAYER, 'Email sent via Hostinger (' + (res.provider || 'php') + ') to', payload.to_email);
        return { sent: true, rejected: false };
      }
      return { sent: false, rejected: Boolean(res && res.blocked) };
    } catch (err) {
      Logger.warn(LAYER, 'Hostinger PHP email endpoint unreachable, checking fallback:', err);
      return { sent: false, rejected: false };
    }
  }

  function sendViaEmailJsFallback(templateId, params) {
    init();
    if (
      typeof emailjs === 'undefined' ||
      typeof EMAILJS_SERVICE_ID === 'undefined' ||
      !EMAILJS_SERVICE_ID ||
      EMAILJS_SERVICE_ID.startsWith('YOUR_')
    ) {
      return;
    }
    try {
      const cleanParams = { ...params };
      delete cleanParams.pdf_base64;
      delete cleanParams.pdf_filename;
      emailjs.send(EMAILJS_SERVICE_ID, templateId, cleanParams).then(() => {
        Logger.info(LAYER, 'Email sent via EmailJS fallback to', params.to_email);
      }).catch(err => {
        Logger.warn(LAYER, 'EmailJS fallback send failed:', err);
      });
    } catch (err) {
      Logger.warn(LAYER, 'EmailJS fallback error:', err);
    }
  }

  async function sendSubmissionConfirmation(data) {
    if (!isAllowedOrigin() || !data || !data.email) return;
    if (!canSendPublicSubmissionEmail()) {
      Logger.warn(LAYER, 'Rate limit reached for this session — skipping duplicate confirmation email.');
      return;
    }

    const isInternal = data.userType === 'Internal';
    const recipientName = (data.contactPerson || data.name) || Utils.getBookingRequesterName(data);

    // For External users, include the PDF file attachment & download link early in the submission email
    // so they can have their Office Head sign it and bring it to the Business Office for payment assessment.
    let pdfBase64 = '';
    let pdfFilename = '';
    let pdfDownloadUrl = '';
    if (!isInternal && window.PdfService) {
      if (typeof PdfService.buildBookingPdfDownloadUrl === 'function') {
        pdfDownloadUrl = PdfService.buildBookingPdfDownloadUrl(data);
      }
      if (typeof PdfService.getBookingPdfDataUri === 'function') {
        try {
          pdfBase64 = await PdfService.getBookingPdfDataUri(data);
        } catch (err) {
          Logger.warn(LAYER, 'Could not build External PDF attachment for submission email:', err);
        }
      }
      if (typeof PdfService.getBookingPdfFilename === 'function') {
        pdfFilename = PdfService.getBookingPdfFilename('External', data.referenceId);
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

    const result = await sendViaHostingerPhp(payload);
    if (!result.sent && !result.rejected && typeof EMAILJS_TEMPLATE_APPROVE !== 'undefined') {
      sendViaEmailJsFallback(EMAILJS_TEMPLATE_APPROVE, payload);
    }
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

    // Generate compact PDF (~14 KB) to attach directly to Hostinger email on Approval
    let pdfBase64 = pdfAttachment || '';
    let pdfFilename = '';
    if (status === 'Approved' && window.PdfService) {
      if (!pdfBase64 && typeof PdfService.getBookingPdfDataUri === 'function') {
        try {
          pdfBase64 = await PdfService.getBookingPdfDataUri(bookingData);
        } catch (err) {
          Logger.warn(LAYER, 'Could not build PDF attachment for email:', err);
        }
      }
      if (typeof PdfService.getBookingPdfFilename === 'function') {
        pdfFilename = PdfService.getBookingPdfFilename(bookingData.userType, bookingData.referenceId);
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

    const result = await sendViaHostingerPhp(payload);
    if (!result.sent && !result.rejected && typeof EMAILJS_TEMPLATE_APPROVE !== 'undefined') {
      const templateId = status === 'Approved' ? EMAILJS_TEMPLATE_APPROVE : EMAILJS_TEMPLATE_REJECT;
      sendViaEmailJsFallback(templateId, payload);
    }
  }

  window.EmailService = {
    init,
    setFicContactEmail,
    sendSubmissionConfirmation,
    sendStatusNotification
  };
})();
