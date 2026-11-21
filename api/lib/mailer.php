<?php
/**
 * Email through the hosting account's own mail server (PHP mail()).
 * Set "Email delivery" to "Save to outbox" in Settings to test without sending:
 * messages are then written to data/outbox as .html files.
 */

function mail_from(): string
{
    $from = trim((string) setting('mail_from', ''));
    if ($from !== '') {
        return $from;
    }
    $host = parse_url(app_url(), PHP_URL_HOST) ?: 'localhost';
    $host = preg_replace('/^www\./', '', $host);
    return 'no-reply@' . $host;
}

function send_mail(string $to, string $subject, string $html, string $text = ''): bool
{
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $name = setting('business_name', 'HEXAGON');
    if ($text === '') {
        $text = trim(html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/tr|\/h\d)>/i', "\n", $html)), ENT_QUOTES, 'UTF-8'));
    }
    if (setting('mail_mode', 'mail') === 'log') {
        $dir = hx_data_dir() . '/outbox';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $file = $dir . '/' . date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.html';
        $meta = '<!-- To: ' . h($to) . ' | Subject: ' . h($subject) . ' -->' . "\n";
        return file_put_contents($file, $meta . $html) !== false;
    }
    $boundary = 'hx' . bin2hex(random_bytes(8));
    $headers = [
        'MIME-Version: 1.0',
        'From: ' . mb_encode_mimeheader($name) . ' <' . mail_from() . '>',
        'Reply-To: ' . (setting('business_email') ?: mail_from()),
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: HEXAGON app',
    ];
    $body = "--{$boundary}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($text))
        . "--{$boundary}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--{$boundary}--";
    return @mail($to, mb_encode_mimeheader($subject), $body, implode("\r\n", $headers));
}

/** Shared email frame: black header with the wordmark, white body, small footer. */
function mail_layout(string $title, string $inner): string
{
    $name = h(setting('business_name', 'HEXAGON'));
    $phone = h(setting('business_phone', ''));
    $hours = h(setting('support_hours', ''));
    $year = date('Y');
    return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . h($title) . '</title></head>'
        . '<body style="margin:0;background:#f2f3f5;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#0a0b0d">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f3f5;padding:24px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:20px;overflow:hidden">'
        . '<tr><td style="background:#07080a;padding:22px 28px;color:#eceef0;font-size:20px;font-weight:700;letter-spacing:0.18em">' . $name
        . '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#19d36e;margin-left:10px;vertical-align:middle"></span></td></tr>'
        . '<tr><td style="padding:28px">' . $inner . '</td></tr>'
        . '<tr><td style="padding:18px 28px;background:#f7f8f9;color:#5f646d;font-size:13px;line-height:1.5">Questions? WhatsApp or call ' . $phone . ', ' . $hours . '.<br>&copy;&nbsp;' . $year . ' ' . $name . ', Karachi.</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function mail_button(string $label, string $url): string
{
    return '<p style="margin:24px 0 4px"><a href="' . h($url) . '" style="display:inline-block;background:#0a0b0d;color:#ffffff;text-decoration:none;padding:13px 24px;border-radius:999px;font-weight:600;font-size:15px">' . h($label) . '</a></p>';
}
