<?php
// Site email via Gmail SMTP (birgunjallstarfanclub@gmail.com) + OTP helpers.
// SMTP App Password is saved by the admin in Admin > Settings and stored in
// config/mail.php on the server only. Never put it in chat or in git.

function mail_config(): array {
    $defaults = [
        'from_email' => 'birgunjallstarfanclub@gmail.com',
        'from_name'  => 'Birgunj All Stars Fan Club',
        'smtp_host'  => 'smtp.gmail.com',
        'smtp_port'  => 465,
        'smtp_user'  => 'birgunjallstarfanclub@gmail.com',
        'smtp_pass'  => '',
    ];
    $file = BASE_PATH . '/config/mail.php';
    if (is_file($file)) {
        $saved = require $file;
        if (is_array($saved)) $defaults = array_merge($defaults, $saved);
    }
    return $defaults;
}

function smtp_configured(): bool {
    $c = mail_config();
    return !empty($c['smtp_pass']) && !empty($c['smtp_user']);
}

/** Send email. Uses Gmail SMTP when configured, else PHP mail() fallback. */
function send_site_email(string $to, string $subject, string $text, ?string $attachmentPath = null, string $attachmentName = 'birgunj-all-stars-fan-card.png'): bool {
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    $c = mail_config();
    $from = $c['from_email'];
    $fromName = $c['from_name'];

    if ($attachmentPath && is_file($attachmentPath)) {
        $boundary = 'bfc_' . bin2hex(random_bytes(12));
        $mime = "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
        $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n{$text}\r\n"
            . "--{$boundary}\r\nContent-Type: image/png; name=\"{$attachmentName}\"\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "Content-Disposition: attachment; filename=\"{$attachmentName}\"\r\n\r\n"
            . chunk_split(base64_encode(file_get_contents($attachmentPath)))
            . "--{$boundary}--\r\n";
    } else {
        $mime = "Content-Type: text/plain; charset=UTF-8\r\n";
        $body = $text;
    }

    if (smtp_configured()) {
        return smtp_send($c, $to, $subject, $mime, $body);
    }
    $headers = "From: {$fromName} <{$from}>\r\nMIME-Version: 1.0\r\n" . $mime;
    return @mail($to, $subject, $body, $headers);
}

function smtp_send(array $c, string $to, string $subject, string $mime, string $body): bool {
    $host = $c['smtp_host'];
    $port = (int)$c['smtp_port'];
    $remote = ($port === 465 ? 'ssl://' : '') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 20);
    if (!$fp) return false;
    stream_set_timeout($fp, 20);
    $read = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function (string $command, string $expect) use ($fp, $read): bool {
        fwrite($fp, $command . "\r\n");
        return str_starts_with($read(), $expect);
    };
    $ok = str_starts_with($read(), '220');
    $helo = preg_replace('/[^a-z0-9.\\-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost') ?: 'localhost';
    $ok = $ok && $cmd('EHLO ' . $helo, '250');
    if ($ok && $port === 587) {
        $ok = $cmd('STARTTLS', '220') && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $ok = $ok && $cmd('EHLO ' . $helo, '250');
    }
    $ok = $ok && $cmd('AUTH LOGIN', '334');
    $ok = $ok && $cmd(base64_encode($c['smtp_user']), '334');
    $ok = $ok && $cmd(base64_encode($c['smtp_pass']), '235');
    $ok = $ok && $cmd('MAIL FROM:<' . $c['from_email'] . '>', '250');
    $ok = $ok && $cmd('RCPT TO:<' . $to . '>', '250');
    $ok = $ok && $cmd('DATA', '354');
    if ($ok) {
        $headers = 'From: ' . $c['from_name'] . ' <' . $c['from_email'] . ">\r\n"
            . 'To: <' . $to . ">\r\n"
            . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n"
            . "MIME-Version: 1.0\r\n" . $mime;
        $message = $headers . "\r\n" . str_replace("\n.", "\n..", $body);
        fwrite($fp, $message . "\r\n.\r\n");
        $ok = str_starts_with($read(), '250');
    }
    fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

/** Create + email a 6-digit OTP. Stored hashed in session, 10 minute expiry. */
function otp_send(string $email, string $purpose): bool {
    $code = (string)random_int(100000, 999999);
    $_SESSION['_otp'] = [
        'hash' => password_hash($code, PASSWORD_DEFAULT),
        'email' => $email,
        'purpose' => $purpose,
        'expires' => time() + 600,
        'attempts' => 0,
    ];
    $what = $purpose === 'admin' ? 'admin login' : 'account verification';
    $text = "Namaste,\n\nYour Birgunj All Stars Fan Club {$what} code is: {$code}\n\n"
        . "This code expires in 10 minutes. If you did not request it, ignore this email.\n\n"
        . "One Club. One Family.\nBirgunj All Stars Fan Club\n";
    return send_site_email($email, 'Your verification code — Birgunj All Stars Fan Club', $text);
}

function otp_verify(string $code, string $purpose): bool {
    $otp = $_SESSION['_otp'] ?? null;
    if (!$otp || ($otp['purpose'] ?? '') !== $purpose) return false;
    if (time() > ($otp['expires'] ?? 0)) { unset($_SESSION['_otp']); return false; }
    if (($otp['attempts'] ?? 0) >= 5) { unset($_SESSION['_otp']); return false; }
    $_SESSION['_otp']['attempts'] = ($otp['attempts'] ?? 0) + 1;
    if (password_verify(trim($code), $otp['hash'])) {
        unset($_SESSION['_otp']);
        return true;
    }
    return false;
}

/** Absolute verify URL printed as QR on the member card. */
function member_verify_url(string $code, string $token): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url('verify') . '?code=' . urlencode($code) . '&t=' . urlencode($token);
}

function qr_image_url(string $data, int $size = 320): string {
    return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size
        . '&margin=8&data=' . urlencode($data);
}
