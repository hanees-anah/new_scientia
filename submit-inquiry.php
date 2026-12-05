<?php
/**
 * Scientia India — Unified Inquiry & Contact Form Handler
 * Supports both AJAX (JSON) and standard HTML form POST submissions.
 * Compatible with PHP 5.6+ / PHP 7 / PHP 8.
 */

error_reporting(0);

// Configuration
$recipientEmail = 'mail@scientiaindia.com';
$siteTitle      = 'Scientia India';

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
    if (!preg_match('/^[+]?[(]?[0-9]{1,4}[)]?[-\s.\/0-9]{7,15}$/', $phone)) {
        return 'Please enter a valid phone number format';
    }
    return '';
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

// 1. Name validation (required, 2..60 chars, allowed characters)
$nameLen = strLength($name);
if ($name === '') {
    $errors['name'] = 'Your name is required';
} elseif ($nameLen < 2) {
    $errors['name'] = 'Name must be at least 2 characters';
} elseif ($nameLen > 60) {
    $errors['name'] = 'Name cannot exceed 60 characters';
} elseif (!preg_match("/^[a-zA-Z\s.'-]+$/", $name)) {
    $errors['name'] = 'Name can only contain letters, spaces, and hyphens';
}

// 2. Email validation (required, max 100 chars, valid format)
$emailLen = strLength($email);
if ($email === '') {
    $errors['email'] = 'Work email is required';
} elseif ($emailLen > 100) {
    $errors['email'] = 'Email cannot exceed 100 characters';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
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

// Persist inquiry locally in protected log folder (so inquiries are never lost even if SMTP isn't configured)
$storageDir = __DIR__ . DIRECTORY_SEPARATOR . 'inquiries';
if (!is_dir($storageDir)) {
    @mkdir($storageDir, 0750, true);
}
$htaccessPath = $storageDir . DIRECTORY_SEPARATOR . '.htaccess';
if (!file_exists($htaccessPath)) {
    @file_put_contents($htaccessPath, "Deny from all\n");
}

$record = array(
    'submitted_at' => date('c'),
    'form_type'    => $formType,
    'name'         => $name,
    'email'        => $email,
    'phone'        => $phone,
    'topic'        => $topicDisplay,
    'message'      => $message,
    'ip'           => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown'
);

$logFile = $storageDir . DIRECTORY_SEPARATOR . 'inquiries.jsonl';
@file_put_contents($logFile, json_encode($record) . "\n", FILE_APPEND | LOCK_EX);

// Strip CR/LF to prevent email header injection
$safeName  = str_replace(array("\r", "\n"), '', $name);
$safeEmail = str_replace(array("\r", "\n"), '', $email);

// Attempt email dispatch via PHP mail()
$emailSubject = "[Scientia India Website] New Inquiry: {$topicDisplay} from {$safeName}";
$emailBody    = "New inquiry submitted via Scientia India website:\n\n"
              . "Form Source : " . ($formType === 'hero' ? 'Hero Inquiry Form' : 'Contact Section Form') . "\n"
              . "Name        : {$safeName}\n"
              . "Work Email  : {$safeEmail}\n"
              . "Phone       : " . ($phone !== '' ? $phone : 'Not provided') . "\n"
              . "Topic       : {$topicDisplay}\n"
              . "Submitted   : " . date('Y-m-d H:i:s T') . "\n\n"
              . "Project Details:\n"
              . ($message !== '' ? $message : 'No additional project details provided.') . "\n";

$headers = "From: Scientia India <noreply@scientiaindia.com>\r\n"
         . "Reply-To: {$safeName} <{$safeEmail}>\r\n"
         . "X-Mailer: PHP/" . phpversion() . "\r\n"
         . "Content-Type: text/plain; charset=UTF-8\r\n";

@mail($recipientEmail, $emailSubject, $emailBody, $headers);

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
