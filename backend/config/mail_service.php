<?php
/**
 * Smart Seva Kiosk / Portal (સ્માર્ટ સેવા કેન્દ્ર)
 * Email Dispatcher & Notification Engine
 * Supports SMTP, PHP mail(), and Local Mock/Log Development Mode
 */

require_once __DIR__ . '/env.php';

class MailService {
    /**
     * Send Password Reset Email with single-use secure link
     */
    public static function sendPasswordResetEmail(string $recipientEmail, string $recipientName, string $resetLink, int $expiryMinutes = 20): array {
        $subject = "પાસવર્ડ રીસેટ વિનંતી | Password Reset Request - Smart Seva Portal";
        $fromEmail = (string)env('MAIL_FROM_ADDRESS', 'noreply@smartseva.gujarat.gov.in');
        $fromName = (string)env('MAIL_FROM_NAME', 'Smart Seva Portal (ગુજરાત સરકાર)');

        $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="gu">
<head>
  <meta charset="UTF-8">
  <style>
    body { font-family: 'Noto Sans Gujarati', Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 20px; color: #0f172a; }
    .card { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); }
    .header { background: linear-gradient(135deg, #0a1e3f 0%, #1e3a8a 100%); padding: 24px; text-align: center; color: #ffffff; }
    .tricolor { height: 4px; background: linear-gradient(90deg, #f97316 33.3%, #ffffff 33.3%, #ffffff 66.6%, #16a34a 66.6%); }
    .content { padding: 32px 24px; line-height: 1.6; }
    .btn { display: inline-block; background-color: #1e3a8a; color: #ffffff !important; padding: 14px 28px; border-radius: 10px; text-decoration: none; font-weight: bold; font-size: 16px; margin: 20px 0; }
    .warning { background-color: #fef3c7; border-left: 4px solid #f59e0b; padding: 12px 16px; border-radius: 6px; font-size: 13px; color: #92400e; margin: 20px 0; }
    .footer { background-color: #f1f5f9; padding: 16px; text-align: center; font-size: 12px; color: #64748b; }
  </style>
</head>
<body>
  <div class="card">
    <div class="tricolor"></div>
    <div class="header">
      <h2 style="margin: 0; font-size: 20px;">🏛️ સ્માર્ટ સેવા કેન્દ્ર (Smart Seva Portal)</h2>
      <p style="margin: 4px 0 0 0; font-size: 13px; color: #bfdbfe;">તાલુકા સેવા સદન - ગુજરાત સરકાર</p>
    </div>
    <div class="content">
      <p>નમસ્તે <strong>{$recipientName}</strong>,</p>
      <p>અમને તમારા સ્માર્ટ સેવા એકાઉન્ટ માટે પાસવર્ડ રીસેટ કરવાની વિનંતી મળી છે. તમારો નવો પાસવર્ડ બનાવવા માટે નીચે આપેલા બટન પર ક્લિક કરો:</p>
      <div style="text-align: center;">
        <a href="{$resetLink}" class="btn">પાસવર્ડ રીસેટ કરો (Reset Password)</a>
      </div>
      <p style="font-size: 13px; color: #475569;">અથવા આ લિંકને તમારા બ્રાઉઝરમાં કૉપિ કરો:<br>
      <a href="{$resetLink}" style="color: #2563eb; word-break: break-all;">{$resetLink}</a></p>
      <div class="warning">
        ⚠️ <strong>સુરક્ષા નોંધ:</strong> આ લિંક ફક્ત <strong>{$expiryMinutes} મિનિટ</strong> માટે જ માન્ય રહેશે અને ફક્ત એક જ વાર ઉપયોગ કરી શકાશે. જો તમે આ વિનંતી ન કરી હોય, તો આ ઈમેલને અવગણો.
      </div>
    </div>
    <div class="footer">
      આ એક ઓટોમેટેડ ઈમેલ છે. કૃપા કરીને આનો જવાબ ન આપો.<br>
      &copy; 2026 ગુજરાત રાજ્ય ડેટા કેન્દ્ર (GSDC) | Digital Governance
    </div>
  </div>
</body>
</html>
HTML;

        return self::dispatch($recipientEmail, $recipientName, $subject, $htmlBody, [
            'type' => 'password_reset',
            'link' => $resetLink
        ]);
    }

    /**
     * Send Email Verification Link
     */
    public static function sendEmailVerificationEmail(string $recipientEmail, string $recipientName, string $verifyLink, ?string $otp = null): array {
        $subject = "ઈમેલ ચકાસણી | Email Verification - Smart Seva Portal";
        $otpNotice = $otp ? "<p>તમારો ચકાસણી કોડ (OTP): <strong style='font-size: 20px; color: #1e3a8a; letter-spacing: 2px;'>{$otp}</strong></p>" : "";

        $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="gu">
<head>
  <meta charset="UTF-8">
  <style>
    body { font-family: 'Noto Sans Gujarati', Arial, sans-serif; background-color: #f8fafc; margin: 0; padding: 20px; color: #0f172a; }
    .card { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; overflow: hidden; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); }
    .header { background: linear-gradient(135deg, #0a1e3f 0%, #1e3a8a 100%); padding: 24px; text-align: center; color: #ffffff; }
    .tricolor { height: 4px; background: linear-gradient(90deg, #f97316 33.3%, #ffffff 33.3%, #ffffff 66.6%, #16a34a 66.6%); }
    .content { padding: 32px 24px; line-height: 1.6; }
    .btn { display: inline-block; background-color: #16a34a; color: #ffffff !important; padding: 14px 28px; border-radius: 10px; text-decoration: none; font-weight: bold; font-size: 16px; margin: 20px 0; }
    .footer { background-color: #f1f5f9; padding: 16px; text-align: center; font-size: 12px; color: #64748b; }
  </style>
</head>
<body>
  <div class="card">
    <div class="tricolor"></div>
    <div class="header">
      <h2 style="margin: 0; font-size: 20px;">🏛️ સ્માર્ટ સેવા કેન્દ્ર (Smart Seva Portal)</h2>
      <p style="margin: 4px 0 0 0; font-size: 13px; color: #bfdbfe;">ઈમેલ વેરિફિકેશન</p>
    </div>
    <div class="content">
      <p>નમસ્તે <strong>{$recipientName}</strong>,</p>
      <p>સ્માર્ટ સેવા કેન્દ્ર પર તમારા નાગરિક એકાઉન્ટની નોંધણી સફળ કરવા બદલ આભાર. તમારા ઈમેલ એડ્રેસને પ્રમાણિત કરવા માટે નીચેના બટન પર ક્લિક કરો:</p>
      {$otpNotice}
      <div style="text-align: center;">
        <a href="{$verifyLink}" class="btn">ઈમેલ વેરિફાઈ કરો (Verify Email)</a>
      </div>
    </div>
    <div class="footer">
      &copy; 2026 ગુજરાત રાજ્ય ડેટા કેન્દ્ર (GSDC) | Digital Governance
    </div>
  </div>
</body>
</html>
HTML;

        return self::dispatch($recipientEmail, $recipientName, $subject, $htmlBody, [
            'type' => 'email_verification',
            'link' => $verifyLink,
            'otp' => $otp
        ]);
    }

    /**
     * Dispatch email through configured mailer (SMTP, mail, or mock)
     */
    private static function dispatch(string $toEmail, string $toName, string $subject, string $htmlBody, array $meta = []): array {
        $mailer = strtolower((string)env('MAIL_MAILER', 'mock'));
        $fromEmail = (string)env('MAIL_FROM_ADDRESS', 'noreply@smartseva.gujarat.gov.in');
        $fromName = (string)env('MAIL_FROM_NAME', 'Smart Seva Portal');

        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        // Always save latest email to dev inspection log for seamless local testing
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'to' => $toEmail,
            'recipient_name' => $toName,
            'subject' => $subject,
            'meta' => $meta
        ];
        @file_put_contents($logDir . '/last_email.json', json_encode($logEntry, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        @file_put_contents($logDir . '/mail_audit.log', sprintf(
            "[%s] [MAIL] To: %s | Subject: %s | Type: %s | Link: %s\n",
            date('Y-m-d H:i:s'),
            $toEmail,
            $subject,
            $meta['type'] ?? 'general',
            $meta['link'] ?? 'N/A'
        ), FILE_APPEND);

        if ($mailer === 'mock' || $mailer === 'log' || env('MAIL_MOCK_DELIVERY', false) === true) {
            return [
                'success' => true,
                'provider' => 'mock',
                'message' => 'Email logged successfully in development mock mode.',
                'link' => $meta['link'] ?? null
            ];
        }

        if ($mailer === 'smtp') {
            return self::sendViaSmtp($toEmail, $toName, $subject, $htmlBody, $fromEmail, $fromName);
        }

        // Fallback to PHP native mail()
        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
        $headers .= "Reply-To: {$fromEmail}\r\n";

        $sent = @mail($toEmail, $subject, $htmlBody, $headers);
        return [
            'success' => $sent,
            'provider' => 'php_mail',
            'error' => $sent ? null : 'Native mail() function returned false.'
        ];
    }

    /**
     * Native lightweight SMTP client with STARTTLS support
     */
    private static function sendViaSmtp(string $toEmail, string $toName, string $subject, string $htmlBody, string $fromEmail, string $fromName): array {
        $host = (string)env('MAIL_HOST', '');
        $port = (int)env('MAIL_PORT', 587);
        $user = (string)env('MAIL_USERNAME', '');
        $pass = (string)env('MAIL_PASSWORD', '');
        $encryption = strtolower((string)env('MAIL_ENCRYPTION', 'tls'));

        if (empty($host)) {
            return ['success' => false, 'provider' => 'smtp', 'error' => 'MAIL_HOST is not configured'];
        }

        $timeout = 10;
        $socket = @fsockopen(($encryption === 'ssl' ? 'ssl://' : '') . $host, $port, $errno, $errstr, $timeout);

        if (!$socket) {
            return ['success' => false, 'provider' => 'smtp', 'error' => "SMTP connect failed: {$errstr} ({$errno})"];
        }

        $read = function() use ($socket) {
            $data = '';
            while ($str = fgets($socket, 515)) {
                $data .= $str;
                if (substr($str, 3, 1) === ' ') break;
            }
            return $data;
        };

        $write = function(string $cmd) use ($socket) {
            fputs($socket, $cmd . "\r\n");
        };

        $resp = $read();

        $write("EHLO " . gethostname());
        $resp = $read();

        if ($encryption === 'tls') {
            $write("STARTTLS");
            $resp = $read();
            if (!str_starts_with($resp, '220')) {
                fclose($socket);
                return ['success' => false, 'provider' => 'smtp', 'error' => 'STARTTLS failed: ' . $resp];
            }
            stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            $write("EHLO " . gethostname());
            $resp = $read();
        }

        if (!empty($user) && !empty($pass)) {
            $write("AUTH LOGIN");
            $read();
            $write(base64_encode($user));
            $read();
            $write(base64_encode($pass));
            $resp = $read();
            if (!str_starts_with($resp, '235')) {
                fclose($socket);
                return ['success' => false, 'provider' => 'smtp', 'error' => 'SMTP Authentication failed'];
            }
        }

        $write("MAIL FROM: <{$fromEmail}>");
        $read();
        $write("RCPT TO: <{$toEmail}>");
        $read();
        $write("DATA");
        $read();

        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
        $headers .= "To: {$toName} <{$toEmail}>\r\n";
        $headers .= "Subject: {$subject}\r\n";

        $message = $headers . "\r\n" . $htmlBody . "\r\n.\r\n";
        $write($message);
        $resp = $read();

        $write("QUIT");
        fclose($socket);

        return [
            'success' => str_starts_with($resp, '250'),
            'provider' => 'smtp',
            'error' => str_starts_with($resp, '250') ? null : 'SMTP Data error: ' . $resp
        ];
    }
}
