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
 */
function wrapEmailTemplate(string $subject, string $content): string
{
    return <<<HTML
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>{$subject}</title>
        <style>
            body { margin: 0; padding: 0; background: #f4f4f4; font-family: Arial, sans-serif; }
            .wrapper { max-width: 600px; margin: 30px auto; background: #fff; border-radius: 8px; overflow: hidden; }
            .header  { background: #0f2d52; padding: 24px 32px; }
            .header h1 { color: #fff; margin: 0; font-size: 22px; letter-spacing: 1px; }
            .header p  { color: #a0b4c8; margin: 4px 0 0; font-size: 13px; }
            .body    { padding: 32px; color: #333; line-height: 1.6; }
            .footer  { background: #f4f4f4; padding: 16px 32px; text-align: center; font-size: 12px; color: #999; }
            .btn     { display: inline-block; padding: 12px 28px; background: #0f2d52; color: #fff;
                       text-decoration: none; border-radius: 5px; font-weight: bold; margin-top: 16px; }
        </style>
    </head>
    <body>
        <div class="wrapper">
            <div class="header">
                <h1>GooseDock</h1>
                <p>Secure. Anonymous. Professional.</p>
            </div>
            <div class="body">
                {$content}
            </div>
            <div class="footer">
                &copy; 2026 GooseDock | Powered by Team<br>
                This is an automated email. Please do not reply directly.
            </div>
        </div>
    </body>
    </html>
    HTML;
}
