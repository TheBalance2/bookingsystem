/* ============================================================
   PDF Service — San Isidro College Reservation System
   Service Layer (js/services/pdf-service.js)
   Generates the exact standard school form from the adviser's
   official .docx template ("REQUEST FOR THE USE OF FACILITIES,
   VEHICLES & EQUIPMENT" — SIC-AFM-F-6.2) on Long Bond Paper
   (8.5" x 13" / 215.9mm x 330.2mm) with official header,
   colors (#002060, #0C165A, #D9D9D9), and footer.
   ============================================================ */

(function () {
  'use strict';

  const LAYER = 'PdfService';

  // Long Bond Paper (8.5 x 13 inches in millimeters)
  const PAGE_WIDTH_MM  = 215.9;
  const PAGE_HEIGHT_MM = 330.2;

  // Exact colors extracted from REQUEST_FOR_THE_USE_OF_FACILITIES.docx XML
  const COLOR_SECTION_NAVY = [0, 32, 96];     // #002060
  const COLOR_HEADER_BLUE  = [12, 22, 90];    // #0C165A
  const COLOR_LABEL_GRAY   = [217, 217, 217]; // #D9D9D9
  const COLOR_BLACK        = [0, 0, 0];       // #000000
  const COLOR_WHITE        = [255, 255, 255]; // #FFFFFF

  let lastExternalPdfDoc  = null;
  let lastExternalPdfData = null;
  let lastInternalPdfDoc  = null;
  let lastInternalPdfData = null;

  let pdfSignatories = {
    facilitiesInCharge: '',
    comptroller: '',
    generalAdminCoordinator: '',
    vpAdminFinance: ''
  };
  let signatoriesLoaded = false;
  let signatoriesListenerStarted = false;

  function applySignatoriesData(raw) {
    const d = raw || {};
    pdfSignatories = {
      facilitiesInCharge:      String(d.facilitiesInCharge || '').trim(),
      comptroller:             String(d.comptroller || '').trim(),
      generalAdminCoordinator: String(d.generalAdminCoordinator || '').trim(),
      vpAdminFinance:          String(d.vpAdminFinance || '').trim()
    };
    signatoriesLoaded = true;

    if (lastInternalPdfData) {
      lastInternalPdfData = {
        ...lastInternalPdfData,
        signatories: { ...pdfSignatories }
      };
      lastInternalPdfDoc = null;
    }
    if (lastExternalPdfData) {
      lastExternalPdfData = {
        ...lastExternalPdfData,
        signatories: { ...pdfSignatories }
      };
      lastExternalPdfDoc = null;
    }
  }

  function initSignatoriesListener() {
    if (signatoriesListenerStarted) return;
    signatoriesListenerStarted = true;
    if (typeof SettingsModel !== 'undefined' && typeof SettingsModel.listenSignatories === 'function') {
      SettingsModel.listenSignatories(applySignatoriesData);
    }
    loadLogoAsset();
  }

  function ensureSignatoriesLoaded() {
    if (signatoriesLoaded) return Promise.resolve(pdfSignatories);
    if (typeof SettingsModel !== 'undefined' && typeof SettingsModel.getSignatories === 'function') {
      return SettingsModel.getSignatories()
        .then(sigs => {
          applySignatoriesData(sigs);
          return pdfSignatories;
        })
        .catch(() => pdfSignatories);
    }
    return Promise.resolve(pdfSignatories);
  }

  function extractBookingNumber(referenceId) {
    const cleaned = String(referenceId || '').trim();
    if (!cleaned || cleaned === '—' || cleaned.toLowerCase() === 'booking') {
      return '001';
    }
    const parts = cleaned.split('-').filter(Boolean);
    const idPart = parts.length > 0 ? parts[parts.length - 1] : cleaned;
    return idPart.replace(/[\\/:*?"<>|]+/g, '') || '001';
  }

  function getBookingPdfFilename(userType, referenceId) {
    const prefix = userType === 'Internal' ? 'Internal-SIC-' : 'External-SIC-';
    return `${prefix}${extractBookingNumber(referenceId)}.pdf`;
  }

  function drawCheckbox(doc, x, y, checked) {
    const size = 2.9;
    doc.setLineWidth(0.22);
    doc.setDrawColor(...COLOR_BLACK);
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(x, y - size + 0.35, size, size, 'FD');
    if (checked) {
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(7.8);
      doc.setTextColor(...COLOR_BLACK);
      doc.text('X', x + 0.48, y - 0.1);
      doc.setFont('helvetica', 'normal');
    }
  }

  function formatEquipmentSummary(data) {
    const items = [];
    if (Array.isArray(data.equipment) && data.equipment.length > 0) {
      data.equipment.forEach(eq => {
        if (typeof eq === 'string') {
          items.push(eq);
        } else if (eq && eq.item) {
          items.push(`${eq.item} (${eq.qty || 1})`);
        }
      });
    }
    if (data.otherEquipment) {
      items.push(String(data.otherEquipment).trim());
    }
    return items.length > 0 ? items.join(', ') : '';
  }

  function resolveExternalShortAddress(data) {
    if (data.shortAddress && String(data.shortAddress).trim()) {
      return String(data.shortAddress).trim();
    }
    if (data.addressDetails && typeof data.addressDetails === 'object') {
      const p = data.addressDetails;
      const brgy = p.barangay
        ? (/^(brgy\.?|barangay)\s/i.test(p.barangay) ? p.barangay : `Brgy. ${p.barangay}`)
        : '';
      const short = [p.street, brgy, p.city].filter(Boolean).join(', ');
      if (short) return short;
    }
    if (data.address) {
      const parts = String(data.address).split(',').map(s => s.trim()).filter(Boolean);
      if (parts.length >= 3) {
        return parts.slice(0, 3).join(', ');
      }
      return String(data.address).trim();
    }
    return '';
  }

  function fitSingleLineText(doc, text, maxWidth) {
    const raw = String(text || '').replace(/\s+/g, ' ').trim();
    if (!raw) return '';
    const lines = doc.splitTextToSize(raw, maxWidth);
    return lines[0] || '';
  }

  function buildStandardBookingPdf(doc, data, logoImg, logoFormat, userType) {
    const isInternal = userType === 'Internal';
    const leftX  = 9.2;
    const rightX = 206.7;
    const tableW = rightX - leftX; // 197.5mm
    const midX   = PAGE_WIDTH_MM / 2;

    const col1W = 65.0; // Left gray label column
    const col2W = 45.0; // Middle gray sub-label column
    const col3W = tableW - col1W - col2W; // 87.5mm right value column
    const rightSpanW = col2W + col3W; // 132.5mm

    // ============================================================
    // DOCUMENT HEADER (Matches word/header1.xml & screenshot)
    // ============================================================
    if (logoImg) {
      try {
        doc.addImage(logoImg, logoFormat || 'PNG', 11.2, 6.8, 20.5, 20.5);
      } catch (_) {}
    }

    const hdrTextX = 34.5;
    doc.setTextColor(...COLOR_HEADER_BLUE);

    doc.setFont('times', 'bold');
    doc.setFontSize(14);
    doc.text('SAN ISIDRO COLLEGE', hdrTextX, 11.2);

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.5);
    doc.text('City of Malaybalay', hdrTextX, 14.8);

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    doc.text('OFFICE OF FACILITY IN-CHARGE', hdrTextX, 19.0);

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.5);
    doc.text('Contact Number:', hdrTextX, 22.8);
    doc.text('Email:', 96.0, 22.8);

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(11);
    doc.text('REQUEST FOR THE USE OF FACILITIES, VEHICLES & EQUIPMENT', hdrTextX, 27.6);

    // Thick dark-blue horizontal rule under header
    doc.setDrawColor(...COLOR_HEADER_BLUE);
    doc.setLineWidth(0.8);
    doc.line(leftX + 1.0, 29.7, rightX - 1.0, 29.7);

    // Control No. line on top-right
    doc.setTextColor(...COLOR_SECTION_NAVY);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);
    doc.text('Control No.', 149.8, 37.8);

    doc.setDrawColor(...COLOR_BLACK);
    doc.setLineWidth(0.22);
    doc.line(166.2, 38.3, 204.2, 38.3);

    if (data.referenceId) {
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(8.5);
      doc.text(String(data.referenceId), 168.0, 37.6);
    }

    // ============================================================
    // MAIN FORM TABLE
    // ============================================================
    let y = 41.5;
    doc.setDrawColor(...COLOR_BLACK);
    doc.setLineWidth(0.22);

    function drawNavySectionBar(titleText) {
      const h = 5.6;
      doc.setFillColor(...COLOR_SECTION_NAVY);
      doc.setDrawColor(...COLOR_BLACK);
      doc.rect(leftX, y, tableW, h, 'FD');
      doc.setTextColor(...COLOR_WHITE);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9.5);
      doc.text(titleText, midX, y + 4.0, { align: 'center' });
      doc.setTextColor(...COLOR_BLACK);
      y += h;
    }

    // ---- I – TYPE OF REQUESTING PERSONNEL ----
    drawNavySectionBar('I – TYPE OF REQUESTING PERSONNEL');

    const sec1H = 10.6;
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y, col1W, sec1H, 'FD');
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX + col1W, y, rightSpanW, sec1H, 'FD');

    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9);
    doc.text('Please check the appropriate', leftX + col1W / 2, y + 4.3, { align: 'center' });
    doc.text('classification', leftX + col1W / 2, y + 8.5, { align: 'center' });

    const cbX1 = leftX + col1W + 2.6;
    // Option 1: Internal User
    drawCheckbox(doc, cbX1, y + 4.2, isInternal);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    const intBoldLbl = 'Internal User ';
    doc.text(intBoldLbl, cbX1 + 3.8, y + 4.2);
    const intBoldW = doc.getTextWidth(intBoldLbl);
    doc.setFont('helvetica', 'normal');
    doc.text('– SIC Faculty / Employee / Office / Department', cbX1 + 3.8 + intBoldW, y + 4.2);

    // Option 2: External User
    drawCheckbox(doc, cbX1, y + 8.6, !isInternal);
    doc.setFont('helvetica', 'bold');
    const extBoldLbl = 'External User ';
    doc.text(extBoldLbl, cbX1 + 3.8, y + 8.6);
    const extBoldW = doc.getTextWidth(extBoldLbl);
    doc.setFont('helvetica', 'normal');
    doc.text('– Individual / Organization / Institution', cbX1 + 3.8 + extBoldW, y + 8.6);

    y += sec1H;

    // ---- II – REQUESTING PERSONNEL INFORMATION ----
    drawNavySectionBar('II – REQUESTING PERSONNEL INFORMATION');

    const requesterName = data.name || data.contactPerson || Utils.formatCombinedName(data.lastName, data.firstName, data.middleInitial) || '';
    const deptOrOrg = isInternal
      ? ((data.parentDepartment && data.collegeSchool)
          ? `${data.parentDepartment} – ${data.collegeSchool}`
          : (data.collegeSchool || data.department || ''))
      : (data.organization
          ? String(data.organization)
          : (typeof Utils !== 'undefined' && typeof Utils.formatExternalOrganization === 'function'
              ? Utils.formatExternalOrganization(data.agencyName || data.agency, data.officeName)
              : ([data.agencyName || data.agency, data.officeName].filter(Boolean).join(' – ') || 'N/A')));

    const positionStr = (!isInternal && !data.position) ? 'N/A' : (data.position || '');
    const contactStr  = data.contactNumber || data.contact || '';
    const emailStr    = data.email || '';
    const addressStr  = isInternal
      ? 'San Isidro College Impalambong Malaybalay City Bukidnon'
      : resolveExternalShortAddress(data);

    function drawSection2Row(label, value) {
      const h = 6.4;
      doc.setFillColor(...COLOR_LABEL_GRAY);
      doc.rect(leftX, y, col1W, h, 'FD');
      doc.setFillColor(...COLOR_WHITE);
      doc.rect(leftX + col1W, y, rightSpanW, h, 'FD');

      doc.setTextColor(...COLOR_BLACK);
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(9);
      doc.text(label, leftX + 2.2, y + 4.4);

      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9);
      doc.text(fitSingleLineText(doc, value, rightSpanW - 5), leftX + col1W + 2.5, y + 4.4);
      y += h;
    }

    drawSection2Row('Name of Requesting Personnel', requesterName);
    drawSection2Row('Department / Office / Organization', deptOrOrg);
    drawSection2Row('Position / Designation', positionStr);
    drawSection2Row('Contact Number', contactStr);
    drawSection2Row('Email Address', emailStr);
    drawSection2Row('Office / Organization Address', addressStr);

    // ---- III – DETAILS REQUEST ----
    drawNavySectionBar('III – DETAILS REQUEST (Please check the facility to be requested)');

    // A. Facility Requested
    const facBlockH = 24.5;
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y, col1W, facBlockH, 'FD');
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX + col1W, y, rightSpanW, facBlockH, 'FD');

    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    doc.text('A.   Facility Requested', leftX + 2.2, y + 13.5);

    const rawFacility = String(data.facility || '').trim();
    const normFac = rawFacility.toLowerCase();
    const isClassroomFac = Utils.isClassroomFacilityName(rawFacility);

    const isGym       = normFac === 'gymnasium';
    const isStudCtr   = normFac === 'student center';
    const isSmdc      = normFac === 'sdmc conference room' || normFac === 'smdc conference room';
    const isField     = normFac === 'field / oval' || normFac === 'field/oval';
    const isChapel    = normFac === 'chapel';
    const isBoardRoom = normFac === 'board room' || normFac === 'defense room';
    const isLab       = normFac === 'laboratory';
    const isStandardKnown = isGym || isStudCtr || isSmdc || isField || isChapel || isClassroomFac || isBoardRoom || isLab;
    const isOtherFac  = Boolean(rawFacility && rawFacility !== 'Vehicle' && !isStandardKnown);

    const classroomLabel = (isClassroomFac && data.classroom)
      ? `Classroom (${data.classroom})`
      : 'Classroom';
    const otherFacLabel = isOtherFac
      ? `Other: ${rawFacility}`
      : 'Other:';

    const facColLeftX  = leftX + col1W + 2.6;
    const facColRightX = leftX + col1W + 66.2;

    const facLeftItems = [
      { label: 'Gymnasium', checked: isGym },
      { label: 'SDMC Conference Room', checked: isSmdc },
      { label: 'Chapel', checked: isChapel },
      { label: 'Board Room', checked: isBoardRoom },
      { label: otherFacLabel, checked: isOtherFac }
    ];
    const facRightItems = [
      { label: 'Student Center', checked: isStudCtr },
      { label: 'Field / Oval', checked: isField },
      { label: classroomLabel, checked: isClassroomFac },
      { label: 'Laboratory', checked: isLab }
    ];

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    facLeftItems.forEach((item, idx) => {
      const rowY = y + 4.3 + idx * 4.5;
      drawCheckbox(doc, facColLeftX, rowY, item.checked);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9);
      doc.text(fitSingleLineText(doc, item.label, 58), facColLeftX + 3.8, rowY);
    });

    facRightItems.forEach((item, idx) => {
      const rowY = y + 4.3 + idx * 4.5;
      drawCheckbox(doc, facColRightX, rowY, item.checked);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9);
      doc.text(fitSingleLineText(doc, item.label, 58), facColRightX + 3.8, rowY);
    });

    y += facBlockH;

    // B. Vehicle Requested
    const vehCheckRowH = 5.7;
    const vehSubRowH   = 7.5;
    const vehTopLeftH  = vehCheckRowH + vehSubRowH; // 13.2mm
    const vehBotLeftH  = vehSubRowH * 2;            // 15.0mm

    // Top-left cell ("B. Vehicle Requested")
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y, col1W, vehTopLeftH, 'FD');
    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    doc.text('B.   Vehicle Requested', leftX + 2.2, y + 7.6);

    // Bottom-left cell ("(To be accomplished by the Facility In-charge)")
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y + vehTopLeftH, col1W, vehBotLeftH, 'FD');
    doc.setFont('helvetica', 'bolditalic');
    doc.setFontSize(7.5);
    doc.text('(To be accomplished by the Facility In-charge)', leftX + col1W / 2, y + vehTopLeftH + 8.3, { align: 'center' });

    // Vehicle Row 1: Checkboxes
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX + col1W, y, rightSpanW, vehCheckRowH, 'FD');

    const selectedVehicles = Array.isArray(data.vehicle)
      ? data.vehicle
      : (data.vehicle && data.vehicle !== 'None' ? [String(data.vehicle)] : []);
    const hasGrandia = selectedVehicles.some(v => /grandia/i.test(v));
    const hasKia     = selectedVehicles.some(v => /kia/i.test(v));
    const otherVehicles = selectedVehicles.filter(v => !/grandia/i.test(v) && !/kia/i.test(v));

    drawCheckbox(doc, facColLeftX, y + 4.1, hasGrandia);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    doc.text('Toyota Grandia Van', facColLeftX + 3.8, y + 4.1);

    const kiaCheckX = leftX + col1W + 53.8;
    drawCheckbox(doc, kiaCheckX, y + 4.1, hasKia || otherVehicles.length > 0);
    const secondVehLabel = otherVehicles.length > 0
      ? (hasKia ? `KIA Utility Van / ${otherVehicles.join(', ')}` : `KIA Utility Van (${otherVehicles.join(', ')})`)
      : 'KIA Utility Van';
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9);
    doc.text(fitSingleLineText(doc, secondVehLabel, 70), kiaCheckX + 3.8, y + 4.1);

    y += vehCheckRowH;

    function drawSubLabelValueRow(subLabel, value, rowH = 7.5) {
      doc.setFillColor(...COLOR_LABEL_GRAY);
      doc.rect(leftX + col1W, y, col2W, rowH, 'FD');
      doc.setFillColor(...COLOR_WHITE);
      doc.rect(leftX + col1W + col2W, y, col3W, rowH, 'FD');

      doc.setTextColor(...COLOR_BLACK);
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(9);
      doc.text(subLabel, leftX + col1W + 2.2, y + rowH / 2 + 1.15);

      const rawVal = String(value || '').replace(/\s+/g, ' ').trim();
      if (rawVal) {
        const maxW = col3W - 4.5;
        let fontSize = 9;
        doc.setFontSize(fontSize);
        let lines = doc.splitTextToSize(rawVal, maxW);

        if (lines.length > 1) {
          fontSize = 7.8;
          doc.setFontSize(fontSize);
          lines = doc.splitTextToSize(rawVal, maxW);
        }
        if (lines.length > 2) {
          fontSize = 6.8;
          doc.setFontSize(fontSize);
          lines = doc.splitTextToSize(rawVal, maxW).slice(0, 3);
        }

        const lineH = fontSize === 9 ? 3.6 : (fontSize === 7.8 ? 3.1 : 2.65);
        const totalTextH = lines.length * lineH;
        const startY = y + (rowH - totalTextH) / 2 + lineH - 0.55;
        lines.forEach((line, idx) => {
          doc.text(line, leftX + col1W + col2W + 2.5, startY + idx * lineH);
        });
      }
      y += rowH;
    }

    drawSubLabelValueRow('Destination', data.destination || '', vehSubRowH);
    drawSubLabelValueRow('Driver Name', data.assignedDriverName || '', vehSubRowH);
    drawSubLabelValueRow('Driver Contact Number', data.assignedDriverPhone || '', vehSubRowH);

    // C. Purpose and Schedule (3 rows of 7.5mm = 22.5mm)
    const purpBlockH = vehSubRowH * 3;
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y, col1W, purpBlockH, 'FD');
    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    doc.text('C.   Purpose and Schedule', leftX + 2.2, y + 12.2);

    const dateRangeStr = data.date || Utils.formatDateRange(data.startDate, data.endDate) || '';
    const timeRangeStr = (data.startTime && data.endTime)
      ? Utils.formatTimeRange12(data.startTime, data.endTime)
      : (data.startTime || data.endTime || '');
    const dateTimeCombined = [dateRangeStr, timeRangeStr].filter(Boolean).join('  |  ');

    drawSubLabelValueRow('Purpose of Activity', data.purpose || '', vehSubRowH);
    drawSubLabelValueRow('Date & Time of Use', dateTimeCombined, vehSubRowH);
    drawSubLabelValueRow('Number of Participants', String(data.numPersons || ''), vehSubRowH);

    // D. Equipment Needed (9.0mm for Equipment & Quantity + 7.5mm for Other Considerations = 16.5mm)
    const eqRow1H = 9.0;
    const eqRow2H = vehSubRowH;
    const eqBlockH = eqRow1H + eqRow2H;
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y, col1W, eqBlockH, 'FD');
    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    doc.text('D.   Equipment Needed', leftX + 2.2, y + eqBlockH / 2 + 1.1);

    drawSubLabelValueRow('Equipment & Quantity', formatEquipmentSummary(data), eqRow1H);
    drawSubLabelValueRow('Other Considerations', data.considerations || '', eqRow2H);

    // Donation for Maintenance (For External Users)
    const donH = 8.4;
    const donLeftW = col1W + col2W; // 110.0mm
    doc.setFillColor(...COLOR_LABEL_GRAY);
    doc.rect(leftX, y, donLeftW, donH, 'FD');
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX + donLeftW, y, col3W, donH, 'FD');

    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(9.2);
    doc.text('Donation for Maintenance', leftX + 2.2, y + 4.3);
    doc.setFontSize(6.2);
    doc.text('(For External Users)', leftX + 2.2, y + 7.2);
    y += donH;

    // ---- IV – DECLARATION OF RESPONSIBILITY ----
    drawNavySectionBar('IV – DECLARATION OF RESPONSIBILITY');

    const declH = 22.0;
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX, y, tableW, declH, 'FD');
    doc.setTextColor(...COLOR_BLACK);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.8);

    const declP1 = 'I hereby certify that the information provided in this request is true and correct. I understand that the use of the requested facilities, vehicles, and equipment is subject to the approval of the authorized personnel of San Isidro College.';
    const declP2 = 'I further acknowledge that I shall be responsible for any loss, damage, or misuse of the facilities, vehicles, and equipment arising from the approved activity, subject to the applicable institutional policies.';

    doc.text(doc.splitTextToSize(declP1, tableW - 4.4), leftX + 2.2, y + 4.2);
    doc.text(doc.splitTextToSize(declP2, tableW - 4.4), leftX + 2.2, y + 14.2);
    y += declH;

    // ---- SIGNATORIES BLOCK (Single outer bordered container, 5 signature lines: 3 in Row 1, 2 in Row 2) ----
    const sigBoxH = 59.0;
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX, y, tableW, sigBoxH, 'FD');

    const sigs = (data && data.signatories) || pdfSignatories || {};
    const autoRequesterName = requesterName;
    const autoOfficeHead    = isInternal ? String(data.officeHead || '').trim().toUpperCase() : '';

    // Column X bounds for signature lines
    const c1Start = leftX + 2.0;
    const c1End   = leftX + 62.3;
    const c1Mid   = (c1Start + c1End) / 2;

    const c2Start = leftX + 69.8;
    const c2End   = leftX + 129.8;
    const c2Mid   = (c2Start + c2End) / 2;

    const c3Start = leftX + 138.8;
    const c3End   = rightX - 2.0;
    const c3Mid   = (c3Start + c3End) / 2;

    // Row 1 Prefix ("Noted by")
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9.5);
    doc.text('Noted by', c3Start, y + 8.5);

    const lineY1 = y + 20.5;
    doc.setLineWidth(0.22);
    doc.line(c1Start, lineY1, c1End, lineY1);
    doc.line(c2Start, lineY1, c2End, lineY1);
    doc.line(c3Start, lineY1, c3End, lineY1);

    // Row 1 Printed Names (Auto Requester, Auto Office Head for Internal, Facility In-charge)
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.3);
    if (autoRequesterName) {
      doc.text(fitSingleLineText(doc, autoRequesterName, c1End - c1Start - 2), c1Mid, lineY1 - 1.4, { align: 'center' });
    }
    if (autoOfficeHead) {
      doc.text(fitSingleLineText(doc, autoOfficeHead, c2End - c2Start - 2), c2Mid, lineY1 - 1.4, { align: 'center' });
    }
    if (sigs.facilitiesInCharge) {
      doc.text(fitSingleLineText(doc, sigs.facilitiesInCharge, c3End - c3Start - 2), c3Mid, lineY1 - 1.4, { align: 'center' });
    }

    // Row 1 Role Titles
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.8);
    doc.text('Signature over Printed Name of Requesting', c1Mid, lineY1 + 3.5, { align: 'center' });
    doc.text('Personnel', c1Mid, lineY1 + 7.0, { align: 'center' });
    doc.text('Dean / Principal / Office Head', c2Mid, lineY1 + 3.5, { align: 'center' });
    doc.text('Facility In-charge', c3Mid, lineY1 + 3.5, { align: 'center' });

    // Row 2 Prefixes ("Verified by" on left, "Approved by" on right aligned with Facility In-charge)
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(9.5);
    doc.text('Verified by', c1Start, y + 36.0);
    doc.text('Approved by', c3Start, y + 36.0);

    const lineY2 = y + 49.0;
    doc.line(c1Start, lineY2, c1End, lineY2);
    doc.line(c3Start, lineY2, c3End, lineY2);

    // Row 2 Printed Names:
    // Left: Comptroller
    // Right: General Admin Service Coordinator (Internal) OR VP for Administration & Finance (External)
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.3);
    if (sigs.comptroller) {
      doc.text(fitSingleLineText(doc, sigs.comptroller, c1End - c1Start - 2), c1Mid, lineY2 - 1.4, { align: 'center' });
    }
    const approverName = isInternal ? sigs.generalAdminCoordinator : sigs.vpAdminFinance;
    if (approverName) {
      doc.text(fitSingleLineText(doc, approverName, c3End - c3Start - 2), c3Mid, lineY2 - 1.4, { align: 'center' });
    }

    // Row 2 Role Titles
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.8);
    doc.text('Comptroller', c1Mid, lineY2 + 3.5, { align: 'center' });
    if (isInternal) {
      doc.text('General Admin Service Coordinator', c3Mid, lineY2 + 3.5, { align: 'center' });
    } else {
      doc.text('Vice President for Administration &', c3Mid, lineY2 + 3.5, { align: 'center' });
      doc.text('Finance', c3Mid, lineY2 + 7.0, { align: 'center' });
    }

    y += sigBoxH;

    // ---- BOTTOM INSTRUCTIONS ROW ----
    const instrH = 13.0;
    doc.setFillColor(...COLOR_WHITE);
    doc.rect(leftX, y, tableW, instrH, 'FD');

    function drawRichInstructionLine(lineY, prefixBoldUnderline, part1, boldMid, part2) {
      let curX = leftX + 2.0;
      doc.setFontSize(6.5);

      doc.setFont('helvetica', 'bold');
      doc.text(prefixBoldUnderline, curX, lineY);
      const pw = doc.getTextWidth(prefixBoldUnderline);
      doc.setLineWidth(0.18);
      doc.line(curX, lineY + 0.45, curX + pw, lineY + 0.45);
      curX += pw;

      doc.setFont('helvetica', 'normal');
      doc.text(part1, curX, lineY);
      curX += doc.getTextWidth(part1);

      if (boldMid) {
        doc.setFont('helvetica', 'bold');
        doc.text(boldMid, curX, lineY);
        curX += doc.getTextWidth(boldMid);
      }

      if (part2) {
        doc.setFont('helvetica', 'normal');
        doc.text(part2, curX, lineY);
      }
    }

    drawRichInstructionLine(
      y + 2.9,
      'FOR EXTERNAL USERS:',
      ' Please print and accomplish ',
      'FOUR (4) COPIES',
      ' of this form. The copies shall be distributed as follows: (Requesting Person, School Guard, Facility In-Charge, Comptroller)'
    );
    drawRichInstructionLine(
      y + 5.9,
      'REQUIREMENT:',
      ' Attach the ',
      'ORIGINAL COPY of the Letter of Intent',
      ' addressed to San Isidro College, stating the purpose and details of the requested use of the SIC facility.'
    );
    drawRichInstructionLine(
      y + 8.9,
      'FOR INTERNAL USERS:',
      ' Please print and accomplish ',
      'TWO (2) COPIES',
      ' of this form. The copies shall be distributed as follows: (Requesting Person, Facility In-Charge)'
    );
    drawRichInstructionLine(
      y + 11.9,
      'REMINDER:',
      ' Ensure all required information is completed, and the necessary approvals are secured before the scheduled use of the requested facilities, vehicles, or equipment.',
      '',
      ''
    );

    y += instrH;

    // ============================================================
    // DOCUMENT FOOTER (Matches word/footer1.xml & screenshot)
    // ============================================================
    const ftrTopY = 309.0;
    const ftrLeftX = 16.2;
    const ftrTableW = 183.5;
    const ftrColW = ftrTableW / 4;
    const ftrRowH = 4.0;

    doc.setDrawColor(...COLOR_HEADER_BLUE);
    doc.setTextColor(...COLOR_HEADER_BLUE);
    doc.setLineWidth(0.28);

    const ftrHeaders = ['Document No.', 'Effectivity Date', 'Revision No.', 'Page No'];
    const ftrValues  = ['SIC-AFM-F-6.2', 'August 3, 2026', '00', '1 of 1'];

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8);

    for (let i = 0; i < 4; i++) {
      const cx = ftrLeftX + i * ftrColW;
      doc.rect(cx, ftrTopY, ftrColW, ftrRowH);
      doc.text(ftrHeaders[i], cx + ftrColW / 2, ftrTopY + 2.8, { align: 'center' });

      doc.rect(cx, ftrTopY + ftrRowH, ftrColW, ftrRowH);
      doc.text(ftrValues[i], cx + ftrColW / 2, ftrTopY + ftrRowH + 2.8, { align: 'center' });
    }

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8.5);
    doc.text('Member: PAASCU, CEAP, BUACS', midX, ftrTopY + ftrRowH * 2 + 3.6, { align: 'center' });

    doc.setFont('helvetica', 'italic');
    doc.setFontSize(8.5);
    doc.text(
      'Forming Competent Men and Women of Prayer and Service for Others',
      midX,
      ftrTopY + ftrRowH * 2 + 7.2,
      { align: 'center' }
    );
  }

  let cachedLogoPromise = null;

  function rasterizeLogoToCompressedDataUrl(img) {
    try {
      const targetSize = 220; // ~275 DPI at 20.5mm x 20.5mm print size, keeps PDF < 20 KB
      const canvas = document.createElement('canvas');
      canvas.width  = targetSize;
      canvas.height = targetSize;
      const ctx = canvas.getContext('2d');
      if (!ctx) return { img, format: 'PNG' };
      ctx.fillStyle = '#FFFFFF';
      ctx.fillRect(0, 0, targetSize, targetSize);
      ctx.drawImage(img, 0, 0, targetSize, targetSize);
      return { img: canvas.toDataURL('image/jpeg', 0.88), format: 'JPEG' };
    } catch (_) {
      return { img, format: 'PNG' };
    }
  }

  function loadLogoAsset() {
    if (cachedLogoPromise) return cachedLogoPromise;
    cachedLogoPromise = new Promise(resolve => {
      try {
        const logoImg = new Image();
        logoImg.crossOrigin = 'anonymous';
        logoImg.onload  = () => resolve(rasterizeLogoToCompressedDataUrl(logoImg));
        logoImg.onerror = () => {
          const fallbackImg = new Image();
          fallbackImg.crossOrigin = 'anonymous';
          fallbackImg.onload  = () => resolve(rasterizeLogoToCompressedDataUrl(fallbackImg));
          fallbackImg.onerror = () => resolve({ img: null, format: null });
          fallbackImg.src = window.ApiClient ? ApiClient.url('images/logo.jpg') : 'images/logo.jpg';
        };
        logoImg.src = window.ApiClient ? ApiClient.url('images/sic-header-logo.png') : 'images/sic-header-logo.png';
      } catch (err) {
        Logger.warn(LAYER, 'Could not load logo for PDF:', err);
        resolve({ img: null, format: null });
      }
    });
    return cachedLogoPromise;
  }

  function normalizeBookingForPdf(rawData, fallbackUserType) {
    const d = rawData || {};
    const userType = d.userType === 'External' || fallbackUserType === 'External' ? 'External' : 'Internal';
    const rawDate  = String(d.date || '').trim();
    const isIsoDate = /^\d{4}-\d{2}-\d{2}$/.test(rawDate);
    const startDate = d.startDate || (isIsoDate ? rawDate : '');
    const endDate   = d.endDate || startDate;
    const formattedDate = (startDate && typeof Utils !== 'undefined' && typeof Utils.formatDateRange === 'function')
      ? Utils.formatDateRange(startDate, endDate)
      : rawDate;

    const requesterName = d.name || d.contactPerson || (typeof Utils !== 'undefined' && typeof Utils.getBookingRequesterName === 'function'
      ? Utils.getBookingRequesterName(d, '')
      : '');

    const organization = d.organization || (typeof Utils !== 'undefined' && typeof Utils.formatExternalOrganization === 'function'
      ? Utils.formatExternalOrganization(d.agencyName || d.agency, d.officeName)
      : ([d.agencyName || d.agency, d.officeName].filter(Boolean).join(' - ') || 'N/A'));
    const contact = d.contactNumber || d.contact || '';
    const shortAddress = d.shortAddress || resolveExternalShortAddress(d);

    return {
      ...d,
      userType,
      name:          requesterName,
      contactPerson: d.contactPerson || requesterName,
      organization,
      contact,
      contactNumber: contact,
      shortAddress,
      date:          formattedDate || rawDate
    };
  }

  function buildBookingPdfDoc(data, explicitUserType) {
    const resolvedType = explicitUserType || (data && data.userType) || 'Internal';
    return Promise.all([ensureSignatoriesLoaded(), loadLogoAsset()]).then(([sigs, logoAsset]) => {
      if (!window.jspdf || !window.jspdf.jsPDF) {
        throw new Error('jsPDF library is not loaded.');
      }
      const normalized = normalizeBookingForPdf(data, resolvedType);
      const userType   = normalized.userType;
      const enrichedData = {
        ...normalized,
        userType,
        signatories: { ...sigs, ...(data && data.signatories ? data.signatories : {}) }
      };

      const { jsPDF } = window.jspdf;
      const doc = new jsPDF({
        orientation: 'p',
        unit: 'mm',
        format: [PAGE_WIDTH_MM, PAGE_HEIGHT_MM],
        compress: true
      });

      buildStandardBookingPdf(doc, enrichedData, logoAsset.img, logoAsset.format, userType);

      if (userType === 'Internal') {
        lastInternalPdfDoc  = doc;
        lastInternalPdfData = enrichedData;
      } else {
        lastExternalPdfDoc  = doc;
        lastExternalPdfData = enrichedData;
      }

      const fileName = getBookingPdfFilename(userType, enrichedData.referenceId);
      return { doc, enrichedData, userType, fileName };
    });
  }

  function renderAndSavePdf(data, userType) {
    return buildBookingPdfDoc(data, userType)
      .then(({ doc, fileName }) => {
        doc.save(fileName);
      })
      .catch(err => {
        Logger.error(LAYER, 'Failed to render and save PDF:', err);
      });
  }

  function generateExternalBookingPDF(data) {
    return renderAndSavePdf(data, 'External');
  }

  function generateInternalBookingPDF(data) {
    return renderAndSavePdf(data, 'Internal');
  }

  function downloadBookingPdf(bookingData) {
    const userType = (bookingData && bookingData.userType) || 'Internal';
    return renderAndSavePdf(bookingData, userType);
  }

  function openBookingPdfInNewTab(bookingData) {
    const userType = (bookingData && bookingData.userType) || 'Internal';
    const pdfTab = window.open('', '_blank');
    if (pdfTab && pdfTab.document) {
      try {
        pdfTab.document.write('<!DOCTYPE html><html><head><title>Loading Official Request Form PDF...</title></head><body style="font-family:Arial,sans-serif;display:flex;align-items:center;justify-content:center;height:90vh;color:#0f1d35;">Generating Official Request Form (PDF)...</body></html>');
      } catch (_) {}
    }

    return buildBookingPdfDoc(bookingData, userType).then(({ doc }) => {
      const blob = doc.output('blob');
      const blobUrl = URL.createObjectURL(blob);
      if (pdfTab && !pdfTab.closed) {
        pdfTab.location.replace(blobUrl);
      } else {
        window.open(blobUrl, '_blank');
      }
      setTimeout(() => URL.revokeObjectURL(blobUrl), 120000);
      return blobUrl;
    }).catch(err => {
      if (pdfTab && !pdfTab.closed) {
        try { pdfTab.close(); } catch (_) {}
      }
      throw err;
    });
  }

  function getBookingPdfDataUri(bookingData) {
    const userType = (bookingData && bookingData.userType) || 'Internal';
    return buildBookingPdfDoc(bookingData, userType).then(({ doc, fileName }) => {
      const rawUri = String(doc.output('datauristring') || '');
      const base64Part = rawUri.includes(',') ? rawUri.split(',')[1] : '';
      const dataUri = base64Part ? `data:application/pdf;base64,${base64Part}` : '';
      const sizeBytes = base64Part ? Math.floor((base64Part.length * 3) / 4) : 0;
      return { dataUri, base64: base64Part, fileName, sizeBytes };
    });
  }

  function encodeBookingPdfLinkPayload(bookingData) {
    try {
      const d = normalizeBookingForPdf(bookingData);
      const compact = {
        r:  d.referenceId || '',
        u:  d.userType === 'External' ? 'E' : 'I',
        n:  d.name || '',
        dp: d.department || '',
        pd: d.parentDepartment || '',
        cs: d.collegeSchool || '',
        oh: d.officeHead || '',
        og: d.organization || '',
        p:  d.position || '',
        c:  d.contactNumber || d.contact || '',
        e:  d.email || '',
        a:  d.shortAddress || '',
        f:  d.facility || '',
        cl: d.classroom || '',
        v:  d.vehicle || [],
        dn: d.destination || '',
        dr: d.assignedDriverName || '',
        ph: d.assignedDriverPhone || '',
        dt: d.date || '',
        sd: d.startDate || '',
        ed: d.endDate || '',
        st: d.startTime || '',
        et: d.endTime || '',
        np: d.numPersons || '',
        pu: d.purpose || '',
        eq: d.equipment || [],
        oe: d.otherEquipment || '',
        co: d.considerations || ''
      };
      Object.keys(compact).forEach(k => {
        const val = compact[k];
        if (val === '' || val === null || val === undefined || (Array.isArray(val) && val.length === 0)) {
          delete compact[k];
        }
      });
      const json = JSON.stringify(compact);
      return btoa(unescape(encodeURIComponent(json)))
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '');
    } catch (err) {
      Logger.warn(LAYER, 'Failed to encode booking PDF payload:', err);
      return '';
    }
  }

  function decodeBookingPdfLinkPayload(token) {
    try {
      const cleaned = String(token || '').trim();
      if (!cleaned) return null;
      const base64 = cleaned.replace(/-/g, '+').replace(/_/g, '/');
      const padded = base64 + '==='.slice((base64.length + 3) % 4);
      const json = decodeURIComponent(escape(atob(padded)));
      const c = JSON.parse(json);
      if (!c || typeof c !== 'object') return null;
      const userType = c.u === 'E' ? 'External' : 'Internal';
      return normalizeBookingForPdf({
        referenceId:         c.r || '',
        userType,
        name:                c.n || '',
        contactPerson:       c.n || '',
        department:          c.dp || '',
        parentDepartment:    c.pd || '',
        collegeSchool:       c.cs || '',
        officeHead:          c.oh || '',
        organization:        c.og || '',
        position:            c.p || '',
        contactNumber:       c.c || '',
        contact:             c.c || '',
        email:               c.e || '',
        shortAddress:        c.a || '',
        address:             c.a || '',
        facility:            c.f || '',
        classroom:           c.cl || '',
        vehicle:             c.v || [],
        destination:         c.dn || '',
        assignedDriverName:  c.dr || '',
        assignedDriverPhone: c.ph || '',
        date:                c.dt || '',
        startDate:           c.sd || '',
        endDate:             c.ed || '',
        startTime:           c.st || '',
        endTime:             c.et || '',
        numPersons:          c.np || '',
        purpose:             c.pu || '',
        equipment:           c.eq || [],
        otherEquipment:      c.oe || '',
        considerations:      c.co || ''
      }, userType);
    } catch (err) {
      Logger.warn(LAYER, 'Failed to decode booking PDF payload:', err);
      return null;
    }
  }

  function buildBookingPdfDownloadUrl(bookingData) {
    let base = (typeof window !== 'undefined' && window.APP_PUBLIC_BASE_URL) || 'https://sicreservations.com/';
    if (typeof window !== 'undefined' && window.location) {
      const host = (window.location.hostname || '').toLowerCase();
      // Use the active origin & path when running outside localhost or rely on ApiClient base URL
      if (host && host !== 'localhost' && host !== '127.0.0.1' && !window.APP_PUBLIC_BASE_URL) {
        const basePath = window.location.pathname.replace(/\/[^/]*$/, '/');
        base = `${window.location.origin}${basePath}`;
      }
    }
    if (!base.endsWith('/')) base += '/';

    if (bookingData && bookingData.id && bookingData.approvedPdfSig) {
      return `${base}booking.html?form=${encodeURIComponent(bookingData.id)}&sig=${encodeURIComponent(bookingData.approvedPdfSig)}`;
    }
    const token = encodeBookingPdfLinkPayload(bookingData);
    if (!token) return '';
    return `${base}booking.html?pdf=${encodeURIComponent(token)}`;
  }

  function downloadLastExternalPDF(fallbackRefId) {
    if (lastExternalPdfDoc && lastExternalPdfData) {
      lastExternalPdfDoc.save(getBookingPdfFilename('External', lastExternalPdfData.referenceId || fallbackRefId));
    } else if (lastExternalPdfData) {
      generateExternalBookingPDF(lastExternalPdfData);
    }
  }

  function downloadLastInternalPDF(fallbackRefId) {
    if (lastInternalPdfDoc && lastInternalPdfData) {
      lastInternalPdfDoc.save(getBookingPdfFilename('Internal', lastInternalPdfData.referenceId || fallbackRefId));
    } else if (lastInternalPdfData) {
      generateInternalBookingPDF(lastInternalPdfData);
    }
  }

  function generateEphemeralOwnerPassword() {
    const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%^&*';
    let out = '';
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
      const bytes = new Uint8Array(32);
      crypto.getRandomValues(bytes);
      for (let i = 0; i < bytes.length; i++) {
        out += alphabet[bytes[i] % alphabet.length];
      }
      return out;
    }
    for (let i = 0; i < 32; i++) {
      out += alphabet[Math.floor(Math.random() * alphabet.length)];
    }
    return out;
  }

  async function computeReportVerificationCode(canonicalPayload) {
    const raw = String(canonicalPayload || '');
    try {
      if (typeof crypto !== 'undefined' && crypto.subtle && typeof TextEncoder !== 'undefined') {
        const buf = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(raw));
        const hex = Array.from(new Uint8Array(buf))
          .map(b => b.toString(16).padStart(2, '0'))
          .join('')
          .toUpperCase();
        const code12 = hex.slice(0, 12);
        return `${code12.slice(0, 4)}-${code12.slice(4, 8)}-${code12.slice(8, 12)}`;
      }
    } catch (_) { /* fallback below */ }
    // Deterministic 48-bit hex fallback when Web Crypto is unavailable (plain HTTP)
    let h1 = 0x811c9dc5;
    let h2 = 0x01000193;
    for (let i = 0; i < raw.length; i++) {
      const c = raw.charCodeAt(i);
      h1 = Math.imul(h1 ^ c, 0x01000193) >>> 0;
      h2 = Math.imul(h2 ^ (c + i), 0x85ebca6b) >>> 0;
    }
    const hex = (h1.toString(16).padStart(8, '0') + h2.toString(16).padStart(8, '0')).slice(0, 12).toUpperCase();
    return `${hex.slice(0, 4)}-${hex.slice(4, 8)}-${hex.slice(8, 12)}`;
  }

  // Generates a landscape A4, print-only integrity PDF report with SHA-256 verification code.
  async function buildReportPdf(bookings, meta = {}) {
    if (!window.jspdf || !window.jspdf.jsPDF) {
      throw new Error('jsPDF library is not loaded.');
    }

    const list          = Array.isArray(bookings) ? bookings : [];
    const reportTitle   = String(meta.reportTitle || 'RESERVATION REPORT').trim();
    const filterSummary = String(meta.filterSummary || 'All Records').trim();
    const periodLabel   = String(meta.periodLabel || '').trim();
    const filename      = String(meta.filename || `SIC_Bookings_Report_${Date.now()}.pdf`).trim();
    const generatedAt   = new Date();
    const generatedIso  = generatedAt.toISOString();
    const generatedStr  = generatedAt.toLocaleString('en-PH', {
      year: 'numeric', month: 'short', day: 'numeric',
      hour: 'numeric', minute: '2-digit', second: '2-digit'
    });

    const profile       = (window.Session && Session.profile) || null;
    const actorName     = (profile && profile.fullName) || meta.actorName || 'Staff';
    const actorRole     = (window.Session && typeof Session.getRoleLabel === 'function')
      ? Session.getRoleLabel(profile && profile.role)
      : 'Staff';
    const actorEmail    = (profile && profile.email) || meta.actorEmail || '';

    const canonicalRows = list.map(b => [
      b.referenceId || b.id || '',
      b.status || '',
      b.userType || '',
      b.facility || '',
      b.startDate || b.date || '',
      b.startTime || '',
      b.endTime || ''
    ].join('|')).join(';');

    const verificationCode = await computeReportVerificationCode(
      `${reportTitle}|${filterSummary}|${periodLabel}|${generatedIso}|${actorEmail}|${list.length}|${canonicalRows}`
    );

    const { jsPDF } = window.jspdf;
    const ownerPassword = generateEphemeralOwnerPassword();

    let doc;
    try {
      doc = new jsPDF({
        orientation: 'landscape',
        unit:        'mm',
        format:      'a4',
        encryption: {
          userPassword:    '',
          ownerPassword:   ownerPassword,
          userPermissions: ['print']
        }
      });
    } catch (encErr) {
      Logger.warn(LAYER, 'jsPDF encryption option unavailable, generating standard PDF:', encErr);
      doc = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
    }

    const pageW = doc.internal.pageSize.getWidth();
    const pageH = doc.internal.pageSize.getHeight();
    const marginX = 12;

    const logoAsset = await loadLogoAsset();

    // Header Banner
    doc.setFillColor(10, 22, 40); // Navy #0a1628
    doc.rect(0, 0, pageW, 28, 'F');
    doc.setFillColor(212, 168, 67); // Gold #d4a843
    doc.rect(0, 28, pageW, 1.5, 'F');

    if (logoAsset && logoAsset.img) {
      try {
        doc.addImage(logoAsset.img, logoAsset.format || 'PNG', marginX, 4, 20, 20);
      } catch (_) {}
    }

    const textLeft = (logoAsset && logoAsset.img) ? marginX + 24 : marginX;
    doc.setTextColor(255, 255, 255);
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(13);
    doc.text('SAN ISIDRO COLLEGE — MALAYBALAY CITY, BUKIDNON', textLeft, 11.5);

    doc.setFontSize(10.5);
    doc.setTextColor(212, 168, 67);
    doc.text(reportTitle, textLeft, 18.2);

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(8.2);
    doc.setTextColor(226, 232, 240);
    doc.text(`Filters: ${filterSummary}   |   Total Records: ${list.length}`, textLeft, 24.0);

    // Verification pill on top right
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(8);
    doc.setTextColor(212, 168, 67);
    doc.text(`VERIFICATION CODE: ${verificationCode}`, pageW - marginX, 11.5, { align: 'right' });
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7.6);
    doc.setTextColor(203, 213, 225);
    doc.text(`Generated: ${generatedStr}`, pageW - marginX, 17.5, { align: 'right' });
    doc.text('Document Protection: Print-Only (Editing Disabled)', pageW - marginX, 23.0, { align: 'right' });

    // Executive Summary strip
    const countApproved = list.filter(b => b.status === 'Approved').length;
    const countPending  = list.filter(b => b.status === 'Pending' || b.status === 'Pending Payment' || b.status === 'Payment Under Review').length;
    const countDenied   = list.filter(b => b.status === 'Rejected').length;
    const countInternal = list.filter(b => (b.userType || 'Internal') === 'Internal').length;
    const countExternal = list.filter(b => b.userType === 'External').length;

    const summaryItems = [
      { label: 'Total Records', value: String(list.length) },
      { label: 'Approved',      value: String(countApproved) },
      { label: 'Pending / Rev', value: String(countPending) },
      { label: 'Denied',        value: String(countDenied) },
      { label: 'Internal',      value: String(countInternal) },
      { label: 'External',      value: String(countExternal) }
    ];

    const summaryY = 33;
    const boxGap = 3;
    const boxW = (pageW - marginX * 2 - boxGap * (summaryItems.length - 1)) / summaryItems.length;
    summaryItems.forEach((item, i) => {
      const bx = marginX + i * (boxW + boxGap);
      doc.setFillColor(248, 250, 252);
      doc.setDrawColor(203, 213, 225);
      doc.roundedRect(bx, summaryY, boxW, 13, 1.5, 1.5, 'FD');
      doc.setFont('helvetica', 'bold');
      doc.setFontSize(11);
      doc.setTextColor(10, 22, 40);
      doc.text(item.value, bx + boxW / 2, summaryY + 6.8, { align: 'center' });
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(7.2);
      doc.setTextColor(100, 116, 139);
      doc.text(item.label.toUpperCase(), bx + boxW / 2, summaryY + 11.2, { align: 'center' });
    });

    const tableRows = list.map(b => {
      const sDate = b.startDate || b.date || '—';
      const eDate = b.endDate || sDate;
      const dateStr = sDate === eDate ? sDate : `${sDate} to ${eDate}`;
      const timeStr = Utils.formatTimeRange12(b.startTime, b.endTime);
      const deptOrg = (b.userType || 'Internal') === 'Internal'
        ? ((b.parentDepartment && b.collegeSchool && b.parentDepartment !== b.collegeSchool)
            ? `${b.parentDepartment} (${b.collegeSchool})`
            : (b.parentDepartment || b.department || b.collegeSchool || '—'))
        : (typeof Utils.formatExternalOrganization === 'function'
            ? Utils.formatExternalOrganization(b.agencyName || b.organization || b.agency, b.officeName)
            : ([b.agencyName || b.organization || b.agency, b.officeName].filter(Boolean).join(' - ') || 'N/A'));
      const loc = Utils.getBookingLocation(b, '—');
      const statusLabel = Utils.formatStatusLabel(b.status || 'Approved') + (b.archived === true ? ' [Archived]' : '');
      return [
        b.referenceId || '—',
        Utils.getBookingRequesterName(b, '—'),
        b.userType || 'Internal',
        deptOrg,
        loc,
        dateStr,
        timeStr,
        statusLabel,
        String(b.purpose || '—').slice(0, 120)
      ];
    });

    if (typeof doc.autoTable === 'function') {
      doc.autoTable({
        startY: 50,
        margin: { left: marginX, right: marginX, bottom: 18 },
        head: [['Ref ID', 'Requester', 'Type', 'Dept / Organization', 'Facility / Vehicle', 'Date', 'Time', 'Status', 'Purpose']],
        body: tableRows,
        theme: 'grid',
        headStyles: {
          fillColor: [10, 22, 40],
          textColor: [255, 255, 255],
          fontStyle: 'bold',
          fontSize: 7.8,
          cellPadding: 2.2
        },
        bodyStyles: {
          fontSize: 7.4,
          textColor: [30, 41, 59],
          cellPadding: 2.0,
          overflow: 'linebreak'
        },
        alternateRowStyles: {
          fillColor: [248, 250, 252]
        },
        columnStyles: {
          0: { cellWidth: 26, fontStyle: 'bold' },
          1: { cellWidth: 34 },
          2: { cellWidth: 16 },
          3: { cellWidth: 42 },
          4: { cellWidth: 34 },
          5: { cellWidth: 26 },
          6: { cellWidth: 28 },
          7: { cellWidth: 22 },
          8: { cellWidth: 'auto' }
        }
      });
    } else {
      // Lightweight text fallback if autoTable plugin fails to load
      let cy = 54;
      doc.setFont('helvetica', 'normal');
      doc.setFontSize(8);
      doc.setTextColor(30, 41, 59);
      tableRows.forEach(row => {
        if (cy > pageH - 22) {
          doc.addPage();
          cy = 18;
        }
        doc.text(row.slice(0, 8).join('  |  ').slice(0, 165), marginX, cy);
        cy += 5.5;
      });
    }

    // Integrity Footer on every page
    const totalPages = doc.getNumberOfPages();
    const footerActor = actorEmail
      ? `${actorName} (${actorRole} · ${actorEmail})`
      : `${actorName} (${actorRole})`;

    for (let p = 1; p <= totalPages; p++) {
      doc.setPage(p);
      doc.setDrawColor(203, 213, 225);
      doc.line(marginX, pageH - 13, pageW - marginX, pageH - 13);

      doc.setFont('helvetica', 'normal');
      doc.setFontSize(7.2);
      doc.setTextColor(71, 85, 105);
      doc.text(`Generated by: ${footerActor}   |   ${generatedStr}`, marginX, pageH - 8.2);

      doc.setFont('helvetica', 'bold');
      doc.setTextColor(10, 22, 40);
      doc.text(`Verify Code: ${verificationCode}`, pageW / 2, pageH - 8.2, { align: 'center' });

      doc.setFont('helvetica', 'normal');
      doc.setTextColor(71, 85, 105);
      doc.text(`Page ${p} of ${totalPages}`, pageW - marginX, pageH - 8.2, { align: 'right' });
    }

    doc.save(filename);
    return {
      filename,
      verificationCode,
      recordCount: list.length,
      generatedAtIso: generatedIso
    };
  }

  window.generateExternalBookingPDF = generateExternalBookingPDF;
  window.generateInternalBookingPDF = generateInternalBookingPDF;

  window.PdfService = {
    initSignatoriesListener,
    buildBookingPdfDoc,
    normalizeBookingForPdf,
    generateExternalBookingPDF,
    generateInternalBookingPDF,
    downloadBookingPdf,
    openBookingPdfInNewTab,
    getBookingPdfDataUri,
    encodeBookingPdfLinkPayload,
    decodeBookingPdfLinkPayload,
    buildBookingPdfDownloadUrl,
    downloadLastExternalPDF,
    downloadLastInternalPDF,
    getBookingPdfFilename,
    buildReportPdf
  };
})();
