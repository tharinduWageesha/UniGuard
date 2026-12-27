<?php
/**
 * UniGuard Communication Service (Email + Phone/SMS)
 * 100% Pure Vanilla PHP + PDO + Native Sockets / cURL (Zero Frameworks).
 *
 * Supports:
 *  - Real SMTP Email (Gmail App Password / TLS STARTTLS / SSL) OR built-in Sandbox Log Mode
 *  - Real SMS via Notify.lk, Text.lk (Sri Lanka), or Twilio REST API OR built-in Sandbox Log Mode
 *  - Automatic MySQL audit trail in `communication_logs`
 *  - All 5 core workflows:
 *      1. Email + SMS OTP (Forgot Password / Account Verification)
 *      2. Visitor Pass Approval (Email + SMS with Pass ID & Date)
 *      3. Critical Incident Escalation (Instant Email + SMS to CSO / OIC)
 *      4. Night Vehicle Pass Approved / Rejected (Email + SMS to Student / Staff)
 *      5. New OIC / JSO Account Created (Welcome Email with Credentials + SMS)
 */
class CommunicationService
{
    private $db;
    private $settings = null;

    public function __construct($db)
    {
        $this->db = $db;
        $this->ensureLogsTable();
    }

    private function ensureLogsTable()
    {
        if (!$this->db) return;
        try {
            $this->db->exec("
                CREATE TABLE IF NOT EXISTS `communication_logs` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `channel` VARCHAR(16) NOT NULL,
                    `event_type` VARCHAR(48) NOT NULL,
                    `recipient` VARCHAR(180) NOT NULL,
                    `recipient_name` VARCHAR(150) DEFAULT NULL,
                    `subject` VARCHAR(255) DEFAULT NULL,
                    `body` TEXT NOT NULL,
                    `provider` VARCHAR(40) NOT NULL DEFAULT 'sandbox',
                    `status` VARCHAR(32) NOT NULL DEFAULT 'sandbox_logged',
                    `error_message` TEXT DEFAULT NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    INDEX `idx_comm_created` (`created_at`),
                    INDEX `idx_comm_channel` (`channel`, `event_type`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
            ");
        } catch (Exception $e) {
            // Non-fatal
        }
    }

    /**
     * Load Email & SMS settings from `system_settings` with safe defaults.
     */
    public function getSettings($forceReload = false)
    {
        if ($this->settings !== null && !$forceReload) {
            return $this->settings;
        }

        $defaults = [
            'systemName'     => 'UniGuard Security Management System',
            'supportEmail'   => 'admin@uniguard.lk',
            'emailIncidents' => true,
            'emailEnabled'   => true,
            'smtpHost'       => 'smtp.gmail.com',
            'smtpPort'       => '587',
            'smtpUser'       => '',
            'smtpPass'       => '',
            'smtpFromEmail'  => 'noreply@uniguard.lk',
            'smtpFromName'   => 'UniGuard Security - University of Colombo',
            'smsEnabled'     => true,
            'smsProvider'    => 'sandbox', // 'sandbox' | 'notify_lk' | 'text_lk' | 'twilio'
            'smsUserId'      => '',        // Notify.lk user_id OR Twilio Account SID
            'smsApiKey'      => '',        // Notify.lk / Text.lk API key OR Twilio Auth Token
            'smsSenderId'    => 'UniGuard',// Notify.lk / Text.lk sender_id OR Twilio From number
        ];

        try {
            $stmt = $this->db->query("SELECT setting_key, setting_value FROM `system_settings`");
            if ($stmt) {
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $k = $row['setting_key'];
                    if (array_key_exists($k, $defaults)) {
                        $decoded = json_decode($row['setting_value'], true);
                        $defaults[$k] = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $row['setting_value'];
                    }
                }
            }
        } catch (Exception $e) {
        }

        // Allow optional environment variable overrides
        if (empty($defaults['smtpUser']) && getenv('UNIGUARD_SMTP_USER')) {
            $defaults['smtpUser'] = getenv('UNIGUARD_SMTP_USER');
        }
        if (empty($defaults['smtpPass']) && getenv('UNIGUARD_SMTP_PASS')) {
            $defaults['smtpPass'] = getenv('UNIGUARD_SMTP_PASS');
        }

        $this->settings = $defaults;
        return $this->settings;
    }

    /**
     * Normalize Sri Lankan or international phone numbers cleanly.
     */
    public function normalizePhone($raw)
    {
        $digits = preg_replace('/[^0-9+]/', '', trim((string)$raw));
        if ($digits === '') return '';
        if (strpos($digits, '+') === 0) {
            return ltrim($digits, '+');
        }
        if (strpos($digits, '00') === 0) {
            return substr($digits, 2);
        }
        // Sri Lankan local format: 07XXXXXXXX -> 947XXXXXXXX
        if (preg_match('/^0([1-9]\d{8})$/', $digits, $m)) {
            return '94' . $m[1];
        }
        if (preg_match('/^([1-9]\d{8})$/', $digits, $m)) {
            return '94' . $m[1];
        }
        return $digits;
    }

    public function maskPhone($raw)
    {
        $clean = preg_replace('/[^0-9+]/', '', trim((string)$raw));
        $len = strlen($clean);
        if ($len < 5) return $clean;
        return substr($clean, 0, 3) . str_repeat('*', max(2, $len - 6)) . substr($clean, -3);
    }

    public function maskEmail($email)
    {
        $parts = explode('@', trim((string)$email));
        if (count($parts) !== 2) return $email;
        $u = $parts[0];
        $keep = min(2, strlen($u));
        return substr($u, 0, $keep) . str_repeat('*', max(3, strlen($u) - $keep)) . '@' . $parts[1];
    }

    /**
     * Low-level Email Sender: Pure PHP SMTP (TLS/STARTTLS) with automatic Sandbox fallback.
     */
    public function sendEmail($toEmail, $subject, $htmlBody, $plainBody = '', $eventType = 'general', $recipientName = '')
    {
        $toEmail = trim((string)$toEmail);
        if ($toEmail === '' || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'status' => 'skipped', 'provider' => 'none', 'error' => 'Invalid email address'];
        }

        $cfg = $this->getSettings();
        if (empty($cfg['emailEnabled'])) {
            return ['ok' => false, 'status' => 'disabled', 'provider' => 'none', 'error' => 'Email service disabled'];
        }

        if ($plainBody === '') {
            $plainBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</tr>', '</li>'], "\n", $htmlBody)));
        }

        $smtpHost = trim((string)($cfg['smtpHost'] ?? ''));
        $smtpPort = intval($cfg['smtpPort'] ?? 587) ?: 587;
        $smtpUser = trim((string)($cfg['smtpUser'] ?? ''));
        $smtpPass = trim((string)($cfg['smtpPass'] ?? ''));
        $fromEmail = trim((string)($cfg['smtpFromEmail'] ?? '')) ?: ($smtpUser ?: 'noreply@uniguard.lk');
        $fromName  = trim((string)($cfg['smtpFromName'] ?? 'UniGuard Security'));

        // Sandbox Mode when SMTP credentials are not configured yet
        if ($smtpHost === '' || $smtpUser === '' || $smtpPass === '') {
            $this->logMessage('email', $eventType, $toEmail, $recipientName, $subject, $plainBody, 'sandbox', 'sandbox_logged', null);
            return [
                'ok'       => true,
                'status'   => 'sandbox_logged',
                'provider' => 'sandbox',
                'error'    => null,
            ];
        }

        $err = null;
        $sent = $this->smtpDeliver($smtpHost, $smtpPort, $smtpUser, $smtpPass, $fromEmail, $fromName, $toEmail, $subject, $htmlBody, $plainBody, $err);
        $status = $sent ? 'sent' : 'failed';

        $this->logMessage('email', $eventType, $toEmail, $recipientName, $subject, $plainBody, 'smtp', $status, $err);

        return [
            'ok'       => $sent,
            'status'   => $status,
            'provider' => 'smtp',
            'error'    => $err,
        ];
    }

    /**
     * Pure-PHP RFC 5321 SMTP Client (Supports Port 587 STARTTLS & Port 465 SSL).
     */
    private function smtpDeliver($host, $port, $user, $pass, $fromEmail, $fromName, $toEmail, $subject, $htmlBody, $plainBody, &$errorMsg)
    {
        $timeout = 10;
        $transport = ($port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ]);

        $fp = @stream_socket_client($transport, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        if (!$fp) {
            $errorMsg = "SMTP connect failed: {$errstr} ({$errno})";
            return false;
        }
        stream_set_timeout($fp, $timeout);

        $read = function () use ($fp) {
            $resp = '';
            while ($line = fgets($fp, 515)) {
                $resp .= $line;
                if (isset($line[3]) && $line[3] === ' ') break;
            }
            return $resp;
        };

        $cmd = function ($command, $expectCode) use ($fp, $read, &$errorMsg) {
            fwrite($fp, $command . "\r\n");
            $r = $read();
            if (strpos($r, (string)$expectCode) !== 0) {
                $errorMsg = "SMTP error on command: " . trim($r);
                return false;
            }
            return true;
        };

        $greeting = $read();
        if (strpos($greeting, '220') !== 0) {
            $errorMsg = "SMTP greeting error: " . trim($greeting);
            fclose($fp);
            return false;
        }

        $ehloHost = $_SERVER['SERVER_NAME'] ?? 'localhost';
        if (!$cmd("EHLO {$ehloHost}", 250)) {
            fclose($fp);
            return false;
        }

        if ($port !== 465) {
            if ($cmd('STARTTLS', 220)) {
                $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if (!$crypto) {
                    $errorMsg = 'SMTP STARTTLS handshake failed.';
                    fclose($fp);
                    return false;
                }
                if (!$cmd("EHLO {$ehloHost}", 250)) {
                    fclose($fp);
                    return false;
                }
            }
        }

        if (!$cmd('AUTH LOGIN', 334)
            || !$cmd(base64_encode($user), 334)
            || !$cmd(base64_encode($pass), 235)
        ) {
            fclose($fp);
            return false;
        }

        if (!$cmd("MAIL FROM:<{$fromEmail}>", 250)
            || !$cmd("RCPT TO:<{$toEmail}>", 250)
            || !$cmd('DATA', 354)
        ) {
            fclose($fp);
            return false;
        }

        $boundary = 'ug_mime_' . bin2hex(random_bytes(8));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $safeFromName   = str_replace(["\r", "\n", '"'], '', $fromName);

        $headers  = "From: \"{$safeFromName}\" <{$fromEmail}>\r\n";
        $headers .= "To: <{$toEmail}>\r\n";
        $headers .= "Subject: {$encodedSubject}\r\n";
        $headers .= "Date: " . date('r') . "\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n\r\n";

        $body  = "--{$boundary}\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($plainBody)) . "\r\n";
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
        $body .= "--{$boundary}--\r\n.";

        fwrite($fp, $headers . $body . "\r\n");
        $dataResp = $read();
        fwrite($fp, "QUIT\r\n");
        fclose($fp);

        if (strpos($dataResp, '250') !== 0) {
            $errorMsg = "SMTP DATA rejected: " . trim($dataResp);
            return false;
        }
        return true;
    }

    /**
     * Low-level Phone/SMS Sender: Notify.lk, Text.lk, Twilio (pure PHP cURL), or Sandbox mode.
     */
    public function sendSms($toPhone, $message, $eventType = 'general', $recipientName = '')
    {
        $normalized = $this->normalizePhone($toPhone);
        if ($normalized === '' || strlen($normalized) < 9) {
            return ['ok' => false, 'status' => 'skipped', 'provider' => 'none', 'error' => 'Invalid phone number'];
        }

        $cfg = $this->getSettings();
        if (empty($cfg['smsEnabled'])) {
            return ['ok' => false, 'status' => 'disabled', 'provider' => 'none', 'error' => 'SMS service disabled'];
        }

        $provider = strtolower(trim((string)($cfg['smsProvider'] ?? 'sandbox')));
        $userId   = trim((string)($cfg['smsUserId'] ?? ''));
        $apiKey   = trim((string)($cfg['smsApiKey'] ?? ''));
        $senderId = trim((string)($cfg['smsSenderId'] ?? 'UniGuard')) ?: 'UniGuard';

        // Sandbox Mode when provider is sandbox or API credentials are blank
        if ($provider === 'sandbox' || $apiKey === '' || !function_exists('curl_init')) {
            $this->logMessage('sms', $eventType, '+' . $normalized, $recipientName, null, $message, 'sandbox', 'sandbox_logged', null);
            return [
                'ok'       => true,
                'status'   => 'sandbox_logged',
                'provider' => 'sandbox',
                'phone'    => '+' . $normalized,
                'error'    => null,
            ];
        }

        $ok = false;
        $err = null;

        if ($provider === 'notify_lk') {
            // Sri Lanka Notify.lk API: https://app.notify.lk/api/v1/send
            $post = http_build_query([
                'user_id'   => $userId,
                'api_key'   => $apiKey,
                'sender_id' => $senderId,
                'to'        => $normalized,
                'message'   => $message,
            ]);
            $res = $this->curlPost('https://app.notify.lk/api/v1/send', $post, ['Content-Type: application/x-www-form-urlencoded']);
            $json = json_decode($res['body'], true);
            $ok = ($res['http_code'] >= 200 && $res['http_code'] < 300 && (($json['status'] ?? '') === 'success'));
            if (!$ok) $err = $res['error'] ?: ($json['data'] ?? $res['body'] ?: 'Notify.lk delivery error');
        } elseif ($provider === 'text_lk') {
            // Sri Lanka Text.lk API: https://app.text.lk/api/v3/sms/send
            $payload = json_encode([
                'recipient' => $normalized,
                'sender_id' => $senderId,
                'type'      => 'plain',
                'message'   => $message,
            ]);
            $res = $this->curlPost('https://app.text.lk/api/v3/sms/send', $payload, [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ]);
            $json = json_decode($res['body'], true);
            $ok = ($res['http_code'] >= 200 && $res['http_code'] < 300 && (($json['status'] ?? '') === 'success'));
            if (!$ok) $err = $res['error'] ?: ($json['message'] ?? $res['body'] ?: 'Text.lk delivery error');
        } elseif ($provider === 'twilio') {
            // Twilio REST API
            $url = "https://api.twilio.com/2010-04-01/Accounts/" . urlencode($userId) . "/Messages.json";
            $post = http_build_query([
                'From' => $senderId,
                'To'   => '+' . $normalized,
                'Body' => $message,
            ]);
            $res = $this->curlPost($url, $post, ['Content-Type: application/x-www-form-urlencoded'], "{$userId}:{$apiKey}");
            $json = json_decode($res['body'], true);
            $ok = ($res['http_code'] >= 200 && $res['http_code'] < 300 && !empty($json['sid']));
            if (!$ok) $err = $res['error'] ?: ($json['message'] ?? $res['body'] ?: 'Twilio delivery error');
        } else {
            $err = "Unsupported SMS provider: {$provider}";
        }

        $status = $ok ? 'sent' : 'failed';
        $this->logMessage('sms', $eventType, '+' . $normalized, $recipientName, null, $message, $provider, $status, $err);

        return [
            'ok'       => $ok,
            'status'   => $status,
            'provider' => $provider,
            'phone'    => '+' . $normalized,
            'error'    => $err,
        ];
    }

    private function curlPost($url, $body, $headers = [], $basicAuth = null)
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 12,
        ];
        if ($basicAuth !== null) {
            $opts[CURLOPT_USERPWD] = $basicAuth;
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return ['http_code' => $httpCode, 'body' => (string)$resp, 'error' => $err ?: null];
    }

    private function logMessage($channel, $eventType, $recipient, $recipientName, $subject, $body, $provider, $status, $error)
    {
        try {
            $stmt = $this->db->prepare("
                INSERT INTO `communication_logs`
                    (`channel`, `event_type`, `recipient`, `recipient_name`, `subject`, `body`, `provider`, `status`, `error_message`)
                VALUES
                    (:ch, :ev, :rec, :rname, :sub, :body, :prov, :st, :err)
            ");
            $stmt->execute([
                ':ch'    => $channel,
                ':ev'    => $eventType,
                ':rec'   => $recipient,
                ':rname' => $recipientName ?: null,
                ':sub'   => $subject,
                ':body'  => $body,
                ':prov'  => $provider,
                ':st'    => $status,
                ':err'   => $error,
            ]);
        } catch (Exception $e) {
        }
    }

    public function getRecentLogs($limit = 30, $channel = '')
    {
        $limit = max(1, min(100, intval($limit)));
        $sql = "SELECT * FROM `communication_logs`";
        $params = [];
        if ($channel === 'email' || $channel === 'sms') {
            $sql .= " WHERE channel = ?";
            $params[] = $channel;
        }
        $sql .= " ORDER BY id DESC LIMIT {$limit}";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Clean Branded HTML Email Wrapper
     */
    private function wrapHtml($title, $greeting, $contentHtml, $footerNote = 'University of Colombo — UniGuard Security Management System')
    {
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeGreet = htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8');
        $safeFoot  = htmlspecialchars($footerNote, ENT_QUOTES, 'UTF-8');
        return "<!DOCTYPE html><html><body style=\"margin:0;padding:24px;background:#f4f6f9;font-family:Inter,Arial,sans-serif;color:#1e293b;\">"
            . "<div style=\"max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;\">"
            . "<div style=\"background:#0f172a;color:#ffffff;padding:18px 24px;\">"
            . "<div style=\"font-size:12px;letter-spacing:1px;color:#93c5fd;font-weight:700;\">UNIGUARD SECURITY</div>"
            . "<h2 style=\"margin:4px 0 0;font-size:18px;font-weight:700;\">{$safeTitle}</h2>"
            . "</div>"
            . "<div style=\"padding:22px 24px;font-size:14px;line-height:1.6;\">"
            . "<p style=\"margin:0 0 12px;\">Dear <strong>{$safeGreet}</strong>,</p>"
            . $contentHtml
            . "</div>"
            . "<div style=\"padding:14px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;\">{$safeFoot}</div>"
            . "</div></body></html>";
    }

    /* =====================================================================
       FEATURE 1: EMAIL + SMS OTP (FORGOT PASSWORD / ACCOUNT VERIFICATION)
       ===================================================================== */
    public function sendOtp($email, $phone, $recipientName, $otpCode, $channel = 'both')
    {
        $channel = strtolower(trim((string)$channel));
        if (!in_array($channel, ['both', 'email', 'sms'], true)) {
            $channel = 'both';
        }

        $res = ['email' => null, 'sms' => null];
        $name = $recipientName ?: 'UniGuard User';

        if (($channel === 'both' || $channel === 'email') && !empty($email)) {
            $subject = "UniGuard Verification Code: {$otpCode}";
            $html = $this->wrapHtml(
                'Password Reset Verification Code',
                $name,
                "<p style=\"margin:0 0 14px;\">Use the 6-digit verification code below to reset your UniGuard password. This code expires in <strong>10 minutes</strong>.</p>"
                . "<div style=\"text-align:center;margin:18px 0;padding:16px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;font-size:28px;font-weight:800;letter-spacing:8px;color:#1e40af;\">{$otpCode}</div>"
                . "<p style=\"margin:0;font-size:12.5px;color:#64748b;\">If you did not request this code, please ignore this message or contact Campus Security Support.</p>"
            );
            $plain = "Hello {$name},\n\nYour UniGuard 6-digit verification code (OTP) is: {$otpCode}\nValid for 10 minutes.\n\nIf you did not request this, please ignore this email.";
            $res['email'] = $this->sendEmail($email, $subject, $html, $plain, 'otp', $name);
        }

        if (($channel === 'both' || $channel === 'sms') && !empty($phone)) {
            $smsText = "UniGuard OTP: {$otpCode}. Valid for 10 mins. Do not share this code with anyone.";
            $res['sms'] = $this->sendSms($phone, $smsText, 'otp', $name);
        }

        return $res;
    }

    /* =====================================================================
       FEATURE 2: VISITOR PASS APPROVAL -> EMAIL + SMS WITH PASS ID & DATE
       ===================================================================== */
    public function sendVisitorPassApproval($visitor, $issuedBy = 'Sector OIC')
    {
        $name    = trim((string)($visitor['full_name'] ?? 'Visitor'));
        $email   = trim((string)($visitor['email'] ?? ''));
        $phone   = trim((string)($visitor['contact_phone'] ?? ''));
        $refNo   = trim((string)($visitor['ref_no'] ?? ('VP-' . ($visitor['id'] ?? ''))));
        $vDate   = trim((string)($visitor['visit_date'] ?? date('Y-m-d')));
        $vTime   = trim((string)($visitor['visit_time'] ?? ''));
        $dept    = trim((string)($visitor['department'] ?? 'University Campus'));
        $vehicle = trim((string)($visitor['vehicle_no'] ?? 'None'));

        $res = ['email' => null, 'sms' => null];

        if ($email !== '') {
            $subject = "UniGuard Visitor Pass Approved: {$refNo}";
            $safeRef  = htmlspecialchars($refNo, ENT_QUOTES, 'UTF-8');
            $safeDate = htmlspecialchars($vDate . ($vTime ? " at {$vTime}" : ''), ENT_QUOTES, 'UTF-8');
            $safeDept = htmlspecialchars($dept, ENT_QUOTES, 'UTF-8');
            $safeVeh  = htmlspecialchars($vehicle, ENT_QUOTES, 'UTF-8');
            $safeBy   = htmlspecialchars($issuedBy, ENT_QUOTES, 'UTF-8');

            $html = $this->wrapHtml(
                'Visitor Gate Pass Approved',
                $name,
                "<p style=\"margin:0 0 14px;\">Your University of Colombo campus visitor request has been <strong>approved</strong> and your digital gate pass is ready.</p>"
                . "<table style=\"width:100%;border-collapse:collapse;margin:14px 0;font-size:13.5px;\">"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Pass ID</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#1e40af;\">{$safeRef}</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Visit Date &amp; Time</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;font-weight:600;\">{$safeDate}</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Host Department</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;\">{$safeDept}</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Vehicle No</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;\">{$safeVeh}</td></tr>"
                . "<tr><td style=\"padding:8px;color:#64748b;\">Issued By</td><td style=\"padding:8px;\">{$safeBy}</td></tr>"
                . "</table>"
                . "<p style=\"margin:0;font-size:13px;color:#475569;\">Please present your Pass ID (<strong>{$safeRef}</strong>) and NIC at the campus entrance gate for verification.</p>"
            );
            $plain = "Dear {$name},\n\nYour UniGuard Visitor Pass ({$refNo}) has been APPROVED.\nDate: {$vDate} {$vTime}\nDepartment: {$dept}\nVehicle: {$vehicle}\n\nPlease show Pass ID {$refNo} and your NIC at the campus gate.";
            $res['email'] = $this->sendEmail($email, $subject, $html, $plain, 'visitor_pass', $name);
        }

        if ($phone !== '') {
            $smsText = "UniGuard: Visitor Pass {$refNo} APPROVED for {$vDate}" . ($vTime ? " {$vTime}" : '') . " ({$dept}). Show Pass ID & NIC at gate.";
            $res['sms'] = $this->sendSms($phone, $smsText, 'visitor_pass', $name);
        }

        return $res;
    }

    /* =====================================================================
       FEATURE 3: CRITICAL INCIDENT ESCALATION -> INSTANT EMAIL + SMS TO CSO/OIC
       ===================================================================== */
    public function sendCriticalIncidentAlert($incident, $escalatedBy = 'Sector OIC', $remarks = '', $notifyOicToo = false)
    {
        $cfg = $this->getSettings();
        if (isset($cfg['emailIncidents']) && !$cfg['emailIncidents'] && empty($cfg['smsEnabled'])) {
            return ['notified' => 0, 'results' => []];
        }

        $code   = trim((string)($incident['code'] ?? ('INC-' . ($incident['id'] ?? ''))));
        $type   = trim((string)($incident['type'] ?? 'Security Incident'));
        $sector = trim((string)($incident['sector'] ?? 'Campus'));
        $loc    = trim((string)($incident['location'] ?? $sector));
        $desc   = trim((string)($incident['description'] ?? ''));

        $recipients = [];

        // Always notify all active CSOs
        try {
            $stmt = $this->db->query("SELECT fname, lname, email, phone FROM csos WHERE LOWER(IFNULL(status,'active')) != 'deactivated'");
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $cso) {
                $recipients[] = [
                    'name'  => trim(($cso['fname'] ?? '') . ' ' . ($cso['lname'] ?? '')) ?: 'Chief Security Officer',
                    'role'  => 'CSO',
                    'email' => trim((string)($cso['email'] ?? '')),
                    'phone' => trim((string)($cso['phone'] ?? '')),
                ];
            }
        } catch (Exception $e) {}

        // Optionally notify the assigned sector OIC (e.g. when a JSO directly files a Critical incident)
        if ($notifyOicToo && $sector !== '') {
            try {
                $stmt = $this->db->prepare("SELECT fname, lname, email, phone FROM oics WHERE LOWER(IFNULL(status,'active')) != 'deactivated' AND LOWER(TRIM(IFNULL(assigned_sector,''))) = LOWER(?)");
                $stmt->execute([$sector]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $oic) {
                    $recipients[] = [
                        'name'  => trim(($oic['fname'] ?? '') . ' ' . ($oic['lname'] ?? '')) ?: 'Sector OIC',
                        'role'  => 'OIC',
                        'email' => trim((string)($oic['email'] ?? '')),
                        'phone' => trim((string)($oic['phone'] ?? '')),
                    ];
                }
            } catch (Exception $e) {}
        }

        $results = [];
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $safeType = htmlspecialchars($type, ENT_QUOTES, 'UTF-8');
        $safeLoc  = htmlspecialchars("{$sector} — {$loc}", ENT_QUOTES, 'UTF-8');
        $safeBy   = htmlspecialchars($escalatedBy, ENT_QUOTES, 'UTF-8');
        $safeRem  = htmlspecialchars($remarks ?: $desc ?: 'Immediate command review requested.', ENT_QUOTES, 'UTF-8');

        foreach ($recipients as $r) {
            $entry = ['recipient' => $r['name'], 'role' => $r['role'], 'email' => null, 'sms' => null];

            if (!empty($cfg['emailIncidents']) && $r['email'] !== '') {
                $subject = "[CRITICAL] Incident Escalated: {$code} — {$type}";
                $html = $this->wrapHtml(
                    "Critical Security Incident: {$code}",
                    $r['name'],
                    "<div style=\"padding:10px 14px;background:#fef2f2;border:1px solid #fecaca;border-radius:6px;color:#991b1b;font-weight:600;margin-bottom:14px;\">Immediate attention required — Critical incident escalated by {$safeBy}.</div>"
                    . "<table style=\"width:100%;border-collapse:collapse;margin:10px 0;font-size:13.5px;\">"
                    . "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Incident Code</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#b91c1c;\">{$safeCode}</td></tr>"
                    . "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Incident Type</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;font-weight:600;\">{$safeType}</td></tr>"
                    . "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Location</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;\">{$safeLoc}</td></tr>"
                    . "<tr><td style=\"padding:7px 8px;color:#64748b;\">Remarks</td><td style=\"padding:7px 8px;\">{$safeRem}</td></tr>"
                    . "</table>"
                    . "<p style=\"margin:12px 0 0;font-size:13px;\">Log in to the UniGuard portal immediately to review evidence and coordinate response.</p>"
                );
                $plain = "[CRITICAL] UniGuard Incident {$code}: {$type} at {$sector} ({$loc}). Escalated by {$escalatedBy}. Remarks: " . ($remarks ?: $desc);
                $entry['email'] = $this->sendEmail($r['email'], $subject, $html, $plain, 'critical_incident', $r['name']);
            }

            if ($r['phone'] !== '') {
                $smsText = "UNIGUARD CRITICAL: {$code} ({$type}) at {$sector}. Escalated by {$escalatedBy}. Check portal immediately.";
                $entry['sms'] = $this->sendSms($r['phone'], $smsText, 'critical_incident', $r['name']);
            }

            $results[] = $entry;
        }

        return ['notified' => count($results), 'results' => $results];
    }

    /* =====================================================================
       FEATURE 4: NIGHT VEHICLE PASS APPROVED / REJECTED -> EMAIL + SMS
       ===================================================================== */
    public function sendNightVehiclePassDecision($pass, $status, $reviewerName = 'Sector OIC', $remarks = '')
    {
        $name   = trim((string)($pass['requester_name'] ?? 'Applicant'));
        $email  = trim((string)($pass['requester_email'] ?? ''));
        $phone  = trim((string)($pass['requester_phone'] ?? ''));
        $code   = trim((string)($pass['pass_code'] ?? ''));
        $plate  = trim((string)($pass['vehicle_number'] ?? ''));
        $sector = trim((string)($pass['sector'] ?? 'Campus'));
        $expiry = trim((string)($pass['expire_date'] ?? ''));
        $isApproved = (strcasecmp($status, 'Approved') === 0);

        $res = ['email' => null, 'sms' => null];

        if ($email !== '') {
            $subject = $isApproved
                ? "UniGuard Night Vehicle Pass Approved: {$plate} ({$code})"
                : "UniGuard Night Vehicle Pass Rejected: {$plate} ({$code})";

            $badgeBg = $isApproved ? '#dcfce7' : '#fee2e2';
            $badgeFg = $isApproved ? '#166534' : '#991b1b';
            $badgeTx = $isApproved ? 'APPROVED — GATE ACCESS ACTIVE' : 'REJECTED';

            $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
            $safePlt  = htmlspecialchars($plate, ENT_QUOTES, 'UTF-8');
            $safeSec  = htmlspecialchars($sector, ENT_QUOTES, 'UTF-8');
            $safeExp  = htmlspecialchars($expiry ?: 'Per pass schedule', ENT_QUOTES, 'UTF-8');
            $safeRem  = htmlspecialchars($remarks ?: ($isApproved ? 'Present your vehicle pass barcode at the gate.' : 'Application declined by sector OIC.'), ENT_QUOTES, 'UTF-8');

            $html = $this->wrapHtml(
                'Night Vehicle Pass ' . ($isApproved ? 'Approved' : 'Rejected'),
                $name,
                "<div style=\"display:inline-block;padding:6px 12px;border-radius:5px;background:{$badgeBg};color:{$badgeFg};font-weight:700;font-size:12px;margin-bottom:14px;\">{$badgeTx}</div>"
                . "<table style=\"width:100%;border-collapse:collapse;margin:10px 0;font-size:13.5px;\">"
                . "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Pass Code</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;font-weight:700;\">{$safeCode}</td></tr>"
                . "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Vehicle Plate</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#1e40af;\">{$safePlt}</td></tr>"
                . "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Sector</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;\">{$safeSec}</td></tr>"
                . ($isApproved ? "<tr><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Valid Until</td><td style=\"padding:7px 8px;border-bottom:1px solid #f1f5f9;\">{$safeExp}</td></tr>" : '')
                . "<tr><td style=\"padding:7px 8px;color:#64748b;\">OIC Remarks</td><td style=\"padding:7px 8px;\">{$safeRem}</td></tr>"
                . "</table>"
            );
            $plain = "Dear {$name},\n\nYour Night Vehicle Pass ({$code}) for {$plate} has been " . strtoupper($status) . ".\n"
                . ($isApproved ? "Valid until: {$expiry}\n" : '')
                . "Remarks: " . ($remarks ?: 'None');
            $res['email'] = $this->sendEmail($email, $subject, $html, $plain, 'night_vehicle_pass', $name);
        }

        if ($phone !== '') {
            $smsText = $isApproved
                ? "UniGuard: Night Vehicle Pass {$code} for {$plate} APPROVED" . ($expiry ? " (valid until {$expiry})" : '') . ". Present barcode at gate."
                : "UniGuard: Night Vehicle Pass {$code} for {$plate} REJECTED." . ($remarks ? " Reason: " . substr($remarks, 0, 70) : '');
            $res['sms'] = $this->sendSms($phone, $smsText, 'night_vehicle_pass', $name);
        }

        return $res;
    }

    /* =====================================================================
       FEATURE 5: NEW OIC / JSO ACCOUNT CREATED -> WELCOME EMAIL (+ SMS)
       ===================================================================== */
    public function sendOfficerWelcomeEmail($email, $phone, $fullName, $roleLabel, $plainPassword, $sector = '', $badgeId = '')
    {
        $roleUpper = strtoupper(trim((string)$roleLabel));
        $loginPath = (strpos(strtolower($roleLabel), 'oic') !== false || strpos(strtolower($roleLabel), 'officer in charge') !== false)
            ? 'http://localhost/Uniguard/FrontEnd/Member1/oic/loginPage.html'
            : 'http://localhost/Uniguard/FrontEnd/Member1/jso/loginPage.html';

        $res = ['email' => null, 'sms' => null];

        if (!empty($email)) {
            $subject = "Welcome to UniGuard Security — Your {$roleUpper} Account Credentials";
            $safeRole  = htmlspecialchars($roleUpper, ENT_QUOTES, 'UTF-8');
            $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
            $safePwd   = htmlspecialchars($plainPassword, ENT_QUOTES, 'UTF-8');
            $safeSec   = htmlspecialchars($sector ?: 'Assigned Sector', ENT_QUOTES, 'UTF-8');
            $safeBadge = htmlspecialchars($badgeId ?: 'Assigned on Portal', ENT_QUOTES, 'UTF-8');

            $html = $this->wrapHtml(
                "Welcome to UniGuard ({$roleUpper} Account)",
                $fullName,
                "<p style=\"margin:0 0 14px;\">Your <strong>{$safeRole}</strong> security officer account has been created on the University of Colombo UniGuard Security Portal.</p>"
                . "<table style=\"width:100%;border-collapse:collapse;margin:14px 0;font-size:13.5px;\">"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Role</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;font-weight:700;\">{$safeRole}</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Badge ID</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;\">{$safeBadge}</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Assigned Sector</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;\">{$safeSec}</td></tr>"
                . "<tr><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;color:#64748b;\">Username / Email</td><td style=\"padding:8px;border-bottom:1px solid #f1f5f9;font-weight:700;color:#1e40af;\">{$safeEmail}</td></tr>"
                . "<tr><td style=\"padding:8px;color:#64748b;\">Temporary Password</td><td style=\"padding:8px;font-family:monospace;font-weight:700;\">{$safePwd}</td></tr>"
                . "</table>"
                . "<p style=\"margin:14px 0 0;font-size:13px;\">Portal Login: <a href=\"{$loginPath}\" style=\"color:#1e40af;\">{$loginPath}</a><br>Please change your password from <strong>My Profile</strong> after signing in.</p>"
            );
            $plain = "Welcome {$fullName},\n\nYour UniGuard {$roleUpper} account is active.\nUsername: {$email}\nTemporary Password: {$plainPassword}\nSector: {$sector}\nPortal: {$loginPath}\n\nPlease change your password after your first login.";
            $res['email'] = $this->sendEmail($email, $subject, $html, $plain, 'welcome_account', $fullName);
        }

        if (!empty($phone)) {
            $smsText = "UniGuard: Your {$roleUpper} account is ready. Login: {$email} | Temp PW: {$plainPassword}. Change password after login.";
            $res['sms'] = $this->sendSms($phone, $smsText, 'welcome_account', $fullName);
        }

        return $res;
    }
}
