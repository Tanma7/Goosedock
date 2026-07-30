<?php
/**
 * GooseDock — PHPMailer Helper
 * All outgoing emails go through sendMail().
 * Returns true on success, logs + returns false on failure.
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Send an email via SMTP.
 *
 * @param string|array $to      Single email string or ['email@x.com' => 'Name']
 * @param string       $subject Email subject line
 * @param string       $body    HTML email body
 * @param string       $altBody Plain-text fallback (optional)
 * @return bool
 */
function sendMail(string|array $to, string $subject, string $body, string $altBody = ''): bool
{
    $mail = new PHPMailer(true);

    try {
        // SMTP configuration
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';

        // Sender
        $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
        $mail->addReplyTo(SMTP_FROM_EMAIL, SMTP_FROM_NAME);

        // Recipients
        if (is_array($to)) {
            foreach ($to as $email => $name) {
                $mail->addAddress(is_string($email) ? $email : $name, is_string($email) ? $name : '');
            }
        } else {
            $mail->addAddress($to);
        }

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = wrapEmailTemplate($subject, $body);
        $mail->AltBody = $altBody ?: strip_tags($body);

        $mail->send();
        return true;

    } catch (Exception $e) {
        error_log('[GooseDock Mailer Error] ' . $e->getMessage());
        return false;
    }
}

/**
 * Wraps HTML content in a consistent branded email template.
 *
 * Branding: sage green #2c6a54 + coral orange #c0654a + cream #FAF9F5
 * Logo:    served from APP_URL/assets/img/logo.png (most clients allow it after first
 *          "show images" approval)
 */
function wrapEmailTemplate(string $subject, string $content): string
{
    $appUrl     = rtrim(APP_URL, '/');
    $logoUrl    = $appUrl . '/assets/img/logo.png';
    $year       = date('Y');
    $whatsapp   = defined('ADMIN_WHATSAPP') ? ADMIN_WHATSAPP : '';
    $supportEm  = defined('ADMIN_EMAIL')    ? ADMIN_EMAIL    : 'info@goosedock.com';
    $brandName  = defined('APP_NAME')       ? APP_NAME       : 'GooseDock';

    return <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="UTF-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <meta name="color-scheme" content="light">
      <title>{$subject}</title>
    </head>
    <body style="margin:0;padding:0;background:#f3efe6;font-family:'Segoe UI',Arial,Helvetica,sans-serif;color:#1a1414;-webkit-font-smoothing:antialiased">
      <!-- Outer table for max email-client compatibility -->
      <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="background:#f3efe6">
        <tr>
          <td align="center" style="padding:32px 16px">
            <table role="presentation" cellspacing="0" cellpadding="0" border="0" width="600" style="max-width:600px;width:100%;background:#FAF9F5;border-radius:14px;overflow:hidden;box-shadow:0 6px 24px rgba(44,106,84,.12)">

              <!-- ── Top brand bar (sage → coral gradient stripe) ── -->
              <tr><td style="height:5px;background:linear-gradient(90deg,#2c6a54 0%,#2c6a54 50%,#c0654a 100%);font-size:0;line-height:0">&nbsp;</td></tr>

              <!-- ── Header (logo + brand) ── -->
              <tr>
                <td style="background:linear-gradient(135deg,#2c6a54 0%,#1f5742 100%);padding:30px 40px;text-align:center">
                  <img src="{$logoUrl}" alt="{$brandName}" width="56" height="56" style="display:inline-block;border:0;outline:none;text-decoration:none;width:56px;height:56px;border-radius:12px;background:#ffffff;padding:6px;box-shadow:0 4px 12px rgba(0,0,0,.18)">
                  <h1 style="margin:14px 0 0;font-family:'Segoe UI',Arial,sans-serif;font-size:26px;font-weight:800;color:#FAF9F5;letter-spacing:-.4px">{$brandName}</h1>
                </td>
              </tr>

              <!-- ── Body ── -->
              <tr>
                <td style="padding:34px 40px;color:#1a1414;font-size:15px;line-height:1.65">
                  {$content}
                </td>
              </tr>

              <!-- ── Footer ── -->
              <tr>
                <td style="background:#1a1414;padding:24px 40px;text-align:center">
                  <p style="margin:0 0 6px;font-family:'Segoe UI',Arial,sans-serif;font-size:13px;font-weight:700;color:#FAF9F5">Need help?</p>
                  <p style="margin:0 0 14px;font-size:12px;color:rgba(250,249,245,.7);line-height:1.6">
                    WhatsApp <a href="https://wa.me/{$whatsapp}" style="color:#c0654a;text-decoration:none;font-weight:700">{$whatsapp}</a>
                    &nbsp;·&nbsp;
                    <a href="mailto:{$supportEm}" style="color:#c0654a;text-decoration:none;font-weight:700">{$supportEm}</a>
                  </p>
                  <p style="margin:0;font-size:11px;color:rgba(250,249,245,.45);letter-spacing:.4px">
                    &copy; {$year} {$brandName}. All rights reserved.<br>
                    This is an automated email — replies are monitored.
                  </p>
                </td>
              </tr>
            </table>

            <p style="margin:18px 0 0;font-size:11px;color:rgba(26,20,20,.45);letter-spacing:.4px">
              Sent via {$appUrl}
            </p>
          </td>
        </tr>
      </table>
    </body>
    </html>
    HTML;
}

/**
 * Reusable button helper for emails (sage green primary).
 */
function emailButton(string $href, string $label, string $variant = 'green'): string
{
    $bg = $variant === 'orange' ? '#c0654a' : '#2c6a54';
    return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:18px 0">'
         . '<tr><td style="background:' . $bg . ';border-radius:10px;padding:0">'
         . '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" '
         . 'style="display:inline-block;padding:13px 32px;font-family:\'Segoe UI\',Arial,sans-serif;font-size:13px;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:#FAF9F5;text-decoration:none;border-radius:10px">'
         . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a></td></tr></table>';
}

/**
 * Reusable info-card block (cream box w/ sage left border).
 */
function emailInfoCard(string $heading, string $bodyHtml, string $accent = 'green'): string
{
    $color = $accent === 'orange' ? '#c0654a' : '#2c6a54';
    $bg    = $accent === 'orange' ? 'rgba(192,101,74,.05)' : 'rgba(44,106,84,.05)';
    return '<table role="presentation" cellspacing="0" cellpadding="0" border="0" width="100%" style="margin:20px 0;background:' . $bg . ';border-left:4px solid ' . $color . ';border-radius:8px">'
         . '<tr><td style="padding:18px 22px">'
         . '<p style="margin:0 0 10px;font-family:\'Segoe UI\',Arial,sans-serif;font-size:11px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase;color:' . $color . '">' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</p>'
         . '<div style="font-size:14px;line-height:1.6;color:#1a1414">' . $bodyHtml . '</div>'
         . '</td></tr></table>';
}
