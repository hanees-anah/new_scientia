<?php
/**
 * Scientia India — Unified Inquiry & Contact Form Handler
 * Supports both AJAX (JSON) and standard HTML form POST submissions.
 * Compatible with PHP 5.6+ / PHP 7 / PHP 8.
 */

error_reporting(0);

// Configuration
$recipientEmail = 'support@scientiaindia.com';
$fromEmail      = 'tech@scientiaindia.com';
$siteTitle      = 'Scientia India';

// Gmail SMTP Emailer configuration (converted from Nodemailer Gmail transporter)
$smtpConfig = array(
    'enabled'    => true,
    'host'       => 'smtp.gmail.com',
    'port'       => 465,
    'encryption' => 'ssl', // 'ssl' (SMTPS port 465) or 'tls' (STARTTLS port 587)
    'username'   => 'marketing@anahmarketing.com',
    'password'   => 'lgyyjpszrmxwapbc',
    'timeout'    => 15
);

/**
 * Determine whether the client expects a JSON response (AJAX fetch).
 */
function isAjaxRequest() {
    $accept = isset($_SERVER['HTTP_ACCEPT']) ? $_SERVER['HTTP_ACCEPT'] : '';
    $xReq   = isset($_SERVER['HTTP_X_REQUESTED_WITH']) ? $_SERVER['HTTP_X_REQUESTED_WITH'] : '';
    return (strpos($accept, 'application/json') !== false) || (strtolower($xReq) === 'xmlhttprequest');
}

/**
 * Sanitize plain string input safely.
 */
function cleanInput($value) {
    return trim((string) $value);
}

/**
 * Compute string character length (UTF-8 aware when mbstring is enabled).
 */
function strLength($value) {
    if (function_exists('mb_strlen')) {
        return mb_strlen((string) $value, 'UTF-8');
    }
    return strlen((string) $value);
}

/**
 * Validate phone input mirroring client-side rules and maxlength="18".
 */
function validatePhone($phone, $isRequired) {
    if ($phone === '') {
        return $isRequired ? 'Phone / WhatsApp number is required' : '';
    }
    if (strLength($phone) > 18) {
        return 'Phone number cannot exceed 18 characters';
    }
    $digitsOnly = preg_replace('/[^0-9]/', '', $phone);
    if (strlen($digitsOnly) < 10) {
        return 'Phone number must contain at least 10 digits';
    }
    if (strlen($digitsOnly) > 15) {
        return 'Phone number cannot exceed 15 digits';
    }
    if (!preg_match('/^[+]?(?:[\s\-().\/]*[0-9]){10,15}[\s\-().\/]*$/', $phone)) {
        return 'Please enter a valid phone number format';
    }
    return '';
}

/**
 * Strip CR/LF and encode header display name or subject safely for UTF-8.
 */
function sanitizeHeaderValue($value) {
    return str_replace(array("\r", "\n"), '', (string) $value);
}

/**
 * Encode a MIME header value using UTF-8 Base64 when non-ASCII characters are present.
 */
function encodeMimeHeader($value) {
    $clean = sanitizeHeaderValue($value);
    if (preg_match('/[^\x20-\x7E]/', $clean)) {
        return '=?UTF-8?B?' . base64_encode($clean) . '?=';
    }
    return $clean;
}

/**
 * Read a complete SMTP response (including multi-line 250-... responses) and check expected code.
 */
function smtpExpect($socket, $expectedCodes) {
    $response = '';
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (strlen($line) < 4 || substr($line, 3, 1) === ' ') {
            break;
        }
    }
    if ($response === '') {
        return array(false, 'Empty response from SMTP server');
    }
    $code = (int) substr($response, 0, 3);
    if (!in_array($code, (array) $expectedCodes, true)) {
        return array(false, trim($response));
    }
    return array(true, trim($response));
}

/**
 * Send a command over SMTP and assert expected status code(s).
 */
function smtpCommand($socket, $command, $expectedCodes) {
    fwrite($socket, $command . "\r\n");
    return smtpExpect($socket, $expectedCodes);
}

/**
 * Send email via authenticated SMTP socket (supports TLS/STARTTLS and SSL).
 */
function sendViaSmtp($smtp, $to, $fromEmail, $fromName, $replyToEmail, $replyToName, $subject, $rawHeaders, $body) {
    $host = isset($smtp['host']) ? trim($smtp['host']) : '';
    $port = isset($smtp['port']) ? (int) $smtp['port'] : 587;
    $enc  = isset($smtp['encryption']) ? strtolower(trim($smtp['encryption'])) : 'tls';
    $user = isset($smtp['username']) ? (string) $smtp['username'] : '';
    $pass = isset($smtp['password']) ? (string) $smtp['password'] : '';
    $timeout = isset($smtp['timeout']) ? (int) $smtp['timeout'] : 15;

    if ($host === '' || $port <= 0) {
        return array('sent' => false, 'method' => 'smtp', 'error' => 'SMTP host or port is not configured.');
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno  = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout);
    if (!$socket) {
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP connection failed: {$errstr} ({$errno})");
    }
    stream_set_timeout($socket, $timeout);

    list($ok, $msg) = smtpExpect($socket, array(220));
    if (!$ok) {
        fclose($socket);
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP greeting error: {$msg}");
    }

    $rawHost    = isset($_SERVER['SERVER_NAME']) ? trim($_SERVER['SERVER_NAME']) : '';
    $serverHost = ($rawHost !== '' && !filter_var($rawHost, FILTER_VALIDATE_IP)) ? $rawHost : 'localhost';
    list($ok, $msg) = smtpCommand($socket, "EHLO {$serverHost}", array(250));
    if (!$ok) {
        fclose($socket);
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP EHLO error: {$msg}");
    }

    if ($enc === 'tls') {
        list($ok, $msg) = smtpCommand($socket, 'STARTTLS', array(220));
        if (!$ok) {
            fclose($socket);
            return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP STARTTLS error: {$msg}");
        }
        $cryptoMethod = defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')
            ? STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT
            : STREAM_CRYPTO_METHOD_TLS_CLIENT;
        if (!@stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
            fclose($socket);
            return array('sent' => false, 'method' => 'smtp', 'error' => 'Unable to negotiate TLS encryption.');
        }
        list($ok, $msg) = smtpCommand($socket, "EHLO {$serverHost}", array(250));
        if (!$ok) {
            fclose($socket);
            return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP post-TLS EHLO error: {$msg}");
        }
    }

    if ($user !== '') {
        list($ok, $msg) = smtpCommand($socket, 'AUTH LOGIN', array(334));
        if (!$ok) {
            fclose($socket);
            return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP AUTH error: {$msg}");
        }
        list($ok, $msg) = smtpCommand($socket, base64_encode($user), array(334));
        if (!$ok) {
            fclose($socket);
            return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP username error: {$msg}");
        }
        list($ok, $msg) = smtpCommand($socket, base64_encode($pass), array(235));
        if (!$ok) {
            fclose($socket);
            return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP password error: {$msg}");
        }
    }

    $envelopeFrom = ($user !== '' && filter_var($user, FILTER_VALIDATE_EMAIL)) ? $user : $fromEmail;
    list($ok, $msg) = smtpCommand($socket, "MAIL FROM:<{$envelopeFrom}>", array(250));
    if (!$ok) {
        fclose($socket);
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP MAIL FROM error: {$msg}");
    }

    list($ok, $msg) = smtpCommand($socket, "RCPT TO:<{$to}>", array(250, 251));
    if (!$ok) {
        fclose($socket);
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP RCPT TO error: {$msg}");
    }

    list($ok, $msg) = smtpCommand($socket, 'DATA', array(354));
    if (!$ok) {
        fclose($socket);
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP DATA error: {$msg}");
    }

    $encodedSubject = encodeMimeHeader($subject);
    $encodedFrom    = encodeMimeHeader($fromName) . " <{$fromEmail}>";
    $encodedReplyTo = encodeMimeHeader($replyToName) . " <{$replyToEmail}>";
    $dataPayload    = "Date: " . date('r') . "\r\n"
                    . "To: <{$to}>\r\n"
                    . "From: {$encodedFrom}\r\n"
                    . "Reply-To: {$encodedReplyTo}\r\n"
                    . "Subject: {$encodedSubject}\r\n"
                    . $rawHeaders . "\r\n"
                    . $body;

    // Normalize line endings and dot-stuff lines starting with a period
    $dataPayload = str_replace(array("\r\n", "\r"), "\n", $dataPayload);
    $dataPayload = str_replace("\n.", "\n..", $dataPayload);
    $dataPayload = str_replace("\n", "\r\n", $dataPayload);

    fwrite($socket, $dataPayload . "\r\n.\r\n");
    list($ok, $msg) = smtpExpect($socket, array(250));
    smtpCommand($socket, 'QUIT', array(221, 250));
    fclose($socket);

    if (!$ok) {
        return array('sent' => false, 'method' => 'smtp', 'error' => "SMTP message rejection: {$msg}");
    }
    return array('sent' => true, 'method' => 'smtp', 'error' => '');
}

/**
 * Send inquiry email via configured SMTP or PHP built-in mail().
 */
function dispatchInquiryEmail($smtpConfig, $to, $fromEmail, $fromName, $replyToEmail, $replyToName, $subject, $plainBody, $htmlBody) {
    $boundary = '==Scientia_' . md5(uniqid((string) mt_rand(), true));
    $mimeHeaders = "MIME-Version: 1.0\r\n"
                 . "X-Mailer: PHP/" . phpversion() . "\r\n"
                 . "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";

    $multipartBody = "--{$boundary}\r\n"
                   . "Content-Type: text/plain; charset=UTF-8\r\n"
                   . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                   . $plainBody . "\r\n\r\n"
                   . "--{$boundary}\r\n"
                   . "Content-Type: text/html; charset=UTF-8\r\n"
                   . "Content-Transfer-Encoding: 8bit\r\n\r\n"
                   . $htmlBody . "\r\n\r\n"
                   . "--{$boundary}--\r\n";

    if (!empty($smtpConfig['enabled'])) {
        return sendViaSmtp($smtpConfig, $to, $fromEmail, $fromName, $replyToEmail, $replyToName, $subject, $mimeHeaders, $multipartBody);
    }

    $encodedSubject = encodeMimeHeader($subject);
    $mailHeaders = "From: " . encodeMimeHeader($fromName) . " <{$fromEmail}>\r\n"
                 . "Reply-To: " . encodeMimeHeader($replyToName) . " <{$replyToEmail}>\r\n"
                 . $mimeHeaders;

    $isWindows = (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN');
    $sent = $isWindows
        ? @mail($to, $encodedSubject, $multipartBody, $mailHeaders)
        : @mail($to, $encodedSubject, $multipartBody, $mailHeaders, "-f{$fromEmail}");

    if (!$isWindows && !$sent) {
        $sent = @mail($to, $encodedSubject, $multipartBody, $mailHeaders);
    }

    return array(
        'sent'   => (bool) $sent,
        'method' => 'mail',
        'error'  => $sent ? '' : 'PHP mail() returned false (verify server sendmail/SMTP configuration).'
    );
}

/**
 * Escape HTML entities safely.
 */
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Send JSON response and exit.
 */
function sendJsonResponse($statusCode, $payload) {
    if (function_exists('http_response_code')) {
        http_response_code($statusCode);
    }
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload);
    exit;
}

// Reject non-POST requests cleanly
$requestMethod = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
if ($requestMethod !== 'POST') {
    if (isAjaxRequest()) {
        sendJsonResponse(405, array(
            'success' => false,
            'message' => 'Method not allowed. Please submit the form using POST.'
        ));
    }
    header('Location: index.html');
    exit;
}

// Parse JSON request body if sent with Content-Type: application/json (mirrors Express bodyParser.json())
$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower($_SERVER['CONTENT_TYPE']) : '';
if (strpos($contentType, 'application/json') !== false) {
    $rawBody = @file_get_contents('php://input');
    if ($rawBody !== false && $rawBody !== '') {
        $decodedJson = json_decode($rawBody, true);
        if (is_array($decodedJson)) {
            $_POST = array_merge($_POST, $decodedJson);
        }
    }
}

// Determine source form ('hero' or 'contact')
$rawFormType = isset($_POST['form_type']) ? cleanInput($_POST['form_type']) : 'hero';
$isValidFormType = ($rawFormType === 'hero' || $rawFormType === 'contact');
$formType = $isValidFormType ? $rawFormType : 'hero';

// Honeypot check (bot protection without impacting real users)
$honeypot = isset($_POST['company_website']) ? cleanInput($_POST['company_website']) : '';
if ($honeypot !== '') {
    if (isAjaxRequest()) {
        sendJsonResponse(200, array(
            'success' => true,
            'name'    => 'Friend',
            'message' => 'Thank you for your inquiry.'
        ));
    }
    header('Location: index.html');
    exit;
}

// Collect inputs
$name       = isset($_POST['name']) ? cleanInput($_POST['name']) : '';
$email      = isset($_POST['email']) ? cleanInput($_POST['email']) : '';
$phone      = isset($_POST['phone']) ? cleanInput($_POST['phone']) : '';
$topicField = ($formType === 'hero') ? 'interest' : 'product';
$defaultTopic = ($formType === 'hero') ? 'custom-product' : 'general';
$topic      = isset($_POST[$topicField]) ? cleanInput($_POST[$topicField]) : $defaultTopic;
$message    = isset($_POST['message']) ? cleanInput($_POST['message']) : '';

// Allowed topic options & display labels (mirrored per form from HTML <select> options)
$topicLabelsByForm = array(
    'hero' => array(
        'parenteye'      => 'ParentEye School ERP Inquiries',
        'shreekhata'     => 'Shree Khata Business Ledger Platform',
        'custom-product' => 'Custom Product Engineering (MVP to Scale)',
        'cloud-software' => 'Cloud & Distributed Software',
        'iot-telematics' => 'IoT & GPS Telemetry Systems',
        'consulting'     => 'Technology Architecture Audit'
    ),
    'contact' => array(
        'general'    => 'Custom Software / Product Engineering',
        'parenteye'  => 'ParentEye School ERP Inquiries',
        'shreekhata' => 'Shree Khata Business Ledger Inquiries',
        'consulting' => 'Technology Architecture Consulting'
    )
);
$allowedTopics = $topicLabelsByForm[$formType];
$topicDisplay  = isset($allowedTopics[$topic]) ? $allowedTopics[$topic] : '';

// Validation Rules & Input Constraints (mirrored from client-side validation & HTML constraints)
$errors = array();

if (!$isValidFormType) {
    $errors['form_type'] = 'Invalid inquiry form type';
}

// 1. Name validation (required, 2..60 chars, allowed characters, at least 2 letters)
$nameLen = strLength($name);
if ($name === '') {
    $errors['name'] = 'Your name is required';
} elseif ($nameLen < 2) {
    $errors['name'] = 'Name must be at least 2 characters';
} elseif ($nameLen > 60) {
    $errors['name'] = 'Name cannot exceed 60 characters';
} elseif (!preg_match("/^[a-zA-Z\s.'-]+$/", $name)) {
    $errors['name'] = 'Name can only contain letters, spaces, and hyphens';
} elseif (!preg_match('/[a-zA-Z].*[a-zA-Z]/', $name)) {
    $errors['name'] = 'Name must contain at least 2 letters';
}

// 2. Email validation (required, max 100 chars, valid format, no consecutive dots)
$emailLen = strLength($email);
if ($email === '') {
    $errors['email'] = 'Work email is required';
} elseif ($emailLen > 100) {
    $errors['email'] = 'Email cannot exceed 100 characters';
} elseif (strpos($email, '..') !== false || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
    $errors['email'] = 'Please enter a valid work email (e.g. name@company.com)';
}

// 3. Phone validation (required on hero, optional on contact, max 18 chars, 10..15 digits)
$phoneError = validatePhone($phone, $formType === 'hero');
if ($phoneError !== '') {
    $errors['phone'] = $phoneError;
}

// 4. Inquiry topic validation (must match an option from the form's <select>)
if ($topicDisplay === '') {
    $errors[$topicField] = 'Please select a valid inquiry topic';
}

// 5. Message validation (hero: optional, 10..500 chars if provided; contact: required, 10..1000 chars)
$messageLen = strLength($message);
if ($formType === 'hero') {
    if ($message !== '' && $messageLen < 10) {
        $errors['message'] = 'Please provide at least 10 characters describing your project';
    } elseif ($messageLen > 500) {
        $errors['message'] = 'Project description cannot exceed 500 characters';
    }
} else {
    if ($message === '') {
        $errors['message'] = 'Please provide details about your project';
    } elseif ($messageLen < 10) {
        $errors['message'] = 'Message must be at least 10 characters long';
    } elseif ($messageLen > 1000) {
        $errors['message'] = 'Message cannot exceed 1000 characters';
    }
}

// Return validation errors if any exist
if (!empty($errors)) {
    if (isAjaxRequest()) {
        sendJsonResponse(422, array(
            'success' => false,
            'message' => 'Please review the highlighted fields and try again.',
            'errors'  => $errors
        ));
    }
    renderHtmlResponse(false, $formType, $name, $errors);
    exit;
}

// Strip CR/LF to prevent email header injection
$safeName    = sanitizeHeaderValue($name);
$safeEmail   = sanitizeHeaderValue($email);
$submittedAt = date('Y-m-d H:i:s T');
$referrerUrl = isset($_SERVER['HTTP_REFERER']) ? sanitizeHeaderValue($_SERVER['HTTP_REFERER']) : 'Direct';
$clientIp    = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';

// Build Plain Text & HTML Email Content
$emailSubject = "[Scientia India Website] New Inquiry: {$topicDisplay} from {$safeName}";
$plainBody    = "New Inquiry Form Submission via Scientia India website:\r\n\r\n"
              . "Name        : {$safeName}\r\n"
              . "Work Email  : {$safeEmail}\r\n"
              . "Phone       : " . ($phone !== '' ? $phone : 'Not provided') . "\r\n"
              . "Topic       : {$topicDisplay}\r\n"
              . "Page URL    : {$referrerUrl}\r\n"
              . "Submitted   : {$submittedAt}\r\n\r\n"
              . "Project Details:\r\n"
              . ($message !== '' ? $message : 'No additional project details provided.') . "\r\n";

$htmlMessage = $message !== ''
    ? nl2br(e($message))
    : '<span style="color:#64748b;font-style:italic;">No additional project details provided.</span>';
$htmlPhone = $phone !== ''
    ? e($phone)
    : '<span style="color:#64748b;">Not provided</span>';

$htmlBody = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">'
          . '<div style="display: inline-block;max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">'
          . '<div style="background:#00448C;padding:20px 24px;color:#ffffff;">'
          . '<div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#F0A400;font-weight:bold;">Scientia India Website</div>'
          . '<h2 style="margin:6px 0 0;font-size:18px;">New Inquiry Form Submission</h2>'
          . '</div>'
          . '<div style="padding:24px;">'
          . '<table style="width:100%;border-collapse:collapse;font-size:14px;">'
          . '<tr><td style="padding:8px 0;color:#64748b;width:130px;vertical-align:top;"><strong>Name</strong></td><td style="padding:8px 0;color:#0f172a;">' . e($safeName) . '</td></tr>'
          . '<tr><td style="padding:8px 0;color:#64748b;vertical-align:top;"><strong>Work Email</strong></td><td style="padding:8px 0;"><a href="mailto:' . e($safeEmail) . '" style="color:#00448C;">' . e($safeEmail) . '</a></td></tr>'
          . '<tr><td style="padding:8px 0;color:#64748b;vertical-align:top;"><strong>Phone</strong></td><td style="padding:8px 0;color:#0f172a;">' . $htmlPhone . '</td></tr>'
          . '<tr><td style="padding:8px 0;color:#64748b;vertical-align:top;"><strong>Inquiry Topic</strong></td><td style="padding:8px 0;color:#0f172a;">' . e($topicDisplay) . '</td></tr>'
          . '<tr><td style="padding:8px 0;color:#64748b;vertical-align:top;"><strong>Submitted</strong></td><td style="padding:8px 0;color:#0f172a;">' . e($submittedAt) . '</td></tr>'
          . '<tr><td style="padding:8px 0;color:#64748b;vertical-align:top;"><strong>Page URL</strong></td><td style="padding:8px 0;color:#0f172a;">' . e($referrerUrl) . '</td></tr>'
          . '</table>'
          . '<div style="margin-top:16px;padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">'
          . '<div style="font-size:12px;font-weight:bold;text-transform:uppercase;color:#64748b;margin-bottom:6px;">Project Details</div>'
          . '<div style="font-size:14px;line-height:1.6;color:#0f172a;">' . $htmlMessage . '</div>'
          . '</div>'
          . '</div>'
          . '</div>'
          . '</body></html>';

$mailResult = dispatchInquiryEmail(
    $smtpConfig,
    $recipientEmail,
    $fromEmail,
    $siteTitle,
    $safeEmail,
    $safeName,
    $emailSubject,
    $plainBody,
    $htmlBody
);

// Persist inquiry locally in protected log folder (so inquiries are never lost even if SMTP/mail isn't available)
$storageDir = __DIR__ . DIRECTORY_SEPARATOR . 'inquiries';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0750, true);
}
$htaccessPath = $storageDir . DIRECTORY_SEPARATOR . '.htaccess';
if (!file_exists($htaccessPath)) {
    @file_put_contents($htaccessPath, "Deny from all\n");
}

$record = array(
    'submitted_at'    => date('c'),
    'form_type'       => $formType,
    'name'            => $name,
    'email'           => $email,
    'phone'           => $phone,
    'topic'           => $topicDisplay,
    'message'         => $message,
    'email_recipient' => $recipientEmail,
    'email_sent'      => $mailResult['sent'],
    'email_method'    => $mailResult['method'],
    'email_error'     => $mailResult['error'],
    'ip'              => $clientIp
);

$logFile = $storageDir . DIRECTORY_SEPARATOR . 'inquiries.jsonl';
@file_put_contents($logFile, json_encode($record) . "\n", FILE_APPEND | LOCK_EX);

// If SMTP is explicitly configured and fails, report a clear delivery error
if (!empty($smtpConfig['enabled']) && !$mailResult['sent']) {
    if (isAjaxRequest()) {
        sendJsonResponse(500, array(
            'success' => false,
            'message' => 'Your inquiry was saved, but we could not send the email notification right now. Please try again or email hanees@scientiaindia.com directly.'
        ));
    }
    renderHtmlResponse(false, $formType, $name, array('email_delivery' => 'Unable to send email notification right now. Please contact hanees@scientiaindia.com directly.'));
    exit;
}

// Return success response (raw $name in JSON since client renders via textContent)
if (isAjaxRequest()) {
    $successMessage = ($formType === 'hero')
        ? "Thank you, " . $name . ". Our senior engineering architects will review your brief and contact you within 24 business hours."
        : "We have received your message. Our engineering team will review your project details and get back to you within 24 business hours.";

    sendJsonResponse(200, array(
        'success' => true,
        'name'    => $name,
        'message' => $successMessage
    ));
}

renderHtmlResponse(true, $formType, $name, array());
exit;

/**
 * Render clean branded HTML confirmation or validation error page
 * when the form is submitted without JavaScript.
 */
function renderHtmlResponse($isSuccess, $formType, $name, $errors) {
    $backLink = isset($_SERVER['HTTP_REFERER']) && $_SERVER['HTTP_REFERER'] !== ''
        ? $_SERVER['HTTP_REFERER']
        : 'index.html';
    $title = $isSuccess ? 'Inquiry Received — Scientia India' : 'Please Check Your Submission — Scientia India';
    ?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo e($title); ?></title>
    <meta name="theme-color" content="#00448C" />
    <link rel="icon" type="image/png" href="images/icon.png" />
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="assets/css/style.css" />
  </head>
  <body class="bg-brand-bg text-brand-charcoal font-sans antialiased selection:bg-[#00448C] selection:text-white min-h-screen flex flex-col">
    <header class="bg-white/90 backdrop-blur-md border-b border-slate-200/80 py-4">
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between">
        <a href="index.html" class="flex items-center gap-2 focus:outline-none">
          <img src="images/logo.png" alt="Scientia" class="h-10 sm:h-11 md:h-12 w-auto object-contain" />
        </a>
        <a href="index.html" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#00448C] hover:bg-[#003570] text-white text-xs font-semibold transition-all">
          <span>Back to Home</span>
        </a>
      </div>
    </header>

    <main class="flex-grow flex items-center justify-center px-4 py-16 bg-grid-slate">
      <div class="max-w-lg w-full bg-white rounded-3xl p-8 sm:p-10 border border-slate-200/90 shadow-xl text-center space-y-5">
        <?php if ($isSuccess): ?>
          <div class="w-14 h-14 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto">
            <svg class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m16 9-5.5 5.5L8 12"/></svg>
          </div>
          <h1 class="text-2xl font-extrabold text-brand-charcoal tracking-tight">
            <?php echo ($formType === 'hero') ? 'Inquiry Received!' : 'Thank You for Reaching Out!'; ?>
          </h1>
          <p class="text-sm text-slate-600 leading-relaxed">
            <?php if ($formType === 'hero'): ?>
              Thank you, <strong><?php echo e($name); ?></strong>. Our senior engineering architects will review your brief and contact you within 24 business hours.
            <?php else: ?>
              We have received your message, <strong><?php echo e($name); ?></strong>. Our engineering team will review your project details and get back to you within 24 business hours.
            <?php endif; ?>
          </p>
        <?php else: ?>
          <div class="w-14 h-14 rounded-full bg-rose-50 text-rose-600 flex items-center justify-center mx-auto">
            <svg class="w-8 h-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>
          </div>
          <h1 class="text-2xl font-extrabold text-brand-charcoal tracking-tight">
            Please Review Your Submission
          </h1>
          <ul class="text-left text-xs sm:text-sm text-rose-700 bg-rose-50 border border-rose-200 rounded-2xl p-4 space-y-1.5">
            <?php foreach ($errors as $field => $msg): ?>
              <li class="flex items-start gap-2">
                <span class="font-bold uppercase text-[11px] mt-0.5"><?php echo e($field); ?>:</span>
                <span><?php echo e($msg); ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <div class="pt-2">
          <a href="<?php echo e($backLink); ?>" class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-[#00448C] hover:bg-[#003570] text-white font-bold text-xs sm:text-sm shadow-sm transition-all">
            <span>Return to Website</span>
          </a>
        </div>
      </div>
    </main>

    <footer class="bg-slate-50 border-t border-slate-200 py-6 text-center text-xs text-slate-500">
      © <?php echo date('Y'); ?> Scientia Innovation Private Limited. All rights reserved.
    </footer>
  </body>
</html>
    <?php
}
