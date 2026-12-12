<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:20px;background-color:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<div style="max-width:600px;margin:0 auto;background-color:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">
    <div style="background-color:#0c165a;padding:20px 24px;border-bottom:4px solid #d4af37;">
        <div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:0.3px;">San Isidro College</div>
        <div style="font-size:13px;color:#e5e7eb;margin-top:2px;">Digital Facility &amp; Vehicle Reservation System</div>
    </div>
    <div style="padding:24px;">
        <div style="margin-bottom:16px;">
            <span style="display:inline-block;padding:4px 12px;background-color:{{ $badgeBg }};color:#ffffff;font-size:11px;font-weight:700;border-radius:999px;letter-spacing:0.6px;">{{ $badgeLabel }}</span>
        </div>

        <p style="margin:0 0 14px;font-size:15px;">Dear <strong>{{ $toName }}</strong>,</p>

        @if (! empty($messageLines))
            <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#374151;">
                @foreach ($messageLines as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach
            </p>
        @endif

        @if ($showDenialReason)
            <div style="margin:18px 0;padding:14px 16px;background-color:#fef2f2;border:1px solid #fecaca;border-left:4px solid #dc2626;border-radius:6px;">
                <div style="font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:0.5px;color:#991b1b;margin-bottom:6px;">Reason for Denial</div>
                <div style="font-size:14px;line-height:1.55;color:#1f2937;">
                    @foreach ($denialReasonLines as $line){{ $line }}@if (! $loop->last)<br>@endif @endforeach
                </div>
            </div>
        @endif

        @if ($pdfUrl !== '' || $hasAttachment)
            <div style="margin:22px 0;padding:18px;background-color:#f0f5ff;border:1px solid #bfdbfe;border-radius:8px;text-align:center;">
                <p style="margin:0 0 12px;font-size:14px;color:#1e3a8a;font-weight:600;">Official Request for the Use of Facilities Form (PDF)</p>
                @if ($pdfUrl !== '')
                    <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:11px 22px;background-color:#0c165a;color:#ffffff;text-decoration:none;font-weight:600;font-size:14px;border-radius:6px;">Open &amp; Download Official Request Form (PDF)</a>
                    <p style="margin:10px 0 0;font-size:12px;color:#4b5563;word-break:break-all;">Direct Link: <a href="{{ $pdfUrl }}" style="color:#1d4ed8;">{{ $pdfUrl }}</a></p>
                @endif
                @if ($hasAttachment)
                    <p style="margin:10px 0 0;font-size:12px;color:#166534;"><strong>Note:</strong> A copy of your Official Request Form PDF (<code>{{ $pdfFilename }}</code>) is attached directly to this email.</p>
                @endif
            </div>
        @endif

        <div style="margin-top:18px;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
            <div style="background-color:#f9fafb;padding:10px 12px;font-size:13px;font-weight:700;color:#0c165a;border-bottom:1px solid #e5e7eb;">Booking Details</div>
            <table style="width:100%;border-collapse:collapse;font-size:13px;">
                <tr>
                    <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;width:36%;">Reference ID</td>
                    <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;font-weight:700;">{{ $referenceId }}</td>
                </tr>
                @if ($isVehicleReq)
                    <tr>
                        <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;width:36%;">Request Type</td>
                        <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">Vehicle Request</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;width:36%;">Vehicle(s)</td>
                        <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">{{ $vehicle }}</td>
                    </tr>
                    @if ($destination !== '' && $destination !== '—')
                        <tr>
                            <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;">Destination</td>
                            <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">{{ $destination }}</td>
                        </tr>
                    @endif
                    @if ($driverName !== '' && $driverName !== '—')
                        <tr>
                            <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;">Assigned Driver</td>
                            <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">{{ $driverDisplay }}</td>
                        </tr>
                    @endif
                @else
                    <tr>
                        <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;width:36%;">Facility / Location</td>
                        <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">{{ $facility }}</td>
                    </tr>
                @endif
                <tr>
                    <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;">Date</td>
                    <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">{{ $date }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#4b5563;font-weight:600;">Time</td>
                    <td style="padding:8px 12px;border-bottom:1px solid #e5e7eb;color:#111827;">{{ $timeRange }}</td>
                </tr>
                <tr>
                    <td style="padding:8px 12px;color:#4b5563;font-weight:600;">Purpose</td>
                    <td style="padding:8px 12px;color:#111827;">{{ $purpose }}</td>
                </tr>
            </table>
        </div>

        <div style="margin-top:20px;padding:12px 14px;background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;color:#374151;line-height:1.55;">
            <strong>Questions or clarifications?</strong> Please contact the Facility-In-Charge at
            <a href="mailto:{{ $contactEmail }}" style="color:#0c165a;font-weight:700;text-decoration:underline;">{{ $contactEmail }}</a>.
        </div>

        <p style="margin:20px 0 0;font-size:13px;color:#6b7280;line-height:1.5;">Best regards,<br><strong>San Isidro College Reservations</strong></p>
    </div>
</div>
</body>
</html>
