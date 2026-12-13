<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verify Your Email — San Isidro College Reservation System</title>
</head>
<body style="margin:0;padding:20px;background-color:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<div style="max-width:600px;margin:0 auto;background-color:#ffffff;border-radius:10px;overflow:hidden;border:1px solid #e5e7eb;">
    <div style="background-color:#0c165a;padding:20px 24px;border-bottom:4px solid #d4af37;">
        <div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:0.3px;">San Isidro College</div>
        <div style="font-size:13px;color:#e5e7eb;margin-top:2px;">Digital Facility &amp; Vehicle Reservation System</div>
    </div>
    <div style="padding:24px;">
        <div style="margin-bottom:16px;">
            <span style="display:inline-block;padding:4px 12px;background-color:#0c165a;color:#f3d27a;font-size:11px;font-weight:700;border-radius:999px;letter-spacing:0.6px;">EMAIL VERIFICATION REQUIRED</span>
        </div>

        <p style="margin:0 0 14px;font-size:15px;">Dear <strong>{{ $recipientName }}</strong>,</p>

        <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#374151;">
            Thank you for registering a Requester Account with the <strong>San Isidro College Digital Reservation System</strong> using <strong>{{ $recipientEmail }}</strong>.
            To confirm that this email address belongs to you and activate your account, please click the button below:
        </p>

        <div style="margin:24px 0;padding:20px;background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;text-align:center;">
            <a href="{{ $verificationUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 26px;background-color:#0c165a;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;border-radius:6px;">
                Verify My Email Address
            </a>
            <p style="margin:14px 0 0;font-size:12px;color:#6b7280;">
                This secure verification link expires in <strong>{{ $expiresInMinutes }} minutes</strong>.
            </p>
        </div>

        <p style="margin:0 0 10px;font-size:12px;color:#4b5563;line-height:1.5;">
            If the button does not work, copy and paste this link into your browser:
        </p>
        <p style="margin:0 0 18px;font-size:12px;word-break:break-all;">
            <a href="{{ $verificationUrl }}" style="color:#1d4ed8;">{{ $verificationUrl }}</a>
        </p>

        <p style="margin:0 0 18px;font-size:13px;color:#6b7280;line-height:1.5;">
            If you did not create an account on the San Isidro College Reservation System, you can safely ignore this email.
        </p>

        <div style="margin-top:16px;padding:12px 14px;background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:13px;color:#374151;line-height:1.55;">
            <strong>Need assistance?</strong> Contact the Facility-In-Charge at
            <a href="mailto:{{ $contactEmail }}" style="color:#0c165a;font-weight:700;text-decoration:underline;">{{ $contactEmail }}</a>.
        </div>

        <p style="margin:20px 0 0;font-size:13px;color:#6b7280;line-height:1.5;">Best regards,<br><strong>San Isidro College Reservations</strong></p>
    </div>
</div>
</body>
</html>
