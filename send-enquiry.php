<?php
/**
 * ============================================================================
 *  send-enquiry.php — Enquiry form backend
 * ============================================================================
 *  Receives the enquiry.html form's data (posted via fetch() in main.js),
 *  validates and sanitizes it, sends a formatted HTML email to the company
 *  using PHPMailer over SMTP, and returns a small JSON response that tells
 *  the frontend whether to redirect to thank-you.html or show an error.
 *
 *  All the values you might need to change (SMTP host, password, recipient
 *  email, CC/BCC, etc.) live in config.php — NOT in this file. Open
 *  config.php to configure the mailbox.
 *
 *  RELIABILITY GUARANTEE
 *  ----------------------------------------------------------------------
 *  Every single code path in this file — success, validation failure,
 *  SMTP/PHPMailer failure, an unexpected PHP warning, or even a fatal
 *  error anywhere in this file or its dependencies — ends by calling
 *  jaynin_send_json() exactly once, so the browser NEVER receives an
 *  empty body, raw HTML, or a half-printed response. That's what was
 *  previously causing "Unexpected end of JSON input" in the browser
 *  console. See the "SAFETY NET" section below for how this is enforced.
 *
 *  Flow:
 *    1. Reject anything that isn't a POST request.
 *    2. Sanitize + validate every field.
 *    3. Build the HTML email.
 *    4. Send it with PHPMailer.
 *    5. Respond with JSON: { success: true, message }
 *                       or  { success: false, message }
 *       - main.js only redirects to thank-you.html when success === true.
 * ============================================================================
 */

// ----------------------------------------------------------------------
// SAFETY NET — make it IMPOSSIBLE for this script to return anything
// other than valid JSON, no matter what goes wrong.
// ----------------------------------------------------------------------

// Never let PHP print raw warnings/notices/HTML into what must be a
// pure JSON response body. Everything still gets logged (see below).
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

// Buffer all output. If anything (a stray warning, a notice, an echo
// from deep inside a dependency) tries to print text before we're
// ready to send our JSON, we discard it with ob_clean() instead of
// letting it corrupt the response body.
ob_start();

header('Content-Type: application/json; charset=utf-8');

// The generic message shown to visitors for anything unexpected.
// (Requirement: never expose raw JS/PHP errors to the end user.)
define('JAYNIN_GENERIC_ERROR', 'Unable to send your enquiry at the moment. Please try again later or contact us directly.');

// Tracks whether a JSON response has already been sent, so the
// shutdown handler at the bottom of this file knows whether it still
// needs to produce one (and never sends two).
$GLOBALS['jaynin_response_sent'] = false;

/**
 * The ONE place in this file that ever prints a response body.
 * Guarantees the body is valid JSON and that we only ever send once.
 */
function jaynin_send_json(array $payload, int $httpCode = 200): void
{
    if ($GLOBALS['jaynin_response_sent']) {
        return;
    }
    $GLOBALS['jaynin_response_sent'] = true;

    if (!headers_sent()) {
        http_response_code($httpCode);
    }
    // Throw away any accidental stray output (warnings, whitespace,
    // BOM characters, etc.) that may have been buffered before this
    // point, so the body is ALWAYS pure JSON and nothing else.
    if (ob_get_level() > 0) {
        ob_clean();
    }
    echo json_encode($payload);
    exit;
}

/**
 * Appends a timestamped line to logs/error.log.
 * This is for YOU (the developer) to debug problems later — it is
 * never shown to the person filling in the form.
 */
function jaynin_log_error(string $message): void
{
    $logDir = __DIR__ . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0755, true);
    }
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL;
    @file_put_contents($logDir . '/error.log', $line, FILE_APPEND);
}

/**
 * Logs the technical detail, then sends a safe JSON failure response.
 * In DEBUG_MODE the technical detail is also appended to the message
 * so you can see it on-screen while testing. In production (DEBUG_MODE
 * false, see config.php) visitors only ever see JAYNIN_GENERIC_ERROR.
 */
function jaynin_fail(string $technicalDetail, int $httpCode = 500): void
{
    jaynin_log_error($technicalDetail);

    $message = JAYNIN_GENERIC_ERROR;
    if (defined('DEBUG_MODE') && DEBUG_MODE) {
        $message .= ' (Debug: ' . $technicalDetail . ')';
    }

    jaynin_send_json(['success' => false, 'message' => $message], $httpCode);
}

// Catch PHP warnings / notices / deprecations raised anywhere below
// (including inside PHPMailer) and turn them into log entries instead
// of letting them print text into the JSON response body.
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        // Respects @-suppressed errors and the error_reporting level above.
        return false;
    }
    jaynin_log_error("PHP error [$severity]: $message in $file:$line");
    return true; // don't run PHP's own (HTML-printing) error handler
});

// Catch any exception that escapes our own try/catch below — e.g. one
// thrown while loading config.php or the PHPMailer files.
set_exception_handler(function ($e) {
    jaynin_fail('Uncaught exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
});

// Last line of defense: PHP fatal errors (parse errors, out-of-memory,
// a typo'd function call, etc.) bypass both handlers above entirely.
// This runs when the script ends no matter how it ends, so it's the
// only place guaranteed to catch those. If we already sent a JSON
// response normally, this does nothing.
register_shutdown_function(function () {
    if ($GLOBALS['jaynin_response_sent']) {
        return;
    }
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        jaynin_log_error('Fatal error: ' . $error['message'] . ' in ' . $error['file'] . ':' . $error['line']);
    }
    // Whatever happened, guarantee the browser still gets valid JSON
    // instead of an empty body or a half-printed PHP error page.
    jaynin_send_json(['success' => false, 'message' => JAYNIN_GENERIC_ERROR], 500);
});

// ----------------------------------------------------------------------
// STEP 0 — Only accept POST requests (this endpoint is not a normal page)
// ----------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jaynin_send_json(['success' => false, 'message' => 'Invalid request method.'], 405);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Sanitizes a single-line text field:
 *  - trims whitespace
 *  - strips any HTML tags
 *  - removes line-break characters (CR/LF)
 * Removing line breaks is a defense-in-depth measure against header
 * injection — even though PHPMailer already sanitizes header values
 * internally, user input should never be trusted to be single-line.
 */
function jaynin_clean_line(string $value): string
{
    $value = trim($value);
    $value = str_replace(["\r", "\n"], ' ', $value);
    return htmlspecialchars(strip_tags($value), ENT_QUOTES, 'UTF-8');
}

/**
 * Sanitizes the multi-line message field: strips HTML tags but keeps
 * the line breaks the visitor typed (they're re-added as <br> later,
 * only inside the email body — never inside a header).
 */
function jaynin_clean_multiline(string $value): string
{
    $value = trim($value);
    return htmlspecialchars(strip_tags($value), ENT_QUOTES, 'UTF-8');
}

// ----------------------------------------------------------------------
// STEP 1 — Collect + sanitize the submitted fields
//          (Field names below MUST match the "name" attributes in the
//          <form> on enquiry.html.)
// ----------------------------------------------------------------------
$firstName = jaynin_clean_line($_POST['firstName'] ?? '');
$lastName  = jaynin_clean_line($_POST['lastName'] ?? '');
$emailRaw  = trim((string) ($_POST['email'] ?? ''));
$phone     = jaynin_clean_line($_POST['phone'] ?? '');
$company   = jaynin_clean_line($_POST['company'] ?? '');
$state     = jaynin_clean_line($_POST['state'] ?? '');
$product   = jaynin_clean_line($_POST['product'] ?? '');
$crop      = jaynin_clean_line($_POST['crop'] ?? '');
$message   = jaynin_clean_multiline($_POST['message'] ?? '');

// ----------------------------------------------------------------------
// STEP 2 — Validate required fields
//          (Mirrors the "required" fields already marked with * on
//          enquiry.html: First Name, Last Name, Email, Phone, State,
//          Message. Company, Product and Crop stay optional.)
// ----------------------------------------------------------------------
$errors = [];

if ($firstName === '') $errors[] = 'First name is required.';
if ($lastName === '')  $errors[] = 'Last name is required.';
if ($emailRaw === '')  $errors[] = 'Email address is required.';
if ($phone === '')     $errors[] = 'Phone number is required.';
if ($state === '')     $errors[] = 'State / region is required.';
if ($message === '')   $errors[] = 'Message is required.';

// Proper email validation (also rejects any embedded line breaks,
// which is the classic header-injection attack vector).
$validatedEmail = filter_var($emailRaw, FILTER_VALIDATE_EMAIL);
if ($emailRaw !== '' && $validatedEmail === false) {
    $errors[] = 'Please enter a valid email address.';
}

if (!empty($errors)) {
    // A validation failure is a normal, expected outcome — HTTP 200
    // with success:false, exactly like a successful send but with the
    // reason why it wasn't sent. main.js reads result.message either way.
    jaynin_send_json(['success' => false, 'message' => implode(' ', $errors)], 200);
}

$email = jaynin_clean_line($validatedEmail);

// ----------------------------------------------------------------------
// STEP 3 — Build the email content (HTML table + plain-text fallback)
// ----------------------------------------------------------------------
$submittedAt = date('d M Y, h:i A'); // e.g. 20 Jul 2026, 03:45 PM
$subject     = EMAIL_SUBJECT_PREFIX . ' - ' . $submittedAt;

$rows = [
    'First Name'          => $firstName,
    'Last Name'            => $lastName,
    'Email'                => $email,
    'Phone'                => $phone,
    'Company / Farm'       => $company !== '' ? $company : '&mdash;',
    'State / Region'       => $state,
    'Product of Interest'  => $product !== '' ? $product : '&mdash;',
    'Crop(s)'              => $crop !== '' ? $crop : '&mdash;',
];

$rowsHtml = '';
foreach ($rows as $label => $value) {
    $rowsHtml .= '<tr>'
        . '<td style="padding:10px 14px;border:1px solid #e0ddd5;background:#f0f9f1;'
        . 'font-weight:600;color:#1a1a1a;width:180px;">' . $label . '</td>'
        . '<td style="padding:10px 14px;border:1px solid #e0ddd5;color:#333333;">' . $value . '</td>'
        . '</tr>';
}

$messageHtml = nl2br($message);

$htmlBody = <<<HTML
<!DOCTYPE html>
<html>
<body style="margin:0;padding:0;background:#fafaf8;font-family:Arial,Helvetica,sans-serif;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#fafaf8;padding:30px 0;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" style="background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e0ddd5;">
          <tr>
            <td style="background:#2d8a4e;padding:24px 32px;">
              <h1 style="margin:0;color:#ffffff;font-size:20px;font-family:Arial,Helvetica,sans-serif;">Jaynin Crop Sciences</h1>
              <p style="margin:4px 0 0;color:rgba(255,255,255,0.85);font-size:13px;">New Website Enquiry</p>
            </td>
          </tr>
          <tr>
            <td style="padding:28px 32px;">
              <p style="margin:0 0 18px;color:#333333;font-size:14px;">
                You've received a new enquiry from the website contact form on {$submittedAt}.
              </p>
              <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
                {$rowsHtml}
              </table>
              <h3 style="margin:24px 0 8px;color:#1a1a1a;font-size:15px;">Message</h3>
              <div style="padding:14px 16px;background:#f0f9f1;border-left:4px solid #2d8a4e;border-radius:6px;color:#333333;font-size:14px;line-height:1.6;">
                {$messageHtml}
              </div>
            </td>
          </tr>
          <tr>
            <td style="padding:18px 32px;background:#0d1f12;color:rgba(255,255,255,0.6);font-size:12px;">
              This email was generated automatically by the enquiry form on the Jaynin Crop Sciences website.
              Simply reply to this email to respond directly to {$firstName}.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;

$plainBody = "New Website Enquiry - {$submittedAt}\n\n"
    . "First Name: {$firstName}\n"
    . "Last Name: {$lastName}\n"
    . "Email: {$email}\n"
    . "Phone: {$phone}\n"
    . "Company / Farm: {$company}\n"
    . "State / Region: {$state}\n"
    . "Product of Interest: {$product}\n"
    . "Crop(s): {$crop}\n\n"
    . "Message:\n{$message}\n";

// ----------------------------------------------------------------------
// STEP 4 — Send the email with PHPMailer over SMTP
// ----------------------------------------------------------------------
$mail = new PHPMailer(true); // `true` = throw exceptions on error, so we can catch them below

try {
    // ---- SMTP CONNECTION (values come from config.php) ----
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USERNAME;
    $mail->Password   = SMTP_PASSWORD;
    $mail->SMTPSecure = SMTP_ENCRYPTION === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';

    // ---- SENDER — the "From" address the recipient sees (config.php) ----
    $mail->setFrom(SENDER_EMAIL, SENDER_NAME);

    // ---- RECIPIENT — the company inbox that receives the enquiry (config.php) ----
    $mail->addAddress(RECIPIENT_EMAIL, RECIPIENT_NAME);

    // ---- REPLY-TO — set to the CUSTOMER's email ----
    // This means when someone at the company clicks "Reply" on the
    // enquiry email, their reply goes straight to the customer who
    // filled in the form, not back to the website's sending address.
    $mail->addReplyTo($email, trim($firstName . ' ' . $lastName));

    // ---- OPTIONAL CC ----
    // Pulls from CC_EMAILS in config.php. To add a one-off CC instead,
    // uncomment and edit the line below:
    // $mail->addCC('sales@jaynin.in');
    foreach (CC_EMAILS as $ccEmail) {
        if (filter_var($ccEmail, FILTER_VALIDATE_EMAIL)) {
            $mail->addCC($ccEmail);
        }
    }

    // ---- OPTIONAL BCC ----
    // Pulls from BCC_EMAILS in config.php. To add a one-off BCC instead,
    // uncomment and edit the line below:
    // $mail->addBCC('records@jaynin.in');
    foreach (BCC_EMAILS as $bccEmail) {
        if (filter_var($bccEmail, FILTER_VALIDATE_EMAIL)) {
            $mail->addBCC($bccEmail);
        }
    }

    // ---- CONTENT ----
    $mail->isHTML(true);
    $mail->Subject = $subject;
    $mail->Body    = $htmlBody;
    $mail->AltBody = $plainBody; // shown by email clients that can't render HTML

    $mail->send();

    // ---- SUCCESS ----
    // main.js only redirects the browser to thank-you.html when it
    // receives success === true from this response.
    jaynin_send_json(['success' => true, 'message' => 'Enquiry sent successfully.'], 200);

} catch (PHPMailerException $e) {
    // ---- EXPECTED FAILURE: SMTP / PHPMailer couldn't send ----
    // (wrong password, host unreachable, mailbox rejected, etc.)
    // A normal, "successfully handled" failure — HTTP 200 with
    // success:false, so main.js can safely read result.message.
    jaynin_fail('PHPMailer error: ' . $mail->ErrorInfo, 200);

} catch (\Throwable $e) {
    // ---- UNEXPECTED FAILURE ----
    // Anything else that went wrong (a bug, a missing dependency, an
    // unrelated PHP error). Still guaranteed to return valid JSON.
    jaynin_fail('Unexpected error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 500);
}
