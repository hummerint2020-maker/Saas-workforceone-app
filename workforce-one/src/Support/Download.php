<?php
namespace WorkforceOne\Support;

if (!defined('ABSPATH')) exit;

/**
 * Sends a generated file (PDF, Excel) as the whole response.
 *
 * Cache, minify and compression plugins (and some hosts) wrap the response in an output buffer
 * that rewrites it. A file sent through such a buffer arrives changed, and when its size no longer
 * matches Content-Length the browser waits for the missing bytes until the host's proxy gives up
 * (reported as "The web page loads very slowly … 32000ms"). So every buffer is dropped first, and
 * Content-Length is only sent when nothing can change the bytes on the way out.
 */
final class Download
{
    /**
     * Every admin-post action that answers with a file to save (Excel, CSV, PDF, ...). On an iPhone or iPad such a file replaces the
     * installed app and there is no way back, so assets/js/files.js opens the addresses of these actions in the share sheet instead
     * (3.31.210). A new export needs only its action here: tests/check_file_exports.py fails when one is missing.
     */
    public const FILES = [
        'ews31_att_sample', 'ews31_employee_details_export', 'ews31_employees_template', 'ews31_report_download', 'ews31_report_xlsx', 'ews31_requests_export', 'ews31_time_csv',
        'ews_announce_export', 'ews_corrections_export', 'ews_dw_export', 'ews_dw_payout_pdf', 'ews_office_days_export', 'ews_org_export', 'ews_payroll_export', 'ews_payroll_pdf',
        'ews_payslip_pdf', 'ews_poll_export', 'ews_schedule_pdf', 'ews_settings_export', 'ews_task_file', 'ews_whatsapp_log_export',
    ];

    /** When the last file started to leave (3.31.215); 0: none. System health stops its clock there. @var float */
    private static $started = 0.0;

    /** For an export that writes its own file: call it right before the first byte goes out. */
    public static function starting(): void
    {
        self::$started = microtime(true);
    }

    public static function startedAt(): float
    {
        return self::$started;
    }

    public static function send(string $body, string $type, string $filename): void
    {
        while (ob_get_level() > 0 && @ob_end_clean()) {
        }
        if (!headers_sent()) {
            @ini_set('zlib.output_compression', 'Off'); // phpcs:ignore WordPress.PHP.IniSet.Risky -- binary file, must not be re-compressed
            if (function_exists('nocache_headers')) nocache_headers();
            header('Content-Type: ' . $type);
            header('Content-Disposition: attachment; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
            header('X-Content-Type-Options: nosniff');
            if (!ini_get('zlib.output_compression') && ob_get_level() === 0) header('Content-Length: ' . strlen($body));
        }
        self::starting();
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file
        flush();
    }

    /**
     * Sends a stored image to be shown (an <img>, a tap that opens it), not saved as a download: a
     * download is ignored by the installed app on phones. Never stored by the browser (3.31.91): these
     * are private photos (correction proofs, workers, signed sheets) and a copy in the cache stayed
     * after logging out or losing access; a replaced photo was also shown old for a day.
     */
    public static function image(string $body, string $type, string $filename): void
    {
        while (ob_get_level() > 0 && @ob_end_clean()) {
        }
        if (!headers_sent()) {
            @ini_set('zlib.output_compression', 'Off'); // phpcs:ignore WordPress.PHP.IniSet.Risky -- binary file, must not be re-compressed
            header_remove('Pragma');
            header_remove('Expires');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Type: ' . $type);
            header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $filename) . '"');
            header('X-Content-Type-Options: nosniff');
            if (!ini_get('zlib.output_compression') && ob_get_level() === 0) header('Content-Length: ' . strlen($body));
        }
        self::starting();
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file
        flush();
    }

    /**
     * Sends a file someone uploaded (3.31.174, leave attachments): shown in the page (a photo, a PDF) or saved ($inline false), never
     * stored by the browser. The type is the one read from the file's bytes when it was uploaded, never its name, and the browser may
     * not guess another (nosniff). A photo opens in a sandbox (it can run nothing on the site); a PDF is left to the browser's own
     * viewer as HR letters are (a sandbox stops that viewer in Chrome).
     */
    public static function privateFile(string $body, string $type, string $filename, bool $inline, string $original = ''): void
    {
        while (ob_get_level() > 0 && @ob_end_clean()) {
        }
        if (!headers_sent()) {
            @ini_set('zlib.output_compression', 'Off'); // phpcs:ignore WordPress.PHP.IniSet.Risky -- binary file, must not be re-compressed
            header_remove('Pragma');
            header_remove('Expires');
            header('Cache-Control: private, no-store, max-age=0');
            header('Content-Type: ' . $type);
            // filename: a plain name every browser reads; filename*: the name it was uploaded with, for saving (RFC 6266).
            header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n", '\\'], '', $filename) . '"'
                . ($original !== '' ? "; filename*=UTF-8''" . rawurlencode($original) : ''));
            header('X-Content-Type-Options: nosniff');
            if (strpos($type, 'image/') === 0) header("Content-Security-Policy: sandbox; default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'");
            header('Cross-Origin-Resource-Policy: same-origin');
            header('Referrer-Policy: no-referrer');
            if (!ini_get('zlib.output_compression') && ob_get_level() === 0) header('Content-Length: ' . strlen($body));
        }
        self::starting();
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file
        flush();
    }
}
